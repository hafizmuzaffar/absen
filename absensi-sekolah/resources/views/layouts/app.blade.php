<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Absensi Sekolah')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="bg-slate-100 min-h-screen flex flex-col">
    <nav class="bg-indigo-700 text-white shadow" x-data="{ mobileMenuOpen: false }">
        <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap justify-between items-center gap-3">
            <div class="flex items-center gap-6">
                <a href="{{ url('/') }}" class="font-bold text-lg hover:underline">Absensi Sekolah (WIB)</a>
                @auth
                    @if(auth()->user()->role === 'admin')
                        <div class="hidden md:flex items-center gap-4 text-sm text-indigo-100">
                            <a href="{{ route('admin.dashboard') }}" class="hover:text-white {{ request()->routeIs('admin.dashboard') ? 'font-bold text-white underline' : '' }}">Dashboard</a>
                            <a href="{{ route('admin.students.index') }}" class="hover:text-white {{ request()->routeIs('admin.students.*') ? 'font-bold text-white underline' : '' }}">Murid</a>
                            <a href="{{ route('admin.classes.index') }}" class="hover:text-white {{ request()->routeIs('admin.classes.index') ? 'font-bold text-white underline' : '' }}">Kelas</a>
                            <a href="{{ route('admin.classes.overview') }}" class="hover:text-white {{ request()->routeIs('admin.classes.overview', 'admin.classes.matrix') ? 'font-bold text-white underline' : '' }}">Ringkasan</a>
                            <a href="{{ route('admin.subjects.index') }}" class="hover:text-white {{ request()->routeIs('admin.subjects.*') ? 'font-bold text-white underline' : '' }}">Pelajaran</a>
                            <a href="{{ route('admin.teachers.index') }}" class="hover:text-white {{ request()->routeIs('admin.teachers.*') ? 'font-bold text-white underline' : '' }}">Guru</a>
                            <a href="{{ route('admin.schedules.index') }}" class="hover:text-white {{ request()->routeIs('admin.schedules.*') ? 'font-bold text-white underline' : '' }}">Jadwal</a>
                            <a href="{{ route('gate.scanner') }}" class="hover:text-white {{ request()->routeIs('gate.*') ? 'font-bold text-white underline' : '' }}">Scanner</a>
                            <a href="{{ route('admin.notifications.index') }}" class="hover:text-white {{ request()->routeIs('admin.notifications.*') ? 'font-bold text-white underline' : '' }}">Log WA</a>
                        </div>
                    @endif
                @endauth
            </div>
            <div class="flex items-center space-x-3 text-sm">
                @auth
                    @if(auth()->user()->role === 'admin')
                        <button type="button" @click="mobileMenuOpen = !mobileMenuOpen" aria-label="Buka menu navigasi" class="md:hidden bg-indigo-800 px-2.5 py-1 rounded hover:bg-indigo-900">
                            Menu
                        </button>
                    @endif
                    <span class="hidden sm:inline">{{ auth()->user()->name }} ({{ strtoupper(auth()->user()->role) }})</span>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="bg-indigo-800 px-3 py-1 rounded hover:bg-indigo-900 transition">Keluar</button>
                    </form>
                @endauth
            </div>
        </div>
        @auth
            @if(auth()->user()->role === 'admin')
                <div x-show="mobileMenuOpen" x-cloak class="md:hidden border-t border-indigo-600 px-4 py-3 space-y-2 text-sm bg-indigo-800">
                    <a href="{{ route('admin.dashboard') }}" class="block hover:underline">Dashboard</a>
                    <a href="{{ route('admin.students.index') }}" class="block hover:underline">Murid</a>
                    <a href="{{ route('admin.classes.index') }}" class="block hover:underline">Kelas</a>
                    <a href="{{ route('admin.classes.overview') }}" class="block hover:underline">Ringkasan Harian</a>
                    <a href="{{ route('admin.subjects.index') }}" class="block hover:underline">Pelajaran</a>
                    <a href="{{ route('admin.teachers.index') }}" class="block hover:underline">Guru</a>
                    <a href="{{ route('admin.schedules.index') }}" class="block hover:underline">Jadwal</a>
                    <a href="{{ route('gate.scanner') }}" class="block hover:underline">Scanner</a>
                    <a href="{{ route('admin.notifications.index') }}" class="block hover:underline">Log WA</a>
                </div>
            @endif
        @endauth
    </nav>

    <main class="flex-grow max-w-7xl w-full mx-auto px-4 py-6">
        @if(session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4 text-sm">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 text-sm">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
