<?php
require_once __DIR__ . "/core/config.php";
$cfg = [];
$qc = mysqli_query($conn, "SELECT * FROM pengaturan");
while ($rc = mysqli_fetch_assoc($qc)) $cfg[$rc['kunci']] = $rc['nilai'];

require_once __DIR__ . '/core/mikrotik.php';
$default_brand = $cfg['nama_usaha'] ?? 'D.N.A_NETWORK';
$default_dns   = !empty($cfg['dns_hotspot']) ? $cfg['dns_hotspot'] : 'http://hotspot.login';

$lokal_paket = [];
$qpk = mysqli_query($conn, "SELECT * FROM paket");
if ($qpk) {
    while ($rp = mysqli_fetch_assoc($qpk)) {
        $nm = $rp['nama_paket'] ?? ($rp['nama'] ?? '');
        if ($nm !== '') $lokal_paket[$nm] = $rp;
    }
}

$routers_data = [];
$qr_all = mysqli_query($conn, "SELECT * FROM routers ORDER BY id ASC");
if ($qr_all) {
    while ($rt = mysqli_fetch_assoc($qr_all)) {
        $rid = (int)$rt['id'];
        $r_brand = !empty($rt['nama_nas']) ? $rt['nama_nas'] : $default_brand;
        $r_dns   = $default_dns;
        $r_profs = [];

        $api_r = new RouterosAPI();
        $api_r->timeout = 2;
        if ($api_r->connect($rt['ip_address'], $rt['username'], $rt['password'], (int)($rt['port'] ?: 8728))) {
            foreach ($api_r->comm('/ip/hotspot/profile/print') as $l) {
                if (strpos($l, '=dns-name=') === 0) {
                    $vd = trim(substr($l, 10));
                    if ($vd !== '') { $r_dns = $vd; break; }
                }
            }
            $uprof = $api_r->comm('/ip/hotspot/user/profile/print');
            $uprof[] = '!re';
            $curp = [];
            foreach ($uprof as $l) {
                if ($l === '!re') {
                    if (!empty($curp['name'])) $r_profs[$curp['name']] = $curp;
                    $curp = [];
                } elseif (strpos($l, '=') === 0) {
                    $p = strpos($l, '=', 1);
                    if ($p !== false) $curp[substr($l, 1, $p - 1)] = substr($l, $p + 1);
                }
            }
            $api_r->disconnect();
        }
        if (strpos($r_dns, 'http') !== 0) $r_dns = 'http://' . $r_dns;
        $routers_data[$rid] = ['brand' => $r_brand, 'dns' => $r_dns, 'profiles' => $r_profs];
    }
}

function fmtDurasiMT($s) {
    $s = trim((string)$s);
    if ($s === '' || $s === '0s') return '';
    if (preg_match('/^(\d+)w$/i', $s, $m)) return ($m * 7) . ' Hari';
    if (preg_match('/^(\d+)d$/i', $s, $m)) return $m . ' Hari';
    if (preg_match('/^(\d+)h$/i', $s, $m)) return $m . ' Jam';
    if (preg_match('/^(\d+)m$/i', $s, $m)) return $m . ' Menit';
    if (preg_match('/^(\d+)d(\d+)h$/i', $s, $m)) return $m . ' Hari ' . $m . ' Jam';
    return $s;
}


$mode = $_GET['mode'] ?? 'semua';
$kode = trim($_GET['kode'] ?? '');
$prof = trim($_GET['prof'] ?? '');

$list = [];
if ($kode !== '') {
    $sk = mysqli_real_escape_string($conn, $kode);
    $qv = mysqli_query($conn, "SELECT * FROM voucher WHERE kode='$sk' LIMIT 1");
    while ($r = mysqli_fetch_assoc($qv)) $list[] = $r;
} elseif ($prof !== '') {
    $sp = mysqli_real_escape_string($conn, $prof);
    $qv = mysqli_query($conn, "SELECT * FROM voucher WHERE profil='$sp' ORDER BY id DESC LIMIT 200");
    while ($r = mysqli_fetch_assoc($qv)) $list[] = $r;
} elseif ($mode == 'baru') {
    $qv = mysqli_query($conn, "SELECT * FROM voucher WHERE sudah_cetak=0 ORDER BY id ASC LIMIT 200");
    while ($r = mysqli_fetch_assoc($qv)) $list[] = $r;
    if (empty($list)) {
        $qv = mysqli_query($conn, "SELECT * FROM voucher ORDER BY id DESC LIMIT 40");
        while ($r = mysqli_fetch_assoc($qv)) $list[] = $r;
    }
    mysqli_query($conn, "UPDATE voucher SET sudah_cetak=1 WHERE sudah_cetak=0");
} else {
    $qv = mysqli_query($conn, "SELECT * FROM voucher ORDER BY id DESC LIMIT 200");
    while ($r = mysqli_fetch_assoc($qv)) $list[] = $r;
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Cetak Kartu Voucher - <?= htmlspecialchars($nama_wifi) ?></title>

<style>
  @page { size: A4 portrait; margin: 6mm; }
  * { box-sizing: border-box; margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; }
  body { background: #fff; color: #000; }
  .no-print { padding: 10px; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; text-align: center; margin-bottom: 8px; }
  .btn-p { background: #0284c7; color: #fff; border: none; padding: 8px 16px; border-radius: 5px; font-weight: bold; cursor: pointer; font-size: 13px; }
  .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; width: 100%; }
  .v-card { border: 1.5px solid #222; display: flex; align-items: stretch; height: 76px; page-break-inside: avoid; background: #fff; }
  .v-price { writing-mode: vertical-rl; transform: rotate(180deg); text-align: center; font-weight: 800; font-size: 11px; padding: 3px 2px; border-left: 1px solid #444; background: #f8fafc; white-space: nowrap; }
  .v-body { flex: 1; padding: 3px 5px; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; }
  .v-title { font-size: 10px; font-weight: 700; color: #111; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .v-code { font-size: 15px; font-weight: 900; text-align: center; letter-spacing: 0.5px; color: #000; margin: 1px 0; }
  .v-foot { font-size: 8px; color: #222; line-height: 1.2; }
  .v-qr { width: 58px; padding: 3px 3px 1px 0; display: flex; flex-direction: column; align-items: center; justify-content: space-between; }
  .qr-box { width: 50px; height: 50px; }
  .qr-box svg, .qr-box img { width: 50px !important; height: 50px !important; }
  .v-num { font-size: 7.5px; font-weight: 700; align-self: flex-end; color: #333; }
  @media print { .no-print { display: none; } }
</style>
</head>
<body>
<div class="no-print">
  <button class="btn-p" onclick="window.print()">Cetak / Simpan PDF (A4 - 4 Kolom)</button>
  <span style="font-size:12px;margin-left:10px">Total Siap Cetak: <b><?= count($list) ?> Voucher</b></span>
</div>
<div class="grid">
<?php $no = 1; foreach ($list as $v):
  $v_rid = (int)($v['router_id'] ?? 1);
  $r_inf = $routers_data[$v_rid] ?? (reset($routers_data) ?: ['brand' => $default_brand, 'dns' => $default_dns, 'profiles' => []]);

  $brand_tampil = $r_inf['brand'];
  $dns_tampil   = $r_inf['dns'];
  $prof_v       = $v['profil'] ?? '';
  $aktif_tampil = $v['masa_aktif'] ?? '';
  $harga_tampil = (float)($v['harga'] ?? 0);

  if (isset($r_inf['profiles'][$prof_v])) {
      $mp = $r_inf['profiles'][$prof_v];
      $st_mt = $mp['session-timeout'] ?? '';
      if ($st_mt === '' && !empty($mp['on-login']) && preg_match('/\b(\d+[wdhm])\b/i', $mp['on-login'], $mm)) $st_mt = $mm;
      $fmt_st = fmtDurasiMT($st_mt);
      if ($fmt_st !== '') $aktif_tampil = $fmt_st;
      if ($harga_tampil <= 0 && !empty($mp['on-login']) && preg_match('/,(\d{3,7}),/', $mp['on-login'], $mh)) $harga_tampil = (float)$mh;
  }

  if (isset($lokal_paket[$prof_v])) {
      if ($harga_tampil <= 0 && !empty($lokal_paket[$prof_v]['harga'])) $harga_tampil = (float)$lokal_paket[$prof_v]['harga'];
      if ($aktif_tampil === '' && !empty($lokal_paket[$prof_v]['masa_aktif'])) $aktif_tampil = $lokal_paket[$prof_v]['masa_aktif'];
  }

  $login_url = $dns_tampil . '/login?username=' . urlencode($v['kode']) . '&password=' . urlencode($v['kode']);
?>
  <div class="v-card">
    <div class="v-price">Rp <?= number_format($harga_tampil, 0, ',', '.') ?></div>
    <div class="v-body">
      <div class="v-title"><?= htmlspecialchars($brand_tampil) ?></div>
      <div class="v-code"><?= htmlspecialchars($v['kode']) ?></div>
      <div class="v-foot">
        Aktif:<?= htmlspecialchars($aktif_tampil) ?><br>
        Login: <?= htmlspecialchars($dns_tampil) ?>
      </div>
    </div>
    <div class="v-qr"><div class="qr-box"><?= shell_exec("qrencode -t SVG -m 0 -s 2 " . escapeshellarg($login_url)) ?></div><div class="v-num">[<?= $no++ ?>]</div></div>
  </div>
<?php endforeach; ?>

</div>
<script>
document.querySelectorAll('.qr-box').forEach(function(el){
  if (typeof QRCode !== 'undefined') {
    new QRCode(el, { text: el.getAttribute('data-url'), width: 50, height: 50, correctLevel: QRCode.CorrectLevel.L });
  }
});
</script>
</body>
</html>
