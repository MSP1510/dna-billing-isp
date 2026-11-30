<?php cekAkses(['owner']);
$wa_base = 'http://127.0.0.1' . ':3001';

if (isset($_POST['req_pair'])) {
    $ph = preg_replace('/\D/', '', trim($_POST['pair_phone'] ?? ''));
    if (strpos($ph, '0') === 0) $ph = '62' . substr($ph, 1);
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['api_key' => $cfg['wa_api_key'] ?? 'dna-secret-key', 'action' => 'pair', 'phone' => $ph]), 'timeout' => 25, 'ignore_errors' => true]]);
    $raw = @file_get_contents($wa_base, false, $ctx);
    $res = json_decode((string)$raw, true);
    if (!empty($res['code'])) {
        $kc = htmlspecialchars($res['code']);
        echo "<div class='card' style='border-left:4px solid #27ae60;background:#ecfdf5;text-align:center'><div style='font-size:12px;color:#065f46;font-weight:700'>Masukkan Kode Pairing ini di WhatsApp HP (Perangkat Tertaut &rarr; Tautkan dengan nomor telepon):</div><div style='font-size:28px;font-weight:900;letter-spacing:4px;color:#065f46;margin:8px 0'>$kc</div></div>";
    } else {
        $em = htmlspecialchars($res['msg'] ?? ($raw ?: 'Tidak ada respon dari gateway WA'));
        echo "<div class='card' style='border-left:4px solid #e74c3c;background:#fef2f2;color:#991b1b'><b>Gagal:</b> $em</div>";
    }
}

if (isset($_POST['logout_wa'])) {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['api_key' => $cfg['wa_api_key'] ?? 'dna-secret-key', 'action' => 'logout']), 'timeout' => 10, 'ignore_errors' => true]]);
    @file_get_contents($wa_base, false, $ctx);
    for ($i = 0; $i < 10; $i++) { usleep(400000); $j = @json_decode(@file_get_contents('/tmp/dna_wa.json'), true); if (!empty($j['qr'])) break; }
    echo "<script>location.href='?page=tools';</script>"; exit;
}
if (isset($_POST['save_pay'])) {
    $nb = mysqli_real_escape_string($conn, trim($_POST['no_cs'] ?? ''));
    $bk = mysqli_real_escape_string($conn, trim($_POST['bank'] ?? ''));
    $ew = mysqli_real_escape_string($conn, trim($_POST['ewallet'] ?? ''));
    $qr = mysqli_real_escape_string($conn, trim($_POST['qris'] ?? ''));
    $ep = mysqli_real_escape_string($conn, trim($_POST['ep'] ?? ($wa_base . '/send-message')));
    $ky = mysqli_real_escape_string($conn, trim($_POST['ky'] ?? 'dna-secret-key'));
    if (!empty($_FILES['foto_qris']['tmp_name'])) {
        @mkdir('/var/www/html/uploads', 0775, true);
        $fn = 'qris_' . time() . '.' . (strtolower(pathinfo($_FILES['foto_qris']['name'], PATHINFO_EXTENSION)) ?: 'png');
        if (move_uploaded_file($_FILES['foto_qris']['tmp_name'], '/var/www/html/uploads/' . $fn)) {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $qr = mysqli_real_escape_string($conn, $proto . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1') . '/uploads/' . $fn);
        }
    }
    mysqli_query($conn, "UPDATE pengaturan SET no_cs='$nb', info_bank='$bk', info_ewallet='$ew', url_qris='$qr', wa_endpoint='$ep', wa_api_key='$ky'");
    echo "<script>location.href='?page=tools&saved=1';</script>"; exit;
}
if (isset($_POST['save_bg'])) {
    if (!empty($_POST['b64_pc'])) { $d1 = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_pc'])); if ($d1) file_put_contents('/var/www/html/assets/bg_pc.jpg', $d1); }
    if (!empty($_POST['b64_hp'])) { $d2 = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_hp'])); if ($d2) file_put_contents('/var/www/html/assets/bg_hp.jpg', $d2); }
    echo "<div class='card' style='border-left:4px solid #00a65a'>✅ Background Login diperbarui!</div>";
}
if (isset($_POST['save_ico']) && !empty($_POST['b64_ico'])) {
    $im = @imagecreatefromstring(base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_ico'])));
    if ($im) { foreach (array(192, 512) as $sz) { $dst = imagecreatetruecolor($sz, $sz); imagecopyresampled($dst, $im, 0, 0, 0, 0, $sz, $sz, imagesx($im), imagesy($im)); imagepng($dst, "/var/www/html/assets/icon-$sz.png"); imagedestroy($dst); } imagedestroy($im); echo "<div class='card' style='border-left:4px solid #00a65a'>✅ Logo Ikon Aplikasi diperbarui!</div>"; }
}
if (isset($_GET['saved'])) echo "<div class='card' style='border-left:4px solid #27ae60;background:#ecfdf5;color:#065f46;font-weight:700'>✅ Pengaturan berhasil disimpan!</div>";
$wa_raw = @file_get_contents('/tmp/dna_wa.json');
$wa_st = $wa_raw ? json_decode($wa_raw, true) : ['status' => 'Menunggu service WA...', 'qr' => ''];
?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
  <div class="card">
    <h4>1. Tautkan Nomor WhatsApp Penagihan</h4>
    <p style="margin:8px 0;font-size:13px">Status Gateway: <b style="color:<?= ($wa_st['status']??'')=='TERHUBUNG'?'#00a65a':'#f39c12' ?>"><?= htmlspecialchars($wa_st['status'] ?? 'Menunggu...') ?></b></p>
    <?php if (!empty($wa_st['qr'])): ?><div style="text-align:center;background:#f8fafc;padding:12px;border-radius:8px;margin:10px 0"><img src="<?= htmlspecialchars($wa_st['qr']) ?>" style="width:210px;height:210px"><br><small>WhatsApp HP &rarr; <b>Perangkat Tertaut</b> &rarr; Scan QR di atas</small></div><?php elseif (($wa_st['status'] ?? '') == 'TERHUBUNG'): ?><div style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;font-size:13px;margin-bottom:10px">✅ Nomor WhatsApp Anda sudah terhubung dan siap mengirim tagihan otomatis!</div><?php endif; ?>
    <form method="POST" style="margin-top:10px;display:flex;gap:6px;flex-wrap:wrap"><input name="pair_phone" placeholder="Atau Nomor WA (62812...)" style="flex:1;min-width:150px;box-sizing:border-box" required><button type="submit" name="req_pair" class="btn btn-g">Minta Kode Pairing</button></form>
    <form method="POST" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px"><a href="?page=tools" class="btn btn-b">Refresh QR Code</a><button type="submit" name="logout_wa" onclick="return confirm('Putuskan tautan nomor WhatsApp saat ini dan buat QR Code baru?')" class="btn btn-r">Logout / Ganti Nomor WA</button></form>
  </div>
  <div class="card">
    <h4>2. Template Bank, E-Wallet & Foto QRIS</h4>
    <form method="POST" enctype="multipart/form-data" style="margin-top:10px">
      <label style="font-size:12px;font-weight:700">Nomor WhatsApp CS (Portal Pelanggan & Invoice):</label>
      <input name="no_cs" value="<?= htmlspecialchars($cfg['no_cs'] ?? '') ?>" placeholder="Contoh: 0812 3456 7890" style="width:100%;box-sizing:border-box;margin-bottom:8px">
      <label style="font-size:12px;font-weight:700">Rekening Bank ({bank}):</label>
      <input name="bank" value="<?= htmlspecialchars($cfg['info_bank'] ?? '') ?>" style="width:100%;box-sizing:border-box;margin-bottom:8px">
      <label style="font-size:12px;font-weight:700">Akun E-Wallet ({ewallet}):</label>
      <input name="ewallet" value="<?= htmlspecialchars($cfg['info_ewallet'] ?? '') ?>" style="width:100%;box-sizing:border-box;margin-bottom:8px">
      <label style="font-size:12px;font-weight:700;color:#0284c7">Upload Foto QRIS:</label>
      <input type="file" name="foto_qris" accept="image/*" style="width:100%;margin-bottom:6px">
      <input name="qris" value="<?= htmlspecialchars($cfg['url_qris'] ?? '') ?>" style="width:100%;box-sizing:border-box;margin-bottom:8px">
      <?php if (!empty($cfg['url_qris'])): ?><div style="text-align:center;margin-bottom:8px"><img src="<?= htmlspecialchars($cfg['url_qris']) ?>" style="max-height:110px;border-radius:4px"></div><?php endif; ?>
      <label style="font-size:12px;font-weight:700">Endpoint WA Lokal & API Key:</label><br>
      <input name="ep" value="<?= htmlspecialchars($cfg['wa_endpoint'] ?? '') ?>" style="width:64%;box-sizing:border-box">
      <input name="ky" value="<?= htmlspecialchars($cfg['wa_api_key'] ?? '') ?>" style="width:33%;box-sizing:border-box"><br><br>
      <button type="submit" name="save_pay" class="btn btn-g">Simpan Pengaturan</button>
    </form>
  </div>
</div>
<div class="card" style="margin-top:16px"><h4>3. Ganti Background Halaman Login (PC & HP)</h4><form method="POST" style="margin-top:10px"><input type="hidden" name="b64_pc" id="b64_pc"><input type="hidden" name="b64_hp" id="b64_hp"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:10px"><div><small><b>PC Landscape:</b></small><br><input type="file" accept="image/*" onchange="prosesImg(this,'b64_pc','st_pc',1440,0.85)"><div id="st_pc" style="font-size:11px;color:#00a65a"></div></div><div><small><b>HP Portrait:</b></small><br><input type="file" accept="image/*" onchange="prosesImg(this,'b64_hp','st_hp',1080,0.85)"><div id="st_hp" style="font-size:11px;color:#00a65a"></div></div></div><button name="save_bg" class="btn btn-g">Simpan Background Login</button></form></div>
<div class="card" style="margin-top:16px"><h4>4. Ganti Logo Ikon Aplikasi Android (Home Screen)</h4><form method="POST" style="margin-top:10px"><input type="hidden" name="b64_ico" id="b64_ico"><input type="file" accept="image/*" onchange="prosesIco(this)" style="margin-bottom:8px"><div id="st_ico" style="font-size:11px;color:#00a65a;margin-bottom:8px"></div><img src="assets/icon-192.png?v=<?= time() ?>" style="width:72px;height:72px;border-radius:16px;border:1px solid #cbd5e1;display:block;margin-bottom:10px"><button name="save_ico" class="btn btn-g">Simpan Logo Ikon Aplikasi</button></form></div>
<script>
function prosesImg(inp,tid,lid,maxW,q){const f=inp.files;if(!f)return;const r=new FileReader();r.onload=function(e){const img=new Image();img.onload=function(){const c=document.createElement('canvas');const sc=img.width>maxW?maxW/img.width:1;c.width=img.width*sc;c.height=img.height*sc;c.getContext('2d').drawImage(img,0,0,c.width,c.height);document.getElementById(tid).value=c.toDataURL('image/jpeg',q);document.getElementById(lid).innerText='Gambar siap disimpan!';};img.src=e.target.result;};r.readAsDataURL(f);}
function prosesIco(inp){const f=inp.files;if(!f)return;const r=new FileReader();r.onload=function(e){const img=new Image();img.onload=function(){const c=document.createElement('canvas');c.width=512;c.height=512;const minS=Math.min(img.width,img.height);c.getContext('2d').drawImage(img,(img.width-minS)/2,(img.height-minS)/2,minS,minS,0,0,512,512);document.getElementById('b64_ico').value=c.toDataURL('image/png');document.getElementById('st_ico').innerText='Logo 512x512 siap disimpan!';};img.src=e.target.result;};r.readAsDataURL(f);}
</script>
<?php if (($wa_st['status'] ?? '') !== 'TERHUBUNG' && empty($wa_st['qr']) && strpos($wa_st['status'] ?? '', 'Kode Pairing') === false): ?><script>setTimeout(function(){ location.reload(); }, 2500);</script><?php endif; ?>
