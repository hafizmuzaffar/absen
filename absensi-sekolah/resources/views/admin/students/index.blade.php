@extends('layouts.app')

@section('content')
<div x-data="{
    addOpen: false,
    editOpen: false,
    editId: null,
    editNis: '',
    editName: '',
    editClassId: '',
    editParentName: '',
    editParentPhone: '',
    openEdit(id, nis, name, classId, parentName, parentPhone) {
        this.editId = id;
        this.editNis = nis;
        this.editName = name;
        this.editClassId = String(classId);
        this.editParentName = parentName || '';
        this.editParentPhone = parentPhone || '';
        this.editOpen = true;
    }
}">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-2xl font-bold text-slate-800">Master Murid & QR Code</h1>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
            <button type="button" @click="addOpen = true" class="bg-emerald-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-emerald-700">+ Tambah Murid</button>
            <a href="{{ route('admin.students.print-cards', ['class_id' => request('class_id')]) }}" target="_blank" class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-indigo-700">Cetak Kartu QR (PDF)</a>
        </div>
    </div>

    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form method="GET" class="flex flex-wrap gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama atau NIS..." class="px-3 py-2 border rounded-lg w-full sm:w-1/3 text-sm">
            <select name="class_id" class="px-3 py-2 border rounded-lg w-full sm:w-1/4 text-sm">
                <option value="">Semua Kelas</option>
                @foreach($classes as $c)
                    <option value="{{ $c->id }}" {{ request('class_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="bg-slate-800 text-white px-4 py-2 rounded text-sm">Filter</button>
            @if(request('search') || request('class_id'))
                <a href="{{ route('admin.students.index') }}" class="px-4 py-2 border rounded text-sm text-slate-600 hover:bg-slate-100">Reset</a>
            @endif
        </form>
    </div>

    <div class="bg-white rounded-xl shadow overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 border-b text-slate-600">
                    <th class="p-3">NIS</th>
                    <th class="p-3">Nama Murid</th>
                    <th class="p-3">Kelas</th>
                    <th class="p-3">Wali & No. WA</th>
                    <th class="p-3">QR</th>
                    <th class="p-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($students as $s)
                    @php
                        $parent = $s->parents->first();
                    @endphp
                    <tr class="border-b hover:bg-slate-50">
                        <td class="p-3 font-mono">{{ $s->nis }}</td>
                        <td class="p-3 font-semibold">{{ $s->name }}</td>
                        <td class="p-3">{{ $s->schoolClass?->name ?? '-' }}</td>
                        <td class="p-3 text-xs">
                            @if($parent)
                                <div class="font-semibold text-slate-700">{{ $parent->name }}</div>
                                <div class="text-teal-700">{{ $parent->phone ?: 'Belum ada No. WA' }}</div>
                            @else
                                <span class="text-slate-400">Belum tertaut</span>
                            @endif
                        </td>
                        <td class="p-3">v{{ $s->qr_version }}</td>
                        <td class="p-3 text-center whitespace-nowrap space-x-1">
                            <button type="button"
                                @click="openEdit({{ $s->id }}, @js($s->nis), @js($s->name), {{ $s->class_id }}, @js($parent?->name ?? ''), @js($parent?->phone ?? ''))"
                                class="bg-indigo-600 text-white px-2.5 py-1 rounded text-xs hover:bg-indigo-700">Edit</button>
                            <form action="{{ route('admin.students.regenerate-qr', $s->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" onclick="return confirm('Regenerate QR baru? QR lama akan mati.')" class="bg-amber-500 text-white px-2.5 py-1 rounded text-xs hover:bg-amber-600">Regenerate QR</button>
                            </form>
                            <form action="{{ route('admin.students.destroy', $s->id) }}" method="POST" class="inline" data-confirm="Hapus data murid {{ $s->name }}?" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-red-600 text-white px-2.5 py-1 rounded text-xs hover:bg-red-700">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-slate-500">Tidak ada murid.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">
            {{ $students->links() }}
        </div>
    </div>

    <!-- Modal Tambah Murid -->
    <div x-show="addOpen" x-cloak @keydown.escape.window="addOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="addOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Tambah Murid Baru</h3>
            <form action="{{ route('admin.students.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NIS *</label>
                    <input type="text" name="nis" value="{{ old('nis') }}" placeholder="Contoh: 2026031" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap Murid *</label>
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="Contoh: Rizky Pratama" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kelas *</label>
                    <select name="class_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}" {{ old('class_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <hr class="my-2">
                <p class="text-xs font-bold text-teal-700">Data Wali Murid (Opsional - untuk Notifikasi WhatsApp)</p>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Wali Murid</label>
                    <input type="text" name="parent_name" value="{{ old('parent_name') }}" placeholder="Contoh: Bapak Hendra" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. WhatsApp Wali</label>
                    <input type="text" name="parent_phone" value="{{ old('parent_phone') }}" placeholder="Contoh: 089517828039" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Email Login Wali (opsional, password default: password)</label>
                    <input type="email" name="parent_email" value="{{ old('parent_email') }}" placeholder="Kosongkan untuk otomatis wali.<NIS>@sekolah.sch.id" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="addOpen = false" class="px-4 py-2 border rounded-lg text-sm text-slate-600">Batal</button>
                    <button type="submit" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">Simpan Murid</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Murid -->
    <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false" role="dialog" aria-modal="true" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="editOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Edit Data Murid</h3>
            <form :action="'{{ url('/admin/students') }}/' + editId" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NIS *</label>
                    <input type="text" name="nis" x-model="editNis" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap Murid *</label>
                    <input type="text" name="name" x-model="editName" required class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kelas *</label>
                    <select name="class_id" x-model="editClassId" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <hr class="my-2">
                <p class="text-xs font-bold text-teal-700">Wali Murid & WhatsApp</p>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Wali</label>
                    <input type="text" name="parent_name" x-model="editParentName" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. WhatsApp Wali</label>
                    <input type="text" name="parent_phone" x-model="editParentPhone" placeholder="Contoh: 089517828039" class="w-full px-3 py-2 border rounded-lg text-sm">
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
