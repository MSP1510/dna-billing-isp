<?php cekAkses(['owner','admin']);
$bln_ini = date('m-Y');

function formatPesanWA($tpl, $d) {
    $rep = [
        '{nama}' => $d['nama'] ?? '',
        '{id_pel}' => $d['kode_pel'] ?? '-',
        '{invoice}' => $d['no_invoice'] ?? '',
        '{periode}' => $d['bulan_tahun'] ?? '',
        '{nominal}' => number_format($d['jumlah'] ?? 0),
        '{jatuh_tempo}' => $d['jatuh_tempo'] ?? '-',
        '{metode}' => $d['metode_bayar'] ?? 'Tunai',
        '{portal_url}' => (!empty($_SERVER['HTTP_HOST']) ? (((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off')?'https':'http').'://'.$_SERVER['HTTP_HOST']) : 'http://ostddns.us:13725')
    ];
    return str_replace(array_keys($rep), array_values($rep), $tpl);
}

if (isset($_POST['simpan_bc_wa'])) {
    $jdl = mysqli_real_escape_string($conn, $_POST['judul_bc'] ?? 'Pengumuman');
    $tgt = mysqli_real_escape_string($conn, $_POST['target_tipe']);
    $oid = ($tgt == 'odp' && !empty($_POST['odp_id'])) ? (int)$_POST['odp_id'] : "NULL";
    $psn = mysqli_real_escape_string($conn, $_POST['pesan_bc']);
    $mode = $_POST['waktu_kirim'] ?? 'sekarang';
    $jdw = ($mode == 'jadwal' && !empty($_POST['jadwal_kirim'])) ? date('Y-m-d H:i:s', strtotime($_POST['jadwal_kirim'])) : date('Y-m-d H:i:s');
    mysqli_query($conn, "INSERT INTO wa_jadwal (judul, target_tipe, odp_id, pesan, jadwal_kirim) VALUES ('$jdl','$tgt',$oid,'$psn','$jdw')");
    if ($mode == 'sekarang') {
        if (file_exists('/var/www/html/cron_wa_jadwal.php')) include '/var/www/html/cron_wa_jadwal.php';
        echo "<div class='card' style='border-left:5px solid #00a65a;background:#f0fdf4'><b>Broadcast WA Berhasil Dikirim!</b></div>";
    } else {
        echo "<div class='card' style='border-left:5px solid #0284c7;background:#f0f9ff'><b>Jadwal Broadcast Tersimpan!</b> Kirim otomatis pada <b>$jdw</b>.</div>";
    }
}

if (isset($_GET['del_bc'])) {
    mysqli_query($conn, "DELETE FROM wa_jadwal WHERE id=".(int)$_GET['del_bc']);
    echo "<script>location.href='?page=tagihan&rid=$f_rid';</script>"; exit;
}

if (isset($_POST['bayar_lunas'])) {
    $id_t = (int)$_POST['id_t'];
    $mtd  = mysqli_real_escape_string($conn, $_POST['metode'] ?? 'Tunai / Cash');
    $adm  = mysqli_real_escape_string($conn, $_SESSION['nama'] ?? 'Admin');
    $tgl  = date('Y-m-d H:i:s');
    $t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT t.*, p.nama, p.no_wa, p.kode_pel, p.jatuh_tempo FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE t.id=$id_t"));
    if ($t && $t['status'] !== 'lunas') {
        mysqli_query($conn, "UPDATE tagihan SET status='lunas', metode_bayar='$mtd', tgl_bayar='$tgl', admin_name='$adm' WHERE id=$id_t");
    mysqli_query($conn, "UPDATE pelanggan p JOIN tagihan t ON p.id=t.pelanggan_id SET p.status='aktif', p.tgl_perpanjang=NOW(), p.jatuh_tempo=IF(p.jatuh_tempo IS NOT NULL AND p.jatuh_tempo != '0000-00-00', DATE_ADD(GREATEST(p.jatuh_tempo, CURDATE()), INTERVAL 1 MONTH), DATE_ADD(CURDATE(), INTERVAL 1 MONTH)) WHERE t.id=$id_t");
        $ket_kas = mysqli_real_escape_string($conn, "Pembayaran Invoice {$t['no_invoice']} ({$t['nama']})");
        mysqli_query($conn, "INSERT INTO keuangan (tipe, kategori, jumlah, keterangan, tanggal) VALUES ('masuk', 'Tagihan Internet', '{$t['jumlah']}', '$ket_kas', '".date('Y-m-d')."')");
        if (isset($_POST['kirim_struk']) && !empty($t['no_wa'])) {
            $t['metode_bayar'] = $mtd;
            kirimWA($conn, $t['no_wa'], formatPesanWA($cfg['tpl_lunas'], $t));
        }
        echo "<div class='card' style='border-left:4px solid #00a65a;background:#f0fdf4'>Invoice <b>{$t['no_invoice']}</b> ({$t['nama']}) berhasil dilunasi!</div>";
    }
}

if (isset($_POST['gen_massal'])) {
    $w_gen = ($f_rid > 0) ? " AND p.router_id=$f_rid" : "";
    $qp = mysqli_query($conn, "SELECT p.*, pk.harga FROM pelanggan p LEFT JOIN paket pk ON p.paket_id=pk.id WHERE p.status!='disable' $w_gen");
    $cnt = 0;
    while($p = mysqli_fetch_assoc($qp)) {
        $cek = mysqli_num_rows(mysqli_query($conn, "SELECT id FROM tagihan WHERE pelanggan_id=$p[id] AND bulan_tahun='$bln_ini'"));
        if ($cek == 0) {
            $inv = "INV-".date('Ym')."-".($p['kode_pel'] ?: $p['id']);
            $hrg = (float)($p['harga'] ?? 0);
            mysqli_query($conn, "INSERT INTO tagihan (no_invoice,pelanggan_id,bulan_tahun,jumlah) VALUES ('$inv','$p[id]','$bln_ini',$hrg)");
            $cnt++;
        }
    }
    echo "<div class='card' style='border-left:4px solid #00a65a'>Berhasil menerbitkan <b>$cnt invoice baru</b> periode <b>$bln_ini</b>!</div>";
}

if (isset($_POST['gen_manual'])) {
    $pid = (int)($_POST['pelanggan_id'] ?? 0);
    $per = mysqli_real_escape_string($conn, trim($_POST['periode_manual'] ?? $bln_ini));
    $hrg = (float)($_POST['nominal_manual'] ?? 0);
    if ($pid > 0 && $hrg > 0) {
        $p = mysqli_fetch_assoc(mysqli_query($conn, "SELECT p.*, pk.harga FROM pelanggan p LEFT JOIN paket pk ON p.paket_id=pk.id WHERE p.id=$pid"));
        if ($p) {
            $inv = "INV-".date('Ymd')."-".($p['kode_pel'] ?: $p['id'])."-".rand(10,99);
            mysqli_query($conn, "INSERT INTO tagihan (no_invoice,pelanggan_id,bulan_tahun,jumlah) VALUES ('$inv',$pid,'$per',$hrg)");
            $msg_extra = "";
            if (isset($_POST['kirim_wa_manual']) && !empty($p['no_wa'])) {
                $d_wa = array_merge($p, ['no_invoice'=>$inv, 'bulan_tahun'=>$per, 'jumlah'=>$hrg]);
                kirimWA($conn, $p['no_wa'], formatPesanWA($cfg['tpl_tagihan'], $d_wa));
                $msg_extra = " & WA terkirim ke <b>{$p['no_wa']}</b>";
            }
            echo "<div class='card' style='border-left:4px solid #00a65a;background:#f0fdf4'>Invoice manual <b>$inv</b> ({$p['nama']} - Rp ".number_format($hrg).") dibuat$msg_extra!</div>";
        }
    }
}
if (isset($_GET['kirim_pdf_wa'])) {
    require_once __DIR__ . '/../cetak_invoice_pdf.php';
    $tid = (int)$_GET['kirim_pdf_wa'];
    $rtg = mysqli_fetch_assoc(mysqli_query($conn, "SELECT t.*, p.no_wa FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE t.id=$tid"));
    if ($rtg) {
        $pdf_inf = buatPdfInvoiceLunas($conn, $rtg['pelanggan_id'], $tid);
        if ($pdf_inf && !empty($rtg['no_wa'])) {
            $psn = "*BUKTI PEMBAYARAN LUNAS*\nYth. Bpk/Ibu *{$pdf_inf['nama']}*,\nTerlampir bukti *PDF Invoice Lunas* (No: *{$pdf_inf['no_inv']}*) sebesar *Rp {$pdf_inf['nominal']}*. Terima kasih.";
            kirimWA($conn, $rtg['no_wa'], $psn, $pdf_inf['url']);
            echo "<div class='card' style='border-left:4px solid #00a65a'>PDF Invoice Lunas <b>{$pdf_inf['nama']}</b> dikirim ke WA!</div>";
        }
    }
}

if (isset($_GET['wa'])) {
    $id_t = (int)$_GET['wa'];
    $t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT t.*, p.nama, p.no_wa, p.kode_pel, p.jatuh_tempo FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE t.id=$id_t"));
    if ($t) {
        $tpl = ($t['status']=='lunas') ? $cfg['tpl_lunas'] : $cfg['tpl_tagihan'];
        $res = kirimWA($conn, $t['no_wa'], formatPesanWA($tpl, $t));
        echo "<div class='card' style='border-left:4px solid #0284c7'>Notifikasi WA ke <b>$t[nama]</b> ($t[no_wa]) diproses. Respon: <code>$res</code></div>";
    }
}

if (isset($_GET['wa_blast']) || isset($_POST['wa_blast_custom'])) {
    $mode_blast = $_POST['mode_blast'] ?? ($_GET['wa_blast'] ?? 'all');
    $w_b = "t.status='belum_bayar' " . ($f_rid>0 ? "AND p.router_id=$f_rid" : "");
    if ($mode_blast == 'jatuh_tempo') {
        $w_b .= " AND p.jatuh_tempo IS NOT NULL AND p.jatuh_tempo <= '".date('Y-m-d')."'";
    } elseif ($mode_blast == 'terpilih' && !empty($_POST['pilih_inv'])) {
        $ids = implode(',', array_map('intval', $_POST['pilih_inv']));
        $w_b = "t.id IN ($ids)";
    }
    $q = mysqli_query($conn, "SELECT t.*, p.nama, p.no_wa, p.kode_pel, p.jatuh_tempo FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE $w_b");
    $cnt_wa = 0;
    while($t = mysqli_fetch_assoc($q)) {
        if (!empty($t['no_wa'])) { kirimWA($conn, $t['no_wa'], formatPesanWA($cfg['tpl_tagihan'], $t)); $cnt_wa++; }
    }
    echo "<div class='card' style='border-left:4px solid #00a65a;background:#f0fdf4'><b>Penagihan Massal Selesai!</b> Sebanyak <b>$cnt_wa pesan tagihan WA</b> dikirim.</div>";
}

if (isset($_POST['kirim_info_jaringan'])) {
    $jenis = $_POST['jenis_info']; $target = $_POST['target_pel']; $ket = trim($_POST['ket_gangguan']);
    $tpl_use = ($jenis == 'gangguan') ? $cfg['tpl_gangguan'] : $cfg['tpl_normal'];
    $w_pel = ($target == 'all') ? "WHERE status!='disable'" : "WHERE id=".(int)$target;
    $qp = mysqli_query($conn, "SELECT * FROM pelanggan $w_pel"); $cnt = 0;
    while($p = mysqli_fetch_assoc($qp)) {
        $msg = str_replace('{ket_gangguan}', $ket, formatPesanWA($tpl_use, $p));
        kirimWA($conn, $p['no_wa'], $msg); $cnt++;
    }
    echo "<div class='card' style='border-left:4px solid #0284c7'>Pemberitahuan <b>".strtoupper($jenis)."</b> dikirim ke <b>$cnt pelanggan</b>!</div>";
}

if (isset($_POST['save_tpl']) && $role == 'owner') {
    $t1 = mysqli_real_escape_string($conn, $_POST['t1']); $t2 = mysqli_real_escape_string($conn, $_POST['t2']);
    $t3 = mysqli_real_escape_string($conn, $_POST['t3']); $t4 = mysqli_real_escape_string($conn, $_POST['t4']);
    mysqli_query($conn, "UPDATE pengaturan SET tpl_tagihan='$t1', tpl_lunas='$t2', tpl_gangguan='$t3', tpl_normal='$t4' WHERE id=1");
    echo "<script>location.href='?page=tagihan&rid=$f_rid';</script>"; exit;
}

if (isset($_GET['del_inv']) && $role == 'owner') {
    mysqli_query($conn, "DELETE FROM tagihan WHERE id=".(int)$_GET['del_inv']);
    echo "<script>location.href='?page=tagihan&rid=$f_rid';</script>"; exit;
}

$flt = $_GET['flt'] ?? 'all';
$tot_blm = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(jumlah) as t, COUNT(t.id) as c FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE t.status='belum_bayar' ".($f_rid>0?"AND p.router_id=$f_rid":"")));
$tot_lns = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(jumlah) as t, COUNT(t.id) as c FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id WHERE t.status='lunas' ".($f_rid>0?"AND p.router_id=$f_rid":"")));
?>
<div class="tiles">
  <div class="tile t-yellow"><h2>Rp <?= number_format($tot_blm['t']??0) ?></h2><p>Belum Bayar (<?= $tot_blm['c']??0 ?> Invoice)</p></div>
  <div class="tile t-green"><h2>Rp <?= number_format($tot_lns['t']??0) ?></h2><p>Sudah Lunas (<?= $tot_lns['c']??0 ?> Invoice)</p></div>
</div>

<div class="card" style="border-left:4px solid #00a65a">
  <h4>Penagihan Billing Massal & Manual (WhatsApp)</h4>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:10px">
    <div style="background:#f8fafc;padding:12px;border-radius:8px;border:1px solid #e2e8f0">
      <b style="font-size:12px;color:#0284c7;display:block;margin-bottom:8px">1. PENAGIHAN & GENERATE MASSAL</b>
      <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>" style="display:flex;flex-wrap:wrap;gap:6px">
        <button name="gen_massal" class="btn" onclick="return confirm('Terbitkan tagihan bulanan massal periode <?= $bln_ini ?>?')">+ Generate Massal (<?= $bln_ini ?>)</button>
        <button name="wa_blast_custom" value="1" onclick="this.form.mode_blast.value='all';return confirm('Kirim tagihan WA ke SEMUA pelanggan belum bayar?')" class="btn btn-g">Blast WA Semua Belum Bayar</button>
        <button name="wa_blast_custom" value="1" onclick="this.form.mode_blast.value='jatuh_tempo';return confirm('Kirim tagihan WA ke pelanggan JATUH TEMPO?')" class="btn btn-w">Blast WA Jatuh Tempo</button>
        <input type="hidden" name="mode_blast" value="all">
      </form>
    </div>
    <div style="background:#f8fafc;padding:12px;border-radius:8px;border:1px solid #e2e8f0">
      <b style="font-size:12px;color:#0284c7;display:block;margin-bottom:8px">2. BUAT TAGIHAN MANUAL SATUAN</b>
      <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
        <select name="pelanggan_id" id="selPelManual" onchange="setNominalManual()" required style="flex:1;min-width:160px">
          <option value="">-- Pilih Pelanggan --</option>
          <?php
          $w_pm = ($f_rid>0) ? "WHERE p.router_id=$f_rid" : "";
          $qpm = mysqli_query($conn, "SELECT p.id, p.nama, p.kode_pel, pk.harga FROM pelanggan p LEFT JOIN paket pk ON p.paket_id=pk.id $w_pm ORDER BY p.nama ASC");
          while($pm = mysqli_fetch_assoc($qpm)) echo "<option value='{$pm['id']}' data-harga='".(float)($pm['harga']??0)."'>{$pm['nama']} (".($pm['kode_pel']?:'ID:'.$pm['id']).")</option>";
          ?>
        </select>
        <input type="text" name="periode_manual" value="<?= $bln_ini ?>" placeholder="Periode" style="width:100px" required>
        <input type="number" name="nominal_manual" id="inpNomManual" placeholder="Nominal Rp" style="width:115px" required>
        <label style="font-size:11px;display:flex;align-items:center;gap:4px"><input type="checkbox" name="kirim_wa_manual" checked> Kirim WA</label>
        <button name="gen_manual" class="btn btn-g">Buat Tagihan</button>
      </form>
    </div>
  </div>
</div>

<div class="card" style="border-left:4px solid #f39c12">
  <h4>Broadcast Pemberitahuan Gangguan & Perbaikan Selesai</h4>
  <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>" style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px;align-items:center">
    <select name="jenis_info">
      <option value="gangguan">Info Gangguan (Sedang Dikerjakan Teknisi)</option>
      <option value="normal">Info Normal (Perbaikan Selesai)</option>
    </select>
    <select name="target_pel">
      <option value="all">Kirim ke SEMUA Pelanggan Aktif</option>
      <?php $qp=mysqli_query($conn,"SELECT id,nama,no_wa FROM pelanggan ORDER BY nama ASC"); while($pl=mysqli_fetch_assoc($qp)) echo "<option value='$pl[id]'>$pl[nama] ($pl[no_wa])</option>"; ?>
    </select>
    <input name="ket_gangguan" placeholder="Keterangan gangguan (mis: Kabel FO putus / Maintenance OLT)" style="flex:1;min-width:220px">
    <button name="kirim_info_jaringan" onclick="return confirm('Kirim pemberitahuan WhatsApp sekarang?')" class="btn btn-w">Kirim Info WA</button>
  </form>
</div>

<?php if($role == 'owner'): ?>
<div class="card">
  <details style="background:#f8fafc;padding:10px;border-radius:6px;border:1px solid #e2e8f0">
    <summary style="cursor:pointer;font-weight:700;color:#0284c7">Pengaturan Template Pesan WhatsApp (Khusus Owner)</summary>
    <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>" style="margin-top:10px">
      <small>Variabel: <code>{nama} {id_pel} {invoice} {periode} {nominal} {jatuh_tempo} {metode}</code></small><br>
      <label style="font-size:12px;font-weight:700">Template Tagihan Terbit:</label>
      <textarea name="t1" rows="3" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px"><?= htmlspecialchars($cfg['tpl_tagihan']??'') ?></textarea>
      <label style="font-size:12px;font-weight:700;margin-top:6px;display:block">Template Bukti Lunas:</label>
      <textarea name="t2" rows="3" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px"><?= htmlspecialchars($cfg['tpl_lunas']??'') ?></textarea>
      <label style="font-size:12px;font-weight:700;margin-top:6px;display:block;color:#b91c1c">Template Info Gangguan:</label>
      <textarea name="t3" rows="3" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px"><?= htmlspecialchars($cfg['tpl_gangguan']??'') ?></textarea>
      <label style="font-size:12px;font-weight:700;margin-top:6px;display:block;color:#00a65a">Template Info Normal:</label>
      <textarea name="t4" rows="3" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px"><?= htmlspecialchars($cfg['tpl_normal']??'') ?></textarea>
      <button type="submit" name="save_tpl" class="btn btn-g" style="margin-top:8px">Simpan Template WA</button>
    </form>
  </details>
</div>
<?php endif; ?>
<div class="card">
  <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>" id="formBlastTerpilih">
  <input type="hidden" name="mode_blast" value="terpilih">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px">
    <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
      <button type="submit" name="wa_blast_custom" value="1" onclick="return cekTerpilih()" class="btn btn-g">Kirim WA Terpilih (Manual)</button>
      <a href="?page=tagihan&rid=<?= $f_rid ?>&flt=all" class="btn" style="background:#475569">Semua</a>
      <a href="?page=tagihan&rid=<?= $f_rid ?>&flt=belum_bayar" class="btn btn-w">Belum Bayar</a>
      <a href="?page=tagihan&rid=<?= $f_rid ?>&flt=lunas" class="btn btn-g">Lunas</a>
    </div>
    <input type="text" id="cariInv" onkeyup="filterInv()" placeholder="Search invoice / nama..." style="width:200px">
  </div>

  <div style="overflow-x:auto">
  <table id="tblInv">
    <tr>
      <th style="width:30px"><input type="checkbox" onclick="pilihSemuaInv(this)"></th>
      <th>No Invoice</th><th>Pelanggan</th><th>Periode</th><th>Nominal</th><th>Status</th><th>Pembayaran</th><th>PDF Lunas</th><th>Aksi</th>
    </tr>
    <?php
    $w = ($flt == 'all') ? "WHERE t.status!=''" : "WHERE t.status='$flt'";
    $q = mysqli_query($conn, "SELECT t.*, p.nama, p.no_wa, p.kode_pel FROM tagihan t JOIN pelanggan p ON t.pelanggan_id=p.id $w ".($f_rid>0?"AND p.router_id=$f_rid":"")." ORDER BY t.id DESC");
    while($d = mysqli_fetch_assoc($q)):
      $st = $d['status']=='lunas' ? "<span style='background:#00a65a;color:#fff;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700'>LUNAS</span>" : "<span style='background:#dd4b39;color:#fff;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700'>BELUM BAYAR</span>";
    ?>
    <tr>
      <td><input type="checkbox" name="pilih_inv[]" value="<?= $d['id'] ?>" class="chk-inv"></td>
      <td><b><?= $d['no_invoice'] ?></b></td>
      <td><b><?= $d['nama'] ?></b><br><small style="color:#64748b"><?= $d['no_wa'] ?></small></td>
      <td><?= $d['bulan_tahun'] ?></td>
      <td><b>Rp <?= number_format($d['jumlah']) ?></b></td>
      <td><?= $st ?></td>
      <td style="font-size:11px"><?= $d['status']=='lunas' ? "$d[metode_bayar]<br><small>$d[tgl_bayar] ($d[admin_name])</small>" : "-" ?></td>
      <td style="white-space:nowrap"><a href="cetak_invoice_pdf.php?pel_id=<?= $d['pelanggan_id'] ?>&tgh_id=<?= $d['id'] ?>" target="_blank" class="btn" style="padding:3px 7px;font-size:10px">Lihat PDF</a> <a href="?page=tagihan&kirim_pdf_wa=<?= $d['id'] ?>" class="btn btn-g" style="padding:3px 7px;font-size:10px">Kirim PDF WA</a></td>
      <td style="white-space:nowrap">
        <a href="?page=tagihan&rid=<?= $f_rid ?>&wa=<?= $d['id'] ?>" class="btn btn-g" style="padding:4px 8px;font-size:11px">Kirim WA</a>
        <?php if($d['status']=='belum_bayar'): ?>
          <button type="button" onclick="bukaBayar(<?= $d['id'] ?>,'<?= addslashes($d['nama']) ?>','<?= number_format($d['jumlah']) ?>')" class="btn" style="padding:4px 8px;font-size:11px">Bayar</button>
        <?php else: ?>
          <button type="button" onclick="cetakStruk('<?= $d['no_invoice'] ?>','<?= addslashes($d['nama']) ?>','<?= $d['bulan_tahun'] ?>','<?= number_format($d['jumlah']) ?>','<?= $d['metode_bayar'] ?>','<?= $d['tgl_bayar'] ?>')" class="btn btn-w" style="padding:4px 8px;font-size:11px">Struk</button>
        <?php endif; ?>
        <?php if($role=='owner'): ?>
          <a href="?page=tagihan&rid=<?= $f_rid ?>&del_inv=<?= $d['id'] ?>" onclick="return confirm('Hapus invoice ini?')" class="btn btn-r" style="padding:4px 8px;font-size:11px">Hapus</a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endwhile; ?>
  </table>
  </div>
  </form>
</div>
<div id="mdlBayar" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:999;align-items:center;justify-content:center;padding:10px">
  <div style="background:#fff;padding:18px;border-radius:8px;width:100%;max-width:360px">
    <h4>Konfirmasi Pelunasan Tagihan</h4>
    <p id="lblPel" style="margin:8px 0;font-size:13px;color:#475569"></p>
    <form method="POST" action="?page=tagihan&rid=<?= $f_rid ?>">
      <input type="hidden" name="id_t" id="inpIdT">
      <label style="font-size:12px;font-weight:700">Metode Pembayaran:</label>
      <select name="metode" style="width:100%;margin-bottom:10px">
        <option value="Tunai / Cash">Tunai / Cash</option>
        <option value="Transfer Bank">Transfer Bank</option>
        <option value="QRIS / E-Wallet">QRIS / E-Wallet</option>
      </select>
      <label style="font-size:12px;display:flex;align-items:center;gap:6px;margin-bottom:14px">
        <input type="checkbox" name="kirim_struk" checked> Otomatis kirim struk lunas ke WhatsApp
      </label>
      <button name="bayar_lunas" class="btn btn-g">Konfirmasi Lunas</button>
      <button type="button" onclick="document.getElementById('mdlBayar').style.display='none'" class="btn btn-r">Batal</button>
    </form>
  </div>
</div>

<script>
function setNominalManual(){
  const sel = document.getElementById('selPelManual');
  document.getElementById('inpNomManual').value = sel.options[sel.selectedIndex].getAttribute('data-harga') || 0;
}
function pilihSemuaInv(src){
  document.querySelectorAll('.chk-inv').forEach(c => { if(c.closest('tr').style.display !== 'none') c.checked = src.checked; });
}
function cekTerpilih(){
  const jml = document.querySelectorAll('.chk-inv:checked').length;
  if(jml === 0){ alert('Centang minimal 1 tagihan pelanggan terlebih dahulu!'); return false; }
  return confirm('Kirim tagihan WhatsApp manual ke ' + jml + ' pelanggan terpilih?');
}
function bukaBayar(id, nama, nom){
  document.getElementById('inpIdT').value = id;
  document.getElementById('lblPel').innerHTML = 'Pelanggan: <b>'+nama+'</b><br>Total Tagihan: <b>Rp '+nom+'</b>';
  document.getElementById('mdlBayar').style.display = 'flex';
}
function filterInv(){
  let q=document.getElementById('cariInv').value.toLowerCase();
  document.querySelectorAll('#tblInv tr').forEach((r,i)=>{if(i>0)r.style.display=r.innerText.toLowerCase().includes(q)?'':'none';});
}
function cetakStruk(inv, nama, per, nom, mtd, tgl){
  let w = window.open('','','width=320,height=480');
  w.document.write('<pre style="font-family:monospace;font-size:12px;padding:10px">==============================\n       D.N.A_Billing\n D.N.A_NETWORK by MSP_NET\n==============================\nNo Inv  : '+inv+'\nTanggal : '+tgl+'\nPelanggan: '+nama+'\nPeriode : '+per+'\nMetode  : '+mtd+'\n------------------------------\nTOTAL   : Rp '+nom+'\nSTATUS  : LUNAS\n==============================\nTerima kasih atas pembayaran\nAnda. Layanan tetap aktif.\n==============================</pre>');
  w.print();
}
</script>
