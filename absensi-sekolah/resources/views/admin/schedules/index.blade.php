@extends('layouts.app')

@section('content')
<div x-data="{
    editOpen: false,
    editId: null,
    editDay: '',
    editSlot: '',
    editClass: '',
    editSubject: '',
    editTeacher: '',
    openEdit(id, day, slot, cls, subj, teacher) {
        this.editId = id;
        this.editDay = String(day);
        this.editSlot = String(slot);
        this.editClass = String(cls);
        this.editSubject = String(subj);
        this.editTeacher = String(teacher);
        this.editOpen = true;
    }
}">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Master Jadwal Pelajaran</h1>
            <p class="text-sm text-slate-500">Hubungkan Kelas, Mata Pelajaran, dan Guru per Hari & Jam Pelajaran. Jadwal otomatis tampil di Dashboard Guru.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
    </div>

    <!-- Form Tambah Jadwal -->
    <div class="bg-white p-5 rounded-xl shadow mb-6">
        <h2 class="font-bold text-slate-700 mb-3 text-sm uppercase tracking-wide">Tambah Jadwal Pelajaran</h2>
        <form action="{{ route('admin.schedules.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Hari</label>
                <select name="day_of_week" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($days as $num => $label)
                        <option value="{{ $num }}" {{ old('day_of_week') == $num ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pelajaran</label>
                <select name="time_slot_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($timeSlots as $slot)
                        <option value="{{ $slot->id }}" {{ old('time_slot_id') == $slot->id ? 'selected' : '' }}>
                            Jam ke-{{ $slot->slot_number }} ({{ substr($slot->start_time, 0, 5) }}-{{ substr($slot->end_time, 0, 5) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Kelas</label>
                <select name="class_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ old('class_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Mata Pelajaran</label>
                <select name="subject_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($subjects as $subj)
                        <option value="{{ $subj->id }}" {{ old('subject_id') == $subj->id ? 'selected' : '' }}>{{ $subj->code }} - {{ $subj->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Guru Pengajar</label>
                <select name="teacher_id" required class="w-full px-3 py-2 border rounded-lg text-sm">
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}" {{ old('teacher_id') == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit" class="w-full bg-rose-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-rose-700">+ Tambah Jadwal</button>
            </div>
        </form>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <select name="day_of_week" class="px-3 py-2 border rounded-lg text-sm">
                <option value="">Semua Hari</option>
                @foreach($days as $num => $label)
                    <option value="{{ $num }}" {{ request('day_of_week') == $num ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="class_id" class="px-3 py-2 border rounded-lg text-sm">
                <option value="">Semua Kelas</option>
                @foreach($classes as $c)
                    <option value="{{ $c->id }}" {{ request('class_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
            <select name="subject_id" class="px-3 py-2 border rounded-lg text-sm">
                <option value="">Semua Mapel</option>
                @foreach($subjects as $subj)
                    <option value="{{ $subj->id }}" {{ request('subject_id') == $subj->id ? 'selected' : '' }}>{{ $subj->name }}</option>
                @endforeach
            </select>
            <select name="teacher_id" class="px-3 py-2 border rounded-lg text-sm">
                <option value="">Semua Guru</option>
                @foreach($teachers as $t)
                    <option value="{{ $t->id }}" {{ request('teacher_id') == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="flex-grow bg-slate-800 text-white px-4 py-2 rounded text-sm">Filter</button>
                @if(request()->hasAny(['day_of_week', 'class_id', 'subject_id', 'teacher_id']))
                    <a href="{{ route('admin.schedules.index') }}" class="px-3 py-2 border rounded text-sm text-slate-600 hover:bg-slate-100">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabel Jadwal -->
    <div class="bg-white rounded-xl shadow overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 border-b text-slate-600">
                    <th class="p-3">Hari</th>
                    <th class="p-3">Jam Ke</th>
                    <th class="p-3">Kelas</th>
                    <th class="p-3">Mata Pelajaran</th>
                    <th class="p-3">Guru</th>
                    <th class="p-3 text-center w-44">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($schedules as $sch)
                    <tr class="border-b hover:bg-slate-50">
                        <td class="p-3 font-bold text-slate-800">{{ $days[$sch->day_of_week] ?? $sch->day_of_week }}</td>
                        <td class="p-3 whitespace-nowrap text-xs">
                            <span class="font-bold">Jam ke-{{ $sch->timeSlot->slot_number }}</span>
                            <span class="text-slate-500">({{ substr($sch->timeSlot->start_time, 0, 5) }} - {{ substr($sch->timeSlot->end_time, 0, 5) }})</span>
                        </td>
                        <td class="p-3 font-semibold text-sky-700">{{ $sch->schoolClass->name }}</td>
                        <td class="p-3">
                            <span class="font-mono text-xs text-violet-700 font-bold">{{ $sch->subject->code }}</span>
                            {{ $sch->subject->name }}
                        </td>
                        <td class="p-3 text-slate-700">{{ $sch->teacher->name }}</td>
                        <td class="p-3 text-center whitespace-nowrap space-x-1">
                            <button type="button"
                                @click="openEdit({{ $sch->id }}, {{ $sch->day_of_week }}, {{ $sch->time_slot_id }}, {{ $sch->class_id }}, {{ $sch->subject_id }}, {{ $sch->teacher_id }})"
                                class="bg-indigo-600 text-white px-2.5 py-1 rounded text-xs hover:bg-indigo-700">Edit</button>
                            <form action="{{ route('admin.schedules.destroy', $sch->id) }}" method="POST" class="inline" onsubmit="return confirm('Hapus jadwal ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-red-600 text-white px-2.5 py-1 rounded text-xs hover:bg-red-700">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-slate-500">Belum ada jadwal pelajaran.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">
            {{ $schedules->links() }}
        </div>
    </div>

    <!-- Modal Edit Jadwal -->
    <div x-show="editOpen" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
        <div @click.away="editOpen = false" class="bg-white rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Edit Jadwal Pelajaran</h3>
            <form :action="'{{ url('/admin/schedules') }}/' + editId" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Hari</label>
                    <select name="day_of_week" x-model="editDay" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($days as $num => $label)
                            <option value="{{ $num }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pelajaran</label>
                    <select name="time_slot_id" x-model="editSlot" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($timeSlots as $slot)
                            <option value="{{ $slot->id }}">Jam ke-{{ $slot->slot_number }} ({{ substr($slot->start_time, 0, 5) }}-{{ substr($slot->end_time, 0, 5) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kelas</label>
                    <select name="class_id" x-model="editClass" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Mata Pelajaran</label>
                    <select name="subject_id" x-model="editSubject" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($subjects as $subj)
                            <option value="{{ $subj->id }}">{{ $subj->code }} - {{ $subj->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Guru Pengajar</label>
                    <select name="teacher_id" x-model="editTeacher" required class="w-full px-3 py-2 border rounded-lg text-sm">
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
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
