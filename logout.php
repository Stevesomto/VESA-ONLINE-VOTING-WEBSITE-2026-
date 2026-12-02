<?php
require __DIR__ . '/includes/bootstrap.php';

$toAdmin = isset($_SESSION['admin']) && !isset($_SESSION['voter']) || post('admin') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logout_everything();
    flash('success', 'You have been logged out safely.');
}

redirect($toAdmin ? 'admin.php' : 'index.php');
