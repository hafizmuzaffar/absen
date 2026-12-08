<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\ClassStudent;
use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function openSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'uuid', 'exists:classes,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'teacher_id' => ['nullable', 'uuid', 'exists:teachers,id'],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'open_time' => ['nullable', 'date_format:H:i'],
            'close_time' => ['nullable', 'date_format:H:i'],
            'late_threshold' => ['nullable', 'date_format:H:i'],
        ]);

        $user = $request->user();
        $schoolClass = SchoolClass::findOrFail($validated['class_id']);

        if ($user->role === 'TEACHER') {
            $teacher = $user->teacher;
            if (! $teacher) {
                return response()->json(['message' => 'Teacher profile not found'], 403);
            }

            $isAssigned = $schoolClass->homeroom_teacher_id === $teacher->id
                || ClassSubject::where('class_id', $schoolClass->id)
                    ->where('subject_id', $validated['subject_id'])
                    ->where('teacher_id', $teacher->id)
                    ->exists();

            if (! $isAssigned) {
                return response()->json(['message' => 'You are not assigned to this class and subject'], 403);
            }

            $teacherId = $teacher->id;
        } else {
            $teacherId = ($validated['teacher_id'] ?? null) ?? $schoolClass->homeroom_teacher_id;
            if (! $teacherId) {
                return response()->json(['message' => 'teacher_id is required to open a session'], 422);
            }
        }

        // Reuse existing OPEN session for same class/subject/date to prevent duplicates
        $existingOpen = AttendanceSession::where('class_id', $schoolClass->id)
            ->where('subject_id', $validated['subject_id'])
            ->where('attendance_date', $validated['attendance_date'])
            ->where('status', 'OPEN')
            ->first();

        if ($existingOpen) {
            return response()->json([
                'data' => $existingOpen,
                'message' => 'Existing open session resumed',
            ]);
        }

        $session = AttendanceSession::create([
            'class_id' => $schoolClass->id,
            'teacher_id' => $teacherId,
            'subject_id' => $validated['subject_id'],
            'academic_year_id' => $validated['academic_year_id'] ?? $schoolClass->academic_year_id,
            'attendance_date' => $validated['attendance_date'],
            'open_time' => $validated['open_time'] ?? '07:00',
            'close_time' => $validated['close_time'] ?? '08:00',
            'late_threshold' => $validated['late_threshold'] ?? '07:10',
            'status' => 'OPEN',
        ]);

        return response()->json([
            'data' => $session,
            'message' => 'Session opened',
        ], 201);
    }

    public function sessionList(Request $request, AttendanceSession $session): JsonResponse
    {
        if (! $this->canManageSession($request, $session)) {
            return response()->json(['message' => 'Unauthorized for this session'], 403);
        }

        $attendances = $session->attendances()
            ->with('student')
            ->orderByDesc('scanned_at')
            ->get()
            ->map(fn (Attendance $att) => [
                'id' => $att->id,
                'student_id' => $att->student_id,
                'student_name' => $att->student?->name ?? '',
                'student_code' => $att->student?->student_code ?? '',
                'status' => $att->status,
                'scanned_at' => $att->scanned_at?->toIso8601String(),
                'source' => $att->source,
            ]);

        return response()->json(['data' => $attendances]);
    }

    public function staffScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['required', 'uuid', 'exists:attendance_sessions,id'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $session = AttendanceSession::find($validated['session_id']);
        if (! $session) {
            return response()->json(['message' => 'Session not found'], 404);
        }

        if (! $this->canManageSession($request, $session)) {
            return response()->json(['message' => 'Unauthorized for this session'], 403);
        }

        if ($session->status !== 'OPEN') {
            return response()->json(['message' => 'Session closed'], 400);
        }

        $code = trim($validated['code']);
        $student = Student::where('student_code', $code)
            ->orWhere('barcode', $code)
            ->first();

        if (! $student) {
            return response()->json(['message' => 'Invalid code'], 404);
        }

        if (! $this->isStudentEnrolledInSession($student, $session)) {
            return response()->json(['message' => 'Student is not enrolled in this class'], 422);
        }

        $source = ($student->barcode !== null && $student->barcode === $code) ? 'BARCODE' : 'QR';

        return $this->recordScan($session, $student, $request->user()->id, $source, false);
    }

    public function studentHistory(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return response()->json(['data' => []]);
        }

        $attendances = Attendance::where('student_id', $student->id)
            ->with(['session.schoolClass', 'session.subject'])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(function (Attendance $att) {
                return [
                    'id' => $att->id,
                    'status' => $att->status,
                    'scanned_at' => $att->scanned_at?->toIso8601String(),
                    'source' => $att->source,
                    'notes' => $att->notes,
                    'session' => $att->session ? [
                        'id' => $att->session->id,
                        'attendance_date' => $att->session->attendance_date,
                        'class_name' => $att->session->schoolClass?->name ?? '',
                        'subject_name' => $att->session->subject?->name ?? '',
                    ] : null,
                ];
            });

        return response()->json(['data' => $attendances]);
    }

    public function studentScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['required', 'uuid', 'exists:attendance_sessions,id'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $student = $request->user()->student;
        if (! $student) {
            return response()->json(['message' => 'Student profile not found'], 404);
        }

        $code = trim($validated['code']);
        if ($student->student_code !== $code && $student->barcode !== $code) {
            return response()->json(['message' => 'QR code does not match your account'], 403);
        }

        $session = AttendanceSession::find($validated['session_id']);
        if (! $session) {
            return response()->json(['message' => 'Session not found'], 404);
        }

        if ($session->status !== 'OPEN') {
            return response()->json(['message' => 'Session closed'], 400);
        }

        if (! $this->isStudentEnrolledInSession($student, $session)) {
            return response()->json(['message' => 'You are not enrolled in this class'], 422);
        }

        return $this->recordScan($session, $student, $request->user()->id, 'QR', true);
    }

    protected function canManageSession(Request $request, AttendanceSession $session): bool
    {
        $user = $request->user();
        if ($user->role !== 'TEACHER') {
            return true;
        }

        $teacher = $user->teacher;

        return $teacher !== null && $session->teacher_id === $teacher->id;
    }

    protected function isStudentEnrolledInSession(Student $student, AttendanceSession $session): bool
    {
        $hasClassRoster = ClassStudent::where('class_id', $session->class_id)
            ->where('academic_year_id', $session->academic_year_id)
            ->exists();

        if (! $hasClassRoster) {
            return true;
        }

        return ClassStudent::where('class_id', $session->class_id)
            ->where('student_id', $student->id)
            ->where('academic_year_id', $session->academic_year_id)
            ->where('status', 'ACTIVE')
            ->exists();
    }

    protected function recordScan(
        AttendanceSession $session,
        Student $student,
        string $recordedBy,
        string $source,
        bool $isStudentSelfScan
    ): JsonResponse {
        $exists = Attendance::where('attendance_session_id', $session->id)
            ->where('student_id', $student->id)
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'Already scanned'], 409);
        }

        $now = Carbon::now('Asia/Jakarta');
        $lateThreshold = Carbon::parse($session->attendance_date.' '.$session->late_threshold, 'Asia/Jakarta');
        $status = $now->greaterThan($lateThreshold) ? 'LATE' : 'PRESENT';

        try {
            $attendance = Attendance::create([
                'attendance_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => $status,
                'scanned_at' => $now,
                'recorded_by' => $recordedBy,
                'source' => $source,
            ]);
        } catch (QueryException) {
            return response()->json(['message' => 'Already scanned'], 409);
        }

        $message = $isStudentSelfScan
            ? "Attendance recorded: {$status}"
            : "Student {$status}";

        return response()->json([
            'data' => [
                'id' => $attendance->id,
                'attendance_session_id' => $attendance->attendance_session_id,
                'student_id' => $attendance->student_id,
                'student_name' => $student->name,
                'status' => $attendance->status,
                'scanned_at' => $attendance->scanned_at?->toIso8601String(),
                'source' => $attendance->source,
            ],
            'message' => $message,
        ], 201);
    }
}
