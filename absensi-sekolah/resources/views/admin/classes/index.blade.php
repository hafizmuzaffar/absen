@extends('layouts.app')

@section('content')
<div x-data="{
    editOpen: false,
    editId: null,
    editName: '',
    editAcademicYearId: '',
    openEdit(id, name, academicYearId) {
        this.editId = id;
        this.editName = name;
        this.editAcademicYearId = String(academicYearId);
        this.editOpen = true;
    }
}">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold text-slate-800">Master Kelas</h1>
        <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
    </div>

    <!-- Form Tambah Kelas -->
    <div class="bg-white p-5 rounded-xl shadow mb-6">
        <h2 class="font-bold text-slate-700 mb-3 text-sm uppercase tracking-wide">Tambah Kelas Baru</h2>
        <form action="{{ route('admin.classes.store') }}" method="POST" class="flex flex-wrap gap-3 items-end">
            @csrf
            <div class="flex-grow min-w-[200px]">
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Kelas</label>
                <input type="text" name="name" value="{{ old('name') }}" placeholder="Contoh: XI IPA 1" required maxlength="100" class="w-full px-3 py-2 border rounded-lg text-sm">
            </div>
            <div class="w-full sm:w-64">
                <label class="block text-xs font-bold text-slate-600 mb-1">Tahun Ajaran</label>
                <select name="academic_year_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->id }}" {{ old('academic_year_id') == $ay->id ? 'selected' : '' }}>
                            {{ $ay->name }} {{ $ay->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="bg-sky-600 text-white px-5 py-2 rounded-lg text-sm font-semibold hover:bg-sky-700">+ Tambah Kelas</button>
        </form>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form method="GET" class="flex flex-wrap gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama kelas..." class="px-3 py-2 border rounded-lg w-full sm:w-1/3 text-sm">
            <select name="academic_year_id" class="px-3 py-2 border rounded-lg w-full sm:w-1/4 text-sm">
                <option value="">Semua Tahun Ajaran</option>
                @foreach($academicYears as $ay)
                    <option value="{{ $ay->id }}" {{ request('academic_year_id') == $ay->id ? 'selected' : '' }}>{{ $ay->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="bg-slate-800 text-white px-4 py-2 rounded text-sm">Filter</button>
            @if(request('search') || request('academic_year_id'))
                <a href="{{ route('admin.classes.index') }}" class="px-4 py-2 border rounded text-sm text-slate-600 hover:bg-slate-100">Reset</a>
            @endif
        </form>
    </div>

    <!-- Tabel Kelas -->
    <div class="bg-white rounded-xl shadow overflow-hidden">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 border-b text-slate-600">
                    <th class="p-3">Nama Kelas</th>
                    <th class="p-3">Tahun Ajaran</th>
                    <th class="p-3 text-center">Jumlah Murid</th>
                    <th class="p-3 text-center w-52">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classes as $cls)
                    <tr class="border-b hover:bg-slate-50">
                        <td class="p-3 font-bold text-slate-800">{{ $cls->name }}</td>
                        <td class="p-3 text-slate-600">{{ $cls->academicYear?->name ?? '-' }}</td>
                        <td class="p-3 text-center">
                            <a href="{{ route('admin.students.index', ['class_id' => $cls->id]) }}" class="px-2.5 py-1 bg-sky-100 text-sky-700 rounded-full text-xs font-bold hover:bg-sky-200">
                                {{ $cls->students_count }} Murid
                            </a>
                        </td>
                        <td class="p-3 text-center space-x-2">
                            <button type="button"
                                @click="openEdit({{ $cls->id }}, @js($cls->name), {{ $cls->academic_year_id }})"
                                class="bg-indigo-600 text-white px-3 py-1 rounded text-xs hover:bg-indigo-700">Edit</button>
                            <form action="{{ route('admin.classes.destroy', $cls->id) }}" method="POST" class="inline" data-confirm="Hapus kelas {{ $cls->name }}?" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-red-600 text-white px-3 py-1 rounded text-xs hover:bg-red-700">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-6 text-center text-slate-500">Belum ada data kelas.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">
            {{ $classes->links() }}
        </div>
    </div>

    <!-- Modal Edit -->
    <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="editOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Edit Kelas</h3>
            <form :action="'{{ url('/admin/classes') }}/' + editId" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Kelas</label>
                    <input type="text" name="name" x-model="editName" required maxlength="100" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tahun Ajaran</label>
                    <select name="academic_year_id" x-model="editAcademicYearId" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($academicYears as $ay)
                            <option value="{{ $ay->id }}">{{ $ay->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="editOpen = false" class="px-4 py-2 border rounded-lg text-sm text-slate-600">Batal</button>
                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
