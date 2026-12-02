<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$name = basename((string) ($_GET['file'] ?? ''));
$path = exports_dir() . '/' . $name;

if (!preg_match('/^[a-z_]+_[A-Za-z0-9_]+\.csv$/', $name) || !is_file($path)) {
    fatal_page('Not found', 'That export does not exist.', 404);
}

audit(admin_actor($admin), 'export_downloaded', $name);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
