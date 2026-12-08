@extends('layouts.app')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-800">Dashboard Wali Murid</h1>
    <p class="text-sm text-slate-500">Daftar anak Anda yang terdaftar (Tanggal: {{ $today }}).</p>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    @forelse($students as $student)
        @php
            $gate = $todayGates->get($student->id);
            $scanClock = $gate ? \Carbon\Carbon::parse($gate->scan_time)->timezone('Asia/Jakarta')->format('H:i') : null;
        @endphp
        <div class="bg-white p-6 rounded-xl shadow border flex flex-col justify-between">
            <div>
                <h3 class="font-bold text-lg text-slate-800 mb-1">{{ $student->name }}</h3>
                <p class="text-xs text-slate-500 mb-3">NIS: {{ $student->nis }} | Kelas: {{ $student->schoolClass?->name ?? '-' }}</p>

                <div class="mb-4">
                    @if($gate)
                        <span class="inline-block px-3 py-1 rounded-full text-xs font-bold {{ $gate->status === 'HADIR' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-800' }}">
                            {{ $gate->status }} (Pukul {{ $scanClock }} WIB)
                        </span>
                    @else
                        <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-600">
                            Belum Absen Gerbang Hari Ini
                        </span>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <a href="{{ route('parent.student.timeline', $student->id) }}" class="text-center bg-indigo-600 text-white py-2 px-3 rounded-lg text-sm font-semibold hover:bg-indigo-700">Garis Waktu Harian</a>
                <a href="{{ route('parent.student.history', $student->id) }}" class="text-center bg-slate-800 text-white py-2 px-3 rounded-lg text-sm font-semibold hover:bg-slate-900">Riwayat 30 Hari</a>
            </div>
        </div>
    @empty
        <div class="bg-white p-6 rounded-xl shadow border text-sm text-slate-500 col-span-full">
            Belum ada murid yang tertaut dengan akun Anda.
        </div>
    @endforelse
</div>
@endsection
