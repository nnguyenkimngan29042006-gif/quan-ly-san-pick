<?php
require_once __DIR__ . '/bootstrap.php';

if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    redirect('setup.php');
}


redirect(current_user() ? 'dashboard.php' : 'login.php');
