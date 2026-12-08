@extends('layouts.app')

@section('content')
<div class="mb-6 flex justify-between items-center">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Matriks Kehadiran: Kelas {{ $class->name }}</h1>
        <p class="text-sm text-slate-500">Tanggal: {{ $date }}</p>
    </div>
    <div class="flex gap-4">
        <form method="GET" class="flex gap-2">
            <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 border rounded-lg text-sm">
            <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold">Filter</button>
        </form>
        <a href="{{ route('admin.classes.overview', ['date' => $date]) }}" class="bg-slate-600 text-white px-4 py-2 rounded-lg text-sm font-semibold">Kembali</a>
    </div>
</div>

<div class="bg-white rounded-xl shadow overflow-x-auto">
    <table class="w-full text-left border-collapse text-xs whitespace-nowrap">
        <thead>
            <tr class="bg-slate-50 border-b text-slate-700">
                <th class="p-3 sticky left-0 bg-slate-50 z-10 border-r">NIS / Nama Murid</th>
                <th class="p-3 text-center border-r bg-emerald-50">Gerbang</th>
                @foreach($sessions as $idx => $sess)
                    <th class="p-3 text-center border-r">
                        <div class="font-bold">Jam ke-{{ $sess->schedule?->timeSlot?->slot_number ?? '-' }}</div>
                        <div class="text-indigo-600">{{ $sess->subject?->name ?? '-' }}</div>
                        <div class="text-[10px] text-slate-400">{{ substr($sess->start_time,0,5) }}</div>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($students as $student)
                @php
                    $gate = $gateAttendances[$student->id] ?? null;
                    $stAttendances = $lessonAttendances[$student->id] ?? collect();
                    $stAttendancesMap = $stAttendances->keyBy('lesson_session_id');
                @endphp
                <tr class="border-b hover:bg-slate-50">
                    <td class="p-3 sticky left-0 bg-white z-10 border-r font-semibold">
                        <div>{{ $student->name }}</div>
                        <div class="text-[10px] text-slate-400">{{ $student->nis }}</div>
                    </td>
                    <td class="p-3 text-center border-r font-bold">
                        @if($gate)
                            <span class="px-2 py-1 bg-green-100 text-green-700 rounded text-[10px]">{{ $gate->status }}</span>
                        @else
                            <span class="px-2 py-1 bg-red-100 text-red-600 rounded text-[10px]">TIDAK MASUK</span>
                        @endif
                    </td>
                    @foreach($sessions as $sess)
                        @php
                            $att = $stAttendancesMap[$sess->id] ?? null;
                            $status = optional($att)->status ?? 'ALPA';
                        @endphp
                        <td class="p-3 text-center border-r">
                            <span class="px-2.5 py-1 rounded font-bold text-[10px] 
                                {{ $status === 'HADIR' ? 'bg-green-100 text-green-700' : '' }}
                                {{ $status === 'IZIN' ? 'bg-blue-100 text-blue-700' : '' }}
                                {{ $status === 'SAKIT' ? 'bg-purple-100 text-purple-700' : '' }}
                                {{ $status === 'ALPA' ? 'bg-red-100 text-red-700' : '' }}
                                {{ $status === 'TERLAMBAT' ? 'bg-amber-100 text-amber-700' : '' }}">
                                {{ $status }}
                                @if(optional($att)->is_anomaly)
                                    <span title="Bolos (Masuk Gerbang tapi Alpa)" class="text-amber-500 font-extrabold ml-1">⚠️</span>
                                @endif
                            </span>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
