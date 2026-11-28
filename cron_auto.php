<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/mikrotik.php';

function mtTimeSec($str) {
    $str = trim((string)$str);
    if ($str === '' || $str === '0s' || $str === '00:00:00') return 0;
    if (strpos($str, ':') !== false && !preg_match('/[wdhms]/', $str)) {
        $p = explode(':', $str);
        if (count($p) === 3) return ((int)$p * 3600) + ((int)$p * 60) + (int)$p;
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

$today = date('Y-m-d');
$qr = mysqli_query($conn, "SELECT * FROM routers");
$deletedVouchers = 0;
$isolatedUsers = 0;

if ($qr) {
    while ($rt = mysqli_fetch_assoc($qr)) {
        $rid = (int)$rt['id'];
        $API = new RouterosAPI();
        if (!$API->connect($rt['ip_address'], $rt['username'], $rt['password'], (int)($rt['port'] ?: 8728))) {
            echo "[" . date('Y-m-d H:i:s') . "] Gagal terhubung ke MikroTik {$rt['nama_nas']}.\n";
            continue;
        }

        $hsUsers = $API->comm('/ip/hotspot/user/print');
        $hsUsers[] = '!re';
        $cur = [];
        foreach ($hsUsers as $l) {
            if ($l === '!re') {
                if (!empty($cur['name']) && $cur['name'] !== 'default-trial') {
                    $uname = $cur['name'];
                    $limitUptime = isset($cur['limit-uptime']) ? mtTimeSec($cur['limit-uptime']) : 0;
                    $usedUptime  = isset($cur['uptime']) ? mtTimeSec($cur['uptime']) : 0;

                    if ($limitUptime > 0 && $usedUptime >= $limitUptime) {
                        $actRaw = $API->comm('/ip/hotspot/active/print', ['?user' => $uname]);
                        $actRaw[] = '!re';
                        $aid = '';
                        foreach ($actRaw as $al) {
                            if ($al === '!re') {
                                if ($aid !== '') $API->comm('/ip/hotspot/active/remove', ['.id' => $aid]);
                                $aid = '';
                            } elseif (strpos($al, '=.id=') === 0) {
                                $aid = substr($al, 5);
                            }
                        }
                        if (!empty($cur['.id'])) {
                            $API->comm('/ip/hotspot/user/remove', ['.id' => $cur['.id']]);
                        }
                        $safeUname = mysqli_real_escape_string($conn, $uname);
                        mysqli_query($conn, "DELETE FROM radcheck WHERE username = '$safeUname'");
                        mysqli_query($conn, "DELETE FROM radreply WHERE username = '$safeUname'");
                        mysqli_query($conn, "DELETE FROM radusergroup WHERE username = '$safeUname'");
                        mysqli_query($conn, "DELETE FROM voucher WHERE kode = '$safeUname'");
                        $deletedVouchers++;
                    }
                }
                $cur = [];
            } elseif (strpos($l, '=') === 0) {
                $p = strpos($l, '=', 1);
                if ($p !== false) $cur[substr($l, 1, $p - 1)] = substr($l, $p + 1);
            }
        }

        $qTempo = mysqli_query($conn, "SELECT p.* FROM pelanggan p WHERE p.router_id = $rid AND p.status = 'aktif' AND p.tipe_layanan = 'pppoe' AND p.jatuh_tempo IS NOT NULL AND p.jatuh_tempo < '$today' AND p.id IN (SELECT pelanggan_id FROM tagihan WHERE status = 'belum_bayar')");
        if ($qTempo) {
            while ($p = mysqli_fetch_assoc($qTempo)) {
                $pppoeUser = $p['pppoe_user'];
                if (empty($pppoeUser)) continue;

                $secRaw = $API->comm('/ppp/secret/print', ['?name' => $pppoeUser]);
                foreach ($secRaw as $sl) {
                    if (strpos($sl, '=.id=') === 0) {
                        $API->comm('/ppp/secret/set', ['.id' => substr($sl, 5), 'profile' => 'ISOLIR']);
                    }
                }

                $actRaw = $API->comm('/ppp/active/print', ['?name' => $pppoeUser]);
                foreach ($actRaw as $al) {
                    if (strpos($al, '=.id=') === 0) {
                        $API->comm('/ppp/active/remove', ['.id' => substr($al, 5)]);
                    }
                }

                mysqli_query($conn, "UPDATE pelanggan SET status = 'isolir' WHERE id = " . (int)$p['id']);
                $isolatedUsers++;
            }
        }

        $API->disconnect();
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Selesai. Voucher dihapus: $deletedVouchers | Pelanggan isolir: $isolatedUsers\n";
