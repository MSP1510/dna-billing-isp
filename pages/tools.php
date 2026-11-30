<?php cekAkses(['owner']);
if (isset($_POST['req_pair'])) {
    $ph = preg_replace("/\D/", "", trim($_POST['pair_phone'] ?? ''));
    if (strpos($ph, '0') === 0) $ph = '62' . substr($ph, 1);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode(['api_key' => $cfg['wa_api_key'] ?? 'dna-secret-key', 'action' => 'pair', 'phone' => $ph]),
            'timeout' => 25,
            'ignore_errors' => true
        ]
    ]);
    $raw = @file_get_contents('http://127.0.0.1:3001', false, $ctx);
    $res = json_decode((string)$raw, true);
    if (!empty($res['code'])) {
        echo "<div class=\x27card\x27 style=\x27border-left:4px solid #27ae60;background:#ecfdf5;text-align:center\x27><div style=\x27font-size:12px;color:#065f46;font-weight:700\x27>Masukkan Kode Pairing ini di WhatsApp HP (Perangkat Tertaut &rarr; Tautkan dengan nomor telepon):</div><div style=\x27font-size:28px;font-weight:900;letter-spacing:4px;color:#065f46;margin:8px 0\x27>{$res[\x27code\x27]}</div></div>";
    } else {
        $em = htmlspecialchars($res['msg'] ?? ($raw ?: 'Tidak ada respon dari port 3001'));
        echo "<div class=\x27card\x27 style=\x27border-left:4px solid #e74c3c;background:#fef2f2;color:#991b1b\x27><b>Gagal:</b> $em</div>";
    }
}
if (isset($_POST['logout_wa'])) {
    $ch = curl_init("http://127.0.0");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => json_encode(["api_key" => $cfg["wa_api_key"] ?? "dna-secret-key", "action" => "logout"]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5
    ]);
    @curl_exec($ch);
    @curl_close($ch);
    for ($i = 0; $i < 10; $i++) {
        usleep(400000);
        if (file_exists("/tmp/dna_wa.json")) {
            $j = @json_decode(@file_get_contents("/tmp/dna_wa.json"), true);
            if (!empty($j["qr"])) break;
        }
    }
    echo "<script>location.href=\x27?page=tools\x27;</script>"; exit;
}
$wa_raw = @file_get_contents('/tmp/dna_wa.json');
$wa_st = $wa_raw ? json_decode($wa_raw, true) : ['status'=>'Menunggu service WA...','qr'=>''];
?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:16px">
  <div class="card">
    <h4>1. Tautkan Nomor WhatsApp Penagihan</h4>
    <p style="margin:8px 0;font-size:13px">Status Gateway: <b style="color:<?= ($wa_st['status']=='TERHUBUNG')?'#00a65a':'#f39c12' ?>"><?= $wa_st['status'] ?></b></p>
    <?php if(!empty($wa_st['qr'])): ?>
      <div style="text-align:center;background:#f8fafc;padding:12px;border-radius:8px;margin:10px 0">
        <img src="<?= $wa_st['qr'] ?>" style="width:220px;height:220px"><br>
        <small>WhatsApp HP &rarr; <b>Perangkat Tertaut</b> &rarr; Scan QR di atas</small>
      </div>
    <?php elseif($wa_st['status']=='TERHUBUNG'): ?>
      <div style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;font-size:13px">Nomor WhatsApp Anda sudah terhubung!</div>
    <?php endif; ?>
    <form method="POST" style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
  <input name="pair_phone" placeholder="Atau Nomor WA (62812...)" style="flex:1;min-width:160px" required>
  <button type="submit" name="req_pair" class="btn btn-g">Minta Kode Pairing</button>
</form>
<form method="POST" style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px">
  <a href="?page=tools" class="btn">Refresh QR Code</a>
  <button type="submit" name="logout_wa" onclick="return confirm('Putuskan tautan nomor WhatsApp saat ini dan buat QR Code baru?')" class="btn btn-r">Logout / Ganti Nomor WA</button>
</form>
  </div>
  <div class="card">
    <h4>2. Template Bank, E-Wallet & Foto QRIS</h4>
    <form method="POST" enctype="multipart/form-data" style="margin-top:10px">
      <label style="font-size:12px;font-weight:700">Nomor WhatsApp CS (Portal Pelanggan & Invoice):</label>
<input name="no_cs" value="<?= htmlspecialchars($cfg['no_cs']??'0895 6307 20504') ?>" placeholder="Contoh: 0812 3456 7890" style="width:100%;margin-bottom:8px">
<label style="font-size:12px;font-weight:700">Rekening Bank ({bank}):</label>
      <input name="bank" value="<?= htmlspecialchars($cfg['info_bank']??'') ?>" style="width:100%;margin-bottom:8px">
      <label style="font-size:12px;font-weight:700">Akun E-Wallet ({ewallet}):</label>
      <input name="ewal" value="<?= htmlspecialchars($cfg['info_ewallet']??'') ?>" style="width:100%;margin-bottom:8px">
      <label style="font-size:12px;font-weight:700;color:#0284c7">Upload Foto QRIS:</label>
      <input type="file" name="foto_qris" accept="image/*" style="width:100%;margin-bottom:6px">
      <input name="qris" value="<?= htmlspecialchars($cfg['url_qris']??'') ?>" style="width:100%;margin-bottom:8px">
      <?php if(!empty($cfg['url_qris'])): ?>
        <div style="text-align:center;margin-bottom:8px"><img src="<?= htmlspecialchars($cfg['url_qris']) ?>" style="max-height:110px;border-radius:4px"></div>
      <?php endif; ?>
      <label style="font-size:12px;font-weight:700">Endpoint WA Lokal & API Key:</label>
      <input name="ep" value="<?= htmlspecialchars($cfg['wa_endpoint']) ?>" style="width:65%">
      <input name="ky" value="<?= htmlspecialchars($cfg['wa_api_key']) ?>" style="width:30%">
      <br><br><button name="save_pay" class="btn btn-g">Simpan Pengaturan</button>
    </form>
  </div>
</div>
<?php
if (isset($_POST['save_bg'])) {
    if (!empty($_POST['b64_pc'])) {
        $d1 = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_pc']));
        if ($d1) file_put_contents('/var/www/html/assets/bg_pc.jpg', $d1);
    }
    if (!empty($_POST['b64_hp'])) {
        $d2 = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_hp']));
        if ($d2) file_put_contents('/var/www/html/assets/bg_hp.jpg', $d2);
    }
    echo "<div class='card' style='border-left:4px solid #00a65a'>Background Login diperbarui!</div>";
}
if (isset($_POST['save_ico']) && !empty($_POST['b64_ico'])) {
    $raw = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $_POST['b64_ico']));
    $im = @imagecreatefromstring($raw);
    if ($im) {
        $sizes = array(192, 512);
        foreach ($sizes as $sz) {
            $dst = imagecreatetruecolor($sz, $sz);
            imagecopyresampled($dst, $im, 0, 0, 0, 0, $sz, $sz, imagesx($im), imagesy($im));
            imagepng($dst, "/var/www/html/assets/icon-$sz.png");
            imagedestroy($dst);
        }
        imagedestroy($im);
        echo "<div class='card' style='border-left:4px solid #00a65a'>Logo Ikon Aplikasi Android diperbarui!</div>";
    }
}
?>
<div class="card" style="margin-top:16px">
  <h4>3. Ganti Background Halaman Login (PC & HP)</h4>
  <form method="POST" style="margin-top:10px">
    <input type="hidden" name="b64_pc" id="b64_pc">
    <input type="hidden" name="b64_hp" id="b64_hp">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:10px">
      <div><small><b>1. PC Landscape:</b></small><br><input type="file" accept="image/*" onchange="prosesImg(this,'b64_pc','st_pc',1440,0.85)"><div id="st_pc" style="font-size:11px;color:#00a65a"></div></div>
      <div><small><b>2. HP Portrait:</b></small><br><input type="file" accept="image/*" onchange="prosesImg(this,'b64_hp','st_hp',1080,0.85)"><div id="st_hp" style="font-size:11px;color:#00a65a"></div></div>
    </div>
    <button name="save_bg" class="btn btn-g">Simpan Background Login</button>
  </form>
</div>

<div class="card" style="margin-top:16px">
  <h4>4. Ganti Logo Ikon Aplikasi Android (Home Screen)</h4>
  <form method="POST" style="margin-top:10px">
    <input type="hidden" name="b64_ico" id="b64_ico">
    <input type="file" accept="image/*" onchange="prosesIco(this)" style="margin-bottom:8px">
    <div id="st_ico" style="font-size:11px;color:#00a65a;margin-bottom:8px"></div>
    <img src="assets/icon-192.png?v=<?= time() ?>" style="width:72px;height:72px;border-radius:16px;border:1px solid #cbd5e1;display:block;margin-bottom:10px">
    <button name="save_ico" class="btn btn-g">Simpan Logo Ikon Aplikasi</button>
  </form>
</div>

<script>
function prosesImg(inp, tid, lid, maxW, q){
  const f = inp.files.item(0); if(!f) return;
  const r = new FileReader();
  r.onload = function(e){
    const img = new Image();
    img.onload = function(){
      const c = document.createElement("canvas");
      const sc = img.width > maxW ? maxW / img.width : 1;
      c.width = img.width * sc; c.height = img.height * sc;
      c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
      document.getElementById(tid).value = c.toDataURL("image/jpeg", q);
      document.getElementById(lid).innerText = "Gambar siap disimpan!";
    };
    img.src = e.target.result;
  };
  r.readAsDataURL(f);
}
function prosesIco(inp){
  const f = inp.files.item(0); if(!f) return;
  const r = new FileReader();
  r.onload = function(e){
    const img = new Image();
    img.onload = function(){
      const c = document.createElement("canvas"); c.width = 512; c.height = 512;
      const minS = Math.min(img.width, img.height);
      c.getContext("2d").drawImage(img, (img.width-minS)/2, (img.height-minS)/2, minS, minS, 0, 0, 512, 512);
      document.getElementById("b64_ico").value = c.toDataURL("image/png");
      document.getElementById("st_ico").innerText = "Logo 512x512 siap disimpan!";
    };
    img.src = e.target.result;
  };
  r.readAsDataURL(f);
}
</script>

<?php if (($wa_st['status'] ?? '') !== 'TERHUBUNG' && empty($wa_st['qr'])): ?><script>setTimeout(function(){ location.reload(); }, 2500);</script><?php endif; ?>
