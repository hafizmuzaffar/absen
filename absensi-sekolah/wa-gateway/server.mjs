import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import makeWASocket, {
  Browsers,
  DisconnectReason,
  fetchLatestBaileysVersion,
  fetchLatestWaWebVersion,
  useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import pino from 'pino';
import QRCode from 'qrcode';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PORT = Number(process.env.WA_GATEWAY_PORT || 3001);
const API_TOKEN = process.env.WA_GATEWAY_TOKEN || '';
const APP_URL = (process.env.APP_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '');
const AUTH_DIR = path.join(__dirname, 'auth_info');
const MAX_BODY_BYTES = 1_000_000;
const MAX_MESSAGE_LENGTH = 4096;

if (!API_TOKEN) {
  console.warn('[WA Gateway] PERINGATAN: WA_GATEWAY_TOKEN belum diset di environment. Set WA_GATEWAY_TOKEN sebelum menjalankan di produksi.');
}

const EFFECTIVE_TOKEN = API_TOKEN || 'absensi-local-secret';

let sock = null;
let isStarting = false;
let isShuttingDown = false;
let reconnectTimer = null;
let reconnectAttempts = 0;
let connectionStatus = 'starting'; // starting | qr | connected | disconnected
let latestQrDataUrl = null;
let connectedPhone = null;
let lastError = null;

class HttpError extends Error {
  constructor(statusCode, message) {
    super(message);
    this.statusCode = statusCode;
  }
}

function normalizePhone(phone) {
  const digits = String(phone || '').replace(/\D+/g, '');
  if (!digits) return '';
  if (digits.startsWith('0')) return '62' + digits.slice(1);
  if (digits.startsWith('8')) return '62' + digits;
  return digits;
}

function isValidPhone(digits) {
  return /^\d{10,15}$/.test(digits);
}

function isAuthorized(req) {
  const authHeader = String(req.headers['authorization'] || '');
  const expected = `Bearer ${EFFECTIVE_TOKEN}`;
  const actualBuf = Buffer.from(authHeader, 'utf8');
  const expectedBuf = Buffer.from(expected, 'utf8');
  if (actualBuf.length !== expectedBuf.length) {
    return false;
  }
  return crypto.timingSafeEqual(actualBuf, expectedBuf);
}

function cleanupSocket() {
  if (!sock) return;
  try {
    sock.ev.removeAllListeners('creds.update');
    sock.ev.removeAllListeners('connection.update');
    sock.end(undefined);
  } catch {
    // Ignore cleanup errors
  }
  sock = null;
}

function scheduleReconnect(baseDelayMs = 2000) {
  if (isShuttingDown || reconnectTimer) return;
  reconnectAttempts += 1;
  const delay = Math.min(baseDelayMs * Math.pow(2, reconnectAttempts - 1), 30_000);
  reconnectTimer = setTimeout(() => {
    reconnectTimer = null;
    startWhatsApp();
  }, delay);
}

async function startWhatsApp() {
  if (isStarting || isShuttingDown) return;
  isStarting = true;

  try {
    cleanupSocket();
    connectionStatus = 'starting';
    lastError = null;

    const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
    let version;
    try {
      const waWeb = await fetchLatestWaWebVersion({});
      version = waWeb.version;
    } catch {
      const fallback = await fetchLatestBaileysVersion();
      version = fallback.version;
    }
    console.log('[WA Gateway] Using WA Web version:', version);

    const currentSock = makeWASocket({
      version,
      auth: state,
      logger: pino({ level: 'silent' }),
      browser: Browsers.ubuntu('Absensi Sekolah'),
      syncFullHistory: false,
    });
    sock = currentSock;

    currentSock.ev.on('creds.update', saveCreds);

    currentSock.ev.on('connection.update', async (update) => {
      if (sock !== currentSock) return;

      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        connectionStatus = 'qr';
        connectedPhone = null;
        latestQrDataUrl = await QRCode.toDataURL(qr, { width: 280, margin: 2 });
        console.log('[WA Gateway] QR siap di-scan di http://127.0.0.1:' + PORT);
      }

      if (connection === 'open') {
        reconnectAttempts = 0;
        connectionStatus = 'connected';
        latestQrDataUrl = null;
        lastError = null;
        connectedPhone = currentSock.user?.id?.split(':')[0] || currentSock.user?.id || 'connected';
        console.log('[WA Gateway] TERHUBUNG sebagai:', connectedPhone);
      }

      if (connection === 'close') {
        const statusCode = lastDisconnect?.error?.output?.statusCode;
        console.log('[WA Gateway] Koneksi terputus. Code:', statusCode);

        cleanupSocket();

        if (statusCode === DisconnectReason.loggedOut) {
          connectionStatus = 'disconnected';
          connectedPhone = null;
          latestQrDataUrl = null;
          await fs.rm(AUTH_DIR, { recursive: true, force: true }).catch(() => {});
          scheduleReconnect(2000);
        } else {
          connectionStatus = 'starting';
          scheduleReconnect(2000);
        }
      }
    });
  } catch (err) {
    lastError = err?.message || String(err);
    connectionStatus = 'disconnected';
    console.error('[WA Gateway] Error init:', lastError);
    scheduleReconnect(5000);
  } finally {
    isStarting = false;
  }
}

function readJsonBody(req) {
  return new Promise((resolve, reject) => {
    let totalBytes = 0;
    const chunks = [];
    let settled = false;

    const fail = (err) => {
      if (settled) return;
      settled = true;
      reject(err);
    };

    req.on('data', (chunk) => {
      if (settled) return;
      totalBytes += chunk.length;
      if (totalBytes > MAX_BODY_BYTES) {
        req.pause();
        fail(new HttpError(413, 'Payload terlalu besar'));
        return;
      }
      chunks.push(chunk);
    });

    req.on('end', () => {
      if (settled) return;
      settled = true;
      try {
        const raw = Buffer.concat(chunks).toString('utf8').trim();
        const parsed = raw ? JSON.parse(raw) : {};
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
          reject(new HttpError(400, 'Body harus berupa objek JSON'));
          return;
        }
        resolve(parsed);
      } catch {
        reject(new HttpError(400, 'JSON tidak valid'));
      }
    });

    req.on('error', (err) => fail(new HttpError(400, err?.message || 'Request error')));
  });
}

function sendJson(res, statusCode, payload) {
  const headers = {
    'Content-Type': 'application/json; charset=utf-8',
    'X-Content-Type-Options': 'nosniff',
  };
  if (statusCode === 413) {
    headers['Connection'] = 'close';
  }
  res.writeHead(statusCode, headers);
  res.end(JSON.stringify(payload));
}

function renderHomePage() {
  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>WhatsApp Gateway - Absensi Sekolah</title>
  <style>
    body { font-family: system-ui, sans-serif; background: #f1f5f9; color: #1e293b; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
    .card { background: #fff; padding: 28px; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); max-width: 440px; width: 100%; text-align: center; }
    h1 { font-size: 20px; margin: 0 0 8px; }
    .sub { font-size: 13px; color: #64748b; margin-bottom: 20px; }
    .badge { display: inline-block; padding: 6px 14px; border-radius: 999px; font-weight: 700; font-size: 13px; margin-bottom: 16px; }
    .badge-qr { background: #fef3c7; color: #92400e; }
    .badge-ok { background: #dcfce7; color: #166534; }
    .badge-wait { background: #e2e8f0; color: #334155; }
    .qr { border: 2px solid #e2e8f0; border-radius: 12px; padding: 8px; display: inline-block; margin-bottom: 14px; }
    .steps { text-align: left; font-size: 13px; background: #f8fafc; padding: 12px 16px; border-radius: 10px; line-height: 1.6; }
    .input { width: 100%; box-sizing: border-box; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; margin-bottom: 10px; }
    .btn { display: inline-block; background: #16a34a; color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 14px; }
    .btn:hover { background: #15803d; }
    #test-msg { margin-top: 10px; font-size: 13px; }
  </style>
</head>
<body>
  <div class="card">
    <h1>WhatsApp Gateway (Lokal)</h1>
    <p class="sub">Absensi Sekolah &rarr; Notifikasi WA Wali Murid</p>
    <div style="margin-bottom:14px;">
      <input id="token-input" class="input" type="password" placeholder="Masukkan WA_GATEWAY_TOKEN untuk autentikasi" />
      <button class="btn" type="button" onclick="saveToken()">Hubungkan Panel</button>
    </div>
    <div id="status-area">Masukkan token gateway untuk memuat status.</div>
    <div id="test-area" style="display:none; margin-top:14px;">
      <input id="phone-input" class="input" type="text" placeholder="Nomor WA tujuan test (contoh: 081234567890)" />
      <button class="btn" type="button" onclick="sendTest()">Kirim Pesan Test</button>
      <div id="test-msg"></div>
      <div style="margin-top:12px;">
        <a href="${APP_URL}/gate/scanner" target="_blank" rel="noopener noreferrer" style="color:#4f46e5;font-size:13px;font-weight:600;">Buka Scanner Absensi Gerbang &rarr;</a>
      </div>
    </div>
  </div>
  <script>
    let apiToken = sessionStorage.getItem('wa_gateway_token') || '';
    if (apiToken) {
      document.getElementById('token-input').value = apiToken;
    }

    function saveToken() {
      apiToken = document.getElementById('token-input').value.trim();
      sessionStorage.setItem('wa_gateway_token', apiToken);
      refreshStatus();
    }

    function clearEl(el) {
      while (el.firstChild) el.removeChild(el.firstChild);
    }

    function makeEl(tag, className, text) {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    }

    async function refreshStatus() {
      const area = document.getElementById('status-area');
      const testArea = document.getElementById('test-area');
      if (!apiToken) {
        clearEl(area);
        area.appendChild(makeEl('p', 'sub', 'Masukkan WA_GATEWAY_TOKEN untuk melihat status dan QR.'));
        testArea.style.display = 'none';
        return;
      }

      try {
        const res = await fetch('/status', {
          headers: { 'Authorization': 'Bearer ' + apiToken }
        });
        if (res.status === 401) {
          clearEl(area);
          area.appendChild(makeEl('div', 'badge badge-qr', 'TOKEN TIDAK VALID'));
          testArea.style.display = 'none';
          return;
        }

        const data = await res.json();
        clearEl(area);

        if (data.status === 'connected') {
          area.appendChild(makeEl('div', 'badge badge-ok', 'TERHUBUNG'));
          const p = makeEl('p', '', 'Nomor WA Pengirim: ' + String(data.phone || '-'));
          p.style.fontSize = '14px';
          area.appendChild(p);
          testArea.style.display = 'block';
        } else if (data.status === 'qr' && typeof data.qrDataUrl === 'string' && data.qrDataUrl.startsWith('data:image/png;base64,')) {
          area.appendChild(makeEl('div', 'badge badge-qr', 'MENUNGGU SCAN QR WHATSAPP'));
          const qrWrap = makeEl('div', 'qr');
          const img = document.createElement('img');
          img.src = data.qrDataUrl;
          img.width = 260;
          img.height = 260;
          img.alt = 'QR WhatsApp';
          qrWrap.appendChild(img);
          area.appendChild(qrWrap);
          area.appendChild(makeEl('div', 'steps', '1. Buka WhatsApp di HP Anda -> Perangkat Tertaut -> Tautkan Perangkat -> Scan QR di atas.'));
          testArea.style.display = 'none';
        } else {
          area.appendChild(makeEl('div', 'badge badge-wait', 'MENGHUBUNGKAN KE WHATSAPP...'));
          area.appendChild(makeEl('p', 'sub', String(data.error || 'Menyiapkan sesi QR, mohon tunggu sebentar...')));
          testArea.style.display = 'none';
        }
      } catch {
        // Ignore transient network errors
      }
    }

    async function sendTest() {
      const msgEl = document.getElementById('test-msg');
      const phone = document.getElementById('phone-input').value.trim();
      if (!phone) {
        msgEl.style.color = '#b91c1c';
        msgEl.textContent = 'Isi nomor tujuan terlebih dahulu.';
        return;
      }

      msgEl.style.color = '#334155';
      msgEl.textContent = 'Mengirim pesan test...';
      try {
        const res = await fetch('/test-send', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + apiToken
          },
          body: JSON.stringify({ phone })
        });
        const data = await res.json();
        msgEl.style.color = data.status ? '#166534' : '#b91c1c';
        msgEl.textContent = data.status ? 'Berhasil mengirim pesan test!' : ('Gagal: ' + (data.reason || 'Error'));
      } catch {
        msgEl.style.color = '#b91c1c';
        msgEl.textContent = 'Gagal menghubungi gateway.';
      }
    }

    refreshStatus();
    setInterval(refreshStatus, 3000);
  </script>
</body>
</html>`;
}

const server = http.createServer(async (req, res) => {
  const pathname = new URL(req.url || '/', 'http://127.0.0.1').pathname;

  if (req.method === 'GET' && pathname === '/') {
    res.writeHead(200, {
      'Content-Type': 'text/html; charset=utf-8',
      'X-Content-Type-Options': 'nosniff',
    });
    res.end(renderHomePage());
    return;
  }

  if (req.method === 'GET' && pathname === '/status') {
    if (!isAuthorized(req)) {
      sendJson(res, 401, { status: false, reason: 'Unauthorized token' });
      return;
    }

    sendJson(res, 200, {
      status: connectionStatus,
      phone: connectedPhone,
      qrDataUrl: latestQrDataUrl,
      error: lastError,
    });
    return;
  }

  if (req.method === 'POST' && pathname === '/test-send') {
    if (!isAuthorized(req)) {
      sendJson(res, 401, { status: false, reason: 'Unauthorized token' });
      return;
    }

    if (connectionStatus !== 'connected' || !sock) {
      sendJson(res, 503, { status: false, reason: 'WhatsApp belum terhubung. Scan QR dulu.' });
      return;
    }

    try {
      const body = await readJsonBody(req);
      const phone = normalizePhone(body.phone);
      if (!isValidPhone(phone)) {
        sendJson(res, 422, { status: false, reason: 'Nomor telepon tujuan tidak valid (10-15 digit).' });
        return;
      }

      const jid = `${phone}@s.whatsapp.net`;
      await sock.sendMessage(jid, {
        text: '*[Test Absensi Sekolah]*\nHalo! Koneksi WhatsApp Gateway lokal berhasil terhubung.',
      });
      sendJson(res, 200, { status: true });
    } catch (err) {
      const statusCode = err instanceof HttpError ? err.statusCode : 500;
      sendJson(res, statusCode, { status: false, reason: err?.message || String(err) });
    }
    return;
  }

  if (req.method === 'POST' && pathname === '/send') {
    if (!isAuthorized(req)) {
      sendJson(res, 401, { status: false, reason: 'Unauthorized token' });
      return;
    }

    if (connectionStatus !== 'connected' || !sock) {
      sendJson(res, 503, {
        status: false,
        reason: 'WhatsApp Gateway belum terhubung. Buka http://127.0.0.1:' + PORT + ' dan scan QR WhatsApp terlebih dahulu.',
      });
      return;
    }

    try {
      const body = await readJsonBody(req);
      const phone = normalizePhone(body.phone);
      const message = String(body.message || '').trim();

      if (!isValidPhone(phone)) {
        sendJson(res, 422, { status: false, reason: 'Nomor telepon tidak valid (10-15 digit).' });
        return;
      }

      if (!message || message.length > MAX_MESSAGE_LENGTH) {
        sendJson(res, 422, { status: false, reason: `Pesan wajib diisi dan maksimal ${MAX_MESSAGE_LENGTH} karakter.` });
        return;
      }

      const jid = `${phone}@s.whatsapp.net`;
      const result = await sock.sendMessage(jid, { text: message });
      console.log('[WA Gateway] Pesan terkirim ke', phone);
      sendJson(res, 200, { status: true, messageId: result?.key?.id || null });
    } catch (err) {
      const statusCode = err instanceof HttpError ? err.statusCode : 500;
      console.error('[WA Gateway] Gagal kirim:', err?.message);
      sendJson(res, statusCode, { status: false, reason: err?.message || String(err) });
    }
    return;
  }

  sendJson(res, 404, { status: false, reason: 'Not found' });
});

server.on('error', (err) => {
  console.error('[WA Gateway] Server error:', err?.message || err);
  process.exit(1);
});

process.on('unhandledRejection', (reason) => {
  console.error('[WA Gateway] Unhandled rejection:', reason);
});

function shutdown(signal) {
  if (isShuttingDown) return;
  isShuttingDown = true;
  console.log(`[WA Gateway] Menerima ${signal}, menutup server...`);
  if (reconnectTimer) {
    clearTimeout(reconnectTimer);
    reconnectTimer = null;
  }
  cleanupSocket();
  server.close(() => process.exit(0));
}

process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));

server.listen(PORT, '127.0.0.1', () => {
  console.log(`[WA Gateway] Listening at http://127.0.0.1:${PORT}`);
  startWhatsApp();
});
