@extends('layouts.app')

@section('content')
<div class="mb-6 flex flex-wrap justify-between items-center gap-3">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Garis Waktu Kehadiran: {{ $student->name }}</h1>
        <p class="text-sm text-slate-500">NIS: {{ $student->nis }} | Kelas: {{ $student->schoolClass?->name ?? '-' }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <form method="GET" class="flex gap-2">
            <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 border rounded-lg text-sm">
            <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold">Filter</button>
        </form>
        <a href="{{ route('parent.student.history', $student->id) }}" class="bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-semibold">Riwayat 30 Hari</a>
        <a href="{{ route('parent.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded-lg text-sm font-semibold">Kembali</a>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
    <div class="bg-white p-6 rounded-xl shadow border md:col-span-1">
        <h3 class="font-bold text-slate-800 mb-3 border-b pb-2">Status Gerbang Masuk</h3>
        @if($gate)
            @php
                $isLate = $gate->status === 'TERLAMBAT';
            @endphp
            <div class="p-3 rounded-lg text-center border {{ $isLate ? 'bg-amber-50 border-amber-200' : 'bg-green-50 border-green-200' }}">
                <p class="font-extrabold text-lg {{ $isLate ? 'text-amber-700' : 'text-green-700' }}">{{ $gate->status }}</p>
                <p class="text-xs mt-1 {{ $isLate ? 'text-amber-600' : 'text-green-600' }}">
                    Pukul: {{ \Carbon\Carbon::parse($gate->scan_time)->timezone('Asia/Jakarta')->format('H:i:s') }} WIB
                </p>
            </div>
        @else
            <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-center">
                <p class="text-red-600 font-extrabold text-lg">BELUM ABSEN GERBANG</p>
                <p class="text-xs text-red-500 mt-1">Ananda belum melakukan scan QR di gerbang sekolah.</p>
            </div>
        @endif
    </div>

    <div class="bg-white p-6 rounded-xl shadow border md:col-span-2">
        <h3 class="font-bold text-slate-800 mb-3 border-b pb-2">Status Per Jam Pelajaran</h3>
        <div class="space-y-3">
            @forelse($sessions as $sess)
                @php
                    $att = $attendances[$sess->id] ?? null;
                    $status = $att?->status ?? 'ALPA';
                @endphp
                <div class="flex justify-between items-center p-3 bg-slate-50 border rounded-lg text-sm">
                    <div>
                        <p class="font-bold text-slate-800">Jam ke-{{ $sess->schedule?->timeSlot?->slot_number ?? '-' }} : {{ $sess->subject?->name ?? '-' }}</p>
                        <p class="text-xs text-slate-500">{{ substr((string) $sess->start_time, 0, 5) }} - {{ substr((string) $sess->end_time, 0, 5) }} | Guru: {{ $sess->teacher?->name ?? '-' }}</p>
                        @if($att?->notes)
                            <p class="text-xs text-indigo-600 mt-1">Catatan: {{ $att->notes }}</p>
                        @endif
                    </div>
                    <span class="px-3 py-1 rounded font-bold text-xs
                        {{ $status === 'HADIR' ? 'bg-green-100 text-green-700' : '' }}
                        {{ $status === 'IZIN' ? 'bg-blue-100 text-blue-700' : '' }}
                        {{ $status === 'SAKIT' ? 'bg-purple-100 text-purple-700' : '' }}
                        {{ $status === 'ALPA' ? 'bg-red-100 text-red-700' : '' }}
                        {{ $status === 'TERLAMBAT' ? 'bg-amber-100 text-amber-700' : '' }}">
                        {{ $status }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-slate-500">Tidak ada jadwal pelajaran pada tanggal ini.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
