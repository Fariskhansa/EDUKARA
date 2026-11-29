# EDUKARA — Sistem Informasi Kesiswaan SMA Negeri Situraja

> *"Kawignyan Askaraning Tyas"* (Pengetahuan adalah Cahaya Jiwa)

**EDUKARA** adalah aplikasi web Sistem Informasi Kesiswaan untuk **SMA Negeri Situraja** yang dirancang untuk mengelola presensi kehadiran siswa berbasis lokasi GPS & waktu server, pemantauan kedisiplinan (poin pelanggaran), presensi manual oleh guru, serta pemeriksaan kehadiran oleh wali kelas dalam satu platform terpadu.

---

## Daftar Isi

1. [Deskripsi & Fitur Utama](#1-deskripsi--fitur-utama)
2. [Alur Fitur Presensi & Pemeriksaan](#2-alur-fitur-presensi--pemeriksaan)
3. [Teknologi yang Digunakan](#3-teknologi-yang-digunakan)
4. [Cara Instalasi & Menjalankan Aplikasi (Start Aplikasi)](#4-cara-instalasi--menjalankan-aplikasi-start-aplikasi)
5. [Daftar Akun Uji Coba (Demo Credentials)](#5-daftar-akun-uji-coba-demo-credentials)
6. [Menjalankan Pengujian Otomatis (Testing)](#6-menjalankan-pengujian-otomatis-testing)

---

## 1. Deskripsi & Fitur Utama

### A. Halaman Publik (Landing Page)
- Menampilkan profil singkat sistem kesiswaan **EDUKARA — SMAN Situraja**, pilar layanan utama, dan informasi kontak sekolah.
- Menyediakan navigasi langsung ke **Login Siswa** (`/login-siswa`) dan **Login Guru** (`/login-guru`).

### B. Portal & Action-First Dashboard Siswa
- **Login Khusus NIS:** Siswa masuk menggunakan **Nomor Induk Siswa (NIS)** terdaftar aktif, dilengkapi proteksi *rate-limiting* (maksimal 5 percobaan/menit), validasi status siswa aktif, dan regenerasi sesi.
- **Action-First Dashboard:** Mengutamakan kartu tindakan presensi harian di bagian paling atas (*Hero Action Card*) agar siswa dapat langsung mencatat kehadiran begitu masuk.
- **Presensi Berbasis Validasi GPS & Waktu Server:**
  - Titik Lokasi Acuan: **SMAN SITURAJA** — *JL. KAUM NO. 14 SITURAJA - SUMEDANG 45371, Situraja, Kec. Situraja, Kab. Sumedang, Jawa Barat, 45371* (Koordinat: `-6.8640, 108.0325`, Radius Maksimal: `150 meter`).
  - Batas Waktu Kehadiran: **06.30 WIB** berdasarkan waktu server (`Asia/Jakarta`).
- **Fitur Pendukung Siswa:**
  - **Riwayat Kehadiran:** Melihat daftar kehadiran yang telah terekam beserta status ketepatan waktu.
  - **Catatan Pelanggaran:** Memantau rekor kedisiplinan tata tertib sekolah dan akumulasi poin.
  - **Pengajuan Izin:** Dialog pengajuan permohonan izin/sakit/dispensasi.

### C. Portal & Dashboard Guru / Wali Kelas
- **Login Guru (NIP & Password):** Autentikasi khusus pendidik dan wali kelas menggunakan **Nomor Induk Pegawai (NIP)** dan **Password**.
- **Presensi Manual Guru:** Memungkinkan guru menginput kehadiran siswa lintas kelas yang mengalami kendala perangkat GPS atau menyerahkan surat keterangan langsung.
- **Pemeriksaan Wali Kelas Per Kelas & Filter Tanggal:** Menampilkan ringkasan kehadiran yang dikelompokkan per kartu kelas (`Kelas X-1`, `Kelas X-2`, `Kelas XI-1`, dst.), dilengkapi pemilih tanggal (*date picker*) saat kelas dibuka untuk memeriksa dan mengoreksi status kehadiran siswa.

---

## 2. Alur Fitur Presensi & Pemeriksaan

### A. Alur Presensi Kehadiran Siswa
1. **Siswa membuka menu Absensi** dengan menekan tombol **"Mulai Absensi Siswa"** pada Dashboard.
2. **Sistem mengambil lokasi GPS** akurat dari perangkat siswa.
3. **Sistem memvalidasi lokasi SMAN Situraja** (*Jl. Kaum No. 14 Situraja - Sumedang 45371*):
   - Jika titik GPS berada **di luar radius sekolah (> 150 meter)**, sistem menampilkan **alert bahwa lokasi tidak valid / berada di luar sekolah** dan mengunci tombol sehingga siswa tidak bisa melakukan absensi.
   - Jika titik GPS berada **di dalam area sekolah ($\le$ 150 meter)**, tombol kirim presensi terbuka.
4. **Sistem mengambil waktu dari server** (`Asia/Jakarta` / WIB) untuk mencegah manipulasi jam perangkat.
5. **Sistem menentukan status kehadiran:**
   - Waktu server **$\le$ 06.30 WIB** $\rightarrow$ **Hadir (Tepat Waktu)**
   - Waktu server **$>$ 06.30 WIB** $\rightarrow$ **Terlambat**
6. **Data presensi disimpan ke database** (`attendance_submissions`).

### B. Alur Presensi Manual Guru
> **Pilih Siswa** (cakupan semua kelas) $\rightarrow$ **Isi Status** (*Hadir, Terlambat, Izin, Sakit, Alpa*) $\rightarrow$ **Isi Keterangan** $\rightarrow$ **Centang Validasi Guru** $\rightarrow$ **Simpan Presensi** (tersimpan di `attendance_submissions` dan `attendance_validations`).

### C. Alur Pemeriksaan Wali Kelas
> **Lihat Rekap Per Kelas** (kartu ringkasan tiap kelas) $\rightarrow$ **Buka Kelas & Pilih Tanggal Absensi** $\rightarrow$ **Periksa Data Siswa** $\rightarrow$ **Koreksi Jika Ada Ketidaksesuaian** (ubah status & tambah catatan pemeriksaan) $\rightarrow$ **Simpan Pemeriksaan**.

---

## 3. Teknologi yang Digunakan

- **Backend:** PHP 8.2+ & Laravel Framework 13
- **Frontend:** Laravel Blade Template, HTML5, CSS3 (Centralized Design Tokens), Vanilla JavaScript
- **Database:** MySQL / MariaDB (XAMPP) — Database: `si_absensi_situraja`
- **Icons & Typography:** Font Awesome 6 & Plus Jakarta Sans

---

## 4. Cara Instalasi & Menjalankan Aplikasi (Start Aplikasi)

### Prasyarat
- **XAMPP** (atau PHP $\ge$ 8.2 dengan ekstensi `pdo_mysql`, `mbstring`, `intl` aktif, serta MySQL/MariaDB berjalan di port `3306`)
- **Composer**

### Langkah 1: Masuk ke Direktori Proyek
```powershell
cd "c:\Users\Faris\Downloads\capstone 2.0\EDUAKRA"
```

### Langkah 2: Instal Dependensi & Siapkan File `.env` (Jika Baru Pertama Kali)
```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Pastikan konfigurasi database di dalam file `.env` sesuai dengan MySQL lokal Anda:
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

### Langkah 3: Nyalakan MySQL & Jalankan Migrasi + Seeder Database
Pastikan service **MySQL** pada XAMPP sudah berstatus **Running** (atau jalankan `C:\xampp\mysql_start.bat`), lalu buat database `si_absensi_situraja` dan jalankan migrasi beserta *seeder* data awal:
```powershell
php artisan migrate:fresh --seed
```
> *Catatan: Jika database sudah pernah di-seed sebelumnya dan Anda hanya ingin menjalankan migrasi terbaru tanpa menghapus data, cukup jalankan `php artisan migrate`.*

### Langkah 4: Start Server Aplikasi Laravel
```powershell
php artisan serve --port=8000
```

Setelah server aktif, buka browser dan akses tautan berikut:
- **Landing Page:** [http://127.0.0.1:8000/](http://127.0.0.1:8000/)
- **Halaman Login Siswa:** [http://127.0.0.1:8000/login-siswa](http://127.0.0.1:8000/login-siswa)
- **Dashboard Siswa:** [http://127.0.0.1:8000/dashboard-siswa](http://127.0.0.1:8000/dashboard-siswa)
- **Halaman Login Guru:** [http://127.0.0.1:8000/login-guru](http://127.0.0.1:8000/login-guru)
- **Dashboard Guru:** [http://127.0.0.1:8000/dashboard-guru](http://127.0.0.1:8000/dashboard-guru)

---

## 5. Daftar Akun Uji Coba (Demo Credentials)

### A. Akun Siswa (Login Hanya Menggunakan NIS)
Halaman Login: `http://127.0.0.1:8000/login-siswa`

| NIS | Nama Siswa | Kelas | Status |
| :--- | :--- | :---: | :---: |
| `9926001` | Fitri Gunawan | X-1 | Aktif |
| `9926002` | Cecep Maulana | X-1 | Aktif |
| `9926003` | Budi Santoso | X-1 | Aktif |
| `9926021` | Rina Permata | X-2 | Aktif |
| `9925001` | Aditya Pratama | XI-1 | Aktif |
| `9925020` | Anisa Maulana | XI-1 | Pindah *(Ditolak saat login)* |

### B. Akun Guru & Wali Kelas (Login Menggunakan NIP & Password)
Halaman Login: `http://127.0.0.1:8000/login-guru`

| NIP | Nama Guru | Jabatan / Wali Kelas | Password | Status |
| :--- | :--- | :--- | :--- | :---: |
| `999000000000000003` | Asep Saepul Rohman, S.Pd. | Wali Kelas X-1 | `Dummy#2026` | Aktif |
| `999000000000000004` | Nenden Nurhayati, S.Pd. | Wali Kelas X-2 | `Dummy#2026` | Aktif |
| `999000000000000005` | Rudi Hermawan, S.Pd. | Wali Kelas XI-1 | `Dummy#2026` | Aktif |
| `999000000000000001` | Dra. Hj. Euis Kurniasih, M.Pd. | Kepala Sekolah | `Dummy#2026` | Aktif |
| `999000000000000002` | Drs. Dadang Supriatna, M.Pd. | Wakasek Kesiswaan | `Dummy#2026` | Aktif |
| `999000000000000010` | Rina Marlina, S.Pd., Gr. | Guru | `Dummy#2026` | Non-Aktif *(Ditolak)* |

---

## 6. Menjalankan Pengujian Otomatis (Testing)

Proyek ini dilengkapi skrip pengujian *End-to-End (E2E)* yang memverifikasi **18 skenario** mulai dari autentikasi siswa, proteksi sesi, validasi radius GPS SMAN Situraja, penentuan batas waktu 06.30 WIB, autentikasi guru, presensi manual guru, hingga pemeriksaan wali kelas per kelas dan tanggal:

```powershell
cd "c:\Users\Faris\Downloads\capstone 2.0\EDUAKRA"
php test_all_scenarios.php
```

---

&copy; 2026 **EDUKARA** — Sistem Informasi Kesiswaan SMA Negeri Situraja.
