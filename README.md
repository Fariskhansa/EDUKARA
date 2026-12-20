# EDUKARA — Sistem Informasi Kesiswaan SMA Negeri Situraja

> *"Kawignyan Askaraning Tyas"* (Pengetahuan adalah Cahaya Jiwa)

**EDUKARA** adalah aplikasi web Sistem Informasi Kesiswaan berbasis Laravel untuk **SMA Negeri Situraja** yang mengintegrasikan presensi kehadiran siswa berbasis validasi GPS & waktu server, pengajuan izin/sakit/dispensasi, pemeriksaan kehadiran & ekspor rekap bulanan oleh wali kelas, pengelolaan & analitik poin pelanggaran siswa, serta portal pemantauan khusus Orang Tua/Wali dalam satu platform terpadu.

---

## Daftar Isi

1. [Deskripsi & Fitur Utama](#1-deskripsi--fitur-utama)
2. [Alur Fitur Utama Sistem](#2-alur-fitur-utama-sistem)
3. [Teknologi yang Digunakan](#3-teknologi-yang-digunakan)
4. [Cara Instalasi & Menjalankan Aplikasi](#4-cara-instalasi--menjalankan-aplikasi)
5. [Daftar Akun Uji Coba (Demo Credentials)](#5-daftar-akun-uji-coba-demo-credentials)
6. [Menjalankan Pengujian Otomatis (Testing)](#6-menjalankan-pengujian-otomatis-testing)

---

## 1. Deskripsi & Fitur Utama

### A. Halaman Publik (Landing Page)
- Menampilkan identitas **EDUKARA — SMAN Situraja**, profil layanan untuk sekolah, guru, dan orang tua, serta informasi kontak sekolah.
- Menyediakan navigasi langsung menuju **Login Siswa** (`/login-siswa`), **Login Orang Tua** (`/login-orang-tua`), dan **Login Guru** (`/login-guru`).

### B. Portal & Action-First Dashboard Siswa
- **Login Khusus NIS (`/login-siswa`):** Siswa masuk menggunakan **Nomor Induk Siswa (NIS)** aktif, dilengkapi proteksi *rate-limiting* (maksimal 5 percobaan/menit per IP), validasi status keaktifan siswa, dan regenerasi sesi.
- **Action-First Dashboard (`/dashboard-siswa`):** Mengutamakan kartu aksi presensi harian di bagian paling atas (*Hero Card*) agar siswa langsung fokus mencatat kehadiran saat masuk.
- **Presensi Berbasis Validasi GPS & Waktu Server:**
  - Titik Lokasi Acuan: **SMAN SITURAJA** — *JL. KAUM NO. 14 SITURAJA - SUMEDANG 45371, Situraja, Kec. Situraja, Kab. Sumedang, Jawa Barat, 45371* (Koordinat: `-6.8409, 108.0172`, Radius Maksimal: `100 meter`).
  - Batas Waktu Kehadiran: **06.30 WIB** berdasarkan waktu resmi server (`Asia/Jakarta`).
- **Akses Cepat Fitur Siswa:**
  - **Riwayat Kehadiran:** Memantau riwayat presensi beserta status ketepatan waktu.
  - **Catatan Pelanggaran:** Memantau histori kedisiplinan dan total akumulasi poin pelanggaran.
  - **Pengajuan Izin / Sakit / Dispensasi Lomba:** Mengajukan izin atau sakit (tanggal & alasan), serta pengajuan **Dispensasi Lomba** yang dilengkapi unggah file surat dispensasi resmi.

### C. Portal & Dashboard Guru / Wali Kelas / Staf Kesiswaan
- **Login Guru & Staf (`/login-guru`):** Autentikasi menggunakan **NIP** (atau username bagi Admin Sistem) dan **Password** dengan Role-Based Access Control (RBAC).
- **Pemeriksaan Wali Kelas & Export Excel Bulanan (`/dashboard-guru`):**
  - Rekap kehadiran dikelompokkan per kartu kelas (`X-1`, `X-2`, `XI-1`, `XI-2`, `XII-1`, `XII-2`).
  - Pemilih tanggal pemeriksaan, koreksi status kehadiran & catatan wali kelas, tampilan tautan surat dispensasi siswa, serta fitur **Export ke Excel (`.xlsx`)** rekap kehadiran bulanan lengkap dengan pembagian minggu otomatis dan ringkasan (*Total Hadir, Sakit, Izin, Alpha*).
- **Modul Pelanggaran Siswa (Terintegrasi Langsung di `/dashboard-guru` & Halaman Khusus `/pelanggaran*`):**
  - **Data & Pencatatan Pelanggaran (`/pelanggaran`):** Pencarian siswa cepat (auto-fill *read-only* NIS, Kelas, dan akumulasi poin), pemilihan jenis pelanggaran dengan bobot poin otomatis dari server (anti-manipulasi), penyimpanan transaksional, detail kronologi, edit catatan, filter tanggal/kelas, dan pagination.
  - **Manajemen Jenis Pelanggaran (`/pelanggaran/jenis` — Khusus Wakasek Kesiswaan):** Kelola master tata tertib sekolah (tambah, ubah nama/deskripsi/bobot poin, hapus bila belum terpakai, atau nonaktifkan secara aman tanpa merusak snapshot histori poin siswa).
  - **Laporan Pelanggaran & Ekspor Excel (`/pelanggaran/laporan` & `/pelanggaran/laporan/export` — FR-16 & FR-17):** Filter berdasarkan rentang tanggal & kelas, 4 kartu ringkasan, tabel laporan 9 kolom, tabel rekap akumulasi poin per siswa, serta unduh laporan **Excel (`.xlsx`)** multi-sheet.
  - **Dashboard Analitik Pelanggaran (`/pelanggaran/dashboard` — FR-18):** 4 kartu statistik dan 4 visualisasi grafik **Chart.js** berbasis data aktual MySQL (tren periode, jenis pelanggaran tersering, akumulasi poin per kelas, dan sebaran siswa per rentang poin).

### D. Portal & Dashboard Orang Tua / Wali
- **Login Orang Tua Berbasis NIS (`/login-orang-tua`):** Orang Tua masuk menggunakan satu kolom **NIS anak** yang terdaftar aktif, dilengkapi proteksi CSRF, *rate-limiting* (5 percobaan/menit), serta **isolasi session khusus (`parent_portal`)** yang terpisah secara logis dari session Siswa, Guru, maupun Admin.
- **Dashboard Pemantauan Anak (`/dashboard-orang-tua` — Read-Only):**
  - Menggunakan desain, tata letak, tipografi, dan komponen kartu/tabel yang selaras dengan Dashboard Guru EDUKARA (tanpa menu atau aksi tulis milik Guru/Admin).
  - Menampilkan **Informasi Siswa** (Nama, NIS, NISN, Kelas & Program, Wali Kelas, Tahun Ajaran, Kontak Wali), **5 Kartu Statistik Presensi** (Total Kehadiran, Keterlambatan, Izin/Sakit, Ketidakhadiran/Alpa, Persentase Kehadiran), **3 Kartu Ringkasan Poin Pelanggaran**, serta **Tabel Riwayat Presensi & Riwayat Pelanggaran** lengkap dengan filter periode dan pencarian.
  - Seluruh query dikunci ketat pada identitas siswa di session melalui middleware `parent.auth` (kebal terhadap manipulasi parameter URL).

---

## 2. Alur Fitur Utama Sistem

### A. Alur Presensi Kehadiran Siswa
1. **Siswa membuka menu Absensi** pada Dashboard Siswa.
2. **Sistem mengambil koordinat GPS** dari perangkat siswa dan memvalidasi jarak ke **SMAN Situraja** (*Jl. Kaum No. 14 Situraja*).
   - Di luar radius sekolah (`> 150 meter`) $\rightarrow$ muncul peringatan lokasi tidak valid dan absensi ditolak.
   - Di dalam radius sekolah ($\le$ `150 meter`) $\rightarrow$ presensi divalidasi dengan waktu server (`Asia/Jakarta`).
3. **Penentuan status kehadiran:** $\le$ `06.30 WIB` tercatat **Hadir (Tepat Waktu)**; $>$ `06.30 WIB` tercatat **Terlambat**.
4. **Penyimpanan data:** Data presensi disimpan ke tabel `attendance_submissions`.

### B. Alur Pemeriksaan Wali Kelas & Export Bulanan
> **Pilih Kartu Kelas** $\rightarrow$ **Pilih Tanggal Absensi** $\rightarrow$ **Periksa Data & Surat Dispensasi** $\rightarrow$ **Koreksi Status / Isi Catatan** $\rightarrow$ **Simpan Pemeriksaan** atau **Pilih Bulan & Export ke Excel (`.xlsx`)**.

### C. Alur Pencatatan & Akumulasi Poin Pelanggaran Siswa
> **Guru Membuka Modul Pelanggaran di Dashboard Guru** $\rightarrow$ **Cari & Pilih Siswa (NIS & Kelas Otomatis)** $\rightarrow$ **Pilih Jenis Pelanggaran (Bobot Poin Otomatis)** $\rightarrow$ **Isi Tanggal & Keterangan** $\rightarrow$ **Simpan Transaksi & Snapshot Poin** $\rightarrow$ **Akumulasi Poin, Laporan, Grafik, & Ekspor Excel Terperbarui**.

### D. Alur Pemantauan Portal Orang Tua
> **Orang Tua Membuka `/login-orang-tua`** $\rightarrow$ **Input NIS Anak** $\rightarrow$ **Session Terisolasi Dibuat (`parent.auth`)** $\rightarrow$ **Pantau Statistik & Riwayat Presensi serta Poin Pelanggaran Anak (Read-Only)** $\rightarrow$ **Logout Aman**.

---

## 3. Teknologi yang Digunakan

- **Backend:** PHP 8.2+ (teruji pada PHP 8.5, ekstensi `pdo_mysql`, `zip`, `mbstring`, `intl`) & Laravel Framework 13
- **Database:** MySQL / MariaDB (XAMPP) — Database: `si_absensi_situraja`
- **Frontend:** Laravel Blade, HTML5, CSS3 (Centralized EDUKARA Design Tokens), Vanilla JavaScript
- **Visualisasi & Ekspor:** Chart.js 4 (analitik pelanggaran) & Native OpenXML `.xlsx` (`ZipArchive`)
- **Ikon & Tipografi:** Font Awesome 6.5 & Google Fonts Plus Jakarta Sans

---

## 4. Cara Instalasi & Menjalankan Aplikasi

### Prasyarat
- **XAMPP** (PHP $\ge$ 8.2 dengan ekstensi `pdo_mysql` dan `zip` aktif, serta service MySQL/MariaDB berjalan di port `3306`)
- **Composer**

### Langkah 1: Masuk ke Direktori Proyek
```powershell
cd "c:\Users\Faris\Downloads\capstone 2.0\EDUAKRA"
```

### Langkah 2: Instal Dependensi & Siapkan `.env` (Jika Baru Pertama Kali)
```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Pastikan konfigurasi database di file `.env` sesuai dengan MySQL lokal Anda:
```env
APP_NAME=EDUKARA
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=si_absensi_situraja
DB_USERNAME=root
DB_PASSWORD=
```

### Langkah 3: Jalankan Migrasi & Seeder Database
Pastikan **MySQL** pada XAMPP sudah berstatus **Running**, buat database `si_absensi_situraja`, lalu jalankan:
```powershell
php artisan migrate --seed
```

### Langkah 4: Jalankan Server Aplikasi
```powershell
php artisan serve --port=8000
```

Akses aplikasi melalui browser pada alamat berikut:
- **Landing Page:** `http://127.0.0.1:8000/`
- **Portal Siswa:** `http://127.0.0.1:8000/login-siswa` $\rightarrow$ `http://127.0.0.1:8000/dashboard-siswa`
- **Portal Orang Tua:** `http://127.0.0.1:8000/login-orang-tua` $\rightarrow$ `http://127.0.0.1:8000/dashboard-orang-tua`
- **Portal Guru & Wali Kelas:** `http://127.0.0.1:8000/login-guru` $\rightarrow$ `http://127.0.0.1:8000/dashboard-guru`
- **Halaman Khusus Modul Pelanggaran:**
  - Data & Pencatatan: `http://127.0.0.1:8000/pelanggaran`
  - Laporan & Ekspor Excel: `http://127.0.0.1:8000/pelanggaran/laporan`
  - Dashboard Analitik Pelanggaran: `http://127.0.0.1:8000/pelanggaran/dashboard`
  - Manajemen Jenis Pelanggaran (Wakasek Kesiswaan): `http://127.0.0.1:8000/pelanggaran/jenis`

---

## 5. Daftar Akun Uji Coba (Demo Credentials)

### A. Portal Siswa (`/login-siswa`) & Portal Orang Tua (`/login-orang-tua`)
Masuk cukup menggunakan **NIS Siswa** (tanpa password):

| NIS | Nama Siswa | Kelas | Catatan Uji Coba | Status |
| :--- | :--- | :---: | :--- | :---: |
| `9926001` | Fitri Gunawan | X-1 | Data presensi aktif | Aktif |
| `9926002` | Cecep Maulana | X-1 | Data presensi aktif | Aktif |
| `9926003` | Agung Hermawan | X-1 | Memiliki catatan pelanggaran (15 poin) | Aktif |
| `9925020` | Anisa Maulana | XI-1 | Siswa pindah *(ditolak saat login)* | Pindah |

### B. Portal Guru, Wakasek, Kepala Sekolah & Admin (`/login-guru`)
Masuk menggunakan **NIP** (atau `admin` untuk Admin Sistem) dan **Password**:

| NIP / Username | Nama Lengkap | Peran & Hak Akses | Password | Status |
| :--- | :--- | :--- | :--- | :---: |
| `999000000000000003` | Asep Saepul Rohman, S.Pd. | Guru & Wali Kelas X-1 (Pemeriksaan Kelas, Catat/Edit Pelanggaran, Laporan & Ekspor) | `situraja123` | Aktif |
| `999000000000000004` | Nenden Nurhayati, S.Pd. | Guru & Wali Kelas X-2 | `situraja123` | Aktif |
| `999000000000000002` | Drs. Dadang Supriatna, M.Pd. | Wakasek (Akses Penuh Guru + **Manajemen Jenis Pelanggaran**) | `situraja123` | Aktif |
| `999000000000000001` | Dra. Hj. Euis Kurniasih, M.Pd. | Kepala Sekolah (Pemeriksaan Kelas + **Read-Only** Laporan, Ekspor & Dashboard Pelanggaran) | `situraja123` | Aktif |
| `admin` | Admin Sistem (Dummy) | Administrator Sistem (Akses Penuh Modul & Jenis Pelanggaran) | `admin123` | Aktif |
| `999000000000000010` | Rina Marlina, S.Pd., Gr. | Guru Non-Aktif *(ditolak saat login)* | `situraja123` | Non-Aktif |

---

## 6. Menjalankan Pengujian Otomatis (Testing)

Proyek ini dilengkapi **3 rangkaian pengujian End-to-End (total 48 skenario)** yang menguji seluruh alur autentikasi, presensi GPS, izin/dispensasi, pemeriksaan wali kelas, modul pelanggaran, ekspor Excel, RBAC, hingga portal Orang Tua:

```powershell
cd "c:\Users\Faris\Downloads\capstone 2.0\EDUAKRA"

# 1. Pengujian Login Siswa/Guru, Absensi GPS, Izin/Dispensasi, Pemeriksaan & Ekspor Kelas (20 Skenario)
php test_all_scenarios.php

# 2. Pengujian Modul Pelanggaran Siswa, Akumulasi Poin, Ekspor Excel, RBAC & Integrasi Dashboard Guru (15 Skenario)
php test_violation_scenarios.php

# 3. Pengujian Login NIS Orang Tua, Isolasi Session, Dashboard Pemantauan & Anti-Tampering (13 Skenario)
php test_parent_scenarios.php
```

---

&copy; 2026 **EDUKARA** — Sistem Informasi Kesiswaan SMA Negeri Situraja.
