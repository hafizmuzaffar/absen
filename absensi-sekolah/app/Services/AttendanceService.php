<?php

namespace App\Services;

use App\Models\GateAttendance;
use App\Models\Holiday;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\NotificationLog;
use App\Models\Schedule;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\QueryException;

class AttendanceService
{
    /**
     * Pastikan sesi pelajaran untuk suatu tanggal sudah digenerate.
     */
    public static function generateDailySessions(?string $date = null): void
    {
        $parsedDate = $date ? Carbon::parse($date, 'Asia/Jakarta') : Carbon::now('Asia/Jakarta');
        $dateStr = $parsedDate->toDateString();
        $dayOfWeek = $parsedDate->dayOfWeek; // 1=Senin .. 6=Sabtu, 0=Minggu

        // Cek hari libur atau Minggu
        if (Holiday::where('date', $dateStr)->exists() || $dayOfWeek === 0) {
            return;
        }

        $schedules = Schedule::with(['timeSlot'])
            ->where('day_of_week', $dayOfWeek)
            ->get();

        if ($schedules->isEmpty()) {
            return;
        }

        $existingSessions = LessonSession::whereIn('schedule_id', $schedules->pluck('id'))
            ->where('date', $dateStr)
            ->get()
            ->keyBy('schedule_id');

        $now = Carbon::now('Asia/Jakarta');

        foreach ($schedules as $sch) {
            if (! $sch->timeSlot) {
                continue;
            }

            $session = $existingSessions->get($sch->id);

            $startDateTime = Carbon::parse($dateStr.' '.$sch->timeSlot->start_time, 'Asia/Jakarta');
            $endDateTime = Carbon::parse($dateStr.' '.$sch->timeSlot->end_time, 'Asia/Jakarta');

            $isPastEnd = $now->greaterThan($endDateTime);
            $isRunning = $now->greaterThanOrEqualTo($startDateTime) && $now->lessThanOrEqualTo($endDateTime);

            if (! $session) {
                $initialStatus = $isRunning ? 'BERLANGSUNG' : 'BELUM_DIMULAI';

                try {
                    $session = LessonSession::create([
                        'schedule_id' => $sch->id,
                        'class_id' => $sch->class_id,
                        'subject_id' => $sch->subject_id,
                        'teacher_id' => $sch->teacher_id,
                        'date' => $dateStr,
                        'start_time' => $sch->timeSlot->start_time,
                        'end_time' => $sch->timeSlot->end_time,
                        'status' => $initialStatus,
                        'opened_at' => $initialStatus !== 'BELUM_DIMULAI' ? $now : null,
                    ]);
                } catch (QueryException) {
                    $session = LessonSession::where('schedule_id', $sch->id)
                        ->where('date', $dateStr)
                        ->first();
                    if (! $session) {
                        continue;
                    }
                }

                self::populateSessionAttendances($session);

                if ($isPastEnd) {
                    self::closeSessionAuto($session);
                }
            } elseif ($session->status !== 'DITUTUP') {
                if ($isPastEnd) {
                    self::closeSessionAuto($session);
                } elseif ($now->greaterThanOrEqualTo($startDateTime) && $session->status === 'BELUM_DIMULAI') {
                    $session->update([
                        'status' => 'BERLANGSUNG',
                        'opened_at' => $session->opened_at ?? $now,
                    ]);
                }
            }
        }
    }

    public static function populateSessionAttendances(LessonSession $session): void
    {
        $students = Student::where('class_id', $session->class_id)->get();
        if ($students->isEmpty()) {
            return;
        }

        $gateStudentIds = GateAttendance::whereIn('student_id', $students->pluck('id'))
            ->where('date', $session->date)
            ->pluck('student_id')
            ->flip();

        foreach ($students as $student) {
            $hasGate = $gateStudentIds->has($student->id);

            LessonAttendance::firstOrCreate(
                [
                    'lesson_session_id' => $session->id,
                    'student_id' => $student->id,
                ],
                [
                    'status' => 'ALPA',
                    'source' => 'MANUAL',
                    'method' => 'MANUAL',
                    'is_anomaly' => $hasGate,
                ]
            );
        }
    }

    public static function closeSessionAuto(LessonSession $session): void
    {
        if ($session->status === 'DITUTUP') {
            return;
        }

        $attendances = LessonAttendance::with([
            'student.schoolClass',
            'student.parents',
            'lessonSession.subject',
            'lessonSession.schedule.timeSlot',
        ])->where('lesson_session_id', $session->id)->get();

        $gateStudentIds = GateAttendance::whereIn('student_id', $attendances->pluck('student_id'))
            ->where('date', $session->date)
            ->pluck('student_id')
            ->flip();

        foreach ($attendances as $att) {
            if ($gateStudentIds->has($att->student_id) && $att->status === 'ALPA') {
                if (! $att->is_anomaly) {
                    $att->update(['is_anomaly' => true]);
                }

                self::sendBolosNotification($att);
            }
        }

        $session->update([
            'status' => 'DITUTUP',
            'closed_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    public static function sendBolosNotification(LessonAttendance $att): void
    {
        $att->loadMissing([
            'student.schoolClass',
            'student.parents',
            'lessonSession.subject',
            'lessonSession.schedule.timeSlot',
        ]);

        $student = $att->student;
        $session = $att->lessonSession;
        if (! $student || ! $session) {
            return;
        }

        $className = $student->schoolClass?->name ?? '-';
        $subjectName = $session->subject?->name ?? '-';
        $slotNumber = $session->schedule?->timeSlot?->slot_number ?? '-';
        $templateKey = "BOLOS_WARNING_S{$session->id}_ST{$student->id}";

        $whatsAppService = app(WhatsAppNotificationService::class);

        foreach ($student->parents as $parent) {
            if (empty($parent->phone)) {
                continue;
            }

            // Deduplikasi: jangan kirim dua kali untuk sesi & wali yang sama
            $alreadySent = NotificationLog::where('recipient_id', $parent->id)
                ->where('template_key', $templateKey)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $msg = "PERINGATAN: Ananda {$student->name} ({$className}) terdeteksi hadir di gerbang sekolah pada {$session->date}, namun berstatus ALPA pada jam pelajaran {$subjectName} (Jam ke-{$slotNumber}). Mohon segera dikonfirmasi.";

            $whatsAppService->sendToUser($parent, $templateKey, $msg);
        }
    }
}
