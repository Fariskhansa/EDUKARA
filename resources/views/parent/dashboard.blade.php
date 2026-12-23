@extends('layouts.app')

@section('title', 'Dashboard Orang Tua — EDUKARA | ' . $student->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .parent-attendance-grid {
      display: grid;
      grid-template-columns: repeat(5, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 22px;
    }
    .parent-violation-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 22px;
    }
    .parent-info-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 12px;
    }
    .parent-info-item {
      background: #f8fafc;
      border: 1px solid var(--color-border, #e2e8f0);
      border-radius: 12px;
      padding: 12px 14px;
    }
    .parent-info-label {
      display: block;
      font-size: 0.74rem;
      font-weight: 700;
      color: var(--color-text-muted, #475569);
      margin-bottom: 4px;
    }
    .parent-info-value {
      display: block;
      font-size: 0.95rem;
      font-weight: 800;
      color: var(--color-primary-dark, #092540);
    }
    .v-stat-icon--green {
      background: #dcfce7;
      color: #15803d;
    }
    @media (max-width: 1024px) {
      .parent-attendance-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }
      .parent-info-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
      .parent-violation-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    @media (max-width: 640px) {
      .parent-attendance-grid,
      .parent-violation-grid,
      .parent-info-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  <!-- ============ DASHBOARD NAVBAR ORANG TUA ============ -->
  <header class="dashboard-header">
    <div class="dashboard-header-inner">
      <div class="header-brand">
        <a href="{{ route('home') }}" class="brand-link" title="Beranda EDUKARA {{ $schoolName }}">
          <img src="{{ $schoolLogoUrl }}"
               alt="Logo {{ $schoolName }}"
               class="brand-logo"
               width="40"
               height="40">
          <div class="brand-info">
            <span class="brand-title">EDUKARA</span>
            <span class="brand-tag">Portal Orang Tua &bull; {{ $schoolName }}</span>
          </div>
        </a>
      </div>

      <div class="header-user-menu">
        <div class="user-pill">
          <div class="user-avatar" aria-hidden="true">
            {{ strtoupper(substr($student->full_name, 0, 1)) }}
          </div>
          <div class="user-details">
            <span class="user-name">Orang Tua / Wali &mdash; {{ $student->full_name }}</span>
            <span class="user-nis">NIS Anak: {{ $student->nis }}</span>
          </div>
        </div>

        <form action="{{ route('parent.logout') }}" method="POST" class="logout-form">
          @csrf
          <button type="submit" class="btn btn-logout" title="Keluar dari Portal Orang Tua">
            <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
            <span class="logout-text">Keluar</span>
          </button>
        </form>
      </div>
    </div>
  </header>

  <!-- ============ NAVIGASI PORTAL ORANG TUA (KHUSUS ORANG TUA) ============ -->
  <nav class="violation-subnav-wrap" aria-label="Navigasi Portal Orang Tua">
    <div class="violation-subnav">
      <a href="#informasiSiswa" class="v-subnav-link is-active">
        <i class="fa-solid fa-user-graduate" aria-hidden="true"></i>
        <span>Informasi Siswa</span>
      </a>
      <a href="#ringkasanStatistik" class="v-subnav-link">
        <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
        <span>Ringkasan Presensi &amp; Pelanggaran</span>
      </a>
      <a href="#riwayatPresensi" class="v-subnav-link">
        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
        <span>Riwayat Presensi</span>
      </a>
      <a href="#riwayatPelanggaran" class="v-subnav-link">
        <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
        <span>Riwayat Pelanggaran</span>
      </a>
      <a href="#suratPeringatan" class="v-subnav-link">
        <i class="fa-solid fa-file-circle-exclamation" aria-hidden="true"></i>
        <span>Surat Peringatan (SP)</span>
        @if($activeWarnings->isNotEmpty())
          <span class="v-badge v-badge--berat" style="padding:1px 7px;">{{ $activeWarnings->count() }}</span>
        @endif
      </a>
      <span class="v-subnav-link v-subnav-link--secondary" style="cursor:default;">
        <i class="fa-solid fa-eye" aria-hidden="true"></i>
        <span>Mode Pemantauan (Read-Only)</span>
      </span>
    </div>
  </nav>

  <!-- ============ MAIN CONTENT DASHBOARD ORANG TUA ============ -->
  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true" style="margin-top:2px;"></i>
          <div>{{ session('status') }}</div>
        </div>
      @endif

      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true" style="margin-top:2px;"></i>
          <div>
            <strong>Periksa Filter Periode:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      @if($activeWarnings->isNotEmpty())
        <section id="parentSpWarningBanner" role="alert" style="background:#fef2f2;border:2px solid #dc2626;border-left:8px solid #b91c1c;border-radius:14px;padding:16px 20px;margin-bottom:20px;box-shadow:0 6px 18px rgba(185,28,28,0.12);">
          <div style="display:flex;align-items:flex-start;gap:12px;">
            <div style="font-size:1.5rem;color:#b91c1c;margin-top:2px;"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div style="flex:1;">
              <h2 style="margin:0 0 6px;font-size:1.05rem;font-weight:800;color:#991b1b;">
                WARNING PEMANGGILAN ORANG TUA / WALI &amp; SURAT PERINGATAN ({{ $activeWarnings->count() }} SP Aktif)
              </h2>
              <div style="display:flex;flex-direction:column;gap:10px;">
                @foreach($activeWarnings as $aw)
                  <div style="background:#ffffff;border:1px solid #fecaca;border-radius:10px;padding:12px 14px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:6px;">
                      <span class="v-badge" style="{{ $aw->type_badge_style }}">{{ $aw->type_label }}</span>
                      <span style="font-size:0.78rem;color:#64748b;">Diterbitkan: {{ $aw->issued_date->locale('id')->translatedFormat('d F Y') }} • Oleh: {{ $aw->issuer_display_name }}</span>
                    </div>
                    <p style="margin:0 0 8px;font-size:0.88rem;color:#0f172a;">{{ $aw->reason }}</p>
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                      @if($aw->summons_date)
                        <span style="font-size:0.82rem;font-weight:800;color:#991b1b;background:#fee2e2;padding:5px 10px;border-radius:8px;">
                          <i class="fa-solid fa-calendar-day"></i>
                          Pemanggilan per tanggal: {{ $aw->summons_date->locale('id')->translatedFormat('d F Y') }}
                          @if($aw->summons_time) • {{ $aw->summons_time }} @endif
                          @if($aw->summons_location) • {{ $aw->summons_location }} @endif
                        </span>
                      @else
                        <span style="font-size:0.8rem;color:#64748b;">Jadwal pemanggilan menyusul / hubungi pihak sekolah.</span>
                      @endif
                      @if($aw->evidence_path)
                        <a href="{{ asset($aw->evidence_path) }}" target="_blank" rel="noopener" class="v-btn v-btn-outline v-btn-sm" style="text-decoration:none;border-color:#fca5a5;color:#991b1b;">
                          <i class="fa-solid fa-paperclip"></i><span>Lihat Bukti SP</span>
                        </a>
                      @endif
                    </div>
                  </div>
                @endforeach
              </div>
            </div>
          </div>
        </section>
      @endif

      <!-- Sapaan & Identitas -->
      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
            {{ $todayFormatted }} &bull; Portal Orang Tua / Wali
          </span>
          <h1 class="v-page-title">Pemantauan Siswa: {{ $student->full_name }}</h1>
          <p class="v-page-subtitle">
            Pantau kehadiran harian dan catatan kedisiplinan putra/putri Anda secara langsung dan akurat.
          </p>
        </div>
      </div>

      <!-- Filter Status Presensi, Jenis Pelanggaran & Periode -->
      <section class="v-card" aria-label="Filter Pemantauan">
        <form action="{{ route('parent.dashboard') }}" method="GET" class="v-filter-grid">
          <div class="v-field">
            <label for="parentAttendanceStatus" class="v-label">Status Presensi</label>
            <select id="parentAttendanceStatus" name="attendance_status" class="v-select">
              <option value="">Semua Status Presensi</option>
              <option value="hadir" @selected($filters['attendance_status'] === 'hadir')>Hadir (Tepat Waktu)</option>
              <option value="terlambat" @selected($filters['attendance_status'] === 'terlambat')>Terlambat</option>
              <option value="izin" @selected($filters['attendance_status'] === 'izin')>Izin</option>
              <option value="sakit" @selected($filters['attendance_status'] === 'sakit')>Sakit</option>
              <option value="alpa" @selected($filters['attendance_status'] === 'alpa')>Alpa / Ditolak</option>
            </select>
          </div>

          <div class="v-field">
            <label for="parentViolationCategory" class="v-label">Jenis Pelanggaran</label>
            <select id="parentViolationCategory" name="violation_category_id" class="v-select">
              <option value="">Semua Jenis Pelanggaran</option>
              @foreach($violationCategories as $vCat)
                <option value="{{ $vCat->id }}" @selected((int) $filters['violation_category_id'] === (int) $vCat->id)>
                  {{ $vCat->name }} ({{ $vCat->default_points }} Poin)
                </option>
              @endforeach
            </select>
          </div>

          <div class="v-field">
            <label for="parentStartDate" class="v-label">Tanggal Awal</label>
            <input type="date"
                   id="parentStartDate"
                   name="start_date"
                   class="v-input"
                   value="{{ $filters['start_date'] }}">
          </div>

          <div class="v-field">
            <label for="parentEndDate" class="v-label">Tanggal Akhir</label>
            <input type="date"
                   id="parentEndDate"
                   name="end_date"
                   class="v-input"
                   value="{{ $filters['end_date'] }}">
          </div>

          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-navy">
              <i class="fa-solid fa-filter" aria-hidden="true"></i>
              <span>Terapkan Filter</span>
            </button>
            @if($filters['attendance_status'] || $filters['violation_category_id'] || $filters['start_date'] || $filters['end_date'])
              <a href="{{ route('parent.dashboard') }}" class="v-btn v-btn-outline" title="Reset Filter">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
              </a>
            @endif
          </div>
        </form>
      </section>

      <!-- B. INFORMASI SISWA -->
      <section class="v-card" id="informasiSiswa" aria-label="Informasi Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-id-card" aria-hidden="true"></i>
              Informasi Siswa
            </h2>
            <p class="v-card-desc">Identitas kesiswaan aktif berdasarkan NIS yang digunakan saat login.</p>
          </div>
          <span class="v-badge v-badge--active">Status: {{ ucfirst($student->status) }}</span>
        </div>

        <div class="parent-info-grid">
          <div class="parent-info-item">
            <span class="parent-info-label">Nama Lengkap Siswa</span>
            <span class="parent-info-value">{{ $student->full_name }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Nomor Induk Siswa (NIS)</span>
            <span class="parent-info-value">{{ $student->nis }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Kelas &amp; Program</span>
            <span class="parent-info-value">
              {{ $currentClass ? ($currentClass->name . ($currentClass->program ? ' • ' . $currentClass->program : '')) : '-' }}
            </span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Wali Kelas</span>
            <span class="parent-info-value">{{ $currentClass?->homeroomTeacher?->full_name ?? '-' }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">NISN</span>
            <span class="parent-info-value">{{ $student->nisn ?: '-' }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Tahun Ajaran</span>
            <span class="parent-info-value">{{ $currentClass?->academicYear?->name ?? '-' }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Jenis Kelamin</span>
            <span class="parent-info-value">{{ $student->gender === 'L' ? 'Laki-laki' : ($student->gender === 'P' ? 'Perempuan' : '-') }}</span>
          </div>
          <div class="parent-info-item">
            <span class="parent-info-label">Kontak Wali Terdaftar</span>
            <span class="parent-info-value">{{ $primaryGuardian?->full_name ?? 'Wali Siswa ' . $schoolName }}</span>
          </div>
        </div>
      </section>

      <!-- C. RINGKASAN PRESENSI -->
      <section id="ringkasanStatistik" aria-label="Ringkasan Presensi Siswa">
        <div class="v-card-head" style="margin-bottom:12px;">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-clipboard-user" aria-hidden="true"></i>
              Ringkasan Presensi Siswa
            </h2>
            <p class="v-card-desc">Rekap kehadiran dari seluruh catatan presensi yang tercatat di sekolah.</p>
          </div>
        </div>

        <div class="parent-attendance-grid">
          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--green" aria-hidden="true">
              <i class="fa-solid fa-user-check"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Total Kehadiran</span>
              <span class="v-stat-value">{{ number_format($attendanceSummary['total_kehadiran']) }}</span>
              <span style="font-size:0.74rem;color:#475569;">({{ $attendanceSummary['hadir_tepat'] }} tepat waktu)</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true">
              <i class="fa-solid fa-clock"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Total Keterlambatan</span>
              <span class="v-stat-value">{{ number_format($attendanceSummary['terlambat']) }}</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true">
              <i class="fa-solid fa-envelope-open-text"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Total Izin / Sakit</span>
              <span class="v-stat-value">{{ number_format($attendanceSummary['izin_sakit']) }}</span>
              <span style="font-size:0.74rem;color:#475569;">({{ $attendanceSummary['izin'] }} izin, {{ $attendanceSummary['sakit'] }} sakit)</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true">
              <i class="fa-solid fa-user-xmark"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Ketidakhadiran (Alpa)</span>
              <span class="v-stat-value">{{ number_format($attendanceSummary['alpa']) }}</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true">
              <i class="fa-solid fa-percent"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Persentase Kehadiran</span>
              <span class="v-stat-value">{{ number_format($attendanceSummary['persentase_kehadiran'], 1) }}%</span>
              <span style="font-size:0.74rem;color:#475569;">dari {{ $attendanceSummary['total_records'] }} catatan</span>
            </div>
          </article>
        </div>
      </section>

      <!-- D. RINGKASAN POIN PELANGGARAN -->
      <section aria-label="Ringkasan Poin Pelanggaran Siswa">
        <div class="v-card-head" style="margin-bottom:12px;">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
              Ringkasan Poin Pelanggaran
            </h2>
            <p class="v-card-desc">Akumulasi poin berdasarkan catatan pelanggaran aktif milik siswa.</p>
          </div>
        </div>

        <div class="parent-violation-grid">
          <article class="v-stat-card">
            <div class="v-stat-icon {{ $totalViolationPoints > 0 ? 'v-stat-icon--danger' : 'v-stat-icon--green' }}" aria-hidden="true">
              <i class="fa-solid fa-burst"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Total Poin Pelanggaran</span>
              <span class="v-stat-value">{{ number_format($totalViolationPoints) }} Poin</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true">
              <i class="fa-solid fa-file-circle-exclamation"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Jumlah Pelanggaran Tercatat</span>
              <span class="v-stat-value">{{ number_format($totalViolationsCount) }} Kasus</span>
            </div>
          </article>

          <article class="v-stat-card">
            <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true">
              <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div class="v-stat-meta">
              <span class="v-stat-label">Pelanggaran Terbaru</span>
              @if($latestViolation)
                <span style="font-size:0.9rem;font-weight:800;color:#092540;">{{ $latestViolation->category?->name ?? '-' }} (+{{ $latestViolation->points }} Poin)</span>
                <span style="font-size:0.74rem;color:#475569;">{{ $latestViolation->occurred_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</span>
              @else
                <span style="font-size:0.9rem;font-weight:800;color:#15803d;">Tidak Ada Pelanggaran</span>
                <span style="font-size:0.74rem;color:#475569;">Kedisiplinan sangat baik</span>
              @endif
            </div>
          </article>
        </div>
      </section>

      <!-- E. RIWAYAT PRESENSI SISWA -->
      <section class="v-card" id="riwayatPresensi" aria-label="Riwayat Presensi Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
              Riwayat Presensi Siswa
            </h2>
            <p class="v-card-desc">Catatan kehadiran, waktu pengajuan, status validasi, dan keterangan untuk {{ $student->full_name }}.</p>
          </div>
        </div>

        @if($attendanceHistory->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-calendar-xmark"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Riwayat Presensi</h3>
            <p class="v-empty-text">Tidak ditemukan data presensi siswa pada periode atau kata kunci filter yang dipilih.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">No</th>
                  <th>Tanggal Presensi</th>
                  <th>Waktu</th>
                  <th>Status Kehadiran</th>
                  <th>Keterangan</th>
                </tr>
              </thead>
              <tbody>
                @foreach($attendanceHistory as $idx => $att)
                  @php
                    $eff = $att->attendance_type;
                    if (!in_array($eff, ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'], true)) {
                        $eff = $att->status === 'rejected' ? 'alpa' : ($att->is_late ? 'terlambat' : 'hadir');
                    } elseif ($eff === 'hadir' && $att->is_late) {
                        $eff = 'terlambat';
                    }
                    $statusLabelMap = [
                        'hadir' => ['Hadir (Tepat Waktu)', 'v-badge--active'],
                        'terlambat' => ['Terlambat', 'v-badge--ringan'],
                        'izin' => ['Izin', 'v-badge--class'],
                        'sakit' => ['Sakit', 'v-badge--class'],
                        'alpa' => ['Alpa / Ditolak', 'v-badge--berat'],
                    ];
                    [$stLabel, $stBadge] = $statusLabelMap[$eff] ?? ['Tercatat', 'v-badge--class'];
                  @endphp
                  <tr>
                    <td>{{ $attendanceHistory->firstItem() + $idx }}</td>
                    <td style="white-space:nowrap;">
                      <strong>{{ $att->submitted_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</strong>
                    </td>
                    <td style="white-space:nowrap;">
                      {{ $att->submitted_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                    </td>
                    <td>
                      <span class="v-badge {{ $stBadge }}">{{ $stLabel }}</span>
                    </td>
                    <td>{{ $att->notes ?: '-' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="v-pagination-wrap">
            <div class="v-pagination-info">
              Menampilkan {{ $attendanceHistory->firstItem() }}–{{ $attendanceHistory->lastItem() }} dari {{ $attendanceHistory->total() }} riwayat presensi
            </div>
            <div class="v-pagination-links">
              {{ $attendanceHistory->links() }}
            </div>
          </div>
        @endif
      </section>

      <!-- F. RIWAYAT PELANGGARAN SISWA -->
      <section class="v-card" id="riwayatPelanggaran" aria-label="Riwayat Pelanggaran Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
              Riwayat Pelanggaran Siswa
            </h2>
            <p class="v-card-desc">Daftar lengkap catatan kedisiplinan, poin pelanggaran, dan guru pencatat.</p>
          </div>
        </div>

        @if($violationHistory->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-shield-check"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Catatan Pelanggaran</h3>
            <p class="v-empty-text">Tidak ditemukan catatan pelanggaran siswa pada periode atau filter yang dipilih.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">No</th>
                  <th>Tanggal Pelanggaran</th>
                  <th>Jenis Pelanggaran</th>
                  <th>Poin</th>
                  <th>Keterangan</th>
                  <th>Guru Pencatat</th>
                </tr>
              </thead>
              <tbody>
                @foreach($violationHistory as $vIdx => $vio)
                  @php
                    $vBadge = $vio->points >= 40 ? 'v-badge--berat' : ($vio->points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
                  @endphp
                  <tr>
                    <td>{{ $violationHistory->firstItem() + $vIdx }}</td>
                    <td style="white-space:nowrap;">
                      {{ $vio->occurred_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                    </td>
                    <td><strong>{{ $vio->category?->name ?? '-' }}</strong></td>
                    <td><span class="v-badge {{ $vBadge }}">+{{ $vio->points }} Poin</span></td>
                    <td>{{ $vio->description ?: '-' }}</td>
                    <td>{{ $vio->reporter_display_name }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="v-pagination-wrap">
            <div class="v-pagination-info">
              Menampilkan {{ $violationHistory->firstItem() }}–{{ $violationHistory->lastItem() }} dari {{ $violationHistory->total() }} catatan pelanggaran
            </div>
            <div class="v-pagination-links">
              {{ $violationHistory->links() }}
            </div>
          </div>
        @endif
      </section>

      <!-- Riwayat Surat Peringatan (SP) -->
      <section class="v-card" id="suratPeringatan" style="margin-top:20px;">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title"><i class="fa-solid fa-file-circle-exclamation" aria-hidden="true"></i> Riwayat Surat Peringatan (SP) &amp; Jadwal Pemanggilan</h2>
            <p class="v-card-desc">Informasi resmi SP Wali Kelas, SP BK, SP Kesiswaan, dan SP Kepala Sekolah beserta bukti surat.</p>
          </div>
        </div>
        @if($warningLetters->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" style="color:#16a34a;"><i class="fa-solid fa-file-circle-check"></i></div>
            <h3 class="v-empty-title">Tidak Ada Surat Peringatan (SP)</h3>
            <p class="v-empty-text">Putra/putri Anda tidak memiliki catatan Surat Peringatan dari sekolah.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>Tanggal SP</th>
                  <th>Jenis SP</th>
                  <th>Keterangan</th>
                  <th>Jadwal Pemanggilan</th>
                  <th>Bukti SP</th>
                  <th>Penerbit</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                @foreach($warningLetters as $wl)
                  <tr>
                    <td>
                      <strong>{{ $wl->issued_date->locale('id')->translatedFormat('d M Y') }}</strong>
                      @if($wl->letter_number)<span class="v-student-nis">No: {{ $wl->letter_number }}</span>@endif
                    </td>
                    <td><span class="v-badge" style="{{ $wl->type_badge_style }}">{{ $wl->type_label }}</span></td>
                    <td>{{ $wl->reason }}</td>
                    <td>
                      @if($wl->summons_date)
                        <strong style="color:#991b1b;">{{ $wl->summons_date->locale('id')->translatedFormat('d F Y') }}</strong>
                        @if($wl->summons_time || $wl->summons_location)
                          <span class="v-student-nis">{{ $wl->summons_time ?: '' }}{{ ($wl->summons_time && $wl->summons_location) ? ' • ' : '' }}{{ $wl->summons_location ?: '' }}</span>
                        @endif
                      @else
                        -
                      @endif
                    </td>
                    <td>
                      @if($wl->evidence_path)
                        <a href="{{ asset($wl->evidence_path) }}" target="_blank" rel="noopener" class="v-btn v-btn-outline v-btn-sm" style="text-decoration:none;white-space:nowrap;">
                          <i class="fa-solid fa-paperclip"></i><span>Lihat Bukti</span>
                        </a>
                      @else
                        <span style="color:#94a3b8;font-size:0.8rem;">-</span>
                      @endif
                    </td>
                    <td>{{ $wl->issuer_display_name }}</td>
                    <td>
                      <span class="v-badge {{ $wl->status === 'active' ? 'v-badge--berat' : 'v-badge--active' }}">
                        {{ $wl->status === 'active' ? 'Aktif' : 'Selesai' }}
                      </span>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

    </div>
  </main>

  <!-- ============ FOOTER ============ -->
  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA &mdash; Portal Orang Tua {{ $schoolName }}</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection
