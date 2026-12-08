<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimeSlot;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function index(Request $request): View
    {
        $query = Schedule::with(['schoolClass', 'subject', 'teacher', 'timeSlot']);

        if ($request->filled('day_of_week')) {
            $query->where('day_of_week', $request->day_of_week);
        }
        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }
        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->teacher_id);
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        $schedules = $query->orderBy('day_of_week')
            ->orderBy('time_slot_id')
            ->orderBy('class_id')
            ->paginate(20)
            ->withQueryString();

        $days = self::DAYS;
        $classes = SchoolClass::orderBy('name')->get();
        $subjects = Subject::orderBy('name')->get();
        $teachers = Teacher::orderBy('name')->get();
        $timeSlots = TimeSlot::orderBy('slot_number')->get();

        return view('admin.schedules.index', compact('schedules', 'days', 'classes', 'subjects', 'teachers', 'timeSlots'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['required', 'integer', 'between:1,6'],
            'class_id' => ['required', 'exists:classes,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'teacher_id' => ['required', 'exists:teachers,id'],
            'time_slot_id' => ['required', 'exists:time_slots,id'],
        ]);

        if ($conflict = $this->findConflict($validated)) {
            return back()->with('error', $conflict)->withInput();
        }

        try {
            Schedule::create($validated);
        } catch (QueryException) {
            return back()->with('error', 'Bentrok jadwal terdeteksi. Silakan pilih slot waktu, kelas, atau guru lain.')->withInput();
        }

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Jadwal pelajaran berhasil ditambahkan.');
    }

    public function update(Request $request, Schedule $schedule): RedirectResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['required', 'integer', 'between:1,6'],
            'class_id' => ['required', 'exists:classes,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'teacher_id' => ['required', 'exists:teachers,id'],
            'time_slot_id' => ['required', 'exists:time_slots,id'],
        ]);

        if ($conflict = $this->findConflict($validated, $schedule->id)) {
            return back()->with('error', $conflict)->withInput();
        }

        try {
            $schedule->update($validated);
        } catch (QueryException) {
            return back()->with('error', 'Bentrok jadwal terdeteksi. Silakan pilih slot waktu, kelas, atau guru lain.')->withInput();
        }

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Jadwal pelajaran berhasil diperbarui.');
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        if ($schedule->lessonSessions()->exists()) {
            return back()->with('error', 'Jadwal tidak dapat dihapus karena sudah memiliki riwayat sesi absensi.');
        }

        $schedule->delete();

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Jadwal pelajaran berhasil dihapus.');
    }

    protected function findConflict(array $data, ?int $ignoreId = null): ?string
    {
        $classConflict = Schedule::where('day_of_week', $data['day_of_week'])
            ->where('time_slot_id', $data['time_slot_id'])
            ->where('class_id', $data['class_id'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($classConflict) {
            return 'Bentrok jadwal: Kelas tersebut sudah memiliki mata pelajaran pada hari dan jam yang sama.';
        }

        $teacherConflict = Schedule::where('day_of_week', $data['day_of_week'])
            ->where('time_slot_id', $data['time_slot_id'])
            ->where('teacher_id', $data['teacher_id'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($teacherConflict) {
            return 'Bentrok jadwal: Guru tersebut sudah mengajar di kelas lain pada hari dan jam yang sama.';
        }

        return null;
    }
}
