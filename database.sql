-- ============================================================================
-- Sistem Pencatatan Keuangan PAC Nahdlatul Ulama Kecamatan Sumpiuh
-- Database Schema & Initial Seed Data (MySQL / MariaDB, PHP 8 + PDO)
-- ============================================================================
-- Cara impor:
-- 1. Buka phpMyAdmin (http://localhost/phpmyadmin)
-- 2. Klik tab "Import", pilih file database.sql ini, lalu klik "Go"
--    (Database `keuangan_pac_nu_sumpiuh` akan dibuat otomatis.)
--
-- Akun awal (WAJIB ganti password setelah login pertama):
--   1. Bendahara : username = bendahara | password = BendaharaNU2026!
--   2. Ketua     : username = ketua     | password = KetuaNU2026!
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `keuangan_pac_nu_sumpiuh`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `keuangan_pac_nu_sumpiuh`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";

-- ----------------------------------------------------------------------------
-- Tabel: users
-- Menyimpan akun Bendahara dan Ketua beserta path tanda tangan digital
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `role` ENUM('bendahara', 'ketua') NOT NULL DEFAULT 'ketua',
  `position_title` VARCHAR(120) NOT NULL DEFAULT '',
  `nia_number` VARCHAR(60) DEFAULT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `signature_path` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: categories
-- Master kategori pemasukan dan pengeluaran
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `type` ENUM('pemasukan', 'pengeluaran') NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_categories_code` (`code`),
  UNIQUE KEY `uk_categories_name_type` (`name`, `type`),
  KEY `idx_categories_type_active` (`type`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: transactions
-- Data transaksi pemasukan & pengeluaran dengan bukti dan nomor kuitansi unik
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_number` VARCHAR(50) NOT NULL,
  `transaction_date` DATE NOT NULL,
  `type` ENUM('pemasukan', 'pengeluaran') NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `counterparty` VARCHAR(150) NOT NULL DEFAULT '',
  `payment_method` ENUM('tunai', 'transfer', 'qris', 'lainnya') NOT NULL DEFAULT 'tunai',
  `amount` DECIMAL(15,2) NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `proof_path` VARCHAR(255) DEFAULT NULL,
  `proof_original_name` VARCHAR(255) DEFAULT NULL,
  `proof_mime` VARCHAR(100) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_transactions_receipt` (`receipt_number`),
  KEY `idx_transactions_date` (`transaction_date`),
  KEY `idx_transactions_type_date` (`type`, `transaction_date`),
  KEY `idx_transactions_category` (`category_id`),
  KEY `idx_transactions_created_by` (`created_by`),
  CONSTRAINT `fk_transactions_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_transactions_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_transactions_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: receipt_sequences
-- Penomoran kuitansi otomatis & atomik per prefix dan bulan (YYYYMM)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `receipt_sequences` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `prefix` VARCHAR(30) NOT NULL,
  `period_ym` CHAR(6) NOT NULL,
  `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_receipt_seq_prefix_ym` (`prefix`, `period_ym`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: settings
-- Profil organisasi, kop surat, saldo awal kas, pejabat, & prefix kuitansi
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: activity_logs
-- Jejak audit aktivitas penting pengguna
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(500) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`),
  KEY `idx_logs_action` (`action`),
  KEY `idx_logs_created_at` (`created_at`),
  CONSTRAINT `fk_logs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel: login_attempts
-- Perlindungan brute-force login per username dan alamat IP
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `is_success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_lookup` (`username`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL (SEED DATA)
-- ============================================================================

-- 1. Akun Pengguna Awal (password di-hash dengan bcrypt via PHP password_hash)
--    bendahara : BendaharaNU2026!
--    ketua     : KetuaNU2026!
INSERT INTO `users` (`username`, `full_name`, `role`, `position_title`, `nia_number`, `email`, `phone`, `password_hash`, `is_active`)
VALUES
  (
    'bendahara',
    'Bendahara PAC NU Sumpiuh',
    'bendahara',
    'Bendahara',
    '',
    'bendahara@pacnu-sumpiuh.or.id',
    '',
    '$2y$10$yrUqZoN8DNiptDlgi.2s/.zpi1wEFfTKmmjRdajMk.8S5TakOm6um',
    1
  ),
  (
    'ketua',
    'Ketua PAC NU Sumpiuh',
    'ketua',
    'Ketua',
    '',
    'ketua@pacnu-sumpiuh.or.id',
    '',
    '$2y$10$UUfqHApROkz9qa/ELEcq0OAjFpZLjkNUj6.2qDnG6DCSLA9.T2X76',
    1
  )
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

-- 2. Kategori Pemasukan Awal
INSERT INTO `categories` (`code`, `name`, `type`, `description`, `is_active`) VALUES
  ('IN-01', 'Infaq & Shadaqah', 'pemasukan', 'Penerimaan infaq rutin pengajian, jamaah, dan shadaqah umat', 1),
  ('IN-02', 'Koin NU / LAZISNU', 'pemasukan', 'Perolehan gerakan Koin NU dan penyaluran program LAZISNU', 1),
  ('IN-03', 'Iuran Pengurus & Ranting', 'pemasukan', 'Iuran wajib/sukarela pengurus PAC dan pimpinan ranting', 1),
  ('IN-04', 'Donasi & Sumbangan', 'pemasukan', 'Sumbangan tidak mengikat dari donatur dan simpatisan', 1),
  ('IN-05', 'Bantuan & Hibah Kegiatan', 'pemasukan', 'Bantuan dana kegiatan dari lembaga, instansi, atau mitra', 1),
  ('IN-06', 'Usaha & Kemandirian NU', 'pemasukan', 'Hasil usaha organisasi, bazar, koperasi, atau unit ekonomi', 1),
  ('IN-07', 'Sponsorship & Kemitraan', 'pemasukan', 'Dukungan sponsor untuk agenda keagamaan dan sosial', 1),
  ('IN-99', 'Pemasukan Lain-lain', 'pemasukan', 'Penerimaan lain yang sah dan belum termasuk kategori utama', 1)
ON DUPLICATE KEY UPDATE `code` = VALUES(`code`);

-- 3. Kategori Pengeluaran Awal
INSERT INTO `categories` (`code`, `name`, `type`, `description`, `is_active`) VALUES
  ('OUT-01', 'Kegiatan Keagamaan & Pengajian', 'pengeluaran', 'Biaya pengajian rutin, PHBI, istighosah, dan lailatul ijtima', 1),
  ('OUT-02', 'Rapat & Musyawarah', 'pengeluaran', 'Penyelenggaraan rapat pengurus, konferensi, dan musyawarah kerja', 1),
  ('OUT-03', 'Kesekretariatan & ATK', 'pengeluaran', 'Pengadaan alat tulis kantor, cetak surat, stempel, dan arsip', 1),
  ('OUT-04', 'Konsumsi & Jamuan', 'pengeluaran', 'Konsumsi rapat, pengajian, tamu organisasi, dan kegiatan', 1),
  ('OUT-05', 'Transportasi & Akomodasi', 'pengeluaran', 'Biaya perjalanan dinas, undangan cabang, dan akomodasi', 1),
  ('OUT-06', 'Santunan Sosial & Kemanusiaan', 'pengeluaran', 'Santunan yatim/dhuafa, bantuan bencana, dan bakti sosial', 1),
  ('OUT-07', 'Pembinaan Banom & Ranting', 'pengeluaran', 'Dukungan kaderisasi, pelatihan, dan pembinaan ranting/banom', 1),
  ('OUT-08', 'Publikasi & Dokumentasi', 'pengeluaran', 'Spanduk, backdrop, media dakwah, dan dokumentasi kegiatan', 1),
  ('OUT-09', 'Operasional Sekretariat', 'pengeluaran', 'Listrik, air, internet, kebersihan, dan perawatan inventaris', 1),
  ('OUT-99', 'Pengeluaran Lain-lain', 'pengeluaran', 'Pengeluaran sah lainnya yang belum termasuk kategori utama', 1)
ON DUPLICATE KEY UPDATE `code` = VALUES(`code`);

-- 4. Pengaturan Awal Organisasi (Kop Surat & Saldo Awal)
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('org_name', 'PAC Nahdlatul Ulama Kecamatan Sumpiuh'),
  ('org_short_name', 'PAC NU Sumpiuh'),
  ('org_header_line1', 'PENGURUS ANAK CABANG NAHDLATUL ULAMA'),
  ('org_header_line2', 'KECAMATAN SUMPIUH — KABUPATEN BANYUMAS'),
  ('org_address', 'Jl. Raya Sumpiuh No. 01, Kecamatan Sumpiuh, Kabupaten Banyumas, Jawa Tengah 53195'),
  ('org_email', 'sekretariat@pacnu-sumpiuh.or.id'),
  ('org_phone', '(0282) 000000'),
  ('org_city', 'Sumpiuh'),
  ('org_period', 'Masa Khidmat 2024–2029'),
  ('org_logo_path', ''),
  ('opening_balance', '0'),
  ('opening_balance_date', '2026-01-01'),
  ('receipt_prefix_in', 'KM/NU-SMP'),
  ('receipt_prefix_out', 'KK/NU-SMP'),
  ('chairman_name', 'Ketua PAC NU Sumpiuh'),
  ('chairman_title', 'Ketua'),
  ('treasurer_name', 'Bendahara PAC NU Sumpiuh'),
  ('treasurer_title', 'Bendahara')
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);
