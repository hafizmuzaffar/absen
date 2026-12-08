<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GateAttendance;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\SchoolClass;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClassOverviewController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $date = $this->resolveValidDate($request->input('date'), $today);

        if ($date === $today) {
            AttendanceService::generateDailySessions($date);
        }

        $classes = SchoolClass::withCount('students')->orderBy('name')->get();

        $gateByClass = GateAttendance::query()
            ->join('students', 'gate_attendances.student_id', '=', 'students.id')
            ->where('gate_attendances.date', $date)
            ->selectRaw('students.class_id, COUNT(*) as total')
            ->groupBy('students.class_id')
            ->pluck('total', 'class_id');

        $sessionStats = LessonSession::query()
            ->where('date', $date)
            ->selectRaw("class_id, COUNT(*) as total_sessions, SUM(CASE WHEN status = 'DITUTUP' THEN 1 ELSE 0 END) as closed_sessions")
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        $classesData = [];
        foreach ($classes as $cls) {
            $totalStudents = (int) $cls->students_count;
            $gateHadirCount = (int) ($gateByClass[$cls->id] ?? 0);
            $stat = $sessionStats->get($cls->id);
            $totalSessions = (int) ($stat?->total_sessions ?? 0);
            $closedSessions = (int) ($stat?->closed_sessions ?? 0);
            $percentage = $totalStudents > 0 ? round(($gateHadirCount / $totalStudents) * 100, 1) : 0;

            $classesData[] = [
                'class' => $cls,
                'total_students' => $totalStudents,
                'gate_hadir' => $gateHadirCount,
                'belum_hadir' => max(0, $totalStudents - $gateHadirCount),
                'percentage' => $percentage,
                'total_sessions' => $totalSessions,
                'closed_sessions' => $closedSessions,
            ];
        }

        return view('admin.classes.overview', compact('classesData', 'date'));
    }

    public function matrix(Request $request, SchoolClass $class): View
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $date = $this->resolveValidDate($request->input('date'), $today);

        if ($date === $today) {
            AttendanceService::generateDailySessions($date);
        }

        $students = $class->students()->orderBy('name')->get();
        $sessions = LessonSession::with(['subject', 'schedule.timeSlot'])
            ->where('class_id', $class->id)
            ->where('date', $date)
            ->orderBy('start_time')
            ->get();

        $gateAttendances = GateAttendance::whereIn('student_id', $students->pluck('id'))
            ->where('date', $date)
            ->get()
            ->keyBy('student_id');

        $lessonAttendances = LessonAttendance::whereIn('lesson_session_id', $sessions->pluck('id'))
            ->get()
            ->groupBy('student_id');

        return view('admin.classes.matrix', compact('class', 'students', 'sessions', 'gateAttendances', 'lessonAttendances', 'date'));
    }

    protected function resolveValidDate(mixed $input, string $fallback): string
    {
        if (is_string($input) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $input, 'Asia/Jakarta')->toDateString();
            } catch (\Throwable) {
                // Fallback
            }
        }

        return $fallback;
    }
}
