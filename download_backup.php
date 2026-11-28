<?php
require_once __DIR__ . '/core/config.php';
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'owner') {
    http_response_code(403);
    die("Akses ditolak.");
}
$fname = "Backup_DNA_Billing_" . date('Ymd_Hi') . ".sql";
header("Content-Type: application/sql");
header("Content-Disposition: attachment; filename=\"$fname\"");
passthru("mysqldump -u dna_admin -pDnaBilling2026 dna_billing");
