<?php
require '/var/www/html/core/config.php';
require '/var/www/html/core/mikrotik.php';

function parseMtRaw($raw) {
    if (!is_array($raw)) return [];
    // Jika sudah berbentuk associative array
    if (isset($raw[0]) && is_array($raw[0])) return $raw;
    $rows = [];
    $cur = null;
    foreach ($raw as $line) {
        if (!is_string($line)) continue;
        if ($line === '!re') {
            if ($cur !== null) $rows[] = $cur;
            $cur = [];
        } elseif ($line === '!done' || $line === '!trap' || $line === '!fatal') {
            if ($cur !== null) { $rows[] = $cur; $cur = null; }
        } elseif ($cur !== null && substr($line, 0, 1) === '=') {
            $pos = strpos($line, '=', 1);
            if ($pos !== false) {
                $k = substr($line, 1, $pos - 1);
                $v = substr($line, $pos + 1);
                $cur[$k] = $v;
            }
        }
    }
    if ($cur !== null) $rows[] = $cur;
    return $rows;
}

function mtTimeToSec($str) {
    $str = trim((string)$str);
    if ($str === '' || $str === '0s' || $str === '00:00:00') return 0;
    if (strpos($str, ':') !== false && !preg_match('/[wdhms]/', $str)) {
        $p = explode(':', $str);
        if (count($p) === 3) return ((int)$p[0] * 3600) + ((int)$p[1] * 60) + (int)$p[2];
    }
    $sec = 0; $buf = '';
    for ($i = 0; $i < strlen($str); $i++) {
        $ch = $str[$i];
        if (ctype_digit($ch)) { $buf .= $ch; }
        else {
            $num = (int)$buf; $buf = '';
            if ($ch === 'w') $sec += $num * 604800;
            elseif ($ch === 'd') $sec += $num * 86400;
            elseif ($ch === 'h') $sec += $num * 3600;
            elseif ($ch === 'm') $sec += $num * 60;
            elseif ($ch === 's') $sec += $num;
        }
    }
    return $sec;
}

function masaAktifToSec($ma) {
    $ma = strtolower(trim((string)$ma));
    $angka = intval($ma);
    if ($angka <= 0) return 0;
    if (strpos($ma, 'minggu') !== false || substr($ma, -1) === 'w') return $angka * 604800;
    if (strpos($ma, 'bulan') !== false || strpos($ma, 'bln') !== false || substr($ma, -2) === 'mo') return $angka * 2592000;
    if (strpos($ma, 'hari') !== false || substr($ma, -1) === 'd') return $angka * 86400;
    if (strpos($ma, 'jam') !== false || substr($ma, -1) === 'h') return $angka * 3600;
    if (strpos($ma, 'menit') !== false || strpos($ma, 'min') !== false || substr($ma, -1) === 'm') return $angka * 60;
    return $angka * 86400;
}

$now_ts = time();
$qr = mysqli_query($conn, "SELECT * FROM routers");
while ($rt = mysqli_fetch_assoc($qr)) {
    $rid = (int)$rt['id'];
    $api = new RouterosAPI();
    if (!$api->connect($rt['ip_address'], $rt['username'], $rt['password'], $rt['port'])) {
        continue;
    }

    $mt_users   = parseMtRaw($api->comm('/ip/hotspot/user/print'));
    $mt_actives = parseMtRaw($api->comm('/ip/hotspot/active/print'));
    $mt_cookies = parseMtRaw($api->comm('/ip/hotspot/cookie/print'));

    $user_map = [];
    foreach ($mt_users as $u) {
        if (isset($u['name'])) $user_map[$u['name']] = $u;
    }

    $active_map = [];
    $active_info = [];
    foreach ($mt_actives as $a) {
        if (isset($a['user']) && isset($a['.id'])) {
            $active_map[$a['user']][] = $a['.id'];
            $active_info[$a['user']] = $a;
        }
    }

    $cookie_map = [];
    foreach ($mt_cookies as $c) {
        if (isset($c['user']) && isset($c['.id'])) $cookie_map[$c['user']][] = $c['.id'];
    }

    // 1. Cek seluruh voucher di database (router ini + voucher yatim yang router_id-nya lama)
    $db_vouchers = [];
    $qv = mysqli_query($conn, "SELECT v.*, MAX(p.durasi_detik) as durasi_detik, MAX(p.masa_aktif) as pkt_ma FROM voucher v LEFT JOIN paket p ON (v.profil = p.nama_paket OR v.profil = p.profile_mikrotik) WHERE v.router_id=$rid OR v.router_id NOT IN (SELECT id FROM routers) GROUP BY v.id");
    while ($v = mysqli_fetch_assoc($qv)) {
        $kode = $v['kode'];
        $vid  = (int)$v['id'];
        $db_vouchers[$kode] = true;

        $mtu = $user_map[$kode] ?? null;
        $act = $active_info[$kode] ?? null;
        $is_online = ($act !== null);

        $up_sec = 0;
        if ($mtu !== null) $up_sec = mtTimeToSec($mtu['uptime'] ?? '0s');
        elseif ($act !== null) $up_sec = mtTimeToSec($act['uptime'] ?? '0s');

        $lim_sec = $mtu ? mtTimeToSec($mtu['limit-uptime'] ?? '0s') : (int)($v['durasi_detik'] ?? 0);
        if ($lim_sec === 0 && (int)($v['durasi_detik'] ?? 0) > 0) $lim_sec = (int)$v['durasi_detik'];

        $ma_sec = masaAktifToSec($v['masa_aktif'] ?? ($v['pkt_ma'] ?? ''));
        $durasi_total = ($lim_sec > 0) ? $lim_sec : (($ma_sec > 0) ? $ma_sec : 86400);

        // Jika voucher baru mulai dipakai (status='stok') -> kunci waktu_mulai & expired_at!
        if (($v['status'] ?? '') === 'stok' && ($up_sec > 0 || $is_online)) {
            $start_ts = $now_ts - $up_sec;
            $exp_ts   = $start_ts + $durasi_total;
            $w_mulai  = date('Y-m-d H:i:s', $start_ts);
            $w_exp    = date('Y-m-d H:i:s', $exp_ts);
            mysqli_query($conn, "UPDATE voucher SET status='terjual', waktu_mulai='$w_mulai', expired_at='$w_exp' WHERE id=$vid");
            mysqli_query($conn, "INSERT INTO keuangan (tipe,kategori,keterangan,jumlah) VALUES ('masuk','Voucher Hotspot','Terpakai Otomatis: $kode ({$v['profil']})',{$v['harga']})");
            $v['status'] = 'terjual';
            $v['expired_at'] = $w_exp;
        }

        // Untuk voucher lama yang sudah 'terjual' tapi belum punya expired_at
        if (($v['status'] ?? '') === 'terjual' && empty($v['expired_at'])) {
            $start_ts = ($up_sec > 0) ? ($now_ts - $up_sec) : ($now_ts - $durasi_total);
            $exp_ts   = $start_ts + $durasi_total;
            $w_mulai  = date('Y-m-d H:i:s', $start_ts);
            $w_exp    = date('Y-m-d H:i:s', $exp_ts);
            mysqli_query($conn, "UPDATE voucher SET waktu_mulai='$w_mulai', expired_at='$w_exp' WHERE id=$vid");
            $v['expired_at'] = $w_exp;
        }

        $expired = false;
        if (!empty($v['expired_at']) && $now_ts >= strtotime($v['expired_at'])) $expired = true;
        if ($lim_sec > 0 && $up_sec >= $lim_sec) $expired = true;
        if ($act !== null && isset($act['session-time-left']) && mtTimeToSec($act['session-time-left']) === 0 && $up_sec > 0) $expired = true;

        if ($expired) {
            if (isset($active_map[$kode])) {
                foreach ($active_map[$kode] as $aid) $api->comm('/ip/hotspot/active/remove', ['.id' => $aid]);
            }
            if (isset($cookie_map[$kode])) {
                foreach ($cookie_map[$kode] as $cid) $api->comm('/ip/hotspot/cookie/remove', ['.id' => $cid]);
            }
            if ($mtu !== null && isset($mtu['.id'])) $api->comm('/ip/hotspot/user/remove', ['.id' => $mtu['.id']]);
            $kd_esc = mysqli_real_escape_string($conn, $kode);
            mysqli_query($conn, "DELETE FROM radcheck WHERE username='$kd_esc'");
            mysqli_query($conn, "DELETE FROM radreply WHERE username='$kd_esc'");
            mysqli_query($conn, "DELETE FROM radusergroup WHERE username='$kd_esc'");
            mysqli_query($conn, "DELETE FROM voucher WHERE id=$vid");
        }
    }

    // 2. Tendang user RADIUS ('R') yatim di Active MikroTik (termasuk wvs962!) yang sudah tidak ada di voucher & radcheck
    foreach ($mt_actives as $a) {
        $uname = $a['user'] ?? '';
        if ($uname === '' || isset($user_map[$uname]) || isset($db_vouchers[$uname])) continue;
        $u_esc = mysqli_real_escape_string($conn, $uname);
        $cek_rad = mysqli_query($conn, "SELECT id FROM radcheck WHERE username='$u_esc' LIMIT 1");
        if ($cek_rad && mysqli_num_rows($cek_rad) === 0) {
            if (isset($a['.id'])) $api->comm('/ip/hotspot/active/remove', ['.id' => $a['.id']]);
            if (isset($cookie_map[$uname])) {
                foreach ($cookie_map[$uname] as $cid) $api->comm('/ip/hotspot/cookie/remove', ['.id' => $cid]);
            }
        }
    }

    // 3. Tendang & hapus user lokal MikroTik yang limit-uptime-nya sudah habis
    foreach ($mt_users as $u) {
        $uname = $u['name'] ?? '';
        if ($uname === '' || $uname === 'default-trial') continue;
        $u_up  = mtTimeToSec($u['uptime'] ?? '0s');
        $u_lim = mtTimeToSec($u['limit-uptime'] ?? '0s');
        if ($u_lim > 0 && $u_up >= $u_lim) {
            if (isset($active_map[$uname])) {
                foreach ($active_map[$uname] as $aid) $api->comm('/ip/hotspot/active/remove', ['.id' => $aid]);
            }
            if (isset($cookie_map[$uname])) {
                foreach ($cookie_map[$uname] as $cid) $api->comm('/ip/hotspot/cookie/remove', ['.id' => $cid]);
            }
            if (isset($u['.id'])) $api->comm('/ip/hotspot/user/remove', ['.id' => $u['.id']]);
        }
    }

    $api->disconnect();
}
