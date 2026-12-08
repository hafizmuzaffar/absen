@extends('layouts.app')

@section('content')
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Log Notifikasi WhatsApp</h1>
        <p class="text-sm text-slate-500">
            Driver aktif: <span class="font-semibold uppercase">{{ config('services.whatsapp.driver', 'log') }}</span>
            @if(config('services.whatsapp.driver') === 'webhook')
                @php
                    $waUiUrl = preg_replace('#/send/?$#', '', (string) config('services.whatsapp.url', 'http://127.0.0.1:3001'));
                @endphp
                | <a href="{{ $waUiUrl }}" target="_blank" rel="noopener noreferrer" class="text-teal-700 font-semibold underline hover:text-teal-900">Buka Status &amp; QR WhatsApp Gateway</a>
            @endif
        </p>
    </div>
    <a href="{{ route('admin.dashboard') }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali ke Dashboard</a>
</div>

<div class="bg-white rounded-xl shadow overflow-hidden">
    <table class="w-full text-left border-collapse text-sm">
        <thead>
            <tr class="bg-slate-50 border-b text-slate-600">
                <th class="p-3">Waktu (WIB)</th>
                <th class="p-3">Penerima</th>
                <th class="p-3">No. HP</th>
                <th class="p-3">Pesan</th>
                <th class="p-3 text-center">Status</th>
                <th class="p-3 text-center">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr class="border-b hover:bg-slate-50 align-top">
                    <td class="p-3 whitespace-nowrap text-xs text-slate-500">
                        {{ $log->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}
                    </td>
                    <td class="p-3 font-semibold">{{ $log->recipient?->name ?? '-' }}</td>
                    <td class="p-3 whitespace-nowrap">{{ $log->recipient?->phone ?? '-' }}</td>
                    <td class="p-3">
                        <div class="whitespace-pre-line text-xs text-slate-700">{{ $log->message }}</div>
                        @if($log->error_message)
                            <div class="text-xs text-amber-700 mt-1">Catatan: {{ $log->error_message }}</div>
                        @endif
                    </td>
                    <td class="p-3 text-center">
                        <span class="px-2.5 py-1 rounded text-xs font-bold
                            {{ $log->status === 'SENT' ? 'bg-green-100 text-green-700' : '' }}
                            {{ $log->status === 'PENDING' ? 'bg-amber-100 text-amber-700' : '' }}
                            {{ $log->status === 'FAILED' ? 'bg-red-100 text-red-700' : '' }}">
                            {{ $log->status }}
                        </span>
                    </td>
                    <td class="p-3 text-center">
                        @if($log->status !== 'SENT')
                            <form action="{{ route('admin.notifications.resend', $log->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="bg-teal-600 text-white px-3 py-1 rounded text-xs font-semibold hover:bg-teal-700">Kirim Ulang</button>
                            </form>
                        @else
                            <span class="text-xs text-slate-400">Terkirim</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-6 text-center text-slate-500">Belum ada log notifikasi WhatsApp.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <div class="p-4">
        {{ $logs->links() }}
    </div>
</div>
@endsection
