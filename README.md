# Sistem Pencatatan Keuangan PAC Nahdlatul Ulama Kecamatan Sumpiuh

Aplikasi web pencatatan keuangan organisasi berbasis **PHP Native 8**, **MySQL / MariaDB**, **PDO**, **HTML5**, **CSS3**, dan **JavaScript Vanilla** yang dirancang untuk dijalankan secara lokal melalui **XAMPP** (100% tanpa CDN eksternal sehingga tetap berjalan lancar secara offline).

## Fitur Utama

- **Dua Peran Pengguna**
  - **Bendahara** (`bendahara`): Akses penuh — Dashboard, CRUD transaksi, unggah/hapus bukti transaksi, kelola kategori, laporan LPJ, cetak A4, ekspor CSV, kelola pengguna, pengaturan kop surat & saldo awal, log aktivitas, dan tanda tangan digital.
  - **Ketua** (`ketua`): Mode pantau — Dashboard, melihat seluruh transaksi & bukti, pencarian/filter, melihat kategori, laporan LPJ, cetak A4, ekspor CSV, serta mengelola profil, password, dan tanda tangan digital pribadi.
- **Dashboard Keuangan Real-Time**: Dihitung 100% dari database MySQL (saldo kas, pemasukan, pengeluaran, surplus/defisit, grafik arus kas 6 bulan terakhir, grafik donut proporsi kategori, dan transaksi terbaru).
- **CRUD Transaksi & Nomor Kuitansi Otomatis**:
  - Format otomatis `KM/NU-SMP/YYYY/MM/0001` (Kas Masuk) dan `KK/NU-SMP/YYYY/MM/0001` (Kas Keluar) menggunakan tabel `receipt_sequences` dengan penguncian atomik (`FOR UPDATE`).
  - Unggah bukti transaksi (JPG, PNG, WEBP, PDF maks. 5 MB) yang disimpan dengan nama acak dan hanya bisa diakses melalui proxy terautentikasi `bukti.php`.
  - Pencarian kata kunci, filter jenis/kategori/metode/rentang tanggal, pengurutan, dan paginasi server-side.
  - Cetak **Kuitansi Satuan** lengkap dengan terbilang Rupiah otomatis dan tanda tangan digital.
- **Laporan LPJ per Periode**:
  - Pilihan periode: Bulanan, Triwulan, Semester, Tahunan, dan Rentang Tanggal Kustom.
  - Perhitungan otomatis: Saldo Awal Periode, Total Pemasukan, Total Pengeluaran, Surplus/Defisit, Saldo Akhir, Saldo Berjalan (BKU), dan Rekapitulasi per Kategori.
  - **Cetak Laporan A4** (Portrait & Landscape) dengan Kop Organisasi resmi dan **Tanda Tangan Digital Ketua & Bendahara**.
  - **Ekspor CSV** (UTF-8 BOM untuk Excel) dengan proteksi CSV formula injection.
- **Tanda Tangan Digital**: Setiap pejabat (Ketua & Bendahara) dapat menggambar tanda tangan langsung pada canvas HTML5 (mouse/touch) atau mengunggah file gambar PNG/JPG/WEBP.
- **Keamanan**:
  - PDO Prepared Statements (`ATTR_EMULATE_PREPARES = false`)
  - Password hashing (`password_hash` / `password_verify` bcrypt)
  - Session hardening (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`, `session_regenerate_id(true)`, timeout 60 menit)
  - CSRF token (`hash_equals`) pada seluruh permintaan POST
  - Validasi server-side & escaping output (`htmlspecialchars`)
  - Rate limit login (maks. 5 kali gagal dikunci 15 menit)
  - Perlindungan folder unggahan (`.htaccess` + validasi MIME `finfo` + `getimagesize` + cek header PDF)

## Instalasi di XAMPP

1. Pastikan folder proyek berada di:
   `C:\xampp\htdocs\xampp\keuangan-pac-nu-sumpiuh`
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Impor database:
   - Buka `http://localhost/phpmyadmin`
   - Klik tab **Import**
   - Pilih file `database.sql` dari folder proyek, lalu klik **Go**
   *(Database `keuangan_pac_nu_sumpiuh` akan dibuat otomatis beserta kategori awal, pengaturan awal, dan akun pengguna.)*
4. Periksa koneksi database di `config/config.php` (default XAMPP: host `127.0.0.1`, user `root`, password kosong).
5. Buka aplikasi melalui browser:
   - `http://localhost/xampp/keuangan-pac-nu-sumpiuh/`

## Akun Pengguna Awal

| Peran | Username | Password |
| :--- | :--- | :--- |
| Bendahara | `bendahara` | `BendaharaNU2026!` |
| Ketua | `ketua` | `KetuaNU2026!` |

> **Penting:** Segera ubah password default melalui menu **Profil & Tanda Tangan** setelah login pertama kali.
