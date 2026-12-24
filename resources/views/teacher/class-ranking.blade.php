@extends('layouts.app')

@section('title', 'Peringkat & Grafik Kelas — Portal Guru EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .ranking-page-stack {
      display: flex;
      flex-direction: column;
      gap: 24px;
    }
    .ranking-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 22px 26px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .ranking-header-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      flex-wrap: wrap;
      gap: 16px;
    }
    .ranking-filter-bar {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
    }
    .ranking-select {
      padding: 9px 12px;
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      font-family: inherit;
      font-size: 0.875rem;
      font-weight: 600;
      color: #0f172a;
      background: #ffffff;
      min-width: 190px;
    }
    .ranking-select:focus {
      outline: none;
      border-color: #1e73be;
      box-shadow: 0 0 0 3px rgba(30, 115, 190, 0.15);
    }
    .ranking-hero-grid {
      display: grid;
      grid-template-columns: minmax(300px, 1.5fr) repeat(2, minmax(220px, 1fr));
      gap: 16px;
    }
    .ranking-hero-card {
      background: linear-gradient(135deg, #092540 0%, #1e4b7a 100%);
      color: #ffffff;
      border-radius: 16px;
      padding: 22px 24px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 14px;
      box-shadow: 0 10px 26px rgba(9, 37, 64, 0.18);
    }
    .ranking-hero-card h1,
    .ranking-hero-card h2,
    .ranking-hero-card h3,
    .ranking-hero-card h4,
    .ranking-hero-card strong {
      color: #ffffff;
    }
    .ranking-hero-card p {
      color: rgba(255, 255, 255, 0.9);
      margin: 0;
    }
    .ranking-hero-badge {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      width: fit-content;
      background: rgba(250, 204, 21, 0.22);
      border: 1px solid rgba(250, 204, 21, 0.55);
      color: #fef08a;
      font-size: 0.75rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      padding: 4px 12px;
      border-radius: 999px;
    }
    .ranking-hero-metrics {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
    }
    .ranking-hero-pill {
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 10px;
      padding: 8px 12px;
      min-width: 96px;
    }
    .ranking-hero-pill span {
      display: block;
      font-size: 0.72rem;
      color: rgba(255, 255, 255, 0.82);
    }
    .ranking-hero-pill strong {
      display: block;
      font-size: 1.1rem;
      font-weight: 800;
      color: #ffffff;
    }
    .ranking-side-highlight {
      border-radius: 16px;
      padding: 20px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 12px;
    }
    .ranking-side-highlight--attendance {
      border-top: 5px solid #16a34a;
      background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 55%);
    }
    .ranking-side-highlight--discipline {
      border-top: 5px solid #0284c7;
      background: linear-gradient(180deg, #f0f9ff 0%, #ffffff 55%);
    }
    .ranking-summary-strip {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 12px;
    }
    .ranking-kpi {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px 14px;
    }
    .ranking-kpi span {
      display: block;
      font-size: 0.75rem;
      font-weight: 700;
      color: #64748b;
    }
    .ranking-kpi strong {
      display: block;
      font-size: 1.35rem;
      font-weight: 800;
      color: #092540;
      margin-top: 2px;
    }
    .ranking-charts-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
    }
    .ranking-chart-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .ranking-chart-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }
    .ranking-chart-head h3 {
      margin: 0;
      font-size: 0.95rem;
      font-weight: 800;
      color: #092540;
    }
    .ranking-chart-canvas-wrap {
      position: relative;
      height: 290px;
    }
    .ranking-table-wrap {
      width: 100%;
      overflow-x: auto;
    }
    .ranking-table {
      width: 100%;
      border-collapse: collapse;
      min-width: 860px;
    }
    .ranking-table thead th {
      background: #092540;
      color: #ffffff;
      font-size: 0.78rem;
      font-weight: 700;
      text-align: left;
      padding: 11px 12px;
      white-space: nowrap;
    }
    .ranking-table thead th:first-child {
      border-top-left-radius: 10px;
    }
    .ranking-table thead th:last-child {
      border-top-right-radius: 10px;
    }
    .ranking-table tbody td {
      padding: 12px;
      border-bottom: 1px solid #e2e8f0;
      font-size: 0.85rem;
      color: #0f172a;
      vertical-align: middle;
    }
    .ranking-table tbody tr.is-champion {
      background: #f0fdf4;
    }
    .ranking-table tbody tr:hover {
      background: #f8fafc;
    }
    .ranking-table tbody tr.is-champion:hover {
      background: #dcfce7;
    }
    .rank-medal {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 34px;
      height: 30px;
      padding: 0 8px;
      border-radius: 999px;
      font-size: 0.8rem;
      font-weight: 800;
    }
    .rank-medal--1 {
      background: #fef08a;
      color: #854d0e;
      border: 1px solid #eab308;
    }
    .rank-medal--2 {
      background: #e2e8f0;
      color: #334155;
      border: 1px solid #94a3b8;
    }
    .rank-medal--3 {
      background: #fed7aa;
      color: #9a3412;
      border: 1px solid #ea580c;
    }
    .rank-medal--other {
      background: #f1f5f9;
      color: #475569;
    }
    .score-pill {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 4px 10px;
      border-radius: 999px;
      font-weight: 800;
      font-size: 0.82rem;
    }
    .score-pill--best { background: #dcfce7; color: #166534; }
    .score-pill--good { background: #dbeafe; color: #1e40af; }
    .score-pill--warn { background: #fef3c7; color: #92400e; }
    .score-pill--empty { background: #f1f5f9; color: #64748b; }
    .trend-pill {
      display: inline-flex;
      align-items: center;
      gap: 3px;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 0.7rem;
      font-weight: 800;
      white-space: nowrap;
      margin-top: 4px;
    }
    .trend-pill--up { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .trend-pill--down { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .trend-pill--same { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
    .trend-pill--new { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
    .hero-trend-chip {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      width: fit-content;
      margin-top: 8px;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 0.74rem;
      font-weight: 700;
    }
    .hero-trend-chip--up { background: rgba(34, 197, 94, 0.25); border: 1px solid rgba(134, 239, 172, 0.65); color: #dcfce7; }
    .hero-trend-chip--down { background: rgba(239, 68, 68, 0.28); border: 1px solid rgba(252, 165, 165, 0.65); color: #fee2e2; }
    .hero-trend-chip--same { background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.35); color: #ffffff; }
    .hero-trend-chip--new { background: rgba(56, 189, 248, 0.25); border: 1px solid rgba(125, 211, 252, 0.65); color: #e0f2fe; }
    .urgency-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 9px;
      border-radius: 999px;
      font-size: 0.74rem;
      font-weight: 800;
      white-space: nowrap;
    }
    .urgency-pill--tinggi { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .urgency-pill--sedang { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .urgency-pill--awal { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
    @media (max-width: 1024px) {
      .ranking-hero-grid {
        grid-template-columns: 1fr;
      }
      .ranking-charts-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  @include('teacher.partials.nav')

  <main class="dashboard-main">
    <div class="container ranking-page-stack">

      <!-- ============ HEADER & FILTER PERIODE ============ -->
      <section class="ranking-card" style="border-left:6px solid #eab308;">
        <div class="ranking-header-row">
          <div>
            <span style="display:inline-flex;align-items:center;gap:6px;font-size:0.75rem;font-weight:800;color:#854d0e;background:#fef9c3;border:1px solid #fde047;padding:3px 10px;border-radius:999px;margin-bottom:8px;">
              <i class="fa-solid fa-ranking-star" aria-hidden="true"></i>
              Akumulasi &amp; Perbandingan Seluruh Kelas
            </span>
            <h1 style="margin:0 0 4px;font-size:1.45rem;font-weight:800;color:#092540;">
              Peringkat &amp; Grafik Kedisiplinan Kelas
            </h1>
            <p style="margin:0;font-size:0.875rem;color:#64748b;">
              Pantau akumulasi kehadiran dan poin pelanggaran kelas secara berdampingan untuk mengetahui kelas terbaik pada <strong>{{ $gradeLabel }}</strong> periode <strong>{{ $periodLabel }}</strong>.
            </p>
          </div>

          <form method="GET" action="{{ route('teacher.class-ranking') }}" class="ranking-filter-bar">
            <label for="rankingGradeSelect" style="font-size:0.82rem;font-weight:700;color:#334155;">Tingkat:</label>
            <select id="rankingGradeSelect" name="grade" class="ranking-select" style="min-width:155px;" onchange="this.form.submit()">
              <option value="all" {{ $selectedGrade === 'all' ? 'selected' : '' }}>Semua Tingkat</option>
              @foreach($availableGrades as $gVal => $gLabel)
                <option value="{{ $gVal }}" {{ $selectedGrade === $gVal ? 'selected' : '' }}>{{ $gLabel }}</option>
              @endforeach
            </select>

            <label for="rankingMonthSelect" style="font-size:0.82rem;font-weight:700;color:#334155;">Periode:</label>
            <select id="rankingMonthSelect" name="month" class="ranking-select" onchange="this.form.submit()">
              <option value="all" {{ $selectedMonth === 'all' ? 'selected' : '' }}>Semua Periode</option>
              @foreach($availableMonths as $ym => $mLabel)
                <option value="{{ $ym }}" {{ $selectedMonth === $ym ? 'selected' : '' }}>{{ $mLabel }}</option>
              @endforeach
            </select>
            <button type="submit" class="v-btn v-btn-primary v-btn-sm">
              <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Terapkan</span>
            </button>
            @if($rankedClasses->isNotEmpty())
              <button type="button" id="btnDownloadAllRankingCharts" class="v-btn v-btn-success v-btn-sm" title="Unduh seluruh grafik peringkat sebagai satu gambar PNG">
                <i class="fa-solid fa-images" aria-hidden="true"></i><span>Unduh Semua Grafik (PNG)</span>
              </button>
            @endif
          </form>
        </div>

        <div class="ranking-summary-strip" style="margin-top:18px;">
          <div class="ranking-kpi">
            <span>Kelas Aktif</span>
            <strong>{{ $schoolTotals['classes'] }}</strong>
          </div>
          <div class="ranking-kpi">
            <span>Total Siswa Aktif</span>
            <strong>{{ $schoolTotals['students'] }}</strong>
          </div>
          <div class="ranking-kpi">
            <span>Total Catatan Presensi</span>
            <strong>{{ $schoolTotals['total_records'] }}</strong>
          </div>
          <div class="ranking-kpi" style="background:#f0fdf4;border-color:#bbf7d0;">
            <span style="color:#166534;">Rata-rata Kehadiran</span>
            <strong style="color:#14532d;">{{ number_format($schoolTotals['attendance_rate'], 1) }}%</strong>
          </div>
          <div class="ranking-kpi" style="background:#fef2f2;border-color:#fecaca;">
            <span style="color:#991b1b;">Total Poin Pelanggaran</span>
            <strong style="color:#7f1d1d;">{{ $schoolTotals['violation_points'] }}</strong>
          </div>
        </div>
      </section>

      <!-- ============ SOROTAN KELAS TERBAIK ============ -->
      <section class="ranking-hero-grid" aria-label="Sorotan Kelas Terbaik">
        <article class="ranking-hero-card">
          <div>
            <span class="ranking-hero-badge">
              <i class="fa-solid fa-trophy" aria-hidden="true"></i>
              Kelas Terbaik #1 @if($selectedGrade !== 'all') &bull; {{ $gradeLabel }} @endif &bull; {{ $periodLabel }}
            </span>
            @if($bestOverallClass)
              <h2 style="margin:12px 0 4px;font-size:1.75rem;font-weight:800;color:#ffffff;">
                Kelas {{ $bestOverallClass['class']->name }}
              </h2>
              <p style="font-size:0.88rem;color:rgba(255,255,255,0.9);">
                Wali Kelas: <strong style="color:#ffffff;">{{ $bestOverallClass['class']->homeroomTeacher?->full_name ?? 'Belum ditentukan' }}</strong>
                &bull; {{ $bestOverallClass['student_count'] }} siswa aktif
              </p>
              @if(!$isAllPeriods && $bestOverallClass['rank_trend'] !== 'none')
                @if($bestOverallClass['rank_trend'] === 'up')
                  <span class="hero-trend-chip hero-trend-chip--up">
                    <i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i>
                    Naik +{{ $bestOverallClass['rank_delta'] }} dari #{{ $bestOverallClass['prev_rank'] }} ({{ $prevMonthLabel }})
                  </span>
                @elseif($bestOverallClass['rank_trend'] === 'same')
                  <span class="hero-trend-chip hero-trend-chip--same">
                    <i class="fa-solid fa-equals" aria-hidden="true"></i>
                    Bertahan #1 dibanding {{ $prevMonthLabel }}
                  </span>
                @elseif($bestOverallClass['rank_trend'] === 'new')
                  <span class="hero-trend-chip hero-trend-chip--new">
                    <i class="fa-solid fa-sparkles" aria-hidden="true"></i>
                    Baru bulan ini (belum ada data {{ $prevMonthLabel }})
                  </span>
                @endif
              @endif
            @else
              <h2 style="margin:12px 0 4px;font-size:1.4rem;font-weight:800;color:#ffffff;">
                Belum Ada Data Periode Ini
              </h2>
              <p style="font-size:0.88rem;color:rgba(255,255,255,0.88);">
                Pilih "Semua Periode" atau bulan lain yang sudah memiliki rekaman presensi untuk melihat peringkat kelas terbaik.
              </p>
            @endif
          </div>

          @if($bestOverallClass)
            <div class="ranking-hero-metrics">
              <div class="ranking-hero-pill">
                <span>Skor Kedisiplinan</span>
                <strong>{{ number_format($bestOverallClass['discipline_score'], 1) }}</strong>
              </div>
              <div class="ranking-hero-pill">
                <span>% Kehadiran</span>
                <strong>{{ number_format($bestOverallClass['attendance_rate'], 1) }}%</strong>
              </div>
              <div class="ranking-hero-pill">
                <span>Poin Pelanggaran</span>
                <strong>{{ $bestOverallClass['violation_points'] }}</strong>
              </div>
            </div>
          @endif
        </article>

        <article class="ranking-side-highlight ranking-side-highlight--attendance">
          <div>
            <span style="display:inline-flex;align-items:center;gap:6px;font-size:0.74rem;font-weight:800;color:#166534;text-transform:uppercase;letter-spacing:0.04em;">
              <i class="fa-solid fa-user-check" aria-hidden="true"></i>
              Kehadiran Tertinggi
            </span>
            @if($bestAttendanceClass)
              <h3 style="margin:10px 0 4px;font-size:1.35rem;font-weight:800;color:#092540;">
                Kelas {{ $bestAttendanceClass['class']->name }}
              </h3>
              <p style="margin:0;font-size:0.82rem;color:#475569;">
                Wali Kelas: <strong>{{ $bestAttendanceClass['class']->homeroomTeacher?->full_name ?? '-' }}</strong>
              </p>
            @else
              <h3 style="margin:10px 0 4px;font-size:1.1rem;font-weight:800;color:#64748b;">—</h3>
              <p style="margin:0;font-size:0.82rem;color:#64748b;">Belum ada data presensi.</p>
            @endif
          </div>
          @if($bestAttendanceClass)
            <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;padding-top:10px;border-top:1px solid #dcfce7;">
              <strong style="font-size:1.65rem;font-weight:800;color:#15803d;">{{ number_format($bestAttendanceClass['attendance_rate'], 1) }}%</strong>
              <span style="font-size:0.78rem;color:#475569;">{{ $bestAttendanceClass['hadir'] + $bestAttendanceClass['terlambat'] }} / {{ $bestAttendanceClass['total_records'] }} hadir</span>
            </div>
          @endif
        </article>

        <article class="ranking-side-highlight ranking-side-highlight--discipline">
          <div>
            <span style="display:inline-flex;align-items:center;gap:6px;font-size:0.74rem;font-weight:800;color:#0369a1;text-transform:uppercase;letter-spacing:0.04em;">
              <i class="fa-solid fa-shield-heart" aria-hidden="true"></i>
              Pelanggaran Terendah
            </span>
            @if($mostDisciplinedClass)
              <h3 style="margin:10px 0 4px;font-size:1.35rem;font-weight:800;color:#092540;">
                Kelas {{ $mostDisciplinedClass['class']->name }}
              </h3>
              <p style="margin:0;font-size:0.82rem;color:#475569;">
                Wali Kelas: <strong>{{ $mostDisciplinedClass['class']->homeroomTeacher?->full_name ?? '-' }}</strong>
              </p>
            @else
              <h3 style="margin:10px 0 4px;font-size:1.1rem;font-weight:800;color:#64748b;">—</h3>
              <p style="margin:0;font-size:0.82rem;color:#64748b;">Belum ada data kelas.</p>
            @endif
          </div>
          @if($mostDisciplinedClass)
            <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;padding-top:10px;border-top:1px solid #e0f2fe;">
              <strong style="font-size:1.65rem;font-weight:800;color:#0369a1;">{{ $mostDisciplinedClass['violation_points'] }} poin</strong>
              <span style="font-size:0.78rem;color:#475569;">{{ $mostDisciplinedClass['violation_count'] }} catatan</span>
            </div>
          @endif
        </article>
      </section>

      <!-- ============ GRID 4 GRAFIK AKUMULASI ============ -->
      <section class="ranking-card" id="modulGrafikPeringkat">
        <div style="margin-bottom:16px;">
          <h2 style="margin:0 0 4px;font-size:1.15rem;font-weight:800;color:#092540;">
            <i class="fa-solid fa-chart-column text-primary" aria-hidden="true"></i>
            Visualisasi Grafik Akumulasi Semua Kelas
          </h2>
          <p style="margin:0;font-size:0.84rem;color:#64748b;">
            Perbandingan skor kedisiplinan, komposisi kehadiran, proporsi sekolah, dan akumulasi poin pelanggaran seluruh kelas. Klik <strong>Unduh PNG</strong> untuk menyimpan grafik.
          </p>
        </div>

        @if($rankedClasses->isEmpty())
          <div style="text-align:center;padding:36px 20px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;">
            <i class="fa-solid fa-school-circle-xmark" style="font-size:2rem;margin-bottom:8px;color:#94a3b8;"></i>
            <p style="margin:0;font-weight:700;color:#334155;">Belum ada kelas aktif yang terdaftar.</p>
          </div>
        @else
          <div class="ranking-charts-grid">
            <div class="ranking-chart-box">
              <div class="ranking-chart-head">
                <h3><i class="fa-solid fa-trophy" style="color:#16a34a;"></i> Peringkat Skor Kedisiplinan Kelas</h3>
                <button type="button" id="btnDownloadRankingScore" class="v-btn v-btn-outline v-btn-sm">
                  <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                </button>
              </div>
              <div class="ranking-chart-canvas-wrap">
                <canvas id="rankingScoreBarChart"></canvas>
              </div>
            </div>

            <div class="ranking-chart-box">
              <div class="ranking-chart-head">
                <h3><i class="fa-solid fa-chart-bar text-primary"></i> Akumulasi Kehadiran per Kelas</h3>
                <button type="button" id="btnDownloadRankingAttendanceBar" class="v-btn v-btn-outline v-btn-sm">
                  <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                </button>
              </div>
              <div class="ranking-chart-canvas-wrap">
                <canvas id="rankingAttendanceBarChart"></canvas>
              </div>
            </div>

            <div class="ranking-chart-box">
              <div class="ranking-chart-head">
                <h3><i class="fa-solid fa-chart-pie text-primary"></i> Proporsi Kehadiran Seluruh Kelas (%)</h3>
                <button type="button" id="btnDownloadRankingAttendancePie" class="v-btn v-btn-outline v-btn-sm">
                  <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                </button>
              </div>
              <div class="ranking-chart-canvas-wrap">
                <canvas id="rankingAttendancePieChart"></canvas>
              </div>
            </div>

            <div class="ranking-chart-box">
              <div class="ranking-chart-head">
                <h3><i class="fa-solid fa-triangle-exclamation" style="color:#dc2626;"></i> Akumulasi Poin Pelanggaran per Kelas</h3>
                <button type="button" id="btnDownloadRankingViolation" class="v-btn v-btn-outline v-btn-sm">
                  <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
                </button>
              </div>
              <div class="ranking-chart-canvas-wrap">
                <canvas id="rankingViolationBarChart"></canvas>
              </div>
            </div>
          </div>
        @endif
      </section>

      <!-- ============ TABEL PERINGKAT LENGKAP ============ -->
      <section class="ranking-card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
          <div>
            <h2 style="margin:0 0 4px;font-size:1.15rem;font-weight:800;color:#092540;">
              <i class="fa-solid fa-list-ol text-primary" aria-hidden="true"></i>
              Tabel Peringkat Lengkap Semua Kelas
            </h2>
            <p style="margin:0;font-size:0.84rem;color:#64748b;">
              Urutan ditentukan berdasarkan skor kedisiplinan tertinggi, persentase kehadiran, dan poin pelanggaran terendah.
            </p>
          </div>
          <span style="font-size:0.78rem;font-weight:700;color:#334155;background:#f1f5f9;padding:5px 12px;border-radius:999px;">
            {{ $gradeLabel }} &bull; {{ $periodLabel }}
          </span>
        </div>

        <div class="ranking-table-wrap">
          <table class="ranking-table">
            <thead>
              <tr>
                <th>Peringkat</th>
                <th>Kelas &amp; Wali Kelas</th>
                <th>Siswa</th>
                <th>Hadir</th>
                <th>Terlambat</th>
                <th>Sakit / Izin</th>
                <th>Alpa</th>
                <th>% Kehadiran</th>
                <th>Pelanggaran</th>
                <th>Skor Kelas</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              @forelse($rankedClasses as $row)
                @php
                  $cls = $row['class'];
                  $rank = $row['rank'];
                  $isChampion = ($rank === 1);
                  $medalClass = match($rank) {
                    1 => 'rank-medal--1',
                    2 => 'rank-medal--2',
                    3 => 'rank-medal--3',
                    default => 'rank-medal--other',
                  };
                  $scoreClass = !$row['has_data']
                    ? 'score-pill--empty'
                    : ($row['discipline_score'] >= 90 ? 'score-pill--best' : ($row['discipline_score'] >= 75 ? 'score-pill--good' : 'score-pill--warn'));
                @endphp
                <tr class="{{ $isChampion ? 'is-champion' : '' }}">
                  <td>
                    @if($row['has_data'])
                      <div style="display:flex;flex-direction:column;align-items:flex-start;">
                        <span class="rank-medal {{ $medalClass }}">
                          @if($rank === 1)<i class="fa-solid fa-crown" style="margin-right:4px;" aria-hidden="true"></i>@endif
                          #{{ $rank }}
                        </span>
                        @if(!$isAllPeriods)
                          @if($row['rank_trend'] === 'up')
                            <span class="trend-pill trend-pill--up" title="Naik dari #{{ $row['prev_rank'] }} pada {{ $prevMonthLabel }}">
                              &#9650; +{{ $row['rank_delta'] }}
                            </span>
                          @elseif($row['rank_trend'] === 'down')
                            <span class="trend-pill trend-pill--down" title="Turun dari #{{ $row['prev_rank'] }} pada {{ $prevMonthLabel }}">
                              &#9660; {{ $row['rank_delta'] }}
                            </span>
                          @elseif($row['rank_trend'] === 'same')
                            <span class="trend-pill trend-pill--same" title="Tetap di #{{ $row['prev_rank'] }} dibanding {{ $prevMonthLabel }}">
                              &bull; Tetap
                            </span>
                          @elseif($row['rank_trend'] === 'new')
                            <span class="trend-pill trend-pill--new" title="Belum ada data pada {{ $prevMonthLabel }}">
                              Baru
                            </span>
                          @endif
                        @endif
                      </div>
                    @else
                      <span class="rank-medal rank-medal--other">—</span>
                    @endif
                  </td>
                  <td>
                    <div style="font-weight:800;color:#092540;">
                      Kelas {{ $cls->name }}
                      @if($isChampion)
                        <span style="margin-left:6px;font-size:0.7rem;font-weight:800;color:#166534;background:#dcfce7;padding:2px 7px;border-radius:999px;">Terbaik</span>
                      @endif
                    </div>
                    <div style="font-size:0.76rem;color:#64748b;">
                      Wali: {{ $cls->homeroomTeacher?->full_name ?? 'Belum ditentukan' }}
                    </div>
                  </td>
                  <td><strong>{{ $row['student_count'] }}</strong></td>
                  <td style="color:#15803d;font-weight:700;">{{ $row['hadir'] }}</td>
                  <td style="color:#b45309;font-weight:700;">{{ $row['terlambat'] }}</td>
                  <td style="color:#0369a1;font-weight:700;">{{ $row['sakit'] }} / {{ $row['izin'] }}</td>
                  <td style="color:#b91c1c;font-weight:700;">{{ $row['alpa'] }}</td>
                  <td>
                    @if($row['has_data'])
                      <strong>{{ number_format($row['attendance_rate'], 1) }}%</strong>
                      <div style="font-size:0.72rem;color:#64748b;">{{ $row['total_records'] }} catatan</div>
                    @else
                      <span style="color:#94a3b8;">Belum ada</span>
                    @endif
                  </td>
                  <td>
                    <strong>{{ $row['violation_points'] }} poin</strong>
                    <div style="font-size:0.72rem;color:#64748b;">{{ $row['violation_count'] }} kasus</div>
                  </td>
                  <td>
                    <span class="score-pill {{ $scoreClass }}">
                      {{ $row['has_data'] ? number_format($row['discipline_score'], 1) : 'Belum ada data' }}
                    </span>
                  </td>
                  <td>
                    <a href="{{ route('teacher.dashboard', ['class_id' => $cls->id]) }}#panelPemeriksaanKelas"
                       class="v-btn v-btn-outline v-btn-sm"
                       style="white-space:nowrap;">
                      <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>Buka Kelas</span>
                    </a>
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="11" style="text-align:center;padding:28px;color:#64748b;">
                    Belum ada data kelas aktif.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        <p style="margin:14px 0 0;font-size:0.76rem;color:#64748b;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;">
          <strong>Rumus Skor Kedisiplinan Kelas (0–100):</strong>
          <code>%Kehadiran − min(40, (Total Poin Pelanggaran / Jumlah Siswa) × 2) − ((Jumlah Terlambat / Total Catatan) × 10)</code>.
          Kelas tanpa catatan presensi pada periode terpilih ditampilkan di bagian bawah dan tidak diikutkan dalam penentuan Juara #1.
          @if(!$isAllPeriods && $prevMonthLabel)
            <br><strong>Indikator Tren:</strong> Membandingkan peringkat saat ini dengan <strong>{{ $prevMonthLabel }}</strong> pada cakupan tingkat yang sama (<code>&#9650; +N</code> naik, <code>&#9660; -N</code> turun, <code>&bull; Tetap</code> stabil, <code>Baru</code> belum ada data bulan lalu).
          @endif
        </p>
      </section>

      <!-- ============ DAFTAR PANTAUAN SISWA PRIORITAS (WATCHLIST) ============ -->
      <section class="ranking-card" id="modulSiswaPrioritas" style="border-left:6px solid #dc2626;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
          <div>
            <span style="display:inline-flex;align-items:center;gap:6px;font-size:0.74rem;font-weight:800;color:#991b1b;background:#fee2e2;border:1px solid #fca5a5;padding:3px 10px;border-radius:999px;margin-bottom:8px;">
              <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
              Watchlist Pembinaan Siswa
            </span>
            <h2 style="margin:0 0 4px;font-size:1.15rem;font-weight:800;color:#092540;">
              Daftar Pantauan Siswa Prioritas
            </h2>
            <p style="margin:0;font-size:0.84rem;color:#64748b;">
              Menampilkan hingga 10 siswa dengan poin pelanggaran, alpa, keterlambatan, atau Surat Peringatan (SP) aktif tertinggi untuk tindak lanjut cepat Guru BK / Wali Kelas.
            </p>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
            <span style="font-size:0.78rem;font-weight:800;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;padding:5px 12px;border-radius:999px;">
              {{ $totalFlaggedStudents }} siswa terdeteksi
            </span>
            <span style="font-size:0.78rem;font-weight:700;color:#334155;background:#f1f5f9;padding:5px 12px;border-radius:999px;">
              {{ $gradeLabel }} &bull; {{ $periodLabel }}
            </span>
          </div>
        </div>

        @if($priorityStudents->isEmpty())
          <div style="text-align:center;padding:30px 20px;background:#f0fdf4;border:1px dashed #86efac;border-radius:12px;color:#166534;">
            <i class="fa-solid fa-circle-check" style="font-size:1.9rem;margin-bottom:8px;color:#16a34a;"></i>
            <p style="margin:0;font-weight:700;">Tidak Ada Siswa dalam Pantauan Prioritas</p>
            <p style="margin:4px 0 0;font-size:0.82rem;color:#15803d;">
              Seluruh siswa pada {{ $gradeLabel }} periode {{ $periodLabel }} berada dalam kondisi disiplin baik (tanpa pelanggaran, alpa, keterlambatan berulang, atau SP aktif).
            </p>
          </div>
        @else
          <div class="ranking-table-wrap">
            <table class="ranking-table">
              <thead>
                <tr>
                  <th style="width:48px;">No</th>
                  <th>Siswa &amp; Kelas</th>
                  <th>Tingkat Prioritas</th>
                  <th>Poin Pelanggaran</th>
                  <th>Alpa</th>
                  <th>Terlambat</th>
                  <th>SP Aktif</th>
                  <th>Aksi Cepat</th>
                </tr>
              </thead>
              <tbody>
                @foreach($priorityStudents as $pIdx => $item)
                  @php
                    $st = $item['student'];
                    $stCls = $item['class'];
                    $uClass = 'urgency-pill--' . $item['urgency_key'];
                  @endphp
                  <tr>
                    <td><strong>{{ $pIdx + 1 }}</strong></td>
                    <td>
                      <div style="font-weight:800;color:#092540;">{{ $st->full_name }}</div>
                      <div style="font-size:0.76rem;color:#64748b;">
                        NIS: {{ $st->nis }} &bull; Kelas {{ $stCls->name }}
                      </div>
                    </td>
                    <td>
                      <span class="urgency-pill {{ $uClass }}">
                        @if($item['urgency_key'] === 'tinggi')
                          <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        @elseif($item['urgency_key'] === 'sedang')
                          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        @else
                          <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        @endif
                        {{ $item['urgency_label'] }}
                      </span>
                    </td>
                    <td>
                      <strong style="color:{{ $item['violation_points'] > 0 ? '#b91c1c' : '#64748b' }};">{{ $item['violation_points'] }} poin</strong>
                      <div style="font-size:0.72rem;color:#64748b;">{{ $item['violation_count'] }} kasus</div>
                    </td>
                    <td>
                      <strong style="color:{{ $item['alpa_count'] > 0 ? '#b91c1c' : '#64748b' }};">{{ $item['alpa_count'] }}x</strong>
                    </td>
                    <td>
                      <strong style="color:{{ $item['terlambat_count'] > 0 ? '#b45309' : '#64748b' }};">{{ $item['terlambat_count'] }}x</strong>
                    </td>
                    <td>
                      @if($item['active_sp_count'] > 0)
                        <span class="v-badge v-badge--berat">{{ $item['active_sp_count'] }} SP Aktif</span>
                      @else
                        <span style="color:#94a3b8;">—</span>
                      @endif
                    </td>
                    <td>
                      <div style="display:flex;flex-wrap:wrap;gap:6px;">
                        <a href="{{ route('teacher.warnings.index', ['search' => $st->nis]) }}"
                           class="v-btn v-btn-warning-outline v-btn-sm"
                           style="white-space:nowrap;">
                          <i class="fa-solid fa-file-circle-exclamation" aria-hidden="true"></i><span>Kelola SP</span>
                        </a>
                        @if(!empty($canViewViolation))
                          <a href="{{ route('teacher.violations', ['v_search' => $st->nis]) }}"
                             class="v-btn v-btn-outline v-btn-sm"
                             style="white-space:nowrap;">
                            <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i><span>Pelanggaran</span>
                          </a>
                        @endif
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <p style="margin:12px 0 0;font-size:0.76rem;color:#64748b;">
            <strong>Catatan Skor Prioritas:</strong> Siswa masuk daftar pantauan jika memiliki poin pelanggaran &gt; 0, alpa &gt; 0, terlambat &ge; 2x, atau SP aktif.
            Urutan berdasarkan bobot risiko: <code>Poin + (Alpa × 15) + (Terlambat × 5) + (SP Aktif × 20)</code>.
          </p>
        @endif
      </section>

    </div>
  </main>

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
  const payload = @json($chartPayload);
  if (!payload || !payload.class_count || typeof Chart === 'undefined') return;

  const periodSubtitle = `${payload.grade_label} • Periode: ${payload.period_label} • ${payload.class_count} kelas aktif`;
  const fileSlug = `${payload.grade_slug}_${payload.period === 'all' ? 'Semua_Periode' : payload.period}`;

  // 1. Grafik Batang Peringkat Skor Kedisiplinan
  const scoreCanvas = document.getElementById('rankingScoreBarChart');
  if (scoreCanvas) {
    new Chart(scoreCanvas, {
      type: 'bar',
      data: {
        labels: payload.labels,
        datasets: [{
          label: 'Skor Kedisiplinan (0–100)',
          data: payload.scores,
          backgroundColor: payload.score_colors,
          borderRadius: 8,
          maxBarThickness: 52,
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
                const idx = ctx.dataIndex;
                if (!payload.has_data[idx]) {
                  return 'Belum ada data presensi';
                }
                return `Skor: ${ctx.raw} | Kehadiran: ${payload.attendance_rates[idx]}% | Poin Pelanggaran: ${payload.violation_points[idx]}`;
              },
            },
          },
        },
        scales: {
          y: {
            beginAtZero: true,
            max: 100,
            title: { display: true, text: 'Skor (0–100)' },
          },
        },
      },
    });
  }

  // 2. Grafik Batang Bertumpuk Akumulasi Kehadiran per Kelas
  const attBarCanvas = document.getElementById('rankingAttendanceBarChart');
  if (attBarCanvas) {
    new Chart(attBarCanvas, {
      type: 'bar',
      data: {
        labels: payload.labels,
        datasets: [
          { label: 'Hadir', data: payload.hadir, backgroundColor: '#16a34a', borderRadius: 4 },
          { label: 'Terlambat', data: payload.terlambat, backgroundColor: '#d97706', borderRadius: 4 },
          { label: 'Sakit', data: payload.sakit, backgroundColor: '#7c3aed', borderRadius: 4 },
          { label: 'Izin', data: payload.izin, backgroundColor: '#0284c7', borderRadius: 4 },
          { label: 'Alpa', data: payload.alpa, backgroundColor: '#dc2626', borderRadius: 4 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' },
        },
        scales: {
          x: { stacked: true },
          y: {
            stacked: true,
            beginAtZero: true,
            ticks: { precision: 0 },
            title: { display: true, text: 'Jumlah Catatan' },
          },
        },
      },
    });
  }

  // 3. Grafik Pie Proporsi Kehadiran Seluruh Kelas
  const attPieCanvas = document.getElementById('rankingAttendancePieChart');
  if (attPieCanvas) {
    const hasPieData = payload.total_records > 0;
    new Chart(attPieCanvas, {
      type: 'pie',
      data: {
        labels: hasPieData ? payload.pie_labels : ['Belum Ada Data Presensi'],
        datasets: [{
          data: hasPieData ? payload.pie_values : [1],
          backgroundColor: hasPieData ? payload.pie_colors : ['#e2e8f0'],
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
                if (!hasPieData) return 'Belum ada catatan presensi';
                const val = Number(ctx.raw || 0);
                const pct = ((val / payload.total_records) * 100).toFixed(1);
                return `${ctx.label}: ${val} (${pct}%)`;
              },
            },
          },
        },
      },
    });
  }

  // 4. Grafik Batang Akumulasi Poin Pelanggaran Semua Kelas
  const violCanvas = document.getElementById('rankingViolationBarChart');
  if (violCanvas) {
    new Chart(violCanvas, {
      type: 'bar',
      data: {
        labels: payload.labels,
        datasets: [{
          label: 'Total Poin Pelanggaran',
          data: payload.violation_points,
          backgroundColor: '#dc2626',
          borderRadius: 8,
          maxBarThickness: 52,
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
                const idx = ctx.dataIndex;
                return `${ctx.raw} poin (${payload.violation_counts[idx]} kasus)`;
              },
            },
          },
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 },
            title: { display: true, text: 'Poin Pelanggaran' },
          },
        },
      },
    });
  }

  // Tombol Unduh PNG Per Grafik & Gabungan
  document.getElementById('btnDownloadRankingScore')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('rankingScoreBarChart', {
      title: 'Peringkat Skor Kedisiplinan Semua Kelas',
      subtitle: periodSubtitle,
      filename: `Peringkat_Skor_Kelas_${fileSlug}.png`,
    });
  });

  document.getElementById('btnDownloadRankingAttendanceBar')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('rankingAttendanceBarChart', {
      title: 'Akumulasi Kehadiran per Kelas',
      subtitle: periodSubtitle,
      filename: `Akumulasi_Kehadiran_Kelas_${fileSlug}.png`,
    });
  });

  document.getElementById('btnDownloadRankingAttendancePie')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('rankingAttendancePieChart', {
      title: 'Proporsi Kehadiran Seluruh Kelas (%)',
      subtitle: periodSubtitle,
      filename: `Proporsi_Kehadiran_Sekolah_${fileSlug}.png`,
    });
  });

  document.getElementById('btnDownloadRankingViolation')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadSingle('rankingViolationBarChart', {
      title: 'Akumulasi Poin Pelanggaran Semua Kelas',
      subtitle: periodSubtitle,
      filename: `Akumulasi_Pelanggaran_Kelas_${fileSlug}.png`,
    });
  });

  document.getElementById('btnDownloadAllRankingCharts')?.addEventListener('click', function () {
    window.EdukaraChartExport?.downloadCombined([
      { canvasId: 'rankingScoreBarChart', label: 'Skor Kedisiplinan Kelas' },
      { canvasId: 'rankingAttendanceBarChart', label: 'Akumulasi Kehadiran per Kelas' },
      { canvasId: 'rankingAttendancePieChart', label: 'Proporsi Kehadiran Sekolah (%)' },
      { canvasId: 'rankingViolationBarChart', label: 'Akumulasi Poin Pelanggaran' },
    ], {
      title: 'Laporan Grafik Akumulasi & Peringkat Semua Kelas',
      subtitle: periodSubtitle,
      filename: `Grafik_Peringkat_Semua_Kelas_${fileSlug}.png`,
    });
  });
});
</script>
@endpush
