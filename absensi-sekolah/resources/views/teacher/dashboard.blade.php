@extends('layouts.app')

@section('content')
<div class="mb-6 flex flex-wrap justify-between items-center gap-3">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Dashboard Guru - Jadwal Mengajar</h1>
        <p class="text-sm text-slate-500">Tanggal: {{ $date }}</p>
    </div>
    <form method="GET" class="flex gap-2">
        <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 border rounded-lg text-sm">
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Filter</button>
    </form>
</div>

<div class="bg-white rounded-xl shadow overflow-x-auto">
    <table class="w-full text-left border-collapse text-sm">
        <thead>
            <tr class="bg-slate-50 border-b text-slate-600">
                <th class="p-3">Waktu</th>
                <th class="p-3">Kelas</th>
                <th class="p-3">Mata Pelajaran</th>
                <th class="p-3 text-center">Status Sesi</th>
                <th class="p-3 text-center">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($schedules as $sch)
                @php
                    $sess = $sessionsBySchedule->get($sch->id);
                    $status = $sess?->status ?? 'BELUM_DIMULAI';
                @endphp
                <tr class="border-b hover:bg-slate-50">
                    <td class="p-3 font-bold whitespace-nowrap">
                        Jam ke-{{ $sch->timeSlot?->slot_number ?? '-' }}
                        ({{ substr((string) ($sch->timeSlot?->start_time ?? '00:00'), 0, 5) }} - {{ substr((string) ($sch->timeSlot?->end_time ?? '00:00'), 0, 5) }})
                    </td>
                    <td class="p-3 font-semibold">{{ $sch->schoolClass?->name ?? '-' }}</td>
                    <td class="p-3">{{ $sch->subject?->name ?? '-' }}</td>
                    <td class="p-3 text-center">
                        <span class="px-2.5 py-1 rounded text-xs font-bold
                            {{ $status === 'BELUM_DIMULAI' ? 'bg-slate-200 text-slate-700' : '' }}
                            {{ $status === 'BERLANGSUNG' ? 'bg-emerald-100 text-emerald-700' : '' }}
                            {{ $status === 'DITUTUP' ? 'bg-indigo-100 text-indigo-700' : '' }}">
                            {{ $status }}
                        </span>
                    </td>
                    <td class="p-3 text-center">
                        @if($sess)
                            <a href="{{ route('teacher.session.manage', $sess->id) }}" class="bg-indigo-600 text-white px-3 py-1 rounded text-xs font-semibold hover:bg-indigo-700">Kelola Sesi</a>
                        @else
                            <form action="{{ route('teacher.session.start', $sch->id) }}" method="POST" class="inline">
                                @csrf
                                <input type="hidden" name="date" value="{{ $date }}">
                                <button type="submit" class="bg-emerald-600 text-white px-3 py-1 rounded text-xs font-semibold hover:bg-emerald-700">Buka Sesi</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-4 text-center text-slate-500">Tidak ada jadwal pelajaran pada tanggal ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
