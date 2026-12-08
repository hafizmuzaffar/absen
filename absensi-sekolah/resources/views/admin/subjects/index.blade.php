@extends('layouts.app')

@section('content')
<div x-data="{
    editOpen: false,
    editId: null,
    editCode: '',
    editName: '',
    openEdit(id, code, name) {
        this.editId = id;
        this.editCode = code;
        this.editName = name;
        this.editOpen = true;
    }
}">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold text-slate-800">Master Mata Pelajaran</h1>
        <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
    </div>

    <!-- Form Tambah Mapel -->
    <div class="bg-white p-5 rounded-xl shadow mb-6">
        <h2 class="font-bold text-slate-700 mb-3 text-sm uppercase tracking-wide">Tambah Mata Pelajaran Baru</h2>
        <form action="{{ route('admin.subjects.store') }}" method="POST" class="flex flex-wrap gap-3 items-end">
            @csrf
            <div class="w-full sm:w-44">
                <label class="block text-xs font-bold text-slate-600 mb-1">Kode Mapel</label>
                <input type="text" name="code" value="{{ old('code') }}" placeholder="Contoh: FIS" required maxlength="20" class="w-full px-3 py-2 border rounded-lg text-sm uppercase">
            </div>
            <div class="flex-grow min-w-[220px]">
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Mata Pelajaran</label>
                <input type="text" name="name" value="{{ old('name') }}" placeholder="Contoh: Fisika" required maxlength="100" class="w-full px-3 py-2 border rounded-lg text-sm">
            </div>
            <button type="submit" class="bg-violet-600 text-white px-5 py-2 rounded-lg text-sm font-semibold hover:bg-violet-700">+ Tambah Mapel</button>
        </form>
    </div>

    <!-- Pencarian -->
    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form method="GET" class="flex gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode atau nama mata pelajaran..." class="px-3 py-2 border rounded-lg w-full sm:w-1/3 text-sm">
            <button type="submit" class="bg-slate-800 text-white px-4 py-2 rounded text-sm">Cari</button>
            @if(request('search'))
                <a href="{{ route('admin.subjects.index') }}" class="px-4 py-2 border rounded text-sm text-slate-600 hover:bg-slate-100">Reset</a>
            @endif
        </form>
    </div>

    <!-- Tabel Mapel -->
    <div class="bg-white rounded-xl shadow overflow-hidden">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 border-b text-slate-600">
                    <th class="p-3 w-32">Kode</th>
                    <th class="p-3">Nama Mata Pelajaran</th>
                    <th class="p-3 text-center w-48">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($subjects as $subject)
                    <tr class="border-b hover:bg-slate-50">
                        <td class="p-3 font-mono font-bold text-violet-700">{{ $subject->code }}</td>
                        <td class="p-3 font-semibold text-slate-800">{{ $subject->name }}</td>
                        <td class="p-3 text-center space-x-2">
                            <button type="button"
                                @click="openEdit({{ $subject->id }}, @js($subject->code), @js($subject->name))"
                                class="bg-indigo-600 text-white px-3 py-1 rounded text-xs hover:bg-indigo-700">Edit</button>
                            <form action="{{ route('admin.subjects.destroy', $subject->id) }}" method="POST" class="inline" data-confirm="Hapus mata pelajaran {{ $subject->name }}?" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-red-600 text-white px-3 py-1 rounded text-xs hover:bg-red-700">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="p-6 text-center text-slate-500">Belum ada mata pelajaran.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">
            {{ $subjects->links() }}
        </div>
    </div>

    <!-- Modal Edit -->
    <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="editOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Edit Mata Pelajaran</h3>
            <form :action="'{{ url('/admin/subjects') }}/' + editId" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kode Mapel</label>
                    <input type="text" name="code" x-model="editCode" required maxlength="20" class="w-full px-3 py-2 border rounded-lg text-sm uppercase">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Mata Pelajaran</label>
                    <input type="text" name="name" x-model="editName" required maxlength="100" class="w-full px-3 py-2 border rounded-lg text-sm">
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
