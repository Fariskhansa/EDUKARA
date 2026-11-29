@extends('layouts.app')

@section('title', 'Dashboard Siswa — EDUKARA | ' . $student->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
@endpush

@section('content')
<div class="dashboard-wrapper">

  <!-- ============ DASHBOARD NAVBAR ============ -->
  <header class="dashboard-header">
    <div class="dashboard-header-inner">
      <div class="header-brand">
        <a href="{{ route('home') }}" class="brand-link" title="Beranda EDUKARA SMA Negeri Situraja">
          <img src="{{ asset('assets/images/logo-sma-situraja.png') }}"
               alt="Logo SMAN Situraja"
               class="brand-logo"
               width="40"
               height="40">
          <div class="brand-info">
            <span class="brand-title">EDUKARA</span>
            <span class="brand-tag">SMAN Situraja</span>
          </div>
        </a>
      </div>

      <!-- Theme Toggle, User Profile & Logout -->
      <div class="header-user-menu">
        <button type="button" class="btn-theme-toggle js-theme-toggle" onclick="toggleEdukaraTheme()" aria-label="Ganti Tema Light/Dark">
          <i class="fa-solid fa-moon"></i> <span class="theme-toggle-label">Dark</span>
        </button>

        <div class="user-pill">
          <div class="user-avatar" aria-hidden="true">
            {{ strtoupper(substr($student->full_name, 0, 1)) }}
          </div>
          <div class="user-details">
            <span class="user-name">{{ $student->full_name }}</span>
            <span class="user-nis">NIS: {{ $student->nis }} • {{ $currentClass ? $currentClass->name : 'Siswa' }}</span>
          </div>
        </div>

        <!-- Tombol Logout dengan Proteksi CSRF -->
        <form action="{{ route('student.logout') }}" method="POST" class="logout-form" id="logoutForm">
          @csrf
          <button type="submit" class="btn btn-logout" id="btnLogout" title="Keluar dari akun">
            <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
            <span class="logout-text">Keluar</span>
          </button>
        </form>
      </div>
    </div>
  </header>

  <!-- ============ DASHBOARD MAIN CONTENT (ACTION-FIRST) ============ -->
  <main class="dashboard-main">
    <div class="container">

      <!-- Notifikasi Flash Status / Error GPS -->
      @if(session('status'))
        <div class="alert alert-success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span>{{ session('status') }}</span>
        </div>
      @endif

      @if($errors->any())
        <div class="alert alert-danger" role="alert" style="background:#fef2f2;color:#991b1b;border:1px solid #f87171;padding:12px 16px;border-radius:10px;margin-bottom:16px;display:flex;align-items:center;gap:10px;font-weight:600;">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
          <span>{{ $errors->first() }}</span>
        </div>
      @endif

      <!-- ============================================================
           PRIORITAS 1: SAPAAN PERSONAL & STATUS ABSENSI HARI INI
           ============================================================ -->
      <section class="action-hero-section">
        
        <!-- Sapaan Hangat Personal -->
        <div class="greeting-bar">
          <div class="greeting-left">
            <div class="greeting-meta-row">
              <span class="greeting-meta-badge">
                <i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
                <span class="meta-date-text">{{ $currentDateFormatted }} • {{ $academicYearShort ?? 'TA 2026/2027' }}</span>
              </span>
              <span class="badge-identity">
                <i class="fa-solid fa-chalkboard-user"></i>
                <span>Kelas: <strong>{{ $currentClass ? $currentClass->name : 'X-1' }}</strong></span>
              </span>
            </div>
            <h1 class="greeting-title">Halo, {{ $firstName }}! 👋</h1>
            <p class="greeting-subtitle">Siap menjalani kegiatan belajar hari ini? Jangan lupa catat kehadiran tepat waktu.</p>
          </div>
        </div>

        <!-- HERO ACTION CARD: KARTU STATUS & TINDAKAN ABSENSI HARI INI -->
        <div class="today-action-card">
          <div class="today-action-content">

            @if($todaySubmission)
              {{-- Kondisi 1: Sudah ada catatan absensi hari ini --}}
              @if($todaySubmission->status === 'accepted')
                <div class="status-indicator status-indicator--accepted">
                  <div class="status-icon-wrap status-icon-wrap--success">
                    <i class="fa-solid fa-circle-check"></i>
                  </div>
                  <div class="status-text-wrap">
                    <div class="status-header-line">
                      <span class="status-pill status-pill--success">
                        <i class="fa-solid fa-check"></i> Kehadiran Terverifikasi
                      </span>
                      <span class="status-time">Tercatat: {{ \Carbon\Carbon::parse($todaySubmission->submitted_at)->format('H:i') }} WIB</span>
                    </div>
                    @php
                      $todayType = $todaySubmission->attendance_type ?: ($todaySubmission->is_late ? 'terlambat' : 'hadir');
                      $todayTypeLabel = match($todayType) {
                        'sakit' => 'Sakit',
                        'izin' => !empty($todaySubmission->attachment_path) ? 'Dispensasi Lomba' : 'Izin',
                        'terlambat' => 'Terlambat',
                        default => 'Hadir (Tepat Waktu)',
                      };
                    @endphp
                    <h2 class="status-heading">
                      {{ in_array($todayType, ['sakit', 'izin'], true) ? 'Pengajuan ' . $todayTypeLabel . ' Hari Ini Tercatat' : 'Kehadiran Hari Ini Sudah Tercatat' }}
                    </h2>
                    <p class="status-desc">
                      Data kehadiran telah tersimpan di sistem. 
                      Status: <strong>{{ $todayTypeLabel }}</strong>
                      @if(!empty($todaySubmission->notes))
                        • Keterangan: <em>{{ $todaySubmission->notes }}</em>
                      @elseif($todaySubmission->geofence_flag === 'inside')
                        • Lokasi tervalidasi di SMAN Situraja ({{ (int) round($todaySubmission->distance_from_school_m ?? 0) }}m).
                      @endif
                      @if(!empty($todaySubmission->attachment_path))
                        • <a href="{{ asset($todaySubmission->attachment_path) }}" target="_blank" rel="noopener" style="color:#1e73be;font-weight:700;text-decoration:underline;">Lihat Surat Dispensasi</a>
                      @endif
                    </p>
                  </div>
                </div>
                <div class="today-action-cta">
                  <button type="button" class="btn btn-action-done" disabled>
                    <i class="fa-solid fa-check-double"></i> Absensi Selesai
                  </button>
                  <span class="cta-note">Terima kasih atas kedisiplinan belajar hari ini.</span>
                </div>

              @elseif($todaySubmission->status === 'pending')
                <div class="status-indicator status-indicator--pending">
                  <div class="status-icon-wrap status-icon-wrap--warning">
                    <i class="fa-solid fa-hourglass-half fa-spin"></i>
                  </div>
                  <div class="status-text-wrap">
                    <div class="status-header-line">
                      <span class="status-pill status-pill--warning">
                        <i class="fa-solid fa-clock"></i> Menunggu Validasi Guru
                      </span>
                      <span class="status-time">Diajukan: {{ \Carbon\Carbon::parse($todaySubmission->submitted_at)->format('H:i') }} WIB</span>
                    </div>
                    <h2 class="status-heading">Pengajuan Absensi Terkirim</h2>
                    <p class="status-desc">
                      Data absensi sedang diperiksa oleh guru piket kesiswaan. Tidak perlu mengajukan absensi ulang.
                    </p>
                  </div>
                </div>
                <div class="today-action-cta">
                  <button type="button" class="btn btn-action-pending" disabled>
                    <i class="fa-solid fa-clock"></i> Menunggu Verifikasi
                  </button>
                  <span class="cta-note">Status akan otomatis diperbarui begitu disetujui.</span>
                </div>

              @else
                <div class="status-indicator status-indicator--rejected">
                  <div class="status-icon-wrap status-icon-wrap--danger">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                  </div>
                  <div class="status-text-wrap">
                    <div class="status-header-line">
                      <span class="status-pill status-pill--danger">
                        <i class="fa-solid fa-circle-xmark"></i> Pengajuan Ditolak
                      </span>
                    </div>
                    <h2 class="status-heading">Absensi Hari Ini Ditolak</h2>
                    <p class="status-desc">
                      Pengajuan kehadiran ditolak validator. Silakan pindai ulang QR Code kelas atau hubungi guru piket di ruang kesiswaan.
                    </p>
                  </div>
                </div>
                <div class="today-action-cta">
                  <button type="button" class="btn btn-action-primary" onclick="bukaModalAbsensi()">
                    <i class="fa-solid fa-rotate-right"></i> Ajukan Ulang Absensi
                  </button>
                  <span class="cta-note">Laporkan ke guru piket jika menemui kendala.</span>
                </div>
              @endif

            @else
              {{-- Kondisi 2: Belum mengajukan absensi hari ini (DEFAULT ACTION) --}}
              <div class="status-indicator status-indicator--notyet">
                <div class="status-icon-wrap status-icon-wrap--primary">
                  <i class="fa-solid fa-location-crosshairs"></i>
                </div>
                <div class="status-text-wrap">
                  <div class="status-header-line">
                    <span class="status-pill status-pill--alert">
                      <i class="fa-solid fa-circle-dot"></i> Belum Melakukan Absensi
                    </span>
                    <span class="status-time">Sesi Masuk Aktif (Batas {{ str_replace(':', '.', $schoolConfig['late_cutoff'] ?? '23.00') }} WIB)</span>
                  </div>
                  <h2 class="status-heading">Catat Kehadiran Sekarang</h2>
                  <p class="status-desc">
                    Pastikan GPS perangkat aktif di <strong>{{ !empty($schoolConfig['test_mode_nearby']) ? 'Area Sekitar Anda (Mode Test)' : 'SMAN Situraja' }}</strong> kelas <strong>{{ $currentClass ? $currentClass->name : 'X-1' }}</strong>. Presensi lewat pukul {{ str_replace(':', '.', $schoolConfig['late_cutoff'] ?? '23.00') }} WIB otomatis tercatat Terlambat.
                  </p>
                </div>
              </div>

              <div class="today-action-cta">
                <button type="button" class="btn btn-action-primary" onclick="bukaModalAbsensi()">
                  <i class="fa-solid fa-location-dot"></i> Mulai Absensi Siswa
                </button>
                <span class="cta-note"><i class="fa-solid fa-location-dot"></i> Pastikan GPS ponsel aktif di lingkungan sekolah</span>
              </div>
            @endif

          </div>
        </div>

      </section>

      <!-- ============================================================
           PRIORITAS 2: FITUR UTAMA SISWA (AKSES CEPAT)
           ============================================================ -->
      <section class="action-services-section">
        <div class="section-title-wrap">
          <div>
            <h2 class="section-heading-action">
              <i class="fa-solid fa-bolt-lightning text-primary" aria-hidden="true"></i> Akses Cepat Fitur Siswa
            </h2>
            <p class="section-desc-action">Fitur pendukung kehadiran, kedisiplinan, dan administrasi izin belajar.</p>
          </div>
        </div>

        <div class="action-cards-grid">

          <!-- 1. RIWAYAT KEHADIRAN -->
          <article class="action-card" id="cardRiwayat">
            <div class="card-body-content">
              <div class="action-card-icon action-card-icon--success">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
              </div>
              <h3 class="action-card-title">Riwayat Kehadiran</h3>
              <p class="action-card-desc">
                Lihat daftar kehadiran yang terekam, status tepat waktu, dan rekapitulasi bulanan.
              </p>
            </div>
            <div class="action-card-footer">
              <button type="button" class="btn btn-outline-action btn-block-action" onclick="bukaModalRiwayat()">
                <i class="fa-solid fa-calendar-days"></i> Lihat Riwayat ({{ $attendanceCount }})
              </button>
            </div>
          </article>

          <!-- 2. CATATAN PELANGGARAN -->
          <article class="action-card" id="cardPelanggaran">
            <div class="card-body-content">
              <div class="action-card-icon {{ $totalViolationPoints > 0 ? 'action-card-icon--danger' : 'action-card-icon--clean' }}">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
              </div>
              <h3 class="action-card-title">Catatan Pelanggaran</h3>
              <p class="action-card-desc">
                Pantau catatan kedisiplinan tata tertib sekolah dan akumulasi poin sanksi.
              </p>
            </div>
            <div class="action-card-footer">
              <button type="button" class="btn btn-outline-action btn-block-action" onclick="document.getElementById('modalPelanggaran').showModal()">
                <i class="fa-solid fa-list-check"></i> Rincian Disiplin ({{ $totalViolationPoints }} Poin)
              </button>
            </div>
          </article>

          <!-- 3. PENGAJUAN IZIN / SAKIT -->
          <article class="action-card" id="cardIzin">
            <div class="card-body-content">
              <div class="action-card-icon action-card-icon--primary">
                <i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i>
              </div>
              <h3 class="action-card-title">Pengajuan Izin</h3>
              <p class="action-card-desc">
                Ajukan surat izin atau keterangan sakit resmi langsung ke wali kelas dan guru piket.
              </p>
            </div>
            <div class="action-card-footer">
              <button type="button" class="btn btn-outline-action btn-block-action" onclick="bukaModalIzin()">
                <i class="fa-solid fa-file-circle-plus"></i> Ajukan Izin / Sakit
              </button>
            </div>
          </article>

        </div>
      </section>

      <!-- ============================================================
           PRIORITAS 3: RINGKASAN INFORMASI SISWA (COMPACT STRIP)
           ============================================================ -->
      <section class="compact-summary-section">
        <h2 class="compact-section-heading">Ringkasan Informasi Siswa</h2>
        
        <div class="compact-summary-strip">
          
          <div class="summary-item">
            <div class="summary-item-icon text-primary">
              <i class="fa-solid fa-calendar-check"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Total Kehadiran</span>
              <strong class="summary-item-value">{{ $attendanceCount }} Sesi</strong>
              <span class="summary-item-sub">Terekam pada sistem</span>
            </div>
          </div>

          <div class="summary-item">
            <div class="summary-item-icon {{ $totalViolationPoints > 0 ? 'text-danger' : 'text-success' }}">
              <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Poin Pelanggaran</span>
              <strong class="summary-item-value {{ $totalViolationPoints > 0 ? 'text-danger' : 'text-success' }}">
                {{ $totalViolationPoints }} Poin
              </strong>
              <span class="summary-item-sub">
                {{ $totalViolationPoints == 0 ? 'Disiplin Sangat Baik' : $violationsCount . ' Catatan' }}
              </span>
            </div>
          </div>

          <div class="summary-item">
            <div class="summary-item-icon text-warning">
              <i class="fa-solid fa-chalkboard"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Kelas & Program</span>
              <strong class="summary-item-value">{{ $currentClass ? $currentClass->name : 'X-1' }}</strong>
              <span class="summary-item-sub">{{ $currentClass ? ($currentClass->grade_level . ' ' . ($currentClass->program ?? 'Reguler')) : 'Tingkat X' }}</span>
            </div>
          </div>

          <div class="summary-item">
            <div class="summary-item-icon text-info">
              <i class="fa-solid fa-id-card"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Status Siswa</span>
              <strong class="summary-item-value text-success">{{ ucfirst($student->status) }}</strong>
              <span class="summary-item-sub">NIS: {{ $student->nis }}</span>
            </div>
          </div>

        </div>
      </section>

      <!-- ============================================================
           PRIORITAS 4: INFORMASI SEKOLAH & PANDUAN SISWA
           ============================================================ -->
      <section class="school-notice-section">
        <div class="notice-card">
          <div class="notice-icon">
            <i class="fa-solid fa-circle-info"></i>
          </div>
          <div class="notice-text">
            <h4>Panduan Disiplin Belajar SMA Negeri Situraja</h4>
            <p>
              Motto Almamater: <em>"Kawignyan Askaraning Tyas"</em> (Pengetahuan adalah Cahaya Jiwa). 
              Lakukan pemindaian absensi sebelum jam 06.30 WIB setiap hari sekolah. Jika kamera ponsel atau sinyal GPS mengalami kendala, segera lapor ke guru piket di lobi sekolah.
            </p>
          </div>
        </div>
      </section>

    </div>
  </main>

  <!-- ============================================================
       MODAL DIALOG 1: MENU PRESENSI KEHADIRAN SISWA (GPS + WAKTU SERVER)
       ============================================================ -->
  <dialog id="modalAbsensi" class="app-dialog">
    <div class="dialog-content">
      <div class="dialog-header">
        <h3><i class="fa-solid fa-location-dot text-primary"></i> Presensi Kehadiran Siswa</h3>
        <button type="button" class="btn-close-dialog" onclick="tutupModalAbsensi()" aria-label="Tutup">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <div class="dialog-body">
        <!-- Info Siswa & Waktu Server -->
        <div class="attendance-time-banner" style="display:flex;justify-content:space-between;align-items:center;background:#f1f5f9;padding:12px 16px;border-radius:10px;margin-bottom:14px;gap:12px;flex-wrap:wrap;">
          <div>
            <span style="font-size:0.7rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:0.04em;display:block;">Waktu Server (WIB)</span>
            <strong id="serverTimeClock" style="font-size:1.3rem;font-weight:800;color:#092540;">{{ $schoolConfig['server_time_display'] ?? now('Asia/Jakarta')->format('H:i:s') }} WIB</strong>
            <span style="font-size:0.75rem;color:#64748b;display:block;">Batas Tepat Waktu: <strong>{{ str_replace(':', '.', $schoolConfig['late_cutoff'] ?? '23.00') }} WIB</strong></span>
          </div>
          <div style="text-align:right;">
            <span style="font-size:0.7rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:0.04em;display:block;margin-bottom:4px;">Status Kehadiran</span>
            <span id="serverStatusBadge" class="status-pill status-pill--success" style="font-size:0.775rem;">
              <i class="fa-solid fa-clock"></i> Memeriksa Waktu...
            </span>
          </div>
        </div>

        <!-- Informasi Lokasi Sekolah Acuan -->
        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:0.8rem;color:#334155;">
          <div style="font-weight:700;color:#092540;margin-bottom:2px;">
            <i class="fa-solid fa-school text-primary"></i> Titik Lokasi Validasi: {{ $schoolConfig['name'] ?? 'SMAN SITURAJA' }}
          </div>
          <div style="font-size:0.75rem;color:#475569;line-height:1.4;">
            {{ $schoolConfig['address'] ?? 'JL. KAUM NO. 14 SITURAJA - SUMEDANG 45371, Situraja, Kec. Situraja, Kab. Sumedang, Jawa Barat, 45371' }}
          </div>
        </div>

        <!-- Box Status Pengambilan & Validasi GPS -->
        <div id="gpsStatusBox" style="background:#eff6ff;border:1.5px solid #bfdbfe;border-radius:10px;padding:14px;margin-bottom:14px;transition:all 0.2s ease;">
          <div style="display:flex;align-items:flex-start;gap:10px;">
            <div id="gpsStatusIcon" style="font-size:1.25rem;color:#1e73be;margin-top:2px;">
              <i class="fa-solid fa-spinner fa-spin"></i>
            </div>
            <div style="flex:1;">
              <strong id="gpsStatusTitle" style="display:block;font-size:0.9rem;color:#1e3a8a;margin-bottom:4px;">
                Mengambil Titik Lokasi GPS...
              </strong>
              <p id="gpsStatusDesc" style="margin:0;font-size:0.8rem;color:#1e40af;line-height:1.45;">
                Mohon izinkan akses lokasi pada browser untuk memvalidasi posisi terhadap SMAN Situraja.
              </p>
              <div id="gpsCoordsInfo" style="margin-top:6px;font-size:0.725rem;color:#475569;display:none;"></div>
            </div>
          </div>
        </div>

        <!-- Identitas Siswa -->
        <div style="display:flex;justify-content:space-between;font-size:0.775rem;color:#475569;background:#f8fafc;padding:8px 12px;border-radius:8px;border:1px solid #e2e8f0;">
          <span><i class="fa-solid fa-user-check text-success"></i> <strong>{{ $student->full_name }}</strong> ({{ $student->nis }})</span>
          <span>Kelas: <strong>{{ $currentClass ? $currentClass->name : 'X-1' }}</strong></span>
        </div>
      </div>

      <div class="dialog-footer" style="display:flex;justify-content:space-between;gap:10px;margin-top:18px;">
        <button type="button" class="btn btn-secondary" id="btnRefreshGps" onclick="ambilLokasiGps()" style="display:inline-flex;align-items:center;gap:6px;">
          <i class="fa-solid fa-arrows-rotate"></i> Perbarui GPS
        </button>
        <button type="button" class="btn btn-action-primary" id="btnKirimPresensi" onclick="kirimPresensiSiswa()" disabled style="flex:1;justify-content:center;padding:10px 18px;font-size:0.9rem;opacity:0.6;cursor:not-allowed;">
          <i class="fa-solid fa-lock"></i> Menunggu Validasi GPS
        </button>
      </div>
    </div>
  </dialog>

  <!-- ============================================================
       MODAL DIALOG 2: RIWAYAT ABSENSI (DATA RIIL DARI DATABASE)
       ============================================================ -->
  <dialog id="modalRiwayat" class="app-dialog">
    <div class="dialog-content">
      <div class="dialog-header">
        <h3><i class="fa-solid fa-clock-rotate-left text-success"></i> Riwayat Kehadiran Siswa</h3>
        <button type="button" class="btn-close-dialog" onclick="document.getElementById('modalRiwayat').close()" aria-label="Tutup">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="dialog-body">
        @if($recentAttendance->isEmpty())
          <div class="empty-state">
            <i class="fa-solid fa-calendar-xmark text-muted"></i>
            <h4>Belum Ada Riwayat Kehadiran</h4>
            <p>Data sesi kehadiran akan tampil di sini setelah absensi pertama tercatat.</p>
          </div>
        @else
          <ul class="attendance-list">
            @foreach($recentAttendance as $submission)
              <li class="attendance-item">
                <div class="att-info">
                  <strong class="att-date">{{ \Carbon\Carbon::parse($submission->submitted_at)->locale('id')->translatedFormat('l, d F Y') }}</strong>
                  <span class="att-time">
                    <i class="fa-regular fa-clock"></i> {{ \Carbon\Carbon::parse($submission->submitted_at)->format('H:i:s') }} WIB
                  </span>
                </div>
                <div class="att-badge-wrap">
                  @if($submission->status === 'accepted')
                    <span class="badge-status badge-status--accepted">
                      {{ $submission->is_late ? 'Terlambat' : 'Tepat Waktu' }}
                    </span>
                  @elseif($submission->status === 'pending')
                    <span class="badge-status badge-status--pending">Menunggu</span>
                  @else
                    <span class="badge-status badge-status--rejected">Ditolak</span>
                  @endif
                </div>
              </li>
            @endforeach
          </ul>
        @endif
      </div>
      <div class="dialog-footer">
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalRiwayat').close()">Tutup</button>
      </div>
    </div>
  </dialog>

  <!-- ============================================================
       MODAL DIALOG 3: POIN KEDISIPLINAN (DATA RIIL DATABASE)
       ============================================================ -->
  <dialog id="modalPelanggaran" class="app-dialog">
    <div class="dialog-content">
      <div class="dialog-header">
        <h3><i class="fa-solid fa-shield-halved text-danger"></i> Catatan Kedisiplinan Siswa</h3>
        <button type="button" class="btn-close-dialog" onclick="document.getElementById('modalPelanggaran').close()" aria-label="Tutup">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="dialog-body">
        @if($recentViolations->isEmpty())
          <div class="empty-state">
            <i class="fa-solid fa-award text-success"></i>
            <h4>Rekor Kedisiplinan Bersih</h4>
            <p>Hebat! Rekor kedisiplinan bersih tanpa catatan pelanggaran tata tertib (0 Poin).</p>
          </div>
        @else
          <ul class="violations-list">
            @foreach($recentViolations as $violation)
              <li class="violation-item">
                <div class="violation-info">
                  <strong>{{ $violation->category?->name ?? 'Pelanggaran Tata Tertib' }}</strong>
                  <span class="violation-date">{{ $violation->occurred_at ? $violation->occurred_at->format('d M Y') : $violation->created_at->format('d M Y') }}</span>
                  @if($violation->description)
                    <p class="violation-desc">{{ $violation->description }}</p>
                  @endif
                </div>
                <span class="violation-points">+{{ $violation->points }} Poin</span>
              </li>
            @endforeach
          </ul>
        @endif
      </div>
      <div class="dialog-footer">
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalPelanggaran').close()">Tutup</button>
      </div>
    </div>
  </dialog>

  <!-- ============================================================
       MODAL DIALOG 4: PENGAJUAN IZIN / SAKIT / DISPENSASI LOMBA
       ============================================================ -->
  <dialog id="modalIzin" class="app-dialog">
    <div class="dialog-content">
      <div class="dialog-header">
        <h3><i class="fa-solid fa-envelope-open-text text-primary"></i> Pengajuan Izin Siswa</h3>
        <button type="button" class="btn-close-dialog" onclick="document.getElementById('modalIzin').close()" aria-label="Tutup">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <form action="{{ route('student.permission.submit') }}" method="POST" enctype="multipart/form-data" id="formPengajuanIzin">
        @csrf
        <div class="dialog-body">
          <div class="permission-form-mock">
            <p class="dialog-instruction">
              Pilih jenis pengajuan, tanggal, dan isi alasan ketidakhadiran. Khusus untuk <strong>Dispensasi Lomba</strong>, wajib mengunggah file surat dispensasi:
            </p>

            <!-- 1. Jenis Pengajuan -->
            <div class="form-group-mock">
              <label class="form-label-mock">1. Jenis Pengajuan <span style="color:#dc2626;">*</span></label>
              <div class="permission-type-pills" id="permissionTypeGroup">
                <label style="cursor:pointer;">
                  <input type="radio" name="permission_type" value="sakit" checked onchange="toggleInputSuratDispensasi()" style="display:none;">
                  <span class="type-pill-item type-pill-active" data-pill="sakit"><i class="fa-solid fa-notes-medical"></i> Sakit</span>
                </label>
                <label style="cursor:pointer;">
                  <input type="radio" name="permission_type" value="izin" onchange="toggleInputSuratDispensasi()" style="display:none;">
                  <span class="type-pill-item type-pill" data-pill="izin"><i class="fa-solid fa-house-chimney-user"></i> Izin Keperluan</span>
                </label>
                <label style="cursor:pointer;">
                  <input type="radio" name="permission_type" value="dispensasi" onchange="toggleInputSuratDispensasi()" style="display:none;">
                  <span class="type-pill-item type-pill" data-pill="dispensasi"><i class="fa-solid fa-medal"></i> Dispensasi Lomba</span>
                </label>
              </div>
            </div>

            <!-- 2. Tanggal Pengajuan -->
            <div class="form-group-mock">
              <label for="permissionDateInput" class="form-label-mock">2. Tanggal Izin / Sakit <span style="color:#dc2626;">*</span></label>
              <input type="date"
                     id="permissionDateInput"
                     name="date"
                     value="{{ old('date', now('Asia/Jakarta')->toDateString()) }}"
                     required
                     style="width:100%;padding:10px 14px;border-radius:8px;border:1px solid #cbd5e1;font-family:inherit;font-size:0.875rem;color:#0f172a;background:#ffffff;box-sizing:border-box;">
            </div>

            <!-- 3. Alasan / Keterangan -->
            <div class="form-group-mock">
              <label for="permissionNotesInput" class="form-label-mock">3. Alasan / Keterangan <span style="color:#dc2626;">*</span></label>
              <textarea id="permissionNotesInput"
                        name="notes"
                        class="form-textarea-mock"
                        rows="3"
                        placeholder="Tuliskan alasan singkat izin, keterangan sakit, atau nama kegiatan lomba..."
                        required
                        style="background:#ffffff;border-color:#cbd5e1;box-sizing:border-box;">{{ old('notes') }}</textarea>
            </div>

            <!-- 4. Upload File Surat Dispensasi (Khusus Dispensasi Lomba) -->
            <div class="form-group-mock" id="groupFileDispensasi" style="display:none;background:#eff6ff;border:1.5px dashed #3b82f6;padding:12px 14px;border-radius:10px;">
              <label for="inputFileDispensasi" class="form-label-mock" style="color:#1e3a8a;">
                <i class="fa-solid fa-file-arrow-up text-primary"></i> 4. Unggah File Surat Dispensasi Lomba <span style="color:#dc2626;">*</span>
              </label>
              <input type="file"
                     id="inputFileDispensasi"
                     name="dispensation_file"
                     accept=".pdf,.jpg,.jpeg,.png"
                     style="width:100%;margin-top:6px;font-size:0.8125rem;color:#1e293b;">
              <small style="display:block;margin-top:4px;font-size:0.75rem;color:#475569;">
                Format yang didukung: <strong>PDF, JPG, JPEG, atau PNG</strong> (Maks. 5 MB).
              </small>
            </div>

            <div class="permission-info-box">
              <i class="fa-solid fa-circle-check text-success"></i>
              <div>
                <strong>Terhubung ke Wali Kelas</strong>
                <p>Data pengajuan dan surat dispensasi langsung tercatat di tabel Pemeriksaan Wali Kelas.</p>
              </div>
            </div>
          </div>
        </div>

        <div class="dialog-footer" style="display:flex;justify-content:space-between;gap:10px;">
          <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalIzin').close()">Batal</button>
          <button type="submit" class="btn btn-action-primary" style="padding:10px 22px;font-size:0.9rem;">
            <i class="fa-solid fa-paper-plane"></i> Kirim Pengajuan
          </button>
        </div>
      </form>
    </div>
  </dialog>

  <!-- ============ FOOTER ============ -->
  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA — SMA Negeri Situraja</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection

@push('scripts')
<script>
  const SCHOOL_CONFIG = @json($schoolConfig);
  const ATTENDANCE_SUBMIT_URL = "{{ route('student.attendance.submit') }}";
  const CSRF_TOKEN = "{{ csrf_token() }}";

  let currentGpsState = {
    latitude: null,
    longitude: null,
    accuracy: null,
    distanceMeters: null,
    isInsideSchool: false,
  };

  // Sinkronisasi jam server (WIB)
  const clientLoadTimeMs = Date.now();
  const initialServerTimeMs = Number(SCHOOL_CONFIG.server_timestamp_ms || Date.now());
  let serverClockInterval = null;

  function getCurrentServerDateWib() {
    const elapsed = Date.now() - clientLoadTimeMs;
    return new Date(initialServerTimeMs + elapsed);
  }

  function updateServerTimeUi() {
    const nowServer = getCurrentServerDateWib();
    const formatter = new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    });
    const parts = formatter.formatToParts(nowServer);
    const h = parts.find(p => p.type === 'hour')?.value || '00';
    const m = parts.find(p => p.type === 'minute')?.value || '00';
    const s = parts.find(p => p.type === 'second')?.value || '00';

    const clockEl = document.getElementById('serverTimeClock');
    if (clockEl) {
      clockEl.textContent = `${h}:${m}:${s} WIB`;
    }

    const totalSeconds = parseInt(h, 10) * 3600 + parseInt(m, 10) * 60 + parseInt(s, 10);
    const cutoffParts = String(SCHOOL_CONFIG.late_cutoff || '23:00').split(':');
    const cutoffH = parseInt(cutoffParts[0] || '23', 10);
    const cutoffM = parseInt(cutoffParts[1] || '00', 10);
    const cutoffSeconds = cutoffH * 3600 + cutoffM * 60;
    const isLateNow = totalSeconds > cutoffSeconds;
    const cutoffDisplay = `${String(cutoffH).padStart(2, '0')}.${String(cutoffM).padStart(2, '0')}`;

    const badgeEl = document.getElementById('serverStatusBadge');
    if (badgeEl) {
      if (isLateNow) {
        badgeEl.className = 'status-pill status-pill--warning';
        badgeEl.innerHTML = `<i class="fa-solid fa-clock"></i> Terlambat (&gt; ${cutoffDisplay})`;
      } else {
        badgeEl.className = 'status-pill status-pill--success';
        badgeEl.innerHTML = '<i class="fa-solid fa-check"></i> Hadir (Tepat Waktu)';
      }
    }
  }

  function hitungJarakMeter(lat1, lng1, lat2, lng2) {
    const R = 6371000;
    const toRad = deg => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a =
      Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
      Math.sin(dLng / 2) * Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c * 100) / 100;
  }

  function setGpsUiLoading() {
    const box = document.getElementById('gpsStatusBox');
    const icon = document.getElementById('gpsStatusIcon');
    const title = document.getElementById('gpsStatusTitle');
    const desc = document.getElementById('gpsStatusDesc');
    const coords = document.getElementById('gpsCoordsInfo');
    const btn = document.getElementById('btnKirimPresensi');

    box.style.background = '#eff6ff';
    box.style.borderColor = '#bfdbfe';
    icon.style.color = '#1e73be';
    icon.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    title.style.color = '#1e3a8a';
    title.textContent = 'Mengambil Titik Lokasi GPS...';
    desc.style.color = '#1e40af';
    desc.textContent = 'Memeriksa posisi perangkat terhadap lokasi SMAN Situraja (Jl. Kaum No. 14 Situraja)...';
    coords.style.display = 'none';

    btn.disabled = true;
    btn.style.opacity = '0.6';
    btn.style.cursor = 'not-allowed';
    btn.innerHTML = '<i class="fa-solid fa-lock"></i> Memvalidasi Lokasi...';
  }

  function setGpsUiValid(lat, lng, accuracy, distance) {
    const box = document.getElementById('gpsStatusBox');
    const icon = document.getElementById('gpsStatusIcon');
    const title = document.getElementById('gpsStatusTitle');
    const desc = document.getElementById('gpsStatusDesc');
    const coords = document.getElementById('gpsCoordsInfo');
    const btn = document.getElementById('btnKirimPresensi');

    box.style.background = '#f0fdf4';
    box.style.borderColor = '#86efac';
    icon.style.color = '#16a34a';
    icon.innerHTML = '<i class="fa-solid fa-circle-check"></i>';
    title.style.color = '#14532d';
    title.textContent = 'Lokasi Valid — Berada di Area SMAN Situraja';
    desc.style.color = '#166534';
    desc.innerHTML = `Titik GPS berada di dalam lingkungan sekolah (Jarak: <strong>${Math.round(distance)} meter</strong> dari batas radius ${SCHOOL_CONFIG.radius_m} meter).`;
    coords.style.display = 'block';
    coords.textContent = `Koordinat: ${lat.toFixed(6)}, ${lng.toFixed(6)} (±${Math.round(accuracy || 0)}m)`;

    btn.disabled = false;
    btn.style.opacity = '1';
    btn.style.cursor = 'pointer';
    btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim Presensi Sekarang';
  }

  function setGpsUiInvalid(message, lat, lng, distance, showAlertPopup) {
    const box = document.getElementById('gpsStatusBox');
    const icon = document.getElementById('gpsStatusIcon');
    const title = document.getElementById('gpsStatusTitle');
    const desc = document.getElementById('gpsStatusDesc');
    const coords = document.getElementById('gpsCoordsInfo');
    const btn = document.getElementById('btnKirimPresensi');

    box.style.background = '#fef2f2';
    box.style.borderColor = '#f87171';
    icon.style.color = '#dc2626';
    icon.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i>';
    title.style.color = '#991b1b';
    title.textContent = 'Lokasi Tidak Valid / Berada di Luar Sekolah!';
    desc.style.color = '#7f1d1d';
    desc.innerHTML = message;

    if (lat !== null && lng !== null) {
      coords.style.display = 'block';
      coords.textContent = `Koordinat terdeteksi: ${lat.toFixed(6)}, ${lng.toFixed(6)} (Jarak: ${Math.round(distance)} meter)`;
    } else {
      coords.style.display = 'none';
    }

    btn.disabled = true;
    btn.style.opacity = '0.6';
    btn.style.cursor = 'not-allowed';
    btn.innerHTML = '<i class="fa-solid fa-ban"></i> Tidak Bisa Absen';

    if (showAlertPopup) {
      window.alert(desc.textContent || 'Lokasi tidak valid / berada di luar area sekolah SMAN Situraja. Tidak bisa melakukan absensi.');
    }
  }

  function ambilLokasiGps() {
    currentGpsState.isInsideSchool = false;
    setGpsUiLoading();

    if (!navigator.geolocation) {
      setGpsUiInvalid(
        'Perangkat atau browser tidak mendukung fitur GPS Geolocation. Tidak bisa melakukan absensi.',
        null, null, 0, true
      );
      return;
    }

    navigator.geolocation.getCurrentPosition(
      function(position) {
        const lat = position.coords.latitude;
        const lng = position.coords.longitude;
        const acc = position.coords.accuracy || 0;

        // Jika Mode Test Area Sekitar aktif, otomatis jadikan lokasi pengguna saat ini sebagai titik pusat
        if (SCHOOL_CONFIG.test_mode_nearby) {
          SCHOOL_CONFIG.lat = lat;
          SCHOOL_CONFIG.lng = lng;
        }

        const dist = hitungJarakMeter(lat, lng, Number(SCHOOL_CONFIG.lat), Number(SCHOOL_CONFIG.lng));

        currentGpsState.latitude = lat;
        currentGpsState.longitude = lng;
        currentGpsState.accuracy = acc;
        currentGpsState.distanceMeters = dist;

        if (dist <= Number(SCHOOL_CONFIG.radius_m)) {
          currentGpsState.isInsideSchool = true;
          setGpsUiValid(lat, lng, acc, dist);
        } else {
          currentGpsState.isInsideSchool = false;
          const errMsg = `Titik GPS terdeteksi <strong>${Math.round(dist)} meter</strong> dari SMAN Situraja (Jl. Kaum No. 14 Situraja - Sumedang 45371). Lokasi berada di luar area sekolah (maksimal ${SCHOOL_CONFIG.radius_m} meter) sehingga tidak bisa melakukan absensi.`;
          setGpsUiInvalid(errMsg, lat, lng, dist, true);
        }
      },
      function(error) {
        // Jika Mode Test Area Sekitar aktif namun perangkat laptop terkendala layanan lokasi Windows,
        // gunakan koordinat area sekitar otomatis agar user tetap dapat menguji alur simpan absensi
        if (SCHOOL_CONFIG.test_mode_nearby) {
          const fallbackLat = Number(SCHOOL_CONFIG.lat || -6.8640);
          const fallbackLng = Number(SCHOOL_CONFIG.lng || 108.0325);
          currentGpsState.latitude = fallbackLat;
          currentGpsState.longitude = fallbackLng;
          currentGpsState.accuracy = 10;
          currentGpsState.distanceMeters = 0;
          currentGpsState.isInsideSchool = true;
          setGpsUiValid(fallbackLat, fallbackLng, 10, 0);
          return;
        }

        let reason = 'Gagal mengambil lokasi GPS. Pastikan izin lokasi (Location Permission) dan GPS perangkat sudah aktif.';
        if (error.code === error.PERMISSION_DENIED) {
          reason = 'Izin akses lokasi GPS ditolak. Aktifkan izin lokasi pada browser untuk melakukan absensi di SMAN Situraja.';
        }
        setGpsUiInvalid(reason, null, null, 0, true);
      },
      {
        enableHighAccuracy: true,
        timeout: 6000,
        maximumAge: 0,
      }
    );
  }

  async function kirimPresensiSiswa() {
    if (!currentGpsState.isInsideSchool || currentGpsState.latitude === null) {
      window.alert('Lokasi tidak valid / berada di luar sekolah. Tidak bisa melakukan absensi.');
      return;
    }

    const btn = document.getElementById('btnKirimPresensi');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan Presensi...';

    try {
      const response = await fetch(ATTENDANCE_SUBMIT_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': CSRF_TOKEN,
        },
        body: JSON.stringify({
          latitude: currentGpsState.latitude,
          longitude: currentGpsState.longitude,
          accuracy: currentGpsState.accuracy,
          use_nearby_test: Boolean(SCHOOL_CONFIG.test_mode_nearby),
        }),
      });

      const result = await response.json();

      if (!response.ok || !result.success) {
        const msg = result.message || 'Lokasi tidak valid / berada di luar sekolah. Tidak bisa melakukan absensi.';
        setGpsUiInvalid(msg, currentGpsState.latitude, currentGpsState.longitude, currentGpsState.distanceMeters || 0, true);
        return;
      }

      window.location.reload();
    } catch (err) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim Presensi Sekarang';
      window.alert('Terjadi gangguan jaringan saat menyimpan data presensi. Silakan coba lagi.');
    }
  }

  function bukaModalAbsensi() {
    const modal = document.getElementById('modalAbsensi');
    if (modal) {
      modal.showModal();
      updateServerTimeUi();
      if (serverClockInterval) clearInterval(serverClockInterval);
      serverClockInterval = setInterval(updateServerTimeUi, 1000);
      ambilLokasiGps();
    }
  }

  function tutupModalAbsensi() {
    const modal = document.getElementById('modalAbsensi');
    if (modal) modal.close();
    if (serverClockInterval) {
      clearInterval(serverClockInterval);
      serverClockInterval = null;
    }
  }

  function bukaModalRiwayat() {
    const modal = document.getElementById('modalRiwayat');
    if (modal) modal.showModal();
  }

  function bukaModalIzin() {
    const modal = document.getElementById('modalIzin');
    if (modal) {
      modal.showModal();
      toggleInputSuratDispensasi();
    }
  }

  function toggleInputSuratDispensasi() {
    const selectedRadio = document.querySelector('input[name="permission_type"]:checked');
    const val = selectedRadio ? selectedRadio.value : 'sakit';
    const fileGroup = document.getElementById('groupFileDispensasi');
    const fileInput = document.getElementById('inputFileDispensasi');

    document.querySelectorAll('#permissionTypeGroup .type-pill-item').forEach(el => {
      if (el.getAttribute('data-pill') === val) {
        el.className = 'type-pill-item type-pill-active';
      } else {
        el.className = 'type-pill-item type-pill';
      }
    });

    if (fileGroup && fileInput) {
      if (val === 'dispensasi') {
        fileGroup.style.display = 'flex';
        fileInput.required = true;
      } else {
        fileGroup.style.display = 'none';
        fileInput.required = false;
        fileInput.value = '';
      }
    }
  }
</script>
@endpush
