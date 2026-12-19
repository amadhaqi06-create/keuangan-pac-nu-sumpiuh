<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (!is_post()) {
    redirect('index.php');
}

require_csrf();
logout_user(true);
start_secure_session();
set_flash('success', 'Anda telah berhasil keluar dari sistem.');
redirect('login.php');
