<?php
$mid_raw = @file_get_contents('/etc/machine-id') ?: php_uname('n');
$hwid = 'DNA-' . strtoupper(implode('-', str_split(substr(hash('sha256', trim($mid_raw)), 0, 12), 4)));
$valid_key = strtoupper(implode('-', str_split(substr(hash_hmac('sha256', $hwid, 'MSP_NET_DNA_BILLING_2026_LOCK'), 0, 16), 4)));
$lic_file = '/var/www/html/core/.dna_license.key';
$saved_key = trim((string)@file_get_contents($lic_file));

if ($saved_key !== $valid_key) {
    $act_err = '';
    if (isset($_POST['aktivasi_stb'])) {
        $in_key = strtoupper(trim($_POST['kode_aktivasi'] ?? ''));
        $u_own  = mysqli_real_escape_string($conn, trim($_POST['own_user'] ?? ''));
        $p_own  = mysqli_real_escape_string($conn, trim($_POST['own_pass'] ?? ''));
        if ($in_key !== $valid_key) {
            $act_err = 'Kode Aktivasi tidak valid untuk Hardware ID perangkat ini!';
        } elseif ($u_own === '' || $p_own === '') {
            $act_err = 'Username dan Password Owner baru wajib diisi!';
        } else {
            @file_put_contents($lic_file, $valid_key);
            $chk_u = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users LIMIT 1"));
            if (!$chk_u) {
                mysqli_query($conn, "INSERT INTO users (username, password, nama, role, status) VALUES ('$u_own', '$p_own', 'Owner', 'owner', 'aktif')");
            }
            header("Location: index.php"); exit;
        }
    }
    $wa_txt = urlencode("Halo Pengembang D.N.A_Billing (MSP_NET), mohon aktivasi lisensi perangkat saya:\n\nphp /root/keygen_dna.php " . $hwid);
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Aktivasi Lisensi - D.N.A_Billing</title><style>body{font-family:sans-serif;background:#0f172a;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:16px}.box{background:#fff;max-width:420px;width:100%;padding:24px;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.3)}h3{margin:0 0 8px;color:#0f172a}.hwid{background:#f1f5f9;border:1px dashed #64748b;padding:12px;text-align:center;font-size:18px;font-weight:800;letter-spacing:2px;border-radius:8px;margin:12px 0;color:#0284c7}.btn-wa{display:block;text-align:center;background:#0284c7;color:#fff;padding:10px;border-radius:6px;text-decoration:none;font-weight:700;margin-bottom:14px;font-size:13px}input{width:100%;padding:10px;margin:6px 0 12px;border:1px solid #cbd5e1;border-radius:6px;box-sizing:border-box}button{width:100%;padding:11px;background:#16a34a;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer}.err{background:#fef2f2;color:#991b1b;padding:10px;border-radius:6px;margin-bottom:10px;font-size:13px}.ft{text-align:center;font-size:11px;color:#64748b;margin-top:14px}</style></head><body><div class="box"><h3>🔒 Aktivasi Lisensi Perangkat</h3><p style="font-size:13px;color:#475569">Aplikasi ini dilindungi lisensi per-perangkat. Kirimkan <b>Hardware ID</b> di bawah ini kepada pengembang (<b>D.N.A_NETWORK by MSP_NET</b>) untuk mendapatkan Kode Aktivasi.</p><div class="hwid">' . htmlspecialchars($hwid) . '</div><a href="https://wa.me' . $wa_txt . '" target="_blank" class="btn-wa">💬 Minta Kode Aktivasi via WhatsApp (0895-6307-20504)</a>';
    if ($act_err !== '') echo '<div class="err">' . htmlspecialchars($act_err) . '</div>';
    echo '<form method="POST"><label style="font-size:12px;font-weight:700">Kode Aktivasi dari Pengembang:</label><input name="kode_aktivasi" placeholder="XXXX-XXXX-XXXX-XXXX" required><label style="font-size:12px;font-weight:700">Buat Username Owner:</label><input name="own_user" placeholder="Username login Anda" required><label style="font-size:12px;font-weight:700">Buat Password Owner:</label><input type="password" name="own_pass" placeholder="Password login Anda" required><button type="submit" name="aktivasi_stb">Aktifkan Aplikasi Sekarang</button></form><div class="ft">Copyright &copy; D.N.A_NETWORK by MSP_NET</div></div></body></html>';
    exit;
}
