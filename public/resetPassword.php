<?php
// URL tương thích với đường dẫn public được mô tả trong yêu cầu.
$_GET['token'] = $_GET['token'] ?? '';
require dirname(__DIR__) . '/resetPassword.php';
