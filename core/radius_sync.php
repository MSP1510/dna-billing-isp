<?php
function syncRadiusUser($conn, $user, $pass, $rate_limit = '') {
    $u = mysqli_real_escape_string($conn, $user);
    $p = mysqli_real_escape_string($conn, $pass);
    mysqli_query($conn, "DELETE FROM radcheck WHERE username='$u'");
    mysqli_query($conn, "DELETE FROM radreply WHERE username='$u'");
    mysqli_query($conn, "INSERT INTO radcheck (username, attribute, op, value) VALUES ('$u', 'Cleartext-Password', ':=', '$p')");
    if (!empty($rate_limit)) {
        $rl = mysqli_real_escape_string($conn, $rate_limit);
        mysqli_query($conn, "INSERT INTO radreply (username, attribute, op, value) VALUES ('$u', 'Mikrotik-Rate-Limit', ':=', '$rl')");
    }
}
function syncRadiusNAS($conn) {
    mysqli_query($conn, "TRUNCATE TABLE nas");
    $q = mysqli_query($conn, "SELECT * FROM routers");
    if ($q) {
        while($r = mysqli_fetch_assoc($q)) {
            $id  = (int)$r['id'];
            $ip  = mysqli_real_escape_string($conn, $r['ip_address']);
            $sec = mysqli_real_escape_string($conn, $r['rad_secret']);
            $nas = mysqli_real_escape_string($conn, $r['nama_nas']);
            mysqli_query($conn, "INSERT INTO nas (nasname, shortname, type, secret, description) VALUES ('$ip', 'NAS-$id', 'other', '$sec', '$nas')");
        }
    }
    @shell_exec("sudo service freeradius reload");
}
