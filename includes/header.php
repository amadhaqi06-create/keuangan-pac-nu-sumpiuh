<?php
declare(strict_types=1);

/**
 * Header Layout Bersama (Sidebar + Topbar)
 * Variabel opsional sebelum include:
 *   $pageTitle    (string)
 *   $pageSubtitle (string)
 *   $extraHead    (string)
 */

$__user = current_user();
$__settings = get_settings();
$__logoUrl = get_logo_url();
$__pageTitle = $pageTitle ?? 'Dashboard Keuangan';
$__pageSubtitle = $pageSubtitle ?? $__settings['org_name'];
$__flashes = get_flashes();
$__initials = strtoupper(mb_substr($__user['full_name'] ?? 'U', 0, 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($__pageTitle) ?> — <?= e($__settings['org_short_name']) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-nu-pac.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
    <?= $extraHead ?? '' ?>
</head>
<body>
<div class="app-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <aside class="sidebar" id="sidebar" aria-label="Menu Navigasi">
        <div class="sidebar-brand">
            <img src="<?= e($__logoUrl) ?>" alt="Logo PAC NU Sumpiuh">
            <div class="sidebar-brand-text">
                <div class="sidebar-brand-title"><?= e($__settings['org_short_name']) ?></div>
                <div class="sidebar-brand-sub">Keuangan Organisasi</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menu Utama</div>
            <a href="<?= e(base_url('index.php')) ?>" class="nav-link <?= active_nav('index.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                <span>Dashboard</span>
            </a>

            <a href="<?= e(base_url('transaksi.php')) ?>" class="nav-link <?= active_nav('transaksi.php', 'transaksi_form.php', 'transaksi_detail.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                <span>Transaksi Kas</span>
            </a>

            <?php if (is_bendahara()): ?>
            <a href="<?= e(base_url('transaksi_form.php')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                <span>Catat Transaksi</span>
            </a>
            <?php endif; ?>

            <a href="<?= e(base_url('kategori.php')) ?>" class="nav-link <?= active_nav('kategori.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                <span>Kategori</span>
            </a>

            <div class="nav-section-label">Pelaporan</div>
            <a href="<?= e(base_url('laporan.php')) ?>" class="nav-link <?= active_nav('laporan.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                <span>Laporan LPJ</span>
            </a>

            <div class="nav-section-label">Pengaturan</div>
            <a href="<?= e(base_url('profil.php')) ?>" class="nav-link <?= active_nav('profil.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>Profil &amp; Tanda Tangan</span>
            </a>

            <?php if (is_bendahara()): ?>
            <a href="<?= e(base_url('pengguna.php')) ?>" class="nav-link <?= active_nav('pengguna.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Kelola Pengguna</span>
            </a>
            <a href="<?= e(base_url('pengaturan.php')) ?>" class="nav-link <?= active_nav('pengaturan.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span>Kop &amp; Pengaturan</span>
            </a>
            <a href="<?= e(base_url('log_aktivitas.php')) ?>" class="nav-link <?= active_nav('log_aktivitas.php') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                <span>Log Aktivitas</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-role-pill">
                <?= e(is_bendahara() ? 'Akses Penuh • Bendahara' : 'Mode Pantau • Ketua') ?>
            </div>
            <div><?= e($__settings['org_period']) ?></div>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <div class="page-title-wrap">
                    <h1 class="page-title"><?= e($__pageTitle) ?></h1>
                    <div class="page-subtitle"><?= e($__pageSubtitle) ?></div>
                </div>
            </div>

            <div class="topbar-right">
                <div class="topbar-date"><?= e(tanggal_indo(date('Y-m-d'))) ?></div>

                <div class="user-menu">
                    <button type="button" class="user-menu-btn" id="userMenuBtn" aria-haspopup="true">
                        <span class="user-avatar"><?= e($__initials) ?></span>
                        <span class="user-meta">
                            <span class="user-meta-name" style="display:block;"><?= e($__user['full_name'] ?? '') ?></span>
                            <span class="user-meta-role" style="display:block;"><?= e(label_role($__user['role'] ?? '')) ?></span>
                        </span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>

                    <div class="user-dropdown" id="userDropdown">
                        <a href="<?= e(base_url('profil.php')) ?>" class="dropdown-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            Profil &amp; Tanda Tangan
                        </a>
                        <?php if (is_bendahara()): ?>
                        <a href="<?= e(base_url('pengaturan.php')) ?>" class="dropdown-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.22 4.22l2.12 2.12M17.66 17.66l2.12 2.12M2 12h3M19 12h3"/></svg>
                            Pengaturan Organisasi
                        </a>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <form action="<?= e(base_url('logout.php')) ?>" method="post" style="margin:0;">
                            <?= csrf_field() ?>
                            <button type="submit" class="dropdown-item danger">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                Keluar (Logout)
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php foreach ($__flashes as $__f): ?>
                <?php
                    $fType = in_array($__f['type'], ['success', 'error', 'warning', 'info'], true) ? $__f['type'] : 'info';
                ?>
                <div class="alert alert-<?= e($fType) ?>" role="alert">
                    <div><?= e($__f['message']) ?></div>
                    <button type="button" class="alert-close" aria-label="Tutup">&times;</button>
                </div>
            <?php endforeach; ?>
