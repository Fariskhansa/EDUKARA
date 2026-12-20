# EDUKARA — Sistem Informasi Kesiswaan SMA Negeri Situraja

> *"Kawignyan Askaraning Tyas"* (Pengetahuan adalah Cahaya Jiwa)

**EDUKARA** adalah aplikasi web Sistem Informasi Kesiswaan berbasis Laravel untuk **SMA Negeri Situraja** yang mengintegrasikan presensi kehadiran siswa berbasis validasi GPS & waktu server, pengajuan izin/sakit/dispensasi, pemeriksaan kehadiran & ekspor rekap bulanan oleh wali kelas, pengelolaan & analitik poin pelanggaran siswa, portal pemantauan Orang Tua/Wali, serta dashboard administrasi sistem terpusat dalam satu platform.

---

## Daftar Isi

1. [Fitur Utama](#1-fitur-utama)
2. [Peran Pengguna & Hak Akses (RBAC)](#2-peran-pengguna--hak-akses-rbac)
3. [Alur Kerja Sistem](#3-alur-kerja-sistem)
4. [Teknologi yang Digunakan](#4-teknologi-yang-digunakan)
5. [Panduan Instalasi Lokal](#5-panduan-instalasi-lokal)
6. [Keamanan & Praktik Terbaik Deployment](#6-keamanan--praktik-terbaik-deployment)
7. [Pengujian Otomatis](#7-pengujian-otomatis)

---

## 1. Fitur Utama

### A. Halaman Publik (Landing Page)
- Menampilkan identitas sekolah (nama, logo, dan alamat yang tersinkronisasi otomatis dari Pengaturan Sekolah), ringkasan layanan untuk sekolah, guru, dan orang tua, serta kontak resmi.
- Navigasi langsung menuju portal **Login Siswa**, **Login Orang Tua**, dan **Login Guru**.

### B. Portal & Dashboard Siswa
- **Login Berbasis NIS:** Siswa masuk menggunakan Nomor Induk Siswa (NIS) aktif dengan proteksi CSRF, *rate-limiting*, validasi status keaktifan siswa, dan regenerasi sesi.
- **Action-First Dashboard:** Kartu status dan aksi presensi harian ditampilkan paling atas agar siswa dapat langsung mencatat kehadiran.
- **Presensi Berbasis Validasi GPS & Waktu Server:**
  - Validasi jarak perangkat menggunakan rumus *Haversine* terhadap titik lokasi sekolah (radius aktif **100 meter**).
  - Penentuan status kehadiran menggunakan waktu resmi server (`Asia/Jakarta`) dengan batas tepat waktu **06.30 WIB**.
- **Layanan Mandiri Siswa:**
  - **Riwayat Kehadiran:** Melihat rekap presensi dan status ketepatan waktu.
  - **Catatan Pelanggaran:** Memantau riwayat pelanggaran dan total akumulasi poin.
  - **Pengajuan Izin / Sakit / Dispensasi Lomba:** Pengajuan izin atau sakit (tanggal & alasan) serta pengajuan dispensasi lomba disertai unggah dokumen surat dispensasi.

### C. Portal & Dashboard Guru, Wali Kelas, & Staf Kesiswaan
- **Pemeriksaan Kehadiran Per Kelas & Ekspor Bulanan:**
  - Rekap kehadiran dikelompokkan per kelas aktif dengan pemilih tanggal, koreksi status kehadiran, catatan pemeriksaan, serta akses dokumen surat dispensasi siswa.
  - Ekspor rekapitulasi kehadiran bulanan ke format **Excel (`.xlsx`)** lengkap dengan pembagian minggu sesuai kalender bulan terpilih dan ringkasan (*Hadir, Sakit, Izin, Alpa*).
- **Modul Pelanggaran Siswa (Terintegrasi di Dashboard Guru & Halaman Khusus):**
  - **Data & Pencatatan Pelanggaran:** Pencarian siswa *live autocomplete* (berdasarkan nama, NIS, atau kelas) dengan tampilan otomatis *read-only* NIS, kelas, akumulasi poin, serta bobot poin yang diambil otomatis dari ketentuan sekolah (tidak dapat dimanipulasi manual).
  - **Manajemen Jenis Pelanggaran *(Khusus Wakasek Kesiswaan)*:** Pengelolaan master jenis pelanggaran dan bobot poin, dengan proteksi anti-hapus untuk jenis yang sudah pernah digunakan pada histori pelanggaran (menggunakan mekanisme nonaktif aman).
  - **Laporan & Ekspor Excel (`.xlsx`):** Filter periode tanggal dan kelas, kartu ringkasan, tabel laporan 9 kolom, rekap akumulasi poin per siswa, serta ekspor multi-sheet yang identik dengan filter aktif.
  - **Dashboard Analitik Pelanggaran:** Kartu statistik dan 4 visualisasi grafik berbasis **Chart.js** dari data aktual (tren periode, jenis pelanggaran terbanyak, akumulasi poin per kelas, dan distribusi siswa berdasarkan rentang poin).

### D. Portal & Dashboard Orang Tua / Wali
- **Login Khusus Orang Tua:** Masuk menggunakan NIS anak dengan syarat status siswa aktif **dan** telah terhubung dengan akun Orang Tua berstatus aktif di sistem, dilengkapi *rate-limiting* dan isolasi sesi khusus.
- **Dashboard Pemantauan *(Read-Only)*:**
  - Menampilkan identitas siswa, wali kelas, tahun ajaran, kontak wali terdaftar, kartu statistik kehadiran & persentase kehadiran, serta ringkasan poin pelanggaran.
  - Dilengkapi tabel riwayat presensi dan riwayat pelanggaran dengan filter **Status Presensi**, **Jenis Pelanggaran**, dan **Rentang Tanggal**.
  - Akses data dikunci di sisi server berdasarkan identitas siswa pada sesi (tidak dapat dimanipulasi melalui parameter URL).

### E. Dashboard Administrasi Sistem (Administrator)
- **Ringkasan Sistem:** Statistik aktual jumlah pengguna, siswa, guru, orang tua, kelas aktif, status akun, distribusi peran, serta log aktivitas administrasi terbaru.
- **Manajemen Pengguna:** Pengelolaan akun terpusat (tambah, ubah, aktifkan/nonaktifkan, atur peran, reset kredensial, dan hapus akun secara aman dengan proteksi histori).
- **Manajemen Data Master:** Pengelolaan **Siswa**, **Guru**, **Orang Tua & Relasi Siswa** (hubungan banyak-ke-banyak), serta **Kelas & Tahun Ajaran** lengkap dengan aksi hapus tersinkronisasi dan perlindungan integritas data.
- **Manajemen Penugasan:** Pengaturan **Wali Kelas** dan **Guru Piket**.
- **Role & Hak Akses (RBAC):** Pengaturan matriks izin per peran sesuai tanggung jawab masing-masing.
- **Pengaturan Sekolah:** Pembaruan Nama Sekolah, Alamat Sekolah, Logo Sekolah, Tahun Ajaran Aktif, serta profil Administrator yang otomatis diterapkan ke seluruh halaman aplikasi.

---

## 2. Peran Pengguna & Hak Akses (RBAC)

| Peran | Ruang Lingkup Hak Akses |
| :--- | :--- |
| **Administrator Sistem** | Pengelolaan akun pengguna, data master (siswa, guru, orang tua, kelas, tahun ajaran), penugasan, role & hak akses (RBAC), log aktivitas, dan pengaturan identitas sekolah. |
| **Wakasek Kesiswaan** | Pengelolaan master jenis pelanggaran & bobot poin, pencatatan pelanggaran, laporan, ekspor Excel, dan dashboard analitik kesiswaan. |
| **Wakasek Kurikulum** | Pemantauan kehadiran siswa, laporan, ekspor Excel, serta dashboard analitik kesiswaan (*read-only* pelanggaran). |
| **Kepala Sekolah** | Pemantauan kehadiran, laporan, ekspor Excel, dashboard analitik, dan log aktivitas (*read-only*). |
| **Guru / Wali Kelas** | Pemeriksaan & koreksi presensi kelas, ekspor rekap kehadiran bulanan, pencatatan pelanggaran siswa, serta melihat laporan & ekspor. |
| **Siswa** | Presensi kehadiran mandiri berbasis GPS, pengajuan izin/sakit/dispensasi, melihat riwayat kehadiran dan poin pelanggaran sendiri. |
| **Orang Tua / Wali** | Pemantauan kehadiran dan catatan pelanggaran anak yang terhubung (*read-only*). |

> Pengelolaan akun dan kredensial pengguna dikelola secara terpusat oleh **Administrator Sistem** sekolah. Kredensial produksi tidak disimpan di dalam repositori publik.

---

## 3. Alur Kerja Sistem

- **Presensi Siswa:** Siswa login dengan NIS $\rightarrow$ membuka menu presensi $\rightarrow$ validasi koordinat GPS (radius $\le 100$ meter) & waktu server (`06.30 WIB`) $\rightarrow$ data kehadiran tersimpan.
- **Pemeriksaan Wali Kelas:** Guru memilih kelas & tanggal $\rightarrow$ memeriksa kehadiran dan lampiran surat dispensasi $\rightarrow$ mengoreksi status/catatan bila perlu $\rightarrow$ menyimpan pemeriksaan atau mengekspor rekap bulanan (`.xlsx`).
- **Pelanggaran Siswa:** Guru memilih siswa melalui pencarian *live autocomplete* $\rightarrow$ memilih jenis pelanggaran (bobot poin otomatis dari ketentuan resmi) $\rightarrow$ mengisi tanggal & kronologi $\rightarrow$ simpan $\rightarrow$ akumulasi poin, laporan, dan grafik diperbarui otomatis.
- **Pemantauan Orang Tua:** Orang Tua login menggunakan NIS anak yang telah terhubung dengan akun Orang Tua aktif $\rightarrow$ memantau statistik & riwayat kehadiran serta pelanggaran secara *read-only*.

---

## 4. Teknologi yang Digunakan

- **Backend:** PHP 8.2+ (ekstensi `pdo_mysql`, `zip`, `mbstring`, `intl`) & Laravel 13
- **Database:** MySQL / MariaDB
- **Frontend:** Laravel Blade, HTML5, CSS3, Vanilla JavaScript
- **Visualisasi & Ekspor:** Chart.js 4 & OpenXML `.xlsx` (`ZipArchive`)
- **Ikon & Tipografi:** Font Awesome 6.5 & Plus Jakarta Sans

---

## 5. Panduan Instalasi Lokal

### Prasyarat
- PHP $\ge 8.2$ (dengan ekstensi `pdo_mysql`, `zip`, `mbstring`, `intl` aktif)
- Composer
- MySQL / MariaDB

### Langkah Instalasi
1. **Clone repositori dan masuk ke folder proyek:**
   ```bash
   git clone <url-repositori>
   cd <folder-proyek>
   ```
2. **Instal dependensi PHP:**
   ```bash
   composer install
   ```
3. **Salin file konfigurasi lingkungan dan buat application key:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
4. **Sesuaikan konfigurasi database di file `.env`:**
   ```env
   APP_NAME=EDUKARA
   APP_ENV=local
   APP_DEBUG=true
   APP_TIMEZONE=Asia/Jakarta
   APP_URL=http://127.0.0.1:8000

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=<nama_database_anda>
   DB_USERNAME=<username_database>
   DB_PASSWORD=<password_database>
   ```
5. **Jalankan migrasi database:**
   ```bash
   php artisan migrate
   ```
   *(Untuk kebutuhan pengembangan lokal dengan data contoh, jalankan `php artisan db:seed`.)*
6. **Jalankan server pengembangan lokal:**
   ```bash
   php artisan serve --port=8000
   ```
   Akses aplikasi melalui `http://127.0.0.1:8000`.

---

## 6. Keamanan & Praktik Terbaik Deployment

- Pastikan `APP_ENV=production` dan `APP_DEBUG=false` pada server produksi.
- Jangan pernah mengunggah file `.env`, backup database, atau kredensial akun ke repositori Git.
- Gunakan HTTPS/SSL aktif agar fitur GPS browser dan sesi autentikasi berjalan aman.
- Segera perbarui kata sandi akun Administrator dan staf setelah instalasi awal di server produksi.
- Jalankan optimasi cache Laravel saat deployment (`php artisan optimize`).

---

## 7. Pengujian Otomatis

Proyek ini menyediakan **4 skrip pengujian End-to-End (total 59 skenario)** untuk memverifikasi autentikasi, presensi GPS, izin/dispensasi, pemeriksaan kelas, modul pelanggaran, ekspor Excel, portal Orang Tua, serta administrasi sistem & RBAC:

```bash
php test_all_scenarios.php        # Presensi GPS, izin/dispensasi, pemeriksaan & ekspor kelas (20 skenario)
php test_violation_scenarios.php  # Pencatatan, poin, laporan, grafik, ekspor Excel & RBAC pelanggaran (15 skenario)
php test_parent_scenarios.php     # Login NIS, validasi wali aktif, isolasi session & anti-tampering (14 skenario)
php test_admin_scenarios.php      # Dashboard Admin, CRUD master, sinkronisasi pengaturan & RBAC (10 skenario)
```

> *Catatan: Skrip pengujian ditujukan untuk lingkungan pengembangan/staging lokal (dengan data contoh hasil seeding), bukan untuk dijalankan pada database produksi.*

---

&copy; 2026 **EDUKARA** — Sistem Informasi Kesiswaan SMA Negeri Situraja.
