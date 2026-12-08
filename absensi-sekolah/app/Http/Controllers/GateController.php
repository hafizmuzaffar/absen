<?php

namespace App\Http\Controllers;

use App\Models\GateAttendance;
use App\Models\Holiday;
use App\Models\LessonAttendance;
use App\Models\Setting;
use App\Models\Student;
use App\Services\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GateController extends Controller
{
    public function __construct(
        protected WhatsAppNotificationService $whatsAppService
    ) {}

    public function scanner(): View
    {
        return view('gate.scanner');
    }

    public function processScan(Request $request): JsonResponse
    {
        $request->validate([
            'qr_token' => ['required_without:nis', 'nullable', 'string', 'max:255'],
            'nis' => ['required_without:qr_token', 'nullable', 'string', 'max:30'],
        ]);

        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();

        $holiday = Holiday::where('date', $today)->first();
        if ($holiday) {
            return response()->json([
                'success' => false,
                'message' => "Hari ini adalah hari libur ({$holiday->description}). Absensi gerbang tidak dibuka.",
            ], 422);
        }

        $student = null;
        if ($request->filled('qr_token')) {
            $student = Student::with(['schoolClass', 'parents'])
                ->where('qr_token', trim((string) $request->qr_token))
                ->first();
        } elseif ($request->filled('nis')) {
            $student = Student::with(['schoolClass', 'parents'])
                ->where('nis', trim((string) $request->nis))
                ->first();
        }

        if (! $student) {
            return response()->json([
                'success' => false,
                'message' => 'Murid tidak ditemukan atau QR tidak valid!',
            ], 404);
        }

        $className = $student->schoolClass?->name ?? '-';

        // Cek apakah sudah absen hari ini
        $existing = GateAttendance::where('student_id', $student->id)
            ->where('date', $today)
            ->first();

        if ($existing) {
            return $this->alreadyAbsenResponse($student->name, $className, $existing);
        }

        // Tentukan Hadir / Terlambat
        $schoolStartTime = Setting::where('key', 'school_start_time')->value('value') ?? '07:00';
        $toleranceMinutes = (int) (Setting::where('key', 'late_tolerance_minutes')->value('value') ?? 15);

        $limitTime = Carbon::createFromTimeString($schoolStartTime, 'Asia/Jakarta')
            ->setDate($now->year, $now->month, $now->day)
            ->addMinutes($toleranceMinutes);

        $status = $now->greaterThan($limitTime) ? 'TERLAMBAT' : 'HADIR';

        try {
            $attendance = GateAttendance::create([
                'student_id' => $student->id,
                'date' => $today,
                'scan_time' => $now,
                'status' => $status,
                'scanned_by' => auth()->id(),
                'method' => $request->filled('qr_token') ? 'QR' : 'MANUAL',
            ]);
        } catch (QueryException $e) {
            $duplicate = GateAttendance::where('student_id', $student->id)
                ->where('date', $today)
                ->first();

            if ($duplicate) {
                return $this->alreadyAbsenResponse($student->name, $className, $duplicate);
            }

            throw $e;
        }

        // Absen gerbang terpisah dari absen per mapel: tandai is_anomaly jika sesi hari ini sudah ada dan masih ALPA
        LessonAttendance::where('student_id', $student->id)
            ->where('status', 'ALPA')
            ->whereHas('lessonSession', function ($query) use ($today) {
                $query->where('date', $today)
                    ->whereIn('status', ['BELUM_DIMULAI', 'BERLANGSUNG']);
            })
            ->update([
                'is_anomaly' => true,
            ]);

        // Kirim / catat notifikasi WhatsApp ke wali murid tertaut
        $notificationLogs = $this->whatsAppService->sendGateCheckIn($student, $attendance);

        return response()->json([
            'success' => true,
            'message' => "Berhasil mencatat {$status}: {$student->name} ({$className})",
            'notifications_count' => count($notificationLogs),
            'student' => [
                'name' => $student->name,
                'class' => $className,
                'status' => $status,
                'time' => $now->format('H:i:s').' WIB',
            ],
        ]);
    }

    protected function alreadyAbsenResponse(string $studentName, string $className, GateAttendance $existing): JsonResponse
    {
        $scanClock = Carbon::parse($existing->scan_time)->timezone('Asia/Jakarta')->format('H:i');

        return response()->json([
            'success' => false,
            'already_absen' => true,
            'message' => "Ananda {$studentName} ({$className}) sudah absen gerbang pukul {$scanClock} WIB",
        ]);
    }
}
