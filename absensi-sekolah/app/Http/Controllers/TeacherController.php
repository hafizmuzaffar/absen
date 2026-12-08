<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\GateAttendance;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\Schedule;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = auth()->user();
        $teacher = Teacher::where('user_id', $user->id)->first();

        if (! $teacher && $user->role !== 'admin') {
            abort(403, 'Akun ini bukan guru.');
        }

        $date = $this->resolveValidDate($request->input('date'));
        $dayOfWeek = Carbon::parse($date, 'Asia/Jakarta')->dayOfWeek;

        $scheduleQuery = Schedule::with(['schoolClass', 'subject', 'timeSlot', 'teacher'])
            ->where('day_of_week', $dayOfWeek);

        $sessionQuery = LessonSession::with(['schoolClass', 'subject', 'schedule.timeSlot'])
            ->where('date', $date);

        if ($user->role === 'teacher') {
            $scheduleQuery->where('teacher_id', $teacher->id);
            $sessionQuery->where('teacher_id', $teacher->id);
        }

        $schedules = $scheduleQuery->orderBy('time_slot_id')->get();
        $sessions = $sessionQuery->orderBy('start_time')->get();
        $sessionsBySchedule = $sessions->keyBy('schedule_id');

        return view('teacher.dashboard', compact('schedules', 'sessions', 'sessionsBySchedule', 'date'));
    }

    public function startSession(Request $request, Schedule $schedule): RedirectResponse
    {
        $this->authorizeSchedule($schedule);

        $schedule->loadMissing('timeSlot');
        $now = Carbon::now('Asia/Jakarta');
        $date = $this->resolveValidDate($request->input('date'));

        $session = LessonSession::where('schedule_id', $schedule->id)
            ->where('date', $date)
            ->first();

        if (! $session) {
            try {
                $session = LessonSession::create([
                    'schedule_id' => $schedule->id,
                    'class_id' => $schedule->class_id,
                    'subject_id' => $schedule->subject_id,
                    'teacher_id' => $schedule->teacher_id,
                    'date' => $date,
                    'start_time' => $schedule->timeSlot?->start_time ?? $now->format('H:i:s'),
                    'end_time' => $schedule->timeSlot?->end_time ?? $now->copy()->addMinutes(45)->format('H:i:s'),
                    'status' => 'BERLANGSUNG',
                    'opened_at' => $now,
                ]);
            } catch (QueryException) {
                $session = LessonSession::where('schedule_id', $schedule->id)
                    ->where('date', $date)
                    ->firstOrFail();
            }

            $students = Student::where('class_id', $schedule->class_id)->get();
            $gateStudentIds = GateAttendance::whereIn('student_id', $students->pluck('id'))
                ->where('date', $date)
                ->pluck('student_id')
                ->flip();

            foreach ($students as $student) {
                LessonAttendance::firstOrCreate(
                    [
                        'lesson_session_id' => $session->id,
                        'student_id' => $student->id,
                    ],
                    [
                        'status' => 'ALPA',
                        'source' => 'MANUAL',
                        'method' => 'MANUAL',
                        'is_anomaly' => $gateStudentIds->has($student->id),
                    ]
                );
            }
        } elseif ($session->status === 'BELUM_DIMULAI') {
            $session->update([
                'status' => 'BERLANGSUNG',
                'opened_at' => $session->opened_at ?? $now,
            ]);
        }

        return redirect()->route('teacher.session.manage', $session->id);
    }

    public function manageSession(LessonSession $session): View
    {
        $this->authorizeSession($session);

        $session->load(['schoolClass', 'subject', 'schedule.timeSlot', 'lessonAttendances.student']);

        $gateAttendances = GateAttendance::whereIn('student_id', $session->lessonAttendances->pluck('student_id'))
            ->where('date', $session->date)
            ->get()
            ->keyBy('student_id');

        return view('teacher.session-manage', compact('session', 'gateAttendances'));
    }

    public function scanStudent(Request $request, LessonSession $session): JsonResponse
    {
        $this->authorizeSession($session);

        if ($session->status === 'DITUTUP') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi pelajaran sudah ditutup. Tidak dapat melakukan absensi lagi.',
            ], 422);
        }

        $request->validate([
            'qr_token' => ['required_without:nis', 'nullable', 'string', 'max:255'],
            'nis' => ['required_without:qr_token', 'nullable', 'string', 'max:30'],
        ]);

        $isQr = $request->filled('qr_token');
        $student = $isQr
            ? Student::where('qr_token', trim((string) $request->qr_token))->first()
            : Student::where('nis', trim((string) $request->nis))->first();

        if (! $student) {
            return response()->json([
                'success' => false,
                'message' => 'Murid tidak ditemukan atau QR tidak valid.',
            ], 404);
        }

        if ($student->class_id !== $session->class_id) {
            return response()->json([
                'success' => false,
                'message' => "Murid {$student->name} bukan anggota kelas untuk sesi ini.",
            ], 422);
        }

        $attendance = LessonAttendance::firstOrCreate(
            [
                'lesson_session_id' => $session->id,
                'student_id' => $student->id,
            ],
            [
                'status' => 'ALPA',
                'source' => 'MANUAL',
                'method' => 'MANUAL',
                'is_anomaly' => false,
            ]
        );

        if ($attendance->scan_time !== null && in_array($attendance->status, ['HADIR', 'TERLAMBAT'], true)) {
            return response()->json([
                'success' => false,
                'already_absen' => true,
                'message' => "Murid {$student->name} sudah tercatat {$attendance->status} pada sesi ini.",
            ]);
        }

        $now = Carbon::now('Asia/Jakarta');
        $toleranceMinutes = (int) (Setting::where('key', 'late_tolerance_minutes')->value('value') ?? 15);
        $referenceTime = $session->opened_at
            ? Carbon::parse($session->opened_at)->timezone('Asia/Jakarta')
            : Carbon::parse($session->date.' '.$session->start_time, 'Asia/Jakarta');

        $status = $now->greaterThan($referenceTime->copy()->addMinutes($toleranceMinutes))
            ? 'TERLAMBAT'
            : 'HADIR';
        $method = $isQr ? 'QR' : 'MANUAL';
        $oldStatus = $attendance->status;

        $attendance->update([
            'status' => $status,
            'scan_time' => $now,
            'marked_by' => auth()->id(),
            'source' => 'SCAN',
            'method' => $method,
            'is_anomaly' => false,
        ]);

        AttendanceLog::create([
            'table_name' => 'lesson_attendances',
            'record_id' => $attendance->id,
            'user_id' => auth()->id(),
            'action' => 'SCAN',
            'old_values' => json_encode(['status' => $oldStatus]),
            'new_values' => json_encode(['status' => $status, 'method' => $method]),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Berhasil mencatat {$status} untuk {$student->name}.",
            'attendance' => [
                'id' => $attendance->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'status' => $attendance->status,
                'method' => $attendance->method,
                'is_anomaly' => (bool) $attendance->is_anomaly,
                'time' => $now->format('H:i:s').' WIB',
            ],
        ]);
    }

    public function updateAttendance(Request $request, LessonAttendance $attendance): JsonResponse
    {
        $attendance->loadMissing('lessonSession');
        $session = $attendance->lessonSession;

        if (! $session) {
            abort(404);
        }

        $this->authorizeSession($session);

        if ($session->status === 'DITUTUP') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi pelajaran sudah ditutup. Absensi tidak dapat diubah.',
            ], 422);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:HADIR,IZIN,SAKIT,ALPA,TERLAMBAT'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $oldStatus = $attendance->status;
        $hasGate = GateAttendance::where('student_id', $attendance->student_id)
            ->where('date', $session->date)
            ->exists();

        $isAnomaly = $hasGate && $validated['status'] === 'ALPA';

        $updatePayload = [
            'status' => $validated['status'],
            'marked_by' => auth()->id(),
            'source' => 'MANUAL',
            'method' => 'MANUAL',
            'is_anomaly' => $isAnomaly,
        ];

        if ($request->has('notes')) {
            $updatePayload['notes'] = $validated['notes'];
        }

        $attendance->update($updatePayload);

        AttendanceLog::create([
            'table_name' => 'lesson_attendances',
            'record_id' => $attendance->id,
            'user_id' => auth()->id(),
            'action' => 'UPDATE',
            'old_values' => json_encode(['status' => $oldStatus]),
            'new_values' => json_encode([
                'status' => $attendance->status,
                'notes' => $attendance->notes,
                'is_anomaly' => $isAnomaly,
            ]),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Absen berhasil diperbarui.',
            'status' => $attendance->status,
            'is_anomaly' => (bool) $attendance->is_anomaly,
            'notes' => $attendance->notes,
        ]);
    }

    public function markAllHadir(LessonSession $session): RedirectResponse
    {
        $this->authorizeSession($session);

        if ($session->status === 'DITUTUP') {
            return back()->with('error', 'Sesi pelajaran sudah ditutup.');
        }

        DB::transaction(function () use ($session) {
            $attendances = LessonAttendance::where('lesson_session_id', $session->id)->get();
            foreach ($attendances as $att) {
                $oldStatus = $att->status;
                $att->update([
                    'status' => 'HADIR',
                    'marked_by' => auth()->id(),
                    'source' => 'MANUAL',
                    'method' => 'MANUAL',
                    'is_anomaly' => false,
                ]);

                AttendanceLog::create([
                    'table_name' => 'lesson_attendances',
                    'record_id' => $att->id,
                    'user_id' => auth()->id(),
                    'action' => 'BULK_UPDATE',
                    'old_values' => json_encode(['status' => $oldStatus]),
                    'new_values' => json_encode(['status' => 'HADIR']),
                ]);
            }
        });

        return back()->with('success', 'Semua murid di sesi ini ditandai HADIR.');
    }

    public function closeSession(LessonSession $session): RedirectResponse
    {
        $this->authorizeSession($session);

        AttendanceService::closeSessionAuto($session);

        return redirect()->route('teacher.dashboard')
            ->with('success', 'Sesi pelajaran berhasil ditutup.');
    }

    protected function authorizeSession(LessonSession $session): void
    {
        $user = auth()->user();
        if ($user->role === 'admin') {
            return;
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if (! $teacher || $session->teacher_id !== $teacher->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk sesi kelas/mapel ini.');
        }
    }

    protected function authorizeSchedule(Schedule $schedule): void
    {
        $user = auth()->user();
        if ($user->role === 'admin') {
            return;
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if (! $teacher || $schedule->teacher_id !== $teacher->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk jadwal mengajar ini.');
        }
    }

    protected function resolveValidDate(mixed $input): string
    {
        if (is_string($input) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $input, 'Asia/Jakarta')->toDateString();
            } catch (\Throwable) {
                // Fallback to today
            }
        }

        return Carbon::now('Asia/Jakarta')->toDateString();
    }
}
