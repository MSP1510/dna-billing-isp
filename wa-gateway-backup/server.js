const fs = require('fs');
const express = require('express');
const { default: makeWASocket, useMultiFileAuthState, fetchLatestBaileysVersion, Browsers, DisconnectReason } = require('@whiskeysockets/baileys');
const QRCode = require('qrcode');
const pino = require('pino');

const app = express();
app.use(express.json());
let sock, waStatus = 'Menunggu QR...';

function saveState(st, qr = '') {
    waStatus = st;
    fs.writeFileSync('/tmp/dna_wa.json', JSON.stringify({ status: st, qr: qr }));
}
saveState('Memulai WhatsApp...');

async function startWA() {
    try {
        const { state, saveCreds } = await useMultiFileAuthState('/opt/dna-wa-gateway/auth_session');
        const { version } = await fetchLatestBaileysVersion();
        sock = makeWASocket({
            version,
            auth: state,
            logger: pino({ level: 'silent' }),
            browser: Browsers.ubuntu('Chrome'),
            syncFullHistory: false,
            markOnlineOnConnect: false
        });
        sock.ev.on('creds.update', saveCreds);
        sock.ev.on('connection.update', async (u) => {
            const { connection, lastDisconnect, qr } = u;
            if (qr) {
                saveState('Scan QR Code', await QRCode.toDataURL(qr));
            }
            if (connection === 'open') {
                saveState('TERHUBUNG', '');
            }
            if (connection === 'close') {
                const code = lastDisconnect?.error?.output?.statusCode;
                if (code === DisconnectReason.loggedOut) {
                    fs.rmSync('/opt/dna-wa-gateway/auth_session', { recursive: true, force: true });
                    fs.mkdirSync('/opt/dna-wa-gateway/auth_session', { recursive: true });
                }
                saveState('Menghubungkan ulang...', '');
                setTimeout(startWA, 3000);
            }
        });
    } catch (err) {
        saveState('Gagal memuat versi WA, mencoba ulang...', '');
        setTimeout(startWA, 5000);
    }
}
startWA();

app.post('/send-message', async (req, res) => {
    const { api_key, number, message, image_url } = req.body;
    if (api_key !== 'dna-secret-key') return res.status(403).json({ status: false, msg: 'API Key salah' });
    if (waStatus !== 'TERHUBUNG') return res.json({ status: false, msg: 'WA belum di-scan' });
    try {
        const jid = number + \x27@s.whatsapp.net\x27;
        if (image_url && image_url.toLowerCase().endsWith(\x27.pdf\x27)) {
            const pdfSrc = image_url.includes(\x27/uploads/\x27)
                ? fs.readFileSync(\x27/var/www/html/uploads/\x27 + image_url.split(\x27/uploads/\x27))
                : { url: image_url };
            await sock.sendMessage(jid, { document: pdfSrc, mimetype: \x27application/pdf\x27, fileName: \x27Invoice_Lunas.pdf\x27, caption: message });
        } else if (image_url && image_url.includes(\x27/uploads/\x27)) {
            const lp = \x27/var/www/html/uploads/\x27 + image_url.split(\x27/uploads/\x27);
            await sock.sendMessage(jid, { image: fs.readFileSync(lp), caption: message });
        } else if (image_url && image_url.toLowerCase().match(/\.(jpg|jpeg|png|webp)(\?.*)?$/)) {
            await sock.sendMessage(jid, { image: { url: image_url }, caption: message });
        } else {
            await sock.sendMessage(jid, { text: message });
        }
        res.json({ status: true, msg: 'Terkirim ke ' + number });
    } catch (e) {
        res.json({ status: false, msg: e.message });
    }
});

app.listen(3001, '127.0.0.1', () => console.log('WA_READY'));
