<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\LessonSession;
use App\Models\Schedule;
use App\Models\SchoolClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolClassController extends Controller
{
    public function index(Request $request): View
    {
        $query = SchoolClass::with('academicYear')->withCount('students');

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.trim((string) $request->search).'%');
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->academic_year_id);
        }

        $classes = $query->orderBy('name')->paginate(15)->withQueryString();
        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('id')->get();

        return view('admin.classes.index', compact('classes', 'academicYears'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
        ]);

        $exists = SchoolClass::where('name', $validated['name'])
            ->where('academic_year_id', $validated['academic_year_id'])
            ->exists();

        if ($exists) {
            return back()->with('error', 'Kelas dengan nama tersebut sudah ada di tahun ajaran ini.')->withInput();
        }

        SchoolClass::create($validated);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function update(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
        ]);

        $exists = SchoolClass::where('name', $validated['name'])
            ->where('academic_year_id', $validated['academic_year_id'])
            ->where('id', '!=', $schoolClass->id)
            ->exists();

        if ($exists) {
            return back()->with('error', 'Kelas dengan nama tersebut sudah ada di tahun ajaran ini.')->withInput();
        }

        $schoolClass->update($validated);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Data kelas berhasil diperbarui.');
    }

    public function destroy(SchoolClass $schoolClass): RedirectResponse
    {
        if ($schoolClass->students()->exists()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki murid terdaftar. Pindahkan murid terlebih dahulu.');
        }

        if (Schedule::where('class_id', $schoolClass->id)->exists() || LessonSession::where('class_id', $schoolClass->id)->exists()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki jadwal atau riwayat sesi absensi.');
        }

        $schoolClass->delete();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil dihapus.');
    }
}
