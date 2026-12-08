<?php

namespace App\Http\Controllers;

use App\Models\GateAttendance;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParentController extends Controller
{
    public function dashboard(): View
    {
        $user = auth()->user();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $students = $user->role === 'admin'
            ? Student::with(['schoolClass'])->orderBy('name')->get()
            : $user->students()->with(['schoolClass'])->orderBy('name')->get();

        $todayGates = GateAttendance::whereIn('student_id', $students->pluck('id'))
            ->where('date', $today)
            ->get()
            ->keyBy('student_id');

        return view('parent.dashboard', compact('students', 'todayGates', 'today'));
    }

    public function timeline(Request $request, Student $student): View
    {
        $this->authorizeStudent($student);

        $date = $this->resolveValidDate($request->input('date'));
        $student->loadMissing('schoolClass');

        $gate = GateAttendance::where('student_id', $student->id)
            ->where('date', $date)
            ->first();

        $sessions = LessonSession::with(['subject', 'schedule.timeSlot', 'teacher'])
            ->where('class_id', $student->class_id)
            ->where('date', $date)
            ->orderBy('start_time')
            ->get();

        $attendances = LessonAttendance::where('student_id', $student->id)
            ->whereIn('lesson_session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('lesson_session_id');

        return view('parent.timeline', compact('student', 'gate', 'sessions', 'attendances', 'date'));
    }

    public function history(Student $student): View
    {
        $this->authorizeStudent($student);

        $since = Carbon::now('Asia/Jakarta')->subDays(30)->toDateString();

        $student->load([
            'schoolClass',
            'gateAttendances' => fn ($query) => $query
                ->where('date', '>=', $since)
                ->orderByDesc('date'),
        ]);

        $lessonAttendances = LessonAttendance::with([
            'lessonSession.subject',
            'lessonSession.schedule.subject',
            'lessonSession.schedule.timeSlot',
        ])
            ->where('student_id', $student->id)
            ->latest()
            ->limit(50)
            ->get();

        return view('parent.history', compact('student', 'lessonAttendances'));
    }

    protected function authorizeStudent(Student $student): void
    {
        $user = auth()->user();
        if ($user->role === 'admin') {
            return;
        }

        if (! $user->students()->where('students.id', $student->id)->exists()) {
            abort(403, 'Anda tidak memiliki akses untuk melihat data murid ini.');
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
