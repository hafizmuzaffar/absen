@extends('layouts.app')

@section('content')
<div class="flex flex-wrap justify-between items-center gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Kelola Sesi: {{ $session->schoolClass?->name ?? '-' }} - {{ $session->subject?->name ?? '-' }}</h1>
        <p class="text-sm text-slate-500">
            Tanggal: {{ $session->date }} |
            Jam ke-{{ $session->schedule?->timeSlot?->slot_number ?? '-' }}
            ({{ substr((string) $session->start_time, 0, 5) }} - {{ substr((string) $session->end_time, 0, 5) }})
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('teacher.dashboard', ['date' => $session->date]) }}" class="bg-slate-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-slate-700">Kembali</a>
        @if($session->status !== 'DITUTUP')
            <form action="{{ route('teacher.session.mark-all-hadir', $session->id) }}" method="POST">
                @csrf
                <button type="submit" class="bg-emerald-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-emerald-700">Hadirkan Semua</button>
            </form>
            <form action="{{ route('teacher.session.close', $session->id) }}" method="POST" onsubmit="return confirm('Tutup sesi ini? Murid yang belum diabsen akan otomatis berstatus ALPA.')">
                @csrf
                <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-red-700">Tutup Sesi</button>
            </form>
        @else
            <span class="bg-slate-500 text-white px-4 py-2 rounded text-sm font-bold">Sesi Ditutup</span>
        @endif
    </div>
</div>

@if($session->status !== 'DITUTUP')
    <div class="bg-white p-4 rounded-xl shadow mb-6">
        <form id="lesson-scan-form" class="flex flex-wrap gap-2 items-center">
            <label for="lesson-nis-input" class="text-sm font-bold text-slate-700">Scan / Input NIS Murid:</label>
            <input id="lesson-nis-input" type="text" placeholder="Scan QR token atau ketik NIS..." class="flex-grow min-w-[200px] px-3 py-2 border rounded-lg text-sm">
            <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Catat Hadir</button>
        </form>
        <div id="scan-feedback" class="hidden mt-3 text-sm font-semibold px-3 py-2 rounded"></div>
    </div>
@endif

<div class="bg-white rounded-xl shadow overflow-x-auto">
    <table class="w-full text-left border-collapse text-sm">
        <thead>
            <tr class="bg-slate-50 border-b text-slate-600">
                <th class="p-3">NIS</th>
                <th class="p-3">Nama Murid</th>
                <th class="p-3 text-center">Gerbang</th>
                <th class="p-3 text-center">Status Kehadiran</th>
                <th class="p-3">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($session->lessonAttendances as $att)
                @php
                    $gate = $gateAttendances->get($att->student_id);
                @endphp
                <tr class="border-b hover:bg-slate-50" data-row-id="{{ $att->id }}">
                    <td class="p-3 font-mono text-xs">{{ $att->student?->nis ?? '-' }}</td>
                    <td class="p-3 font-semibold">
                        {{ $att->student?->name ?? '-' }}
                        <span data-anomaly-badge="{{ $att->id }}" class="{{ ($gate && $att->status === 'ALPA') ? '' : 'hidden' }} ml-2 px-2 py-0.5 bg-amber-100 text-amber-800 rounded text-xs font-bold" title="Masuk gerbang tapi alpa (indikasi bolos)">ANOMALI / BOLOS</span>
                    </td>
                    <td class="p-3 text-center">
                        @if($gate)
                            <span class="text-green-600 font-bold">{{ $gate->status }} ({{ \Carbon\Carbon::parse($gate->scan_time)->timezone('Asia/Jakarta')->format('H:i') }} WIB)</span>
                        @else
                            <span class="text-red-500 font-bold">TIDAK MASUK GERBANG</span>
                        @endif
                    </td>
                    <td class="p-3 text-center">
                        @if($session->status !== 'DITUTUP')
                            <select data-attendance-id="{{ $att->id }}" onchange="updateAttendance({{ $att->id }}, this.value)" class="px-3 py-1 border rounded-lg text-sm font-bold">
                                <option value="HADIR" {{ $att->status === 'HADIR' ? 'selected' : '' }}>HADIR</option>
                                <option value="IZIN" {{ $att->status === 'IZIN' ? 'selected' : '' }}>IZIN</option>
                                <option value="SAKIT" {{ $att->status === 'SAKIT' ? 'selected' : '' }}>SAKIT</option>
                                <option value="ALPA" {{ $att->status === 'ALPA' ? 'selected' : '' }}>ALPA</option>
                                <option value="TERLAMBAT" {{ $att->status === 'TERLAMBAT' ? 'selected' : '' }}>TERLAMBAT</option>
                            </select>
                        @else
                            <span class="px-3 py-1 rounded font-bold text-xs
                                {{ $att->status === 'HADIR' ? 'bg-green-100 text-green-700' : '' }}
                                {{ $att->status === 'IZIN' ? 'bg-blue-100 text-blue-700' : '' }}
                                {{ $att->status === 'SAKIT' ? 'bg-purple-100 text-purple-700' : '' }}
                                {{ $att->status === 'ALPA' ? 'bg-red-100 text-red-700' : '' }}
                                {{ $att->status === 'TERLAMBAT' ? 'bg-amber-100 text-amber-700' : '' }}">
                                {{ $att->status }}
                            </span>
                        @endif
                    </td>
                    <td class="p-3">
                        <input type="text" data-notes-id="{{ $att->id }}" value="{{ $att->notes }}" placeholder="Catatan..." onchange="updateNotes({{ $att->id }}, this.value)" class="w-full px-2 py-1 border rounded text-xs" {{ $session->status === 'DITUTUP' ? 'disabled' : '' }}>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<script>
    const CSRF_TOKEN = '{{ csrf_token() }}';

    async function updateAttendance(attendanceId, status) {
        try {
            const res = await fetch(`/teacher/sessions/attendance/${attendanceId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN
                },
                body: JSON.stringify({ status })
            });
            const data = await res.json().catch(() => null);
            if (!res.ok || !data || !data.success) {
                alert((data && data.message) || 'Gagal memperbarui status.');
                return;
            }
            const badge = document.querySelector(`[data-anomaly-badge="${attendanceId}"]`);
            if (badge) {
                badge.classList.toggle('hidden', !data.is_anomaly);
            }
        } catch (err) {
            alert('Gagal terhubung ke server.');
        }
    }

    async function updateNotes(attendanceId, notes) {
        const select = document.querySelector(`select[data-attendance-id="${attendanceId}"]`);
        if (!select) return;
        try {
            const res = await fetch(`/teacher/sessions/attendance/${attendanceId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN
                },
                body: JSON.stringify({ status: select.value, notes })
            });
            const data = await res.json().catch(() => null);
            if (!res.ok || !data || !data.success) {
                alert((data && data.message) || 'Gagal menyimpan catatan.');
            }
        } catch (err) {
            alert('Gagal terhubung ke server.');
        }
    }

    const scanForm = document.getElementById('lesson-scan-form');
    if (scanForm) {
        scanForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const input = document.getElementById('lesson-nis-input');
            const feedback = document.getElementById('scan-feedback');
            const raw = input.value.trim();
            if (!raw) return;

            const payload = raw.length === 64 ? { qr_token: raw } : { nis: raw };
            try {
                const res = await fetch('{{ route('teacher.session.scan', $session->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json().catch(() => null);
                feedback.classList.remove('hidden');
                if (data && data.success) {
                    feedback.className = 'mt-3 text-sm font-semibold px-3 py-2 rounded bg-green-100 text-green-700';
                    feedback.textContent = data.message;
                    const select = document.querySelector(`select[data-attendance-id="${data.attendance.id}"]`);
                    if (select) select.value = data.attendance.status;
                    const badge = document.querySelector(`[data-anomaly-badge="${data.attendance.id}"]`);
                    if (badge) badge.classList.add('hidden');
                } else {
                    feedback.className = 'mt-3 text-sm font-semibold px-3 py-2 rounded bg-amber-100 text-amber-800';
                    feedback.textContent = (data && data.message) || 'Gagal mencatat absensi.';
                }
            } catch (err) {
                feedback.classList.remove('hidden');
                feedback.className = 'mt-3 text-sm font-semibold px-3 py-2 rounded bg-red-100 text-red-700';
                feedback.textContent = 'Gagal terhubung ke server.';
            }
            input.value = '';
            input.focus();
        });
    }
</script>
@endsection
