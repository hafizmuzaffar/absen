@extends('layouts.app')

@section('content')
<div class="mb-6 flex justify-between items-center">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Riwayat Kehadiran: {{ $student->name }}</h1>
        <p class="text-sm text-slate-500">NIS: {{ $student->nis }} | Kelas: {{ $student->schoolClass?->name ?? '-' }}</p>
    </div>
    <a href="{{ route('parent.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm">Kembali</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <!-- Gerbang History -->
    <div class="bg-white p-6 rounded-xl shadow">
        <h3 class="font-bold text-slate-800 mb-4 border-b pb-2">Riwayat Gerbang Masuk (30 Hari Terakhir)</h3>
        <div class="space-y-3">
            @forelse($student->gateAttendances as $ga)
                <div class="flex justify-between items-center p-3 bg-slate-50 rounded-lg border text-sm">
                    <div>
                        <p class="font-bold text-slate-700">{{ $ga->date }}</p>
                        <p class="text-xs text-slate-500">Pukul {{ \Carbon\Carbon::parse($ga->scan_time)->timezone('Asia/Jakarta')->format('H:i') }} WIB ({{ $ga->method }})</p>
                    </div>
                    <span class="px-2.5 py-1 rounded text-xs font-bold {{ $ga->status === 'HADIR' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">
                        {{ $ga->status }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada riwayat gerbang.</p>
            @endforelse
        </div>
    </div>

    <!-- Lesson History -->
    <div class="bg-white p-6 rounded-xl shadow">
        <h3 class="font-bold text-slate-800 mb-4 border-b pb-2">Riwayat Jam Pelajaran</h3>
        <div class="space-y-3">
            @forelse($lessonAttendances as $la)
                <div class="flex justify-between items-center p-3 bg-slate-50 rounded-lg border text-sm">
                    <div>
                        <p class="font-bold text-slate-700">{{ $la->lessonSession?->date ?? '-' }} - {{ $la->lessonSession?->subject?->name ?? $la->lessonSession?->schedule?->subject?->name ?? '-' }}</p>
                        <p class="text-xs text-slate-500">Jam ke-{{ $la->lessonSession?->schedule?->timeSlot?->slot_number ?? '-' }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded text-xs font-bold 
                        {{ $la->status === 'HADIR' ? 'bg-green-100 text-green-700' : '' }}
                        {{ $la->status === 'IZIN' ? 'bg-blue-100 text-blue-700' : '' }}
                        {{ $la->status === 'SAKIT' ? 'bg-purple-100 text-purple-700' : '' }}
                        {{ $la->status === 'ALPA' ? 'bg-red-100 text-red-700' : '' }}
                        {{ $la->status === 'TERLAMBAT' ? 'bg-amber-100 text-amber-700' : '' }}">
                        {{ $la->status }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada riwayat jam pelajaran.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
