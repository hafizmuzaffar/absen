@extends('layouts.app')

@section('content')
<div class="mb-6 flex justify-between items-center">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Ringkasan Kelas Harian</h1>
        <p class="text-sm text-slate-500">Tanggal: {{ $date }}</p>
    </div>
    <form method="GET" class="flex gap-2">
        <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 border rounded-lg text-sm">
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Filter</button>
    </form>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    @foreach($classesData as $item)
        <div class="bg-white p-6 rounded-xl shadow border">
            <div class="flex justify-between items-start mb-3">
                <h3 class="font-bold text-lg text-slate-800">{{ $item['class']->name }}</h3>
                <span class="px-2.5 py-1 bg-indigo-100 text-indigo-700 rounded text-xs font-bold">{{ $item['percentage'] }}% Hadir</span>
            </div>
            <div class="space-y-1 text-sm text-slate-600 mb-4">
                <p>Total Murid: <span class="font-semibold">{{ $item['total_students'] }}</span></p>
                <p>Gerbang Hadir/Terlambat: <span class="font-semibold text-green-600">{{ $item['gate_hadir'] }}</span></p>
                <p>Belum Absen Gerbang: <span class="font-semibold text-red-500">{{ $item['belum_hadir'] }}</span></p>
                <p>Proses Sesi Selesai: <span class="font-semibold text-indigo-600">{{ $item['closed_sessions'] }} dari {{ $item['total_sessions'] }} sesi</span></p>
            </div>
            <a href="{{ route('admin.classes.matrix', ['class' => $item['class']->id, 'date' => $date]) }}" class="inline-block w-full text-center bg-slate-800 text-white py-2 rounded-lg text-sm font-semibold hover:bg-slate-900">Lihat Matriks Kelas</a>
        </div>
    @endforeach
</div>
@endsection
