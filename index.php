<?php
require_once __DIR__ . '/bootstrap.php';
if (current_user()) {
    require_login();
    redirect(user_home());
}
redirect('explore.php');
