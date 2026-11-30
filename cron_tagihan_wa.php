<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/mikrotik.php';
require_once __DIR__ . '/core/wa_gateway.php';

$today = date('Y-m-d');
$bln_now = date('Y-m');
$log_file = '/tmp/dna_wa_sent_' . $today . '.json';
$sent_log = file_exists($log_file) ? (json_decode((string)file_get_contents($log_file), true) ?: []) : [];

$q = mysqli_query($conn, "SELECT p.*, pk.nama_paket, pk.harga, pk.profile_mikrotik FROM pelanggan p LEFT JOIN paket pk ON p.paket_id=pk.id WHERE p.status IN ('aktif','isolir') AND p.jatuh_tempo IS NOT NULL AND p.jatuh_tempo != '0000-00-00'");
if (!$q) exit;

while ($p = mysqli_fetch_assoc($q)) {
    $pid = (int)$p['id'];
    $jt = trim((string)$p['jatuh_tempo']);
    $ts_jt = strtotime($jt);
    $ts_td = strtotime($today);
    if (!$ts_jt) continue;

    $diff_days = (int)round(($ts_jt - $ts_td) / 86400);

    // Pastikan tagihan bulan berjalan tersedia jika mendekati/memasuki jatuh tempo (H-3 s/d lewat jatuh tempo)
    $t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM tagihan WHERE pelanggan_id=$pid AND status='belum_bayar' ORDER BY id DESC LIMIT 1"));
    if (!$t && $diff_days <= 3 && $p['status'] === 'aktif' && (float)($p['harga'] ?? 0) > 0) {
        $chk_bln = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM tagihan WHERE pelanggan_id=$pid AND periode='$bln_now' LIMIT 1"));
        if (!$chk_bln) {
            $no_inv = 'INV-' . date('Ym') . '-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT);
            $hrg = (float)$p['harga'];
            mysqli_query($conn, "INSERT INTO tagihan (pelanggan_id, no_invoice, periode, jumlah, jatuh_tempo, status) VALUES ($pid, '$no_inv', '$bln_now', $hrg, '$jt', 'belum_bayar')");
            $t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM tagihan WHERE pelanggan_id=$pid AND status='belum_bayar' ORDER BY id DESC LIMIT 1"));
        }
    }

    if (!$t) continue;

    $nom = number_format((float)$t['jumlah']);
    $inv = $t['no_invoice'] ?? ('INV-' . ($p['kode_pel'] ?: $pid));
    $jt_fmt = date('d-m-Y', $ts_jt);
    $kode_q = urlencode($p['kode_pel'] ?: $p['nama']);

    // 1. Kirim Pengingat Tagihan WA pada H-3, H-1, atau Hari H Jatuh Tempo (diff_days: 3, 1, 0)
    if (in_array($diff_days, [3, 1, 0], true) && $p['status'] === 'aktif' && !empty($p['no_wa'])) {
        $key_remind = "rem_{$pid}_{$diff_days}";
        if (empty($sent_log[$key_remind])) {
            $label_jt = ($diff_days === 0) ? "*HARI INI ($jt_fmt)*" : "*$diff_days hari lagi ($jt_fmt)*";
            $psn = "📢 *PENGINGAT TAGIHAN INTERNET WIFI*\n"
                 . "Yth. Bpk/Ibu *{$p['nama']}* (ID: *" . ($p['kode_pel'] ?: $pid) . "*),\n\n"
                 . "Tagihan layanan internet paket *{$p['nama_paket']}* Anda akan jatuh tempo pada $label_jt.\n"
                 . "• No. Invoice: *{$inv}*\n"
                 . "• Total Tagihan: *Rp {$nom}*\n\n"
                 . "Mohon melakukan pembayaran sebelum tanggal jatuh tempo agar layanan internet tetap aktif tanpa terisolir otomatis.\n"
                 . "Cek detail & QRIS pembayaran di:\n{portal_url}/cek_tagihan.php?q={$kode_q}\n\n"
                 . "Terima kasih.\n*D.N.A_NETWORK by MSP_NET*";
            kirimWA($conn, $p['no_wa'], $psn, $cfg['url_qris'] ?? '');
            $sent_log[$key_remind] = date('H:i:s');
        }
    }

    // 2. Auto-Isolir ke Winbox MikroTik + Kirim WA Isolir jika sudah lewat jatuh tempo (diff_days < 0)
    if ($diff_days < 0 && $p['status'] === 'aktif') {
        mysqli_query($conn, "UPDATE pelanggan SET status='isolir' WHERE id=$pid");
        $rid_q = (int)($p['router_id'] ?? 0);
        $rt = ($rid_q > 0)
            ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM routers WHERE id=$rid_q"))
            : mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM routers ORDER BY id ASC LIMIT 1"));
        $u_ppp = trim((string)($p['pppoe_user'] ?? ''));
        if ($rt && ($p['tipe_layanan'] ?? '') === 'pppoe' && $u_ppp !== '') {
            $api = new RouterosAPI();
            if ($api->connect($rt['ip_address'], $rt['username'], $rt['password'], (int)($rt['port'] ?: 8728))) {
                $secs = $api->comm('/ppp/secret/print');
                $secs[] = '!re';
                $cid = ''; $cnm = ''; $sid = '';
                foreach ($secs as $l) {
                    if ($l === '!re') {
                        if ($cid !== '' && strcasecmp(trim($cnm), $u_ppp) === 0) { $sid = $cid; break; }
                        $cid = ''; $cnm = '';
                    } elseif (strpos($l, '=.id=') === 0) $cid = substr($l, 5);
                    elseif (strpos($l, '=name=') === 0) $cnm = substr($l, 6);
                }
                if ($sid !== '') $api->comm('/ppp/secret/set', ['.id' => $sid, 'profile' => 'ISOLIR']);

                $acts = $api->comm('/ppp/active/print');
                $acts[] = '!re';
                $aid = ''; $anm = '';
                foreach ($acts as $l) {
                    if ($l === '!re') {
                        if ($aid !== '' && strcasecmp(trim($anm), $u_ppp) === 0) $api->comm('/ppp/active/remove', ['.id' => $aid]);
                        $aid = ''; $anm = '';
                    } elseif (strpos($l, '=.id=') === 0) $aid = substr($l, 5);
                    elseif (strpos($l, '=name=') === 0) $anm = substr($l, 6);
                }
                $api->disconnect();
            }
        }
        if (!empty($p['no_wa'])) {
            $psn_iso = "⚠️ *PEMBERITAHUAN ISOLIR OTOMATIS*\n"
                     . "Yth. Bpk/Ibu *{$p['nama']}* (ID: *" . ($p['kode_pel'] ?: $pid) . "*),\n\n"
                     . "Layanan internet Wi-Fi Anda saat ini *TERISOLIR OTOMATIS* karena melewati tanggal jatuh tempo (*{$jt_fmt}*) untuk tagihan *{$inv}* sebesar *Rp {$nom}*.\n\n"
                     . "Layanan akan langsung aktif kembali otomatis setelah pembayaran diterima.\n"
                     . "Cek detail tagihan & QRIS di:\n{portal_url}/cek_tagihan.php?q={$kode_q}\n\n"
                     . "Terima kasih.\n*D.N.A_NETWORK by MSP_NET*";
            kirimWA($conn, $p['no_wa'], $psn_iso, $cfg['url_qris'] ?? '');
        }
    }
}

file_put_contents($log_file, json_encode($sent_log));
