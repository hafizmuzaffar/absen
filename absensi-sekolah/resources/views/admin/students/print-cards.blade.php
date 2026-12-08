<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Kartu QR Murid</title>
    <style>
        body { font-family: sans-serif; }
        .grid { display: flex; flex-wrap: wrap; gap: 20px; justify-content: center; }
        .card { width: 220px; border: 2px dashed #333; border-radius: 10px; padding: 15px; text-align: center; page-break-inside: avoid; margin-bottom: 20px; }
        .name { font-weight: bold; font-size: 16px; margin-top: 8px; }
        .nis { font-size: 14px; color: #555; }
        .class { font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .qr-box { background: #fff; padding: 8px; display: inline-flex; align-items: center; justify-content: center; width: 146px; height: 146px; border: 1px solid #e2e8f0; border-radius: 6px; }
        .qr-box svg { width: 130px; height: 130px; }
        .no-print { text-align: center; margin-bottom: 20px; }
        .btn-print { background: #4f46e5; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Cetak Kartu QR</button>
    </div>
    <div class="grid">
        @foreach($students as $s)
            <div class="card">
                <div class="class">{{ $s->schoolClass?->name ?? '-' }}</div>
                <div class="qr-box qr-target" data-token="{{ $s->qr_token }}" aria-label="QR {{ $s->nis }}"></div>
                <div class="name">{{ $s->name }}</div>
                <div class="nis">{{ $s->nis }}</div>
            </div>
        @endforeach
    </div>
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
    <script>
        window.addEventListener('load', function () {
            const targets = Array.from(document.querySelectorAll('.qr-target'));
            if (targets.length === 0) return;

            if (typeof qrcode !== 'undefined') {
                targets.forEach((el) => {
                    const token = el.dataset.token || '';
                    const qr = qrcode(0, 'M');
                    qr.addData(token);
                    qr.make();
                    el.innerHTML = qr.createSvgTag({ scalable: true, margin: 1 });
                });
            }

            window.print();
        });
    </script>
</body>
</html>
