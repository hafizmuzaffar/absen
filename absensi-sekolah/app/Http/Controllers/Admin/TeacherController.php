<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LessonSession;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function index(Request $request): View
    {
        $query = Teacher::with('user')->withCount('schedules');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%"));
            });
        }

        $teachers = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.teachers.index', compact('teachers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'nip' => trim((string) $request->input('nip', '')),
            'name' => trim((string) $request->input('name', '')),
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'phone' => $request->filled('phone') ? trim((string) $request->input('phone')) : null,
        ]);

        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', 'unique:teachers,nip'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'password' => ['nullable', 'string', 'min:6'],
        ], [
            'nip.unique' => 'NIP sudah terdaftar untuk guru lain.',
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'phone.regex' => 'Format nomor HP/WhatsApp tidak valid.',
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password'] ?: 'password'),
                'role' => 'teacher',
                'phone' => $validated['phone'] ?: null,
            ]);

            Teacher::create([
                'user_id' => $user->id,
                'nip' => $validated['nip'],
                'name' => $validated['name'],
            ]);
        });

        return redirect()->route('admin.teachers.index')
            ->with('success', 'Data guru dan akun login berhasil ditambahkan.');
    }

    public function update(Request $request, Teacher $teacher): RedirectResponse
    {
        $request->merge([
            'nip' => trim((string) $request->input('nip', '')),
            'name' => trim((string) $request->input('name', '')),
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'phone' => $request->filled('phone') ? trim((string) $request->input('phone')) : null,
        ]);

        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', Rule::unique('teachers', 'nip')->ignore($teacher->id)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($teacher->user_id)],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'password' => ['nullable', 'string', 'min:6'],
        ], [
            'nip.unique' => 'NIP sudah terdaftar untuk guru lain.',
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'phone.regex' => 'Format nomor HP/WhatsApp tidak valid.',
        ]);

        DB::transaction(function () use ($validated, $teacher) {
            $teacher->update([
                'nip' => $validated['nip'],
                'name' => $validated['name'],
            ]);

            if ($teacher->user) {
                $userUpdates = [
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?: null,
                ];
                if (! empty($validated['password'])) {
                    $userUpdates['password'] = Hash::make($validated['password']);
                }
                $teacher->user->update($userUpdates);
            }
        });

        return redirect()->route('admin.teachers.index')
            ->with('success', 'Data guru berhasil diperbarui.');
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        if ($teacher->schedules()->exists() || LessonSession::where('teacher_id', $teacher->id)->exists()) {
            return back()->with('error', 'Guru tidak dapat dihapus karena masih memiliki jadwal mengajar atau riwayat sesi absensi.');
        }

        DB::transaction(function () use ($teacher) {
            $user = $teacher->user;
            $teacher->delete();
            if ($user) {
                $user->delete();
            }
        });

        return redirect()->route('admin.teachers.index')
            ->with('success', 'Data guru berhasil dihapus.');
    }
}
