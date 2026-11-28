@extends('layouts.app')

@section('title', 'Dashboard Guru — EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <style>
    .teacher-grid-layout {
      display: flex;
      flex-direction: column;
      gap: 28px;
    }
    .teacher-module-card {
      background: #ffffff;
      border: 1px solid var(--color-border, #e2e8f0);
      border-radius: 16px;
      padding: 24px 28px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .teacher-module-card--manual {
      border-left: 6px solid var(--color-primary, #1e73be);
    }
    .teacher-module-card--inspect {
      border-left: 6px solid var(--color-primary-dark, #092540);
    }
    .module-step-flow {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      font-size: 0.75rem;
      font-weight: 800;
      color: var(--color-primary, #1e73be);
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      padding: 4px 12px;
      border-radius: 9999px;
      margin-bottom: 10px;
    }
    .manual-form-grid {
      display: grid;
      grid-template-columns: 1fr 1.6fr 1fr;
      gap: 14px;
      margin-bottom: 16px;
    }
    .t-form-group {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .t-label {
      font-size: 0.8125rem;
      font-weight: 700;
      color: #0f172a;
    }
    .t-input, .t-select, .t-textarea {
      width: 100%;
      padding: 10px 12px;
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      font-family: inherit;
      font-size: 0.875rem;
      color: #0f172a;
      background: #ffffff;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .t-input:focus, .t-select:focus, .t-textarea:focus {
      outline: none;
      border-color: var(--color-primary, #1e73be);
      box-shadow: 0 0 0 3px rgba(30, 115, 190, 0.15);
    }
    .status-radio-group {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 16px;
    }
    .status-radio-option {
      position: relative;
    }
    .status-radio-option input[type="radio"] {
      position: absolute;
      opacity: 0;
      pointer-events: none;
    }
    .status-radio-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 16px;
      border-radius: 10px;
      border: 1.5px solid #cbd5e1;
      background: #f8fafc;
      color: #334155;
      font-size: 0.85rem;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .status-radio-option input[type="radio"]:checked + .status-radio-pill--hadir {
      background: #dcfce7;
      border-color: #16a34a;
      color: #14532d;
    }
    .status-radio-option input[type="radio"]:checked + .status-radio-pill--terlambat {
      background: #fef3c7;
      border-color: #d97706;
      color: #78350f;
    }
    .status-radio-option input[type="radio"]:checked + .status-radio-pill--izin {
      background: #e0f2fe;
      border-color: #0284c7;
      color: #0c4a6e;
    }
    .status-radio-option input[type="radio"]:checked + .status-radio-pill--sakit {
      background: #f3e8ff;
      border-color: #9333ea;
      color: #581c87;
    }
    .status-radio-option input[type="radio"]:checked + .status-radio-pill--alpa {
      background: #fee2e2;
      border-color: #dc2626;
      color: #7f1d1d;
    }
    .validation-check-box {
      display: flex;
      align-items: center;
      gap: 10px;
      background: #f0fdf4;
      border: 1.5px solid #86efac;
      padding: 12px 16px;
      border-radius: 10px;
      margin: 14px 0 18px;
      cursor: pointer;
      font-size: 0.85rem;
      color: #14532d;
      font-weight: 600;
    }
    .validation-check-box input[type="checkbox"] {
      width: 18px;
      height: 18px;
      accent-color: #16a34a;
      cursor: pointer;
    }
    .class-cards-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 16px;
      margin-top: 16px;
    }
    .class-recap-card {
      background: #ffffff;
      border: 1.5px solid #e2e8f0;
      border-radius: 14px;
      padding: 18px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      transition: all 0.2s ease;
    }
    .class-recap-card:hover {
      border-color: #93c5fd;
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
    }
    .class-recap-card--active {
      border: 2px solid var(--color-primary, #1e73be);
      background: linear-gradient(180deg, #ffffff 0%, #f0f9ff 100%);
      box-shadow: 0 8px 22px rgba(30, 115, 190, 0.14);
    }
    .class-stats-mini-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 8px;
      margin: 12px 0 14px;
      font-size: 0.775rem;
      font-weight: 700;
    }
    .mini-stat-pill {
      padding: 5px 10px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .inspection-panel {
      margin-top: 24px;
      background: #f8fafc;
      border: 2px solid var(--color-primary, #1e73be);
      border-radius: 14px;
      padding: 20px;
    }
    .date-filter-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      background: #ffffff;
      border: 1.5px solid #bae6fd;
      padding: 14px 18px;
      border-radius: 12px;
      margin-bottom: 18px;
    }
    .inspection-table-wrap {
      overflow-x: auto;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
    }
    .inspection-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.85rem;
    }
    .inspection-table th {
      background: #092540;
      color: #ffffff;
      text-align: left;
      padding: 12px 14px;
      font-weight: 700;
      font-size: 0.8rem;
      white-space: nowrap;
    }
    .inspection-table td {
      padding: 12px 14px;
      border-bottom: 1px solid #e2e8f0;
      vertical-align: middle;
    }
    .inspection-table tr:last-child td {
      border-bottom: none;
    }
    .inspection-table tr:hover td {
      background: #f8fafc;
    }
    @media (max-width: 992px) {
      .manual-form-grid {
        grid-template-columns: 1fr;
      }
      .class-cards-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    @media (max-width: 640px) {
      .teacher-module-card {
        padding: 18px 16px;
      }
      .class-cards-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  <!-- ============ DASHBOARD NAVBAR GURU ============ -->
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
            <span class="brand-tag">Portal Guru • SMAN Situraja</span>
          </div>
        </a>
      </div>

      <!-- Profil Guru & Logout -->
      <div class="header-user-menu">
        <div class="user-pill">
          <div class="user-avatar" aria-hidden="true">
            {{ strtoupper(substr($teacher->full_name, 0, 1)) }}
          </div>
          <div class="user-details">
            <span class="user-name">{{ $teacher->full_name }}</span>
            <span class="user-nis">NIP: {{ $teacher->nip }}</span>
          </div>
        </div>

        <form action="{{ route('teacher.logout') }}" method="POST" class="logout-form">
          @csrf
          <button type="submit" class="btn btn-logout" title="Keluar dari akun guru">
            <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
            <span class="logout-text">Keluar</span>
          </button>
        </form>
      </div>
    </div>
  </header>

  <!-- ============ MAIN CONTENT DASHBOARD GURU ============ -->
  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="alert alert-success" role="status" style="margin-bottom:20px;">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span>{{ session('status') }}</span>
        </div>
      @endif

      @if($errors->any())
        <div class="alert alert-danger" role="alert" style="background:#fef2f2;color:#991b1b;border:1px solid #f87171;padding:12px 16px;border-radius:10px;margin-bottom:20px;">
          <strong style="display:block;margin-bottom:4px;"><i class="fa-solid fa-triangle-exclamation"></i> Periksa Kembali Input Anda:</strong>
          <ul style="margin:0;padding-left:20px;font-size:0.85rem;">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <!-- SAPAAN GURU -->
      <div class="greeting-bar" style="margin-bottom:20px;">
        <div class="greeting-left">
          <div class="greeting-meta-row">
            <span class="greeting-meta-badge">
              <i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
              <span class="meta-date-text">{{ $selectedDateFormatted }} • Cakupan: Semua Kelas</span>
            </span>
            <span class="badge-identity">
              <i class="fa-solid fa-chalkboard-user"></i>
              <span>NIP: <strong>{{ $teacher->nip }}</strong></span>
            </span>
          </div>
          <h1 class="greeting-title">Selamat Bertugas, {{ $teacher->full_name }}! 👋</h1>
          <p class="greeting-subtitle">Kelola presensi manual siswa dan lakukan pemeriksaan kehadiran wali kelas lintas kelas secara terpadu.</p>
        </div>
      </div>

      <div class="teacher-grid-layout">

        <!-- ============================================================
             MODUL 1: PRESENSI MANUAL GURU
             Alur: Pilih Siswa -> Isi Status -> Isi Keterangan -> Validasi -> Simpan Presensi
             ============================================================ -->
        <section class="teacher-module-card teacher-module-card--manual" id="modulPresensiManual">
          <div class="module-step-flow">
            <span>1. Pilih Siswa</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>2. Isi Status</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>3. Isi Keterangan</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>4. Validasi</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>5. Simpan Presensi</span>
          </div>

          <h2 class="section-heading-action" style="margin-bottom:4px;">
            <i class="fa-solid fa-user-pen text-primary"></i> Presensi Manual Guru
          </h2>
          <p class="section-desc-action" style="margin-bottom:18px;">
            Catat kehadiran manual bagi siswa yang terkendala perangkat GPS, mengajukan surat izin/sakit langsung, atau membutuhkan input kehadiran dari guru.
          </p>

          <form action="{{ route('teacher.attendance.manual') }}" method="POST" id="formPresensiManual">
            @csrf

            <div class="manual-form-grid">
              <!-- Filter Kelas untuk Mempermudah Pencarian Siswa -->
              <div class="t-form-group">
                <label for="filterKelasManual" class="t-label">Filter Kelas (Semua Kelas)</label>
                <select id="filterKelasManual" class="t-select" onchange="filterDropdownSiswaManual()">
                  <option value="ALL">-- Tampilkan Semua Kelas ({{ $allActiveStudents->count() }} Siswa) --</option>
                  @foreach($classes as $cls)
                    <option value="{{ $cls->id }}">Kelas {{ $cls->name }} ({{ $cls->grade_level }} {{ $cls->program }})</option>
                  @endforeach
                </select>
              </div>

              <!-- Langkah 1: Pilih Siswa -->
              <div class="t-form-group">
                <label for="selectStudentManual" class="t-label">1. Pilih Siswa <span style="color:#dc2626;">*</span></label>
                <select id="selectStudentManual" name="student_id" class="t-select" required>
                  <option value="">-- Pilih Siswa SMAN Situraja --</option>
                  @foreach($allActiveStudents as $st)
                    <option value="{{ $st['id'] }}" data-class-id="{{ $st['class_id'] }}" {{ old('student_id') == $st['id'] ? 'selected' : '' }}>
                      [Kelas {{ $st['class_name'] }}] {{ $st['nis'] }} — {{ $st['full_name'] }}
                    </option>
                  @endforeach
                </select>
              </div>

              <!-- Tanggal Presensi Manual -->
              <div class="t-form-group">
                <label for="dateManual" class="t-label">Tanggal Presensi <span style="color:#dc2626;">*</span></label>
                <input type="date" id="dateManual" name="date" class="t-input" value="{{ old('date', $selectedDate) }}" required>
              </div>
            </div>

            <!-- Langkah 2: Isi Status Kehadiran -->
            <div class="t-form-group" style="margin-bottom:12px;">
              <span class="t-label">2. Isi Status Kehadiran <span style="color:#dc2626;">*</span></span>
              <div class="status-radio-group">
                <label class="status-radio-option">
                  <input type="radio" name="attendance_type" value="hadir" {{ old('attendance_type', 'hadir') === 'hadir' ? 'checked' : '' }} required>
                  <span class="status-radio-pill status-radio-pill--hadir"><i class="fa-solid fa-circle-check"></i> Hadir (Tepat Waktu)</span>
                </label>
                <label class="status-radio-option">
                  <input type="radio" name="attendance_type" value="terlambat" {{ old('attendance_type') === 'terlambat' ? 'checked' : '' }}>
                  <span class="status-radio-pill status-radio-pill--terlambat"><i class="fa-solid fa-clock"></i> Terlambat (&gt; 06.30)</span>
                </label>
                <label class="status-radio-option">
                  <input type="radio" name="attendance_type" value="izin" {{ old('attendance_type') === 'izin' ? 'checked' : '' }}>
                  <span class="status-radio-pill status-radio-pill--izin"><i class="fa-solid fa-envelope-open-text"></i> Izin</span>
                </label>
                <label class="status-radio-option">
                  <input type="radio" name="attendance_type" value="sakit" {{ old('attendance_type') === 'sakit' ? 'checked' : '' }}>
                  <span class="status-radio-pill status-radio-pill--sakit"><i class="fa-solid fa-notes-medical"></i> Sakit</span>
                </label>
                <label class="status-radio-option">
                  <input type="radio" name="attendance_type" value="alpa" {{ old('attendance_type') === 'alpa' ? 'checked' : '' }}>
                  <span class="status-radio-pill status-radio-pill--alpa"><i class="fa-solid fa-circle-xmark"></i> Alpa (Tanpa Keterangan)</span>
                </label>
              </div>
            </div>

            <!-- Langkah 3: Isi Keterangan -->
            <div class="t-form-group">
              <label for="notesManual" class="t-label">3. Isi Keterangan / Alasan Presensi Manual <span style="color:#dc2626;">*</span></label>
              <textarea id="notesManual" name="notes" rows="2" class="t-textarea" placeholder="Contoh: Siswa hadir tepat waktu pukul 06.20 WIB namun GPS ponsel mengalami gangguan, atau surat keterangan sakit diterima guru piket..." required>{{ old('notes') }}</textarea>
            </div>

            <!-- Langkah 4: Validasi Guru -->
            <label class="validation-check-box" for="checkValidasiManual">
              <input type="checkbox" id="checkValidasiManual" name="is_validated" value="1" required>
              <span><strong>4. Validasi Guru:</strong> Saya telah memeriksa bukti/kehadiran siswa ini dan menyatakan data presensi manual di atas valid.</span>
            </label>

            <!-- Langkah 5: Simpan Presensi -->
            <div style="display:flex;justify-content:flex-end;">
              <button type="submit" class="btn btn-action-primary" style="padding:12px 24px;">
                <i class="fa-solid fa-floppy-disk"></i> 5. Simpan Presensi Manual
              </button>
            </div>
          </form>
        </section>

        <!-- ============================================================
             MODUL 2: PEMERIKSAAN WALI KELAS (DIBAGI PER KELAS + PILIHAN TANGGAL)
             Alur: Lihat Rekap Per Kelas -> Buka Kelas & Pilih Tanggal -> Periksa Data -> Koreksi -> Simpan Pemeriksaan
             ============================================================ -->
        <section class="teacher-module-card teacher-module-card--inspect" id="modulPemeriksaanWaliKelas">
          <div class="module-step-flow" style="background:#f1f5f9;border-color:#cbd5e1;color:#092540;">
            <span>1. Lihat Rekap Per Kelas</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>2. Buka Kelas &amp; Pilih Tanggal</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>3. Periksa Data</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>4. Koreksi Ketidaksesuaian</span>
            <i class="fa-solid fa-arrow-right"></i>
            <span>5. Simpan Pemeriksaan</span>
          </div>

          <div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:12px;">
            <div>
              <h2 class="section-heading-action" style="margin-bottom:4px;">
                <i class="fa-solid fa-clipboard-check text-primary"></i> Pemeriksaan Wali Kelas (Semua Kelas)
              </h2>
              <p class="section-desc-action">
                Pilih salah satu kartu kelas di bawah untuk membuka daftar siswa, memilih tanggal pemeriksaan, dan mengoreksi ketidaksesuaian data kehadiran.
              </p>
            </div>
            <span style="font-size:0.8rem;font-weight:700;color:#475569;background:#f1f5f9;padding:6px 12px;border-radius:8px;">
              Rekap Tanggal: <strong>{{ $selectedDateFormatted }}</strong>
            </span>
          </div>

          <!-- TAHAP 1: GRID KARTU REKAP PER KELAS -->
          <div class="class-cards-grid">
            @foreach($classSummaries as $cId => $summary)
              @php
                $cls = $summary['class'];
                $cnt = $summary['counts'];
                $isActiveCard = $selectedClass && $selectedClass->id === $cls->id;
              @endphp
              <article class="class-recap-card {{ $isActiveCard ? 'class-recap-card--active' : '' }}">
                <div>
                  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                    <div>
                      <span style="font-size:0.725rem;font-weight:700;color:#0369a1;background:#e0f2fe;padding:2px 8px;border-radius:99px;">
                        Tingkat {{ $cls->grade_level }} • {{ $cls->program ?? 'Reguler' }}
                      </span>
                      <h3 style="margin:8px 0 2px;font-size:1.25rem;font-weight:800;color:#092540;">
                        Kelas {{ $cls->name }}
                      </h3>
                      <span style="font-size:0.775rem;color:#64748b;display:block;">
                        Wali Kelas: <strong>{{ $cls->homeroomTeacher?->full_name ?? '-' }}</strong>
                      </span>
                    </div>
                    <span style="font-size:0.75rem;font-weight:800;color:#092540;background:#f1f5f9;padding:4px 10px;border-radius:8px;white-space:nowrap;">
                      {{ $cnt['total'] }} Siswa
                    </span>
                  </div>

                  <div class="class-stats-mini-grid">
                    <div class="mini-stat-pill" style="background:#dcfce7;color:#14532d;">
                      <span><i class="fa-solid fa-check"></i> Hadir</span>
                      <strong>{{ $cnt['hadir'] }}</strong>
                    </div>
                    <div class="mini-stat-pill" style="background:#fef3c7;color:#92400e;">
                      <span><i class="fa-solid fa-clock"></i> Terlambat</span>
                      <strong>{{ $cnt['terlambat'] }}</strong>
                    </div>
                    <div class="mini-stat-pill" style="background:#e0f2fe;color:#0369a1;">
                      <span><i class="fa-solid fa-envelope"></i> Izin/Sakit</span>
                      <strong>{{ $cnt['izin_sakit'] }}</strong>
                    </div>
                    <div class="mini-stat-pill" style="background:#fee2e2;color:#991b1b;">
                      <span><i class="fa-solid fa-circle-exclamation"></i> Belum/Alpa</span>
                      <strong>{{ $cnt['belum_alpa'] }}</strong>
                    </div>
                  </div>
                </div>

                <a href="{{ route('teacher.dashboard', ['class_id' => $cls->id, 'date' => $selectedDate]) }}#panelPemeriksaanKelas"
                   class="btn {{ $isActiveCard ? 'btn-primary' : 'btn-outline-action' }} btn-block-action"
                   style="text-decoration:none;margin-top:4px;">
                  @if($isActiveCard)
                    <i class="fa-solid fa-folder-open"></i> Daftar Siswa Kelas {{ $cls->name }} Terbuka
                  @else
                    <i class="fa-solid fa-magnifying-glass"></i> Buka &amp; Periksa Kelas {{ $cls->name }}
                  @endif
                </a>
              </article>
            @endforeach
          </div>

          <!-- TAHAP 2: PANEL DAFTAR ABSENSI SISWA SAAT KELAS DIBUKA + PILIHAN TANGGAL -->
          @if($selectedClass)
            @php
              $activeSummary = $classSummaries[$selectedClass->id]['counts'] ?? ['total' => 0, 'hadir' => 0, 'terlambat' => 0, 'izin_sakit' => 0, 'belum_alpa' => 0];
            @endphp
            <div class="inspection-panel" id="panelPemeriksaanKelas">
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
                <div>
                  <span style="font-size:0.75rem;font-weight:800;color:#1e73be;text-transform:uppercase;letter-spacing:0.04em;">
                    Daftar Absensi &amp; Pemeriksaan Siswa
                  </span>
                  <h3 style="margin:2px 0 0;font-size:1.35rem;font-weight:800;color:#092540;">
                    Kelas {{ $selectedClass->name }} ({{ $activeSummary['total'] }} Siswa) — {{ $selectedDateFormatted }}
                  </h3>
                </div>
                <a href="{{ route('teacher.dashboard', ['date' => $selectedDate]) }}#modulPemeriksaanWaliKelas"
                   class="btn btn-secondary"
                   style="text-decoration:none;font-size:0.8rem;">
                  <i class="fa-solid fa-xmark"></i> Tutup Daftar Kelas
                </a>
              </div>

              <!-- BAR PILIHAN TANGGAL DI DALAM DAFTAR ABSENSI SISWA -->
              <div class="date-filter-bar">
                <form action="{{ route('teacher.dashboard') }}#panelPemeriksaanKelas" method="GET" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0;">
                  <input type="hidden" name="class_id" value="{{ $selectedClass->id }}">
                  <label for="inspectDateInput" style="font-size:0.875rem;font-weight:800;color:#092540;">
                    <i class="fa-regular fa-calendar-check text-primary"></i> Pilih Tanggal Absensi:
                  </label>
                  <input type="date"
                         id="inspectDateInput"
                         name="date"
                         value="{{ $selectedDate }}"
                         class="t-input"
                         style="width:auto;padding:7px 12px;font-weight:700;border-color:#1e73be;">
                  <button type="submit" class="btn btn-primary" style="padding:8px 16px;font-size:0.825rem;font-weight:700;border-radius:8px;border:none;background:#1e73be;color:#fff;cursor:pointer;">
                    <i class="fa-solid fa-filter"></i> Tampilkan Tanggal
                  </button>
                  @if($selectedDate !== $todayDate)
                    <a href="{{ route('teacher.dashboard', ['class_id' => $selectedClass->id, 'date' => $todayDate]) }}#panelPemeriksaanKelas"
                       class="btn btn-secondary"
                       style="text-decoration:none;padding:7px 12px;font-size:0.8rem;">
                      Hari Ini
                    </a>
                  @endif
                </form>

                <div style="display:flex;gap:8px;flex-wrap:wrap;font-size:0.775rem;font-weight:700;">
                  <span style="background:#dcfce7;color:#14532d;padding:4px 10px;border-radius:6px;">Hadir: {{ $activeSummary['hadir'] }}</span>
                  <span style="background:#fef3c7;color:#92400e;padding:4px 10px;border-radius:6px;">Terlambat: {{ $activeSummary['terlambat'] }}</span>
                  <span style="background:#e0f2fe;color:#0369a1;padding:4px 10px;border-radius:6px;">Izin/Sakit: {{ $activeSummary['izin_sakit'] }}</span>
                  <span style="background:#fee2e2;color:#991b1b;padding:4px 10px;border-radius:6px;">Belum/Alpa: {{ $activeSummary['belum_alpa'] }}</span>
                </div>
              </div>

              <!-- FORM PEMERIKSAAN & KOREKSI SISWA KELAS TERPILIH -->
              <form action="{{ route('teacher.attendance.inspect') }}" method="POST" id="formPemeriksaanKelas">
                @csrf
                <input type="hidden" name="class_id" value="{{ $selectedClass->id }}">
                <input type="hidden" name="date" value="{{ $selectedDate }}">

                <div class="inspection-table-wrap">
                  <table class="inspection-table">
                    <thead>
                      <tr>
                        <th style="width:48px;">No</th>
                        <th>NIS &amp; Nama Siswa</th>
                        <th>Data Presensi ({{ $selectedDateFormatted }})</th>
                        <th style="width:210px;">Periksa / Koreksi Status</th>
                        <th>Catatan Pemeriksaan / Koreksi Wali Kelas</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach($selectedClassRoster as $idx => $item)
                        @php
                          $st = $item['student'];
                          $sub = $item['submission'];
                          $eff = $item['effective_type'];
                        @endphp
                        <tr>
                          <td style="font-weight:700;color:#64748b;">{{ $idx + 1 }}</td>
                          <td>
                            <strong style="color:#092540;display:block;">{{ $st->full_name }}</strong>
                            <span style="font-size:0.75rem;color:#64748b;">NIS: {{ $st->nis }}</span>
                          </td>
                          <td>
                            @if($sub)
                              <div style="display:flex;flex-direction:column;gap:2px;">
                                <span style="font-weight:700;color:#0f172a;">
                                  <i class="fa-regular fa-clock text-primary"></i> {{ $item['submitted_time'] }}
                                  • <span style="text-transform:uppercase;">{{ $eff }}</span>
                                </span>
                                <span style="font-size:0.75rem;color:#475569;">
                                  <i class="fa-solid fa-location-dot text-success"></i>
                                  SMAN Situraja ({{ $item['distance_m'] ?? 0 }}m)
                                </span>
                              </div>
                            @else
                              <span style="color:#991b1b;font-weight:700;font-size:0.8rem;">
                                <i class="fa-solid fa-circle-Minus"></i> Belum Ada Data Presensi
                              </span>
                            @endif
                          </td>
                          <td>
                            <select name="students[{{ $st->id }}][attendance_type]" class="t-select" style="padding:7px 10px;font-size:0.825rem;font-weight:700;">
                              <option value="belum" {{ $eff === 'belum' ? 'selected' : '' }}>-- Belum Tercatat --</option>
                              <option value="hadir" {{ $eff === 'hadir' ? 'selected' : '' }}>✓ Hadir (Tepat Waktu)</option>
                              <option value="terlambat" {{ $eff === 'terlambat' ? 'selected' : '' }}>⏰ Terlambat (&gt; 06.30)</option>
                              <option value="izin" {{ $eff === 'izin' ? 'selected' : '' }}>📩 Izin</option>
                              <option value="sakit" {{ $eff === 'sakit' ? 'selected' : '' }}>🏥 Sakit</option>
                              <option value="alpa" {{ $eff === 'alpa' ? 'selected' : '' }}>✖ Alpa</option>
                            </select>
                          </td>
                          <td>
                            <input type="text"
                                   name="students[{{ $st->id }}][notes]"
                                   value="{{ $item['notes'] }}"
                                   class="t-input"
                                   style="padding:7px 10px;font-size:0.825rem;"
                                   placeholder="Tulis catatan pemeriksaan atau alasan koreksi...">
                          </td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>

                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-top:16px;">
                  <span style="font-size:0.8rem;color:#475569;">
                    <i class="fa-solid fa-circle-info text-primary"></i>
                    Ubah status atau isi catatan pada baris siswa jika terdapat ketidaksesuaian, lalu klik tombol simpan.
                  </span>
                  <button type="submit" class="btn btn-action-primary" style="background:#092540;padding:12px 24px;">
                    <i class="fa-solid fa-clipboard-check"></i> Simpan Pemeriksaan Kelas {{ $selectedClass->name }}
                  </button>
                </div>
              </form>
            </div>
          @else
            <div style="margin-top:20px;background:#f8fafc;border:1.5px dashed #cbd5e1;border-radius:12px;padding:20px;text-align:center;color:#475569;">
              <i class="fa-solid fa-hand-pointer text-primary" style="font-size:1.5rem;margin-bottom:6px;display:block;"></i>
              <strong>Pilih Salah Satu Kartu Kelas di Atas</strong>
              <p style="margin:4px 0 0;font-size:0.825rem;">
                Klik tombol <em>"Buka &amp; Periksa Kelas"</em> pada salah satu kelas untuk melihat daftar siswa, memilih tanggal absensi, dan melakukan pemeriksaan wali kelas.
              </p>
            </div>
          @endif

        </section>

      </div>

    </div>
  </main>

  <!-- ============ FOOTER ============ -->
  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA — Portal Guru &amp; Wali Kelas SMA Negeri Situraja</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection

@push('scripts')
<script>
  function filterDropdownSiswaManual() {
    const classId = document.getElementById('filterKelasManual').value;
    const selectStudent = document.getElementById('selectStudentManual');
    const options = selectStudent.querySelectorAll('option');

    options.forEach(opt => {
      if (!opt.value) return;
      const stClassId = opt.getAttribute('data-class-id');
      if (classId === 'ALL' || stClassId === classId) {
        opt.hidden = false;
        opt.disabled = false;
      } else {
        opt.hidden = true;
        opt.disabled = true;
      }
    });

    const selectedOpt = selectStudent.options[selectStudent.selectedIndex];
    if (selectedOpt && selectedOpt.disabled) {
      selectStudent.value = '';
    }
  }
</script>
@endpush
