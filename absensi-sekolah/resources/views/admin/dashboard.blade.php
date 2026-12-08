@extends('layouts.app')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-800">Dashboard Admin</h1>
    <p class="text-sm text-slate-500">Kelola data master sekolah, scanner gerbang, dan notifikasi WhatsApp.</p>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Master Murid & QR</h3>
                <span class="px-2.5 py-0.5 bg-indigo-100 text-indigo-700 rounded-full text-xs font-bold">{{ $totalStudents ?? 0 }} Murid</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Tambah, edit, hapus data murid, tautkan nomor WA wali, cetak kartu QR, dan regenerate QR.</p>
        </div>
        <a href="{{ route('admin.students.index') }}" class="inline-block text-center bg-indigo-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-indigo-700">Kelola Master Murid</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Master Kelas</h3>
                <span class="px-2.5 py-0.5 bg-sky-100 text-sky-700 rounded-full text-xs font-bold">{{ $totalClasses ?? 0 }} Kelas</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Tambah, edit, dan hapus daftar kelas sesuai tahun ajaran sekolah.</p>
        </div>
        <a href="{{ route('admin.classes.index') }}" class="inline-block text-center bg-sky-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-sky-700">Kelola Master Kelas</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Master Mata Pelajaran</h3>
                <span class="px-2.5 py-0.5 bg-violet-100 text-violet-700 rounded-full text-xs font-bold">{{ $totalSubjects ?? 0 }} Mapel</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Tambah, edit, dan hapus kode serta nama mata pelajaran sekolah.</p>
        </div>
        <a href="{{ route('admin.subjects.index') }}" class="inline-block text-center bg-violet-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-violet-700">Kelola Master Pelajaran</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Master Guru</h3>
                <span class="px-2.5 py-0.5 bg-amber-100 text-amber-800 rounded-full text-xs font-bold">{{ $totalTeachers ?? 0 }} Guru</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Tambah, edit, dan hapus data guru beserta akun login Dashboard Guru.</p>
        </div>
        <a href="{{ route('admin.teachers.index') }}" class="inline-block text-center bg-amber-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-amber-700">Kelola Master Guru</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Master Jadwal Pelajaran</h3>
                <span class="px-2.5 py-0.5 bg-rose-100 text-rose-700 rounded-full text-xs font-bold">{{ $totalSchedules ?? 0 }} Jadwal</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Atur jadwal mengajar (Hari, Jam, Kelas, Mapel, Guru) dengan proteksi bentrok.</p>
        </div>
        <a href="{{ route('admin.schedules.index') }}" class="inline-block text-center bg-rose-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-rose-700">Kelola Jadwal</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <h3 class="font-bold text-slate-700 mb-2">Scanner Gerbang</h3>
            <p class="text-sm text-slate-500 mb-4">Buka halaman scanner absensi masuk gerbang sekolah (QR & Manual NIS).</p>
        </div>
        <a href="{{ route('gate.scanner') }}" class="inline-block text-center bg-emerald-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-emerald-700">Buka Scanner</a>
    </div>

    <div class="bg-white p-6 rounded-xl shadow flex flex-col justify-between">
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700">Log Notifikasi WhatsApp</h3>
                <span class="px-2.5 py-0.5 bg-teal-100 text-teal-700 rounded-full text-xs font-bold">{{ $totalNotifications ?? 0 }} Log</span>
            </div>
            <p class="text-sm text-slate-500 mb-4">Pantau status pengiriman notifikasi WhatsApp absensi masuk ke orang tua.</p>
        </div>
        <a href="{{ route('admin.notifications.index') }}" class="inline-block text-center bg-teal-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-teal-700">Lihat Log WA</a>
    </div>
</div>
@endsection
