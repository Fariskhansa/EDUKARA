@extends('layouts.app')

@section('title', 'Dashboard Guru — EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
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

  @include('teacher.partials.nav')

  <!-- ============ MAIN CONTENT DASHBOARD GURU (MONITORING ABSENSI) ============ -->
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
          <h1 class="greeting-title">Selamat Bertugas, {{ $teacher->full_name }}!</h1>
          <p class="greeting-subtitle">Pantau dan periksa kehadiran siswa per kelas serta unduh rekapitulasi bulanan dalam format Excel.</p>
        </div>
      </div>

      <div class="teacher-grid-layout">

        <!-- ============================================================
             GRAFIK MONITORING KEHADIRAN SISWA (BATANG & PIE — FILTER PER KELAS)
             ============================================================ -->
        <section class="teacher-module-card" id="modulGrafikKehadiran" style="border-left:6px solid #1e73be;">
          <div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:14px;margin-bottom:16px;">
            <div>
              <h2 class="section-heading-action" style="margin-bottom:4px;">
                <i class="fa-solid fa-chart-pie text-primary"></i> Grafik Monitoring Kehadiran Siswa
              </h2>
              <p class="section-desc-action">
                Menampilkan visualisasi <strong>Grafik Batang</strong> dan <strong>Grafik Pie</strong> untuk <strong>{{ $attendanceChartData['class_label'] }}</strong> — <strong>{{ $attendanceChartData['month_label'] }}</strong>.
              </p>
            </div>

            <form action="{{ route('teacher.dashboard') }}#modulGrafikKehadiran" method="GET" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0;">
              @if($selectedClass)
                <input type="hidden" name="class_id" value="{{ $selectedClass->id }}">
              @endif
              <input type="hidden" name="date" value="{{ $selectedDate }}">

              <select name="chart_class_id" class="t-select" aria-label="Filter Kelas Grafik" style="width:auto;min-width:155px;padding:7px 10px;font-size:0.82rem;font-weight:700;">
                @if($classes->count() !== 1)
                  <option value="" @selected($attendanceChartData['class_id'] === null)>{{ !empty($restrictToHomeroomOnly) ? 'Semua Kelas Perwalian' : 'Semua Kelas' }}</option>
                @endif
                @foreach($classes as $cls)
                  <option value="{{ $cls->id }}" @selected((int) $attendanceChartData['class_id'] === (int) $cls->id)>Kelas {{ $cls->name }}</option>
                @endforeach
              </select>

              <select name="chart_month" class="t-select" aria-label="Filter Bulan Grafik" style="width:auto;min-width:145px;padding:7px 10px;font-size:0.82rem;font-weight:700;">
                @foreach($availableMonths as $ym => $mLabel)
                  <option value="{{ $ym }}" @selected($attendanceChartData['month'] === $ym)>{{ $mLabel }}</option>
                @endforeach
              </select>

              <button type="submit" class="btn btn-primary" style="padding:8px 14px;font-size:0.82rem;font-weight:700;border-radius:8px;border:none;background:#1e73be;color:#fff;cursor:pointer;">
                <i class="fa-solid fa-filter"></i> Tampilkan Grafik
              </button>

              @if($attendanceChartData['class_id'])
                <a href="{{ route('teacher.attendance.export', ['class_id' => $attendanceChartData['class_id'], 'month' => $attendanceChartData['month']]) }}"
                   class="btn"
                   style="padding:8px 14px;font-size:0.82rem;font-weight:700;border-radius:8px;background:#16a34a;color:#fff;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
                  <i class="fa-solid fa-file-excel"></i> Export Excel + Grafik
                </a>
              @endif
            </form>
          </div>

          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div style="display:flex;gap:8px;flex-wrap:wrap;font-size:0.8rem;font-weight:700;">
              <span style="background:#dcfce7;color:#14532d;padding:5px 12px;border-radius:999px;">Hadir: {{ $attendanceChartData['values'][0] }}</span>
              <span style="background:#fef3c7;color:#92400e;padding:5px 12px;border-radius:999px;">Terlambat: {{ $attendanceChartData['values'][1] }}</span>
              <span style="background:#ede9fe;color:#5b21b6;padding:5px 12px;border-radius:999px;">Sakit: {{ $attendanceChartData['values'][2] }}</span>
              <span style="background:#e0f2fe;color:#075985;padding:5px 12px;border-radius:999px;">Izin: {{ $attendanceChartData['values'][3] }}</span>
              <span style="background:#fee2e2;color:#991b1b;padding:5px 12px;border-radius:999px;">Alpa: {{ $attendanceChartData['values'][4] }}</span>
              <span style="background:#f1f5f9;color:#092540;padding:5px 12px;border-radius:999px;">Total Catatan: {{ $attendanceChartData['total'] }}</span>
            </div>
            @if($attendanceChartData['total'] > 0)
              <button type="button" id="btnDownloadAllAttendanceCharts" class="v-btn v-btn-navy v-btn-sm">
                <i class="fa-solid fa-image" aria-hidden="true"></i><span>Unduh Semua (PNG)</span>
              </button>
            @endif
          </div>

          @if($attendanceChartData['total'] === 0)
            <div style="background:#f8fafc;border:1.5px dashed #cbd5e1;border-radius:12px;padding:28px 20px;text-align:center;color:#475569;">
              <i class="fa-solid fa-chart-column" style="font-size:1.75rem;color:#94a3b8;margin-bottom:8px;display:block;"></i>
              <strong>Belum Ada Data Kehadiran untuk {{ $attendanceChartData['class_label'] }} ({{ $attendanceChartData['month_label'] }})</strong>
              <p style="margin:4px 0 0;font-size:0.825rem;">Grafik batang dan grafik pie akan otomatis tampil setelah absensi dicatat oleh PJ Siswa atau Wali Kelas.</p>
            </div>
          @else
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(300px, 1fr));gap:18px;">
              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
                  <h3 style="margin:0;font-size:0.95rem;font-weight:800;color:#092540;">
                    <i class="fa-solid fa-chart-column text-primary"></i> Grafik Batang — Jumlah Kehadiran
                  </h3>
                  <button type="button" id="btnDownloadAttendanceBar" class="v-btn v-btn-outline v-btn-sm" title="Unduh Grafik Batang sebagai PNG">
                    <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                  </button>
                </div>
                <div style="position:relative;height:280px;">
                  <canvas id="attendanceBarChart"></canvas>
                </div>
              </div>
              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
                  <h3 style="margin:0;font-size:0.95rem;font-weight:800;color:#092540;">
                    <i class="fa-solid fa-chart-pie text-primary"></i> Grafik Pie — Proporsi Kehadiran (%)
                  </h3>
                  <button type="button" id="btnDownloadAttendancePie" class="v-btn v-btn-outline v-btn-sm" title="Unduh Grafik Pie sebagai PNG">
                    <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                  </button>
                </div>
                <div style="position:relative;height:280px;">
                  <canvas id="attendancePieChart"></canvas>
                </div>
              </div>
            </div>
          @endif
        </section>

        <!-- ============================================================
             PEMERIKSAAN WALI KELAS (DIBAGI PER KELAS + PILIHAN TANGGAL & BULAN EXCEL)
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
                <i class="fa-solid fa-clipboard-check text-primary"></i>
                @if(!empty($restrictToHomeroomOnly))
                  Pemeriksaan &amp; Verifikasi Wali Kelas ({{ $classes->count() }} Kelas Perwalian)
                @else
                  Pemeriksaan Wali Kelas (Semua Kelas)
                @endif
              </h2>
              <p class="section-desc-action">
                @if(!empty($restrictToHomeroomOnly))
                  Menampilkan khusus kelas perwalian Anda. Buka kelas untuk memeriksa, mengoreksi, dan memverifikasi absensi dari PJ Siswa.
                @else
                  Pilih salah satu kartu kelas di bawah untuk membuka daftar siswa, memilih tanggal pemeriksaan, dan mengoreksi ketidaksesuaian data kehadiran.
                @endif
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
                      @if($cls->homeroom_teacher_id && (int) $cls->homeroom_teacher_id === (int) $teacher->id)
                        <span style="font-size:0.7rem;font-weight:800;color:#1e40af;background:#dbeafe;padding:2px 8px;border-radius:99px;margin-left:4px;">
                          Wali Kelas Anda
                        </span>
                      @endif
                      <h3 style="margin:8px 0 2px;font-size:1.25rem;font-weight:800;color:#092540;">
                        Kelas {{ $cls->name }}
                      </h3>
                      <span style="font-size:0.775rem;color:#64748b;display:block;">
                        Wali Kelas: <strong>{{ $cls->homeroomTeacher?->full_name ?? '-' }}</strong>
                      </span>
                      @if(($cnt['pending'] ?? 0) > 0)
                        <span style="display:inline-flex;align-items:center;gap:5px;margin-top:6px;font-size:0.72rem;font-weight:800;color:#92400e;background:#fef3c7;border:1px solid #fcd34d;padding:2px 8px;border-radius:99px;">
                          <i class="fa-solid fa-hourglass-half"></i> Menunggu Verifikasi: {{ $cnt['pending'] }}
                        </span>
                      @endif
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

                <div style="display:flex;flex-direction:column;gap:8px;margin-top:4px;">
                  <a href="{{ route('teacher.dashboard', ['class_id' => $cls->id, 'date' => $selectedDate]) }}#panelPemeriksaanKelas"
                     class="btn {{ $isActiveCard ? 'btn-primary' : 'btn-outline-action' }} btn-block-action"
                     style="text-decoration:none;">
                    @if($isActiveCard)
                      <i class="fa-solid fa-folder-open"></i> Kelas {{ $cls->name }} Terbuka
                    @else
                      <i class="fa-solid fa-magnifying-glass"></i> Buka &amp; Periksa Kelas {{ $cls->name }}
                    @endif
                  </a>
                  <form action="{{ route('teacher.attendance.export') }}" method="GET" style="display:flex;gap:6px;margin:0;">
                    <input type="hidden" name="class_id" value="{{ $cls->id }}">
                    <select name="month" class="t-select" aria-label="Pilih Bulan Export Kelas {{ $cls->name }}" style="flex:1;padding:6px 8px;font-size:0.75rem;font-weight:700;border-color:#86efac;background:#f0fdf4;color:#14532d;">
                      @foreach($availableMonths as $ym => $mLabel)
                        <option value="{{ $ym }}" {{ $selectedMonth === $ym ? 'selected' : '' }}>{{ $mLabel }}</option>
                      @endforeach
                    </select>
                    <button type="submit"
                            class="btn"
                            title="Export ke Excel Bulanan Kelas {{ $cls->name }}"
                            style="padding:6px 10px;border-radius:8px;border:none;background:#16a34a;color:#ffffff;font-size:0.75rem;font-weight:700;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;cursor:pointer;">
                      <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                  </form>
                </div>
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
                <a href="{{ route('teacher.dashboard', ['date' => $selectedDate, 'close' => 1]) }}#modulPemeriksaanWaliKelas"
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

                <!-- FORM PILIH BULAN & EXPORT KE EXCEL -->
                <form action="{{ route('teacher.attendance.export') }}" method="GET" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0;background:#f0fdf4;border:1px solid #86efac;padding:6px 10px;border-radius:10px;">
                  <input type="hidden" name="class_id" value="{{ $selectedClass->id }}">
                  <label for="exportMonthSelect" style="font-size:0.8rem;font-weight:800;color:#14532d;white-space:nowrap;">
                    <i class="fa-solid fa-calendar-days text-success"></i> Pilih Bulan:
                  </label>
                  <select id="exportMonthSelect" name="month" class="t-select" style="width:auto;padding:6px 10px;font-size:0.8rem;font-weight:700;border-color:#16a34a;color:#14532d;background:#ffffff;">
                    @foreach($availableMonths as $ym => $mLabel)
                      <option value="{{ $ym }}" {{ $selectedMonth === $ym ? 'selected' : '' }}>{{ $mLabel }}</option>
                    @endforeach
                  </select>
                  <button type="submit"
                          class="btn"
                          style="padding:7px 14px;font-size:0.825rem;font-weight:700;border-radius:8px;border:none;background:#16a34a;color:#ffffff;display:inline-flex;align-items:center;gap:6px;cursor:pointer;box-shadow:0 2px 8px rgba(22,163,74,0.25);">
                    <i class="fa-solid fa-file-excel"></i> Export ke Excel
                  </button>
                </form>

                <div style="display:flex;gap:8px;flex-wrap:wrap;font-size:0.775rem;font-weight:700;">
                  <span style="background:#dcfce7;color:#14532d;padding:4px 10px;border-radius:6px;">Hadir: {{ $activeSummary['hadir'] }}</span>
                  <span style="background:#fef3c7;color:#92400e;padding:4px 10px;border-radius:6px;">Terlambat: {{ $activeSummary['terlambat'] }}</span>
                  <span style="background:#e0f2fe;color:#0369a1;padding:4px 10px;border-radius:6px;">Izin/Sakit: {{ $activeSummary['izin_sakit'] }}</span>
                  <span style="background:#fee2e2;color:#991b1b;padding:4px 10px;border-radius:6px;">Belum/Alpa: {{ $activeSummary['belum_alpa'] }}</span>
                </div>
              </div>

              @if(($activeSummary['pending'] ?? 0) > 0)
                <div role="status" style="display:flex;align-items:center;gap:10px;background:#fffbeb;border:1.5px solid #fcd34d;border-left:5px solid #d97706;color:#92400e;padding:10px 14px;border-radius:10px;margin-bottom:14px;font-size:0.84rem;font-weight:700;">
                  <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>
                  <span>Terdapat {{ $activeSummary['pending'] }} data absensi dari PJ Siswa yang menunggu verifikasi Wali Kelas. Periksa atau koreksi jika perlu, lalu klik <strong>Verifikasi &amp; Simpan</strong> agar masuk ke akun siswa.</span>
                </div>
              @endif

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
                            @if(!empty($item['is_pending']))
                              <span style="display:inline-flex;align-items:center;gap:4px;margin-top:4px;font-size:0.68rem;font-weight:800;color:#92400e;background:#fef3c7;border:1px solid #fcd34d;padding:2px 7px;border-radius:99px;">Menunggu Verifikasi</span>
                            @elseif(!empty($item['is_verified']))
                              <span style="display:inline-flex;align-items:center;gap:4px;margin-top:4px;font-size:0.68rem;font-weight:800;color:#166534;background:#dcfce7;border:1px solid #86efac;padding:2px 7px;border-radius:99px;">Terverifikasi</span>
                            @endif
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
                                  {{ $schoolName }} ({{ $item['distance_m'] ?? 0 }}m)
                                </span>
                                @if(!empty($sub->attachment_path))
                                  <a href="{{ asset($sub->attachment_path) }}"
                                     target="_blank"
                                     rel="noopener"
                                     style="display:inline-flex;align-items:center;gap:4px;margin-top:3px;font-size:0.75rem;font-weight:700;color:#1e73be;text-decoration:none;background:#eff6ff;border:1px solid #bfdbfe;padding:3px 8px;border-radius:6px;width:fit-content;">
                                    <i class="fa-solid fa-file-lines"></i> Lihat Surat Dispensasi
                                  </a>
                                @endif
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
                              <option value="hadir" {{ $eff === 'hadir' ? 'selected' : '' }}>Hadir (Tepat Waktu)</option>
                              <option value="terlambat" {{ $eff === 'terlambat' ? 'selected' : '' }}>Terlambat (&gt; 06.30)</option>
                              <option value="izin" {{ $eff === 'izin' ? 'selected' : '' }}>Izin</option>
                              <option value="sakit" {{ $eff === 'sakit' ? 'selected' : '' }}>Sakit</option>
                              <option value="alpa" {{ $eff === 'alpa' ? 'selected' : '' }}>Alpa</option>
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
                  @if(!empty($canVerifySelectedClass))
                    <span style="font-size:0.8rem;color:#475569;">
                      <i class="fa-solid fa-circle-info text-primary"></i>
                      Ubah status atau isi catatan pada baris siswa jika terdapat ketidaksesuaian, lalu klik tombol verifikasi agar data masuk ke akun siswa.
                    </span>
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                      <button type="submit" class="btn btn-action-primary" style="background:#092540;padding:12px 24px;">
                        <i class="fa-solid fa-clipboard-check"></i> Verifikasi &amp; Simpan Pemeriksaan Kelas {{ $selectedClass->name }}
                      </button>
                    </div>
                  @else
                    <span style="font-size:0.82rem;font-weight:700;color:#92400e;background:#fffbeb;border:1px solid #fcd34d;padding:8px 14px;border-radius:8px;">
                      <i class="fa-solid fa-lock"></i>
                      Mode Lihat Saja — Hanya Wali Kelas {{ $selectedClass->name }} ({{ $selectedClass->homeroomTeacher?->full_name }}) yang dapat memverifikasi absensi kelas ini.
                    </span>
                  @endif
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
      <p>&copy; 2026 EDUKARA — Portal Guru &amp; Wali Kelas {{ $schoolName }}</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/chart-export.js') }}?v={{ filemtime(public_path('js/chart-export.js')) }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const chartData = @json($attendanceChartData);
  if (!chartData || !chartData.total || typeof Chart === 'undefined') return;

  const total = Number(chartData.total) || 1;

  const barCanvas = document.getElementById('attendanceBarChart');
  if (barCanvas) {
    new Chart(barCanvas, {
      type: 'bar',
      data: {
        labels: chartData.labels,
        datasets: [{
          label: 'Jumlah Kehadiran (' + chartData.class_label + ')',
          data: chartData.values,
          backgroundColor: chartData.colors,
          borderRadius: 8,
          maxBarThickness: 56,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: function (ctx) {
                const val = Number(ctx.raw || 0);
                const pct = ((val / total) * 100).toFixed(1);
                return `${ctx.label}: ${val} (${pct}%)`;
              },
            },
          },
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 },
          },
        },
      },
    });
  }

  const pieCanvas = document.getElementById('attendancePieChart');
  if (pieCanvas) {
    new Chart(pieCanvas, {
      type: 'pie',
      data: {
        labels: chartData.labels,
        datasets: [{
          data: chartData.values,
          backgroundColor: chartData.colors,
          borderColor: '#ffffff',
          borderWidth: 2,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' },
          tooltip: {
            callbacks: {
              label: function (ctx) {
                const val = Number(ctx.raw || 0);
                const pct = ((val / total) * 100).toFixed(1);
                return `${ctx.label}: ${val} (${pct}%)`;
              },
            },
          },
        },
      },
    });
  }

  // Tombol unduh PNG (per grafik & gabungan)
  const attSubtitle = `${chartData.class_label} • ${chartData.month_label} • Total ${chartData.total} catatan`;
  const attSlug = `${chartData.class_label}_${chartData.month}`;

  document.getElementById('btnDownloadAttendanceBar')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('attendanceBarChart', {
      title: 'Grafik Batang — Jumlah Kehadiran Siswa',
      subtitle: attSubtitle,
      filename: `Grafik_Batang_Kehadiran_${attSlug}.png`,
    });
  });

  document.getElementById('btnDownloadAttendancePie')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('attendancePieChart', {
      title: 'Grafik Pie — Proporsi Kehadiran Siswa (%)',
      subtitle: attSubtitle,
      filename: `Grafik_Pie_Kehadiran_${attSlug}.png`,
    });
  });

  document.getElementById('btnDownloadAllAttendanceCharts')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadCombined([
      { canvasId: 'attendanceBarChart', label: 'Grafik Batang — Jumlah Kehadiran' },
      { canvasId: 'attendancePieChart', label: 'Grafik Pie — Proporsi Kehadiran (%)' },
    ], {
      title: 'Laporan Grafik Monitoring Kehadiran Siswa',
      subtitle: attSubtitle,
      filename: `Grafik_Kehadiran_Lengkap_${attSlug}.png`,
    });
  });
});
</script>
@endpush
