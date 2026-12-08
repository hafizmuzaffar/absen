@extends('layouts.app')

@section('content')
<div class="max-w-xl mx-auto bg-white p-6 rounded-xl shadow">
    <h1 class="text-2xl font-bold text-slate-800 mb-4 text-center">Scanner Gerbang Masuk Sekolah</h1>

    <div id="scanner-container" class="mb-4 min-h-64 bg-slate-900 rounded-lg overflow-hidden flex items-center justify-center text-slate-300 text-sm">
        Memuat kamera...
    </div>

    <div class="mb-4">
        <label class="block text-sm font-bold text-slate-700 mb-1">Atau Input Manual NIS:</label>
        <form id="manual-form" class="flex gap-2">
            @csrf
            <input type="text" id="nis-input" placeholder="Masukkan NIS..." class="flex-grow px-3 py-2 border rounded-lg text-sm">
            <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Kirim</button>
        </form>
    </div>

    <div id="result-alert" class="hidden p-4 rounded-lg text-center font-bold text-lg mb-4"></div>

    <div id="student-info" class="hidden bg-slate-50 p-4 rounded-lg border text-center">
        <h3 id="info-name" class="font-bold text-xl text-slate-800"></h3>
        <p id="info-class" class="text-slate-600 text-sm"></p>
        <p id="info-status" class="mt-2 text-lg font-extrabold"></p>
        <p id="info-time" class="text-xs text-slate-500 mt-1"></p>
        <p id="info-wa" class="text-xs text-teal-700 font-semibold mt-1"></p>
    </div>
</div>

<!-- Include html5-qrcode -->
<script src="https://unpkg.com/html5-qrcode"></script>
<script>
    const SCAN_COOLDOWN_MS = 3000;
    let isScanningRequest = false;
    let lastScannedToken = null;
    let lastScannedAt = 0;

    function showAlert(type, message) {
        const alertBox = document.getElementById('result-alert');
        alertBox.classList.remove('hidden');
        const styles = {
            success: 'p-4 rounded-lg text-center font-bold text-lg mb-4 bg-green-100 text-green-700 border border-green-400',
            warning: 'p-4 rounded-lg text-center font-bold text-lg mb-4 bg-amber-100 text-amber-700 border border-amber-400',
            error: 'p-4 rounded-lg text-center font-bold text-lg mb-4 bg-red-100 text-red-700 border border-red-400',
        };
        alertBox.className = styles[type] || styles.warning;
        alertBox.innerText = message;
    }

    async function submitScan(payload) {
        const infoBox = document.getElementById('student-info');
        try {
            const res = await fetch('{{ route('gate.scanner.process') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json().catch(() => null);
            if (!data) {
                showAlert('error', 'Terjadi kesalahan server atau sesi login berakhir. Silakan muat ulang halaman.');
                infoBox.classList.add('hidden');
                return;
            }

            if (data.success) {
                showAlert('success', data.message);
                infoBox.classList.remove('hidden');
                document.getElementById('info-name').innerText = data.student.name;
                document.getElementById('info-class').innerText = data.student.class;
                document.getElementById('info-status').innerText = data.student.status;
                document.getElementById('info-status').className = data.student.status === 'HADIR'
                    ? 'mt-2 text-lg font-extrabold text-green-600'
                    : 'mt-2 text-lg font-extrabold text-amber-600';
                document.getElementById('info-time').innerText = 'Pukul: ' + data.student.time;
                document.getElementById('info-wa').innerText = data.notifications_count > 0
                    ? `Notifikasi WhatsApp diproses untuk ${data.notifications_count} wali murid`
                    : '';
            } else {
                showAlert(res.status >= 500 ? 'error' : 'warning', data.message || 'Gagal memproses absensi.');
                infoBox.classList.add('hidden');
            }
        } catch (err) {
            showAlert('error', 'Gagal terhubung ke server. Periksa koneksi jaringan Anda.');
            infoBox.classList.add('hidden');
        }
    }

    async function handleScanResult(token) {
        const now = Date.now();
        if (isScanningRequest) return;
        if (token === lastScannedToken && (now - lastScannedAt) < SCAN_COOLDOWN_MS) return;

        isScanningRequest = true;
        lastScannedToken = token;
        lastScannedAt = now;

        try {
            await submitScan({ qr_token: token });
        } finally {
            setTimeout(() => {
                isScanningRequest = false;
            }, 800);
        }
    }

    document.getElementById('manual-form').addEventListener('submit', async function(e) {
        e.preventDefault();
        const input = document.getElementById('nis-input');
        const nis = input.value.trim();
        if (!nis) return;

        await submitScan({ nis: nis });
        input.value = '';
        input.focus();
    });

    if (typeof Html5Qrcode !== 'undefined') {
        const html5QrCode = new Html5Qrcode("scanner-container");
        html5QrCode.start(
            { facingMode: "environment" },
            { fps: 10, qrbox: 250 },
            (decodedText) => {
                handleScanResult(decodedText);
            },
            () => {
                // parse error, ignore
            }
        ).catch(() => {
            document.getElementById('scanner-container').innerText = 'Kamera tidak tersedia / izin ditolak. Gunakan input manual NIS di bawah.';
        });
    }
</script>
@endsection
