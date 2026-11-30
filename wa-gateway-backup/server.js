const fs = require('fs');
const express = require('express');
const { default: makeWASocket, useMultiFileAuthState, fetchLatestBaileysVersion, makeCacheableSignalKeyStore, Browsers, DisconnectReason } = require('@whiskeysockets/baileys');
const QRCode = require('qrcode');
const pino = require('pino');

const app = express();
app.use(express.json());
const logger = pino({ level: 'silent' });
let sock = null, waStatus = 'Menunggu QR...';

function saveState(st, qr = '') {
    waStatus = st;
    fs.writeFileSync('/tmp/dna_wa.json', JSON.stringify({ status: st, qr: qr }));
}
saveState('Memulai WhatsApp...');

async function startWA() {
    try {
        fs.mkdirSync('/opt/dna-wa-gateway/auth_session', { recursive: true });
        const { state, saveCreds } = await useMultiFileAuthState('/opt/dna-wa-gateway/auth_session');
        const { version } = await fetchLatestBaileysVersion();
        sock = makeWASocket({
            version, logger, printQRInTerminal: false,
            browser: Browsers.macOS('Desktop'),
            auth: { creds: state.creds, keys: makeCacheableSignalKeyStore(state.keys, logger) },
            syncFullHistory: false, connectTimeoutMs: 60000
        });
        sock.ev.on('creds.update', saveCreds);
        sock.ev.on('connection.update', async (u) => {
            const { connection, lastDisconnect, qr } = u;
            if (qr) saveState('Scan QR Code', await QRCode.toDataURL(qr));
            if (connection === 'open') saveState('TERHUBUNG', '');
            if (connection === 'close') {
                const code = lastDisconnect?.error?.output?.statusCode;
                if (code === DisconnectReason.loggedOut) {
                    fs.rmSync('/opt/dna-wa-gateway/auth_session', { recursive: true, force: true });
                    fs.mkdirSync('/opt/dna-wa-gateway/auth_session', { recursive: true });
                }
                saveState('Membuat QR Code baru...', '');
                setTimeout(startWA, 1500);
            }
        });
    } catch (err) {
        saveState('Menghubungkan ulang...', '');
        setTimeout(startWA, 3000);
    }
}
startWA();

app.post('/pair-code', async (req, res) => {
    const { api_key, phone } = req.body || {};
    if (api_key !== 'dna-secret-key') return res.status(403).json({ status: false, msg: 'API Key salah' });
    const num = String(phone || '').replace(/\D/g, '');
    if (!num) return res.json({ status: false, msg: 'Nomor WA kosong' });
    try {
        try { if (sock?.ws) sock.ws.close(); } catch (e) {}
        fs.rmSync('/opt/dna-wa-gateway/auth_session', { recursive: true, force: true });
        fs.mkdirSync('/opt/dna-wa-gateway/auth_session', { recursive: true });
        const { state, saveCreds } = await useMultiFileAuthState('/opt/dna-wa-gateway/auth_session');
        const { version } = await fetchLatestBaileysVersion();
        sock = makeWASocket({
            version, logger, printQRInTerminal: false,
            browser: ['Ubuntu', 'Chrome', '20.0.04'],
            auth: { creds: state.creds, keys: makeCacheableSignalKeyStore(state.keys, logger) }
        });
        sock.ev.on('creds.update', saveCreds);
        sock.ev.on('connection.update', (u) => {
            if (u.connection === 'open') saveState('TERHUBUNG', '');
            if (u.connection === 'close' && waStatus === 'TERHUBUNG') setTimeout(startWA, 1500);
        });
        await new Promise((resolve) => {
            const t = setTimeout(resolve, 4000);
            sock.ev.on('connection.update', (u) => { if (u.qr) { clearTimeout(t); resolve(); } });
        });
        const code = await sock.requestPairingCode(num);
        const fmt = code.match(/.{1,4}/g)?.join('-') || code;
        saveState('Kode Pairing: ' + fmt, '');
        res.json({ status: true, code: fmt });
    } catch (e) { res.json({ status: false, msg: e.message }); }
});

app.post('/logout', async (req, res) => {
    if ((req.body?.api_key) !== 'dna-secret-key') return res.status(403).json({ status: false });
    try { if (sock) await sock.logout().catch(() => {}); } catch (e) {}
    try { if (sock?.ws) sock.ws.close(); } catch (e) {}
    fs.rmSync('/opt/dna-wa-gateway/auth_session', { recursive: true, force: true });
    fs.mkdirSync('/opt/dna-wa-gateway/auth_session', { recursive: true });
    saveState('Membuat QR Code baru...', '');
    setTimeout(startWA, 800);
    res.json({ status: true });
});

app.post("/", async (req, res) => {
    const { api_key, action, phone } = req.body || {};
    if (api_key !== "dna-secret-key") return res.status(403).json({ status: false, msg: "API Key salah" });
    if (action === "logout") {
        try { if (sock) await sock.logout().catch(() => {}); } catch (e) {}
        try { if (sock?.ws) sock.ws.close(); } catch (e) {}
        fs.rmSync("/opt/dna-wa-gateway/auth_session", { recursive: true, force: true });
        fs.mkdirSync("/opt/dna-wa-gateway/auth_session", { recursive: true });
        saveState("Membuat QR Code baru...", "");
        setTimeout(startWA, 800);
        return res.json({ status: true });
    }
    if (action === "pair") {
        const num = String(phone || "").replace(/\D/g, "");
        if (!num) return res.json({ status: false, msg: "Nomor WA kosong" });
        try {
            try { if (sock?.ws) sock.ws.close(); } catch (e) {}
            fs.rmSync("/opt/dna-wa-gateway/auth_session", { recursive: true, force: true });
            fs.mkdirSync("/opt/dna-wa-gateway/auth_session", { recursive: true });
            const { state, saveCreds } = await useMultiFileAuthState("/opt/dna-wa-gateway/auth_session");
            const { version } = await fetchLatestBaileysVersion();
            sock = makeWASocket({
                version, logger, printQRInTerminal: false,
                browser: ["Ubuntu", "Chrome", "20.0.04"],
                auth: { creds: state.creds, keys: makeCacheableSignalKeyStore(state.keys, logger) }
            });
            sock.ev.on("creds.update", saveCreds);
            sock.ev.on("connection.update", (u) => {
                if (u.connection === "open") saveState("TERHUBUNG", "");
                if (u.connection === "close") { const c = u.lastDisconnect?.error?.output?.statusCode; if (c !== DisconnectReason.loggedOut) setTimeout(startWA, 1000); }
            });
            await new Promise((resolve) => {
                const t = setTimeout(resolve, 4000);
                sock.ev.on("connection.update", (u) => { if (u.qr) { clearTimeout(t); resolve(); } });
            });
            const code = await sock.requestPairingCode(num);
            const fmt = code.match(/.{1,4}/g)?.join("-") || code;
            saveState("Kode Pairing: " + fmt, "");
            return res.json({ status: true, code: fmt });
        } catch (e) { return res.json({ status: false, msg: e.message }); }
    }
    res.json({ status: false, msg: "Action tidak dikenal" });
});

app.post("/send-message", async (req, res) => {
    const { api_key, number, message, image_url } = req.body;
    if (api_key !== 'dna-secret-key') return res.status(403).json({ status: false, msg: 'API Key salah' });
    if (waStatus !== 'TERHUBUNG') return res.json({ status: false, msg: 'WA belum di-scan' });
    try {
        const jid = number + '@s.whatsapp.net';
        if (image_url && image_url.toLowerCase().endsWith('.pdf')) {
            const pdfSrc = image_url.includes('/uploads/') ? fs.readFileSync('/var/www/html/uploads/' + image_url.split('/uploads/').pop()) : { url: image_url };
            await sock.sendMessage(jid, { document: pdfSrc, mimetype: 'application/pdf', fileName: 'Invoice_Lunas.pdf', caption: message });
        } else if (image_url && image_url.includes('/uploads/')) {
            await sock.sendMessage(jid, { image: fs.readFileSync('/var/www/html/uploads/' + image_url.split('/uploads/').pop()), caption: message });
        } else if (image_url && image_url.toLowerCase().match(/\.(jpg|jpeg|png|webp)(\?.*)?$/)) {
            await sock.sendMessage(jid, { image: { url: image_url }, caption: message });
        } else {
            await sock.sendMessage(jid, { text: message });
        }
        res.json({ status: true, msg: 'Terkirim ke ' + number });
    } catch (e) { res.json({ status: false, msg: e.message }); }
});

app.listen(3001, '127.0.0.1', () => console.log('WA_READY'));
