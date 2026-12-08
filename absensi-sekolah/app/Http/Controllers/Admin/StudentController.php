<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $query = Student::with(['schoolClass', 'parents']);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('nis', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }

        $students = $query->orderBy('nis')->paginate(15)->withQueryString();
        $classes = SchoolClass::orderBy('name')->get();

        return view('admin.students.index', compact('students', 'classes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'nis' => trim((string) $request->input('nis', '')),
            'name' => trim((string) $request->input('name', '')),
            'parent_name' => $request->filled('parent_name') ? trim((string) $request->input('parent_name')) : null,
            'parent_phone' => $request->filled('parent_phone') ? trim((string) $request->input('parent_phone')) : null,
            'parent_email' => $request->filled('parent_email') ? strtolower(trim((string) $request->input('parent_email'))) : null,
        ]);

        $validated = $request->validate([
            'nis' => ['required', 'string', 'max:30', 'unique:students,nis'],
            'name' => ['required', 'string', 'max:120'],
            'class_id' => ['required', 'exists:classes,id'],
            'parent_name' => ['nullable', 'string', 'max:120'],
            'parent_phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'parent_email' => ['nullable', 'email', 'max:120'],
        ], [
            'nis.unique' => 'NIS sudah terdaftar untuk murid lain.',
            'parent_phone.regex' => 'Format nomor WhatsApp wali tidak valid.',
        ]);

        $parentEmail = null;
        if (! empty($validated['parent_phone']) || ! empty($validated['parent_email'])) {
            $parentEmail = ! empty($validated['parent_email'])
                ? $validated['parent_email']
                : 'wali.'.preg_replace('/\W+/', '', $validated['nis']).'@sekolah.sch.id';

            $existingUser = User::where('email', $parentEmail)->first();
            if ($existingUser && $existingUser->role !== 'parent') {
                return back()
                    ->withErrors(['parent_email' => 'Email tersebut sudah terdaftar pada akun non-wali ('.$existingUser->role.').'])
                    ->withInput();
            }
        }

        $student = DB::transaction(function () use ($validated, $parentEmail) {
            $student = Student::create([
                'nis' => $validated['nis'],
                'name' => $validated['name'],
                'class_id' => $validated['class_id'],
                'qr_token' => hash('sha256', $validated['nis'].Str::random(16)),
                'qr_version' => 1,
            ]);

            if ($parentEmail !== null) {
                $parent = User::firstOrCreate(
                    ['email' => $parentEmail],
                    [
                        'name' => $validated['parent_name'] ?: 'Wali dari '.$student->name,
                        'password' => Hash::make('password'),
                        'role' => 'parent',
                        'phone' => $validated['parent_phone'] ?: null,
                    ]
                );

                if (! empty($validated['parent_phone']) && $parent->phone !== $validated['parent_phone']) {
                    $parent->update(['phone' => $validated['parent_phone']]);
                }

                $student->parents()->syncWithoutDetaching([
                    $parent->id => [
                        'invite_code' => Str::upper(Str::random(8)),
                        'linked_at' => now(),
                    ],
                ]);
            }

            return $student;
        });

        return redirect()->route('admin.students.index')
            ->with('success', "Murid {$student->name} (NIS: {$student->nis}) berhasil ditambahkan beserta QR Code-nya.");
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $request->merge([
            'nis' => trim((string) $request->input('nis', '')),
            'name' => trim((string) $request->input('name', '')),
            'parent_name' => $request->filled('parent_name') ? trim((string) $request->input('parent_name')) : null,
            'parent_phone' => $request->filled('parent_phone') ? trim((string) $request->input('parent_phone')) : null,
        ]);

        $validated = $request->validate([
            'nis' => ['required', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($student->id)],
            'name' => ['required', 'string', 'max:120'],
            'class_id' => ['required', 'exists:classes,id'],
            'parent_name' => ['nullable', 'string', 'max:120'],
            'parent_phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{8,25}$/'],
        ], [
            'nis.unique' => 'NIS sudah terdaftar untuk murid lain.',
            'parent_phone.regex' => 'Format nomor WhatsApp wali tidak valid.',
        ]);

        DB::transaction(function () use ($request, $student, $validated) {
            $student->update([
                'nis' => $validated['nis'],
                'name' => $validated['name'],
                'class_id' => $validated['class_id'],
            ]);

            $parent = $student->parents()->first();
            if ($parent) {
                $updates = [];
                if (! empty($validated['parent_name'])) {
                    $updates['name'] = $validated['parent_name'];
                }
                if ($request->has('parent_phone')) {
                    $updates['phone'] = $validated['parent_phone'] ?: null;
                }
                if (! empty($updates)) {
                    $parent->update($updates);
                }
            } elseif (! empty($validated['parent_phone'])) {
                $parentEmail = 'wali.'.preg_replace('/\W+/', '', $student->nis).'@sekolah.sch.id';
                $newParent = User::where('email', $parentEmail)->where('role', 'parent')->first();

                if (! $newParent) {
                    $newParent = User::create([
                        'email' => User::where('email', $parentEmail)->exists()
                            ? 'wali.'.preg_replace('/\W+/', '', $student->nis).'.'.$student->id.'@sekolah.sch.id'
                            : $parentEmail,
                        'name' => $validated['parent_name'] ?: 'Wali dari '.$student->name,
                        'password' => Hash::make('password'),
                        'role' => 'parent',
                        'phone' => $validated['parent_phone'],
                    ]);
                } else {
                    $parentUpdates = ['phone' => $validated['parent_phone']];
                    if (! empty($validated['parent_name'])) {
                        $parentUpdates['name'] = $validated['parent_name'];
                    }
                    $newParent->update($parentUpdates);
                }

                $student->parents()->syncWithoutDetaching([
                    $newParent->id => [
                        'invite_code' => Str::upper(Str::random(8)),
                        'linked_at' => now(),
                    ],
                ]);
            }
        });

        return redirect()->route('admin.students.index')
            ->with('success', "Data murid {$student->name} berhasil diperbarui.");
    }

    public function destroy(Student $student): RedirectResponse
    {
        $name = $student->name;
        $student->delete();

        return redirect()->route('admin.students.index')
            ->with('success', "Murid {$name} berhasil dihapus.");
    }

    public function regenerateQr(Student $student): RedirectResponse
    {
        $student->update([
            'qr_token' => hash('sha256', $student->nis.Str::random(16)),
            'qr_version' => $student->qr_version + 1,
        ]);

        return back()->with('success', 'QR Code berhasil diperbarui (versi '.$student->qr_version.'). QR lama tidak berlaku.');
    }

    public function printCards(Request $request): View
    {
        $classId = $request->class_id;
        $students = Student::with('schoolClass')
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->orderBy('nis')
            ->get();
        $class = $classId ? SchoolClass::find($classId) : null;

        return view('admin.students.print-cards', compact('students', 'class'));
    }
}
