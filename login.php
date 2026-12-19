<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in() && current_user() !== null) {
    redirect('index.php');
}

$settings = get_settings();
$logoUrl = get_logo_url();
$error = '';
$usernameVal = '';

if (is_post()) {
    if (!verify_csrf()) {
        $error = 'Token keamanan formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $usernameVal = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $res = attempt_login($usernameVal, $password);
        if ($res['ok']) {
            set_flash('success', 'Selamat datang, ' . $res['user']['full_name'] . ' (' . label_role($res['user']['role']) . ').');
            redirect('index.php');
        }
        $error = $res['error'];
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e($settings['org_name']) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-nu-pac.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body>
<div class="login-page">
    <section class="login-hero">
        <div>
            <div class="login-hero-brand">
                <img src="<?= e($logoUrl) ?>" alt="Logo PAC NU Sumpiuh">
                <div>
                    <div class="login-hero-org">Nahdlatul Ulama</div>
                    <div style="font-size:15px;font-weight:700;color:#fff;"><?= e($settings['org_short_name']) ?></div>
                </div>
            </div>

            <h1 class="login-hero-title">Sistem Pencatatan Keuangan<br><?= e($settings['org_name']) ?></h1>
            <p class="login-hero-desc">
                Platform pengelolaan kas organisasi yang transparan, tertib administrasi, dan akuntabel untuk pencatatan pemasukan, pengeluaran, arsip bukti transaksi, serta penyusunan Laporan Pertanggungjawaban (LPJ).
            </p>

            <ul class="login-features">
                <li><span class="dot">✓</span> Pencatatan kas masuk &amp; keluar dengan nomor kuitansi otomatis</li>
                <li><span class="dot">✓</span> Arsip bukti transaksi aman (JPG, PNG, WEBP, PDF)</li>
                <li><span class="dot">✓</span> Perhitungan saldo otomatis &amp; laporan LPJ per periode</li>
                <li><span class="dot">✓</span> Cetak laporan A4 berkop organisasi &amp; ekspor CSV Excel</li>
                <li><span class="dot">✓</span> Tanda tangan digital Ketua &amp; Bendahara terintegrasi</li>
            </ul>
        </div>

        <div class="login-hero-foot">
            <?= e($settings['org_period']) ?> &bull; <?= e($settings['org_city']) ?>, Kabupaten Banyumas
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <h2>Masuk ke Sistem</h2>
            <p class="lead">Silakan gunakan akun <strong>Bendahara</strong> atau <strong>Ketua</strong> Anda.</p>

            <?php foreach ($flashes as $f): ?>
                <?php $fType = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info'; ?>
                <div class="alert alert-<?= e($fType) ?>">
                    <div><?= e($f['message']) ?></div>
                </div>
            <?php endforeach; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(base_url('login.php')) ?>" autocomplete="on">
                <?= csrf_field() ?>

                <div class="form-group" style="margin-bottom:14px;">
                    <label for="username" class="form-label">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        value="<?= e($usernameVal) ?>"
                        placeholder="Masukkan username"
                        required
                        autofocus
                        autocomplete="username"
                    >
                </div>

                <div class="form-group" style="margin-bottom:16px;">
                    <label for="password" class="form-label">Password</label>
                    <div class="password-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Masukkan password"
                            required
                            autocomplete="current-password"
                            style="padding-right:40px;"
                        >
                        <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary login-submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                    Login ke Dashboard
                </button>
            </form>

            <div class="login-note">
                <strong>Catatan Keamanan:</strong> Akses sistem dibatasi hanya untuk pengurus berwenang. Percobaan login gagal berulang akan dikunci sementara selama <?= (int) LOGIN_LOCK_MINUTES ?> menit.
            </div>
        </div>
    </section>
</div>
<script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
</body>
</html>
