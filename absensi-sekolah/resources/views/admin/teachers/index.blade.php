@extends('layouts.app')

@section('content')
<div x-data="{
    addOpen: false,
    editOpen: false,
    editId: null,
    editNip: '',
    editName: '',
    editEmail: '',
    editPhone: '',
    openEdit(id, nip, name, email, phone) {
        this.editId = id;
        this.editNip = nip;
        this.editName = name;
        this.editEmail = email || '';
        this.editPhone = phone || '';
        this.editOpen = true;
    }
}">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-2xl font-bold text-slate-800">Master Guru</h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
            <button type="button" @click="addOpen = true" class="bg-amber-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-amber-700">+ Tambah Guru</button>
        </div>
    </div>

    <!-- Pencarian -->
    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form method="GET" class="flex gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, NIP, atau email guru..." class="px-3 py-2 border rounded-lg w-full sm:w-1/3 text-sm">
            <button type="submit" class="bg-slate-800 text-white px-4 py-2 rounded text-sm">Cari</button>
            @if(request('search'))
                <a href="{{ route('admin.teachers.index') }}" class="px-4 py-2 border rounded text-sm text-slate-600 hover:bg-slate-100">Reset</a>
            @endif
        </form>
    </div>

    <!-- Tabel Guru -->
    <div class="bg-white rounded-xl shadow overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 border-b text-slate-600">
                    <th class="p-3">NIP</th>
                    <th class="p-3">Nama Guru</th>
                    <th class="p-3">Email Login</th>
                    <th class="p-3">No. HP</th>
                    <th class="p-3 text-center">Jadwal</th>
                    <th class="p-3 text-center w-44">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($teachers as $teacher)
                    <tr class="border-b hover:bg-slate-50">
                        <td class="p-3 font-mono text-xs">{{ $teacher->nip }}</td>
                        <td class="p-3 font-semibold text-slate-800">{{ $teacher->name }}</td>
                        <td class="p-3 text-slate-600">{{ $teacher->user?->email ?? '-' }}</td>
                        <td class="p-3 text-slate-600">{{ $teacher->user?->phone ?: '-' }}</td>
                        <td class="p-3 text-center">
                            <a href="{{ route('admin.schedules.index', ['teacher_id' => $teacher->id]) }}" class="px-2.5 py-1 bg-amber-100 text-amber-800 rounded-full text-xs font-bold hover:bg-amber-200">
                                {{ $teacher->schedules_count }} Jadwal
                            </a>
                        </td>
                        <td class="p-3 text-center whitespace-nowrap space-x-1">
                            <button type="button"
                                @click="openEdit({{ $teacher->id }}, @js($teacher->nip), @js($teacher->name), @js($teacher->user?->email ?? ''), @js($teacher->user?->phone ?? ''))"
                                class="bg-indigo-600 text-white px-2.5 py-1 rounded text-xs hover:bg-indigo-700">Edit</button>
                            <form action="{{ route('admin.teachers.destroy', $teacher->id) }}" method="POST" class="inline" data-confirm="Hapus guru {{ $teacher->name }} beserta akun loginnya?" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-red-600 text-white px-2.5 py-1 rounded text-xs hover:bg-red-700">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-slate-500">Belum ada data guru.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">
            {{ $teachers->links() }}
        </div>
    </div>

    <!-- Modal Tambah Guru -->
    <div x-show="addOpen" x-cloak @keydown.escape.window="addOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="addOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Tambah Guru Baru</h3>
            <form action="{{ route('admin.teachers.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NIP *</label>
                    <input type="text" name="nip" value="{{ old('nip') }}" placeholder="Contoh: 199201012020011001" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap & Gelar *</label>
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="Contoh: Hendra Wijaya, S.Pd." required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Email Login *</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="Contoh: hendra@sekolah.sch.id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. HP / WhatsApp</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="Contoh: 081234567890" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Password Login (kosongkan = default: password)</label>
                    <input type="password" name="password" placeholder="Minimal 6 karakter" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="addOpen = false" class="px-4 py-2 border rounded-lg text-sm text-slate-600">Batal</button>
                    <button type="submit" class="bg-amber-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-amber-700">Simpan Guru</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Guru -->
    <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="editOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Edit Data Guru</h3>
            <form :action="'{{ url('/admin/teachers') }}/' + editId" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NIP *</label>
                    <input type="text" name="nip" x-model="editNip" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap & Gelar *</label>
                    <input type="text" name="name" x-model="editName" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Email Login *</label>
                    <input type="email" name="email" x-model="editEmail" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. HP / WhatsApp</label>
                    <input type="text" name="phone" x-model="editPhone" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Password Baru (opsional, kosongkan jika tidak diubah)</label>
                    <input type="password" name="password" placeholder="Isi jika ingin reset password" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="editOpen = false" class="px-4 py-2 border rounded-lg text-sm text-slate-600">Batal</button>
                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
