@extends('layouts.app')

@section('title', 'Dashboard Pelanggaran Siswa — EDUKARA ' . $schoolName)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
@endpush

@section('content')
<div class="dashboard-wrapper">
  @include('violations.partials.nav')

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
            <strong>Periksa Filter Dashboard:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-solid fa-chart-pie" aria-hidden="true"></i>
            Halaman 3 &bull; FR-18 Analitik Disiplin
          </span>
          <h1 class="v-page-title">Dashboard Pelanggaran Siswa</h1>
          <p class="v-page-subtitle">
            Rekapitulasi statistik, tren periode, distribusi jenis, dan akumulasi poin pelanggaran siswa {{ $schoolName }}.
          </p>
        </div>

        <div class="v-head-actions">
          <a href="{{ route('violations.report', array_filter(['start_date' => $filters['start_date'], 'end_date' => $filters['end_date'], 'class_id' => $filters['class_id']])) }}"
             class="v-btn v-btn-outline">
            <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
            <span>Buka Laporan &amp; Ekspor</span>
          </a>
        </div>
      </div>

      <!-- Filter Dashboard -->
      <section class="v-card" aria-label="Filter Dashboard Pelanggaran">
        <form action="{{ route('violations.dashboard') }}" method="GET" class="v-filter-grid v-filter-grid--3">
          <div class="v-field">
            <label for="dashStartDate" class="v-label">Tanggal Awal</label>
            <input type="date"
                   id="dashStartDate"
                   name="start_date"
                   class="v-input"
                   value="{{ $filters['start_date'] }}">
          </div>

          <div class="v-field">
            <label for="dashEndDate" class="v-label">Tanggal Akhir</label>
            <input type="date"
                   id="dashEndDate"
                   name="end_date"
                   class="v-input"
                   value="{{ $filters['end_date'] }}">
          </div>

          <div class="v-field">
            <label for="dashClassId" class="v-label">Kelas</label>
            <select id="dashClassId" name="class_id" class="v-select">
              <option value="">Semua Kelas</option>
              @foreach($classes as $cls)
                <option value="{{ $cls->id }}" @selected((int) $filters['class_id'] === (int) $cls->id)>
                  {{ $cls->name }} ({{ $cls->program }})
                </option>
              @endforeach
            </select>
          </div>

          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-navy">
              <i class="fa-solid fa-filter" aria-hidden="true"></i>
              <span>Terapkan</span>
            </button>
            @if($filters['start_date'] || $filters['end_date'] || $filters['class_id'])
              <a href="{{ route('violations.dashboard') }}" class="v-btn v-btn-outline" title="Reset Filter">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
              </a>
            @endif
          </div>
        </form>
      </section>

      <!-- A. 4 Kartu Ringkasan -->
      <section class="v-stat-grid" aria-label="Statistik Ringkasan Pelanggaran">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true">
            <i class="fa-solid fa-clipboard-list"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Pelanggaran</span>
            <span class="v-stat-value">{{ number_format($summary['total_violations']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true">
            <i class="fa-solid fa-fire"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Akumulasi Poin</span>
            <span class="v-stat-value">{{ number_format($summary['total_points']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true">
            <i class="fa-solid fa-user-graduate"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Siswa Memiliki Pelanggaran</span>
            <span class="v-stat-value">{{ number_format($summary['students_with_violations']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true">
            <i class="fa-solid fa-layer-group"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Jenis Pelanggaran Tercatat</span>
            <span class="v-stat-value">{{ number_format($summary['distinct_categories_recorded']) }}</span>
          </div>
        </article>
      </section>

      <!-- B. 4 Grafik Visualisasi Data Aktual -->
      @if($summary['total_violations'] === 0)
        <section class="v-card" aria-label="Status Data Visualisasi">
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-chart-simple"></i>
            </div>
            <h2 class="v-empty-title">Belum Ada Data Pelanggaran untuk Divisualisasikan</h2>
            <p class="v-empty-text">
              Seluruh grafik tren periode, jenis pelanggaran terbanyak, akumulasi poin per kelas, dan sebaran poin siswa akan muncul secara otomatis saat terdapat catatan pelanggaran pada filter yang dipilih.
            </p>
          </div>
        </section>
      @else
        <section class="v-charts-grid" aria-label="Grafik Analitik Pelanggaran Siswa">
          <!-- Grafik 1 -->
          <article class="v-chart-card">
            <h2 class="v-card-title">
              <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
              Jumlah Pelanggaran per Periode ({{ $charts['periodTrend']['granularity'] }})
            </h2>
            <p class="v-card-desc">Frekuensi kejadian pelanggaran berdasarkan tanggal kejadian.</p>
            <div class="v-chart-box">
              <canvas id="chartPeriodTrend" aria-label="Grafik jumlah pelanggaran berdasarkan periode"></canvas>
            </div>
          </article>

          <!-- Grafik 2 -->
          <article class="v-chart-card">
            <h2 class="v-card-title">
              <i class="fa-solid fa-chart-bar" aria-hidden="true"></i>
              Jenis Pelanggaran Paling Sering Terjadi
            </h2>
            <p class="v-card-desc">Distribusi jumlah kasus untuk setiap jenis tata tertib.</p>
            <div class="v-chart-box">
              <canvas id="chartTopCategories" aria-label="Grafik jenis pelanggaran yang paling sering terjadi"></canvas>
            </div>
          </article>

          <!-- Grafik 3 -->
          <article class="v-chart-card">
            <h2 class="v-card-title">
              <i class="fa-solid fa-school" aria-hidden="true"></i>
              Akumulasi Poin Berdasarkan Kelas
            </h2>
            <p class="v-card-desc">Perbandingan total poin pelanggaran di tiap kelas.</p>
            <div class="v-chart-box">
              <canvas id="chartPointsByClass" aria-label="Grafik akumulasi poin berdasarkan kelas"></canvas>
            </div>
          </article>

          <!-- Grafik 4 -->
          <article class="v-chart-card">
            <h2 class="v-card-title">
              <i class="fa-solid fa-chart-pie" aria-hidden="true"></i>
              Jumlah Siswa Berdasarkan Total Poin
            </h2>
            <p class="v-card-desc">Sebaran siswa menurut tingkat akumulasi poin pelanggaran.</p>
            <div class="v-chart-box">
              <canvas id="chartStudentsBracket" aria-label="Grafik jumlah siswa berdasarkan total poin pelanggaran"></canvas>
            </div>
          </article>
        </section>
      @endif

      <!-- C. Tabel Rekapitulasi Siswa -->
      <section class="v-card" aria-label="Tabel Rekapitulasi Pelanggaran Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-users-viewfinder" aria-hidden="true"></i>
              Tabel Rekapitulasi Siswa
            </h2>
            <p class="v-card-desc">Daftar siswa beserta jumlah pelanggaran dan total akumulasi poin berdasarkan filter aktif.</p>
          </div>
        </div>

        @if($studentRecap->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-user-check"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Siswa Tercatat Pelanggaran</h3>
            <p class="v-empty-text">Tidak ditemukan siswa dengan catatan pelanggaran pada periode dan kelas yang dipilih.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">No</th>
                  <th>Nama Siswa</th>
                  <th>NIS</th>
                  <th>Kelas</th>
                  <th>Jumlah Pelanggaran</th>
                  <th>Total Akumulasi Poin</th>
                </tr>
              </thead>
              <tbody>
                @foreach($studentRecap as $idx => $rec)
                  @php
                    $totalBadge = $rec->total_points >= 50 ? 'v-badge--berat' : ($rec->total_points >= 20 ? 'v-badge--sedang' : 'v-badge--ringan');
                  @endphp
                  <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $rec->full_name }}</strong></td>
                    <td>{{ $rec->nis }}</td>
                    <td><span class="v-badge v-badge--class">{{ $rec->class_name }}</span></td>
                    <td>{{ $rec->violations_count }} kali</td>
                    <td><span class="v-badge {{ $totalBadge }}">{{ $rec->total_points }} Poin</span></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

    </div>
  </main>
</div>
@endsection

@push('scripts')
@if($summary['total_violations'] > 0)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const chartData = @json($charts);

  if (typeof Chart === 'undefined') {
    return;
  }

  Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
  Chart.defaults.color = '#334155';

  // 1. Jumlah Pelanggaran Berdasarkan Periode
  const ctxPeriod = document.getElementById('chartPeriodTrend');
  if (ctxPeriod) {
    new Chart(ctxPeriod, {
      type: 'line',
      data: {
        labels: chartData.periodTrend.labels,
        datasets: [{
          label: 'Jumlah Pelanggaran',
          data: chartData.periodTrend.counts,
          borderColor: '#1e73be',
          backgroundColor: 'rgba(30, 115, 190, 0.14)',
          borderWidth: 3,
          pointRadius: 5,
          pointBackgroundColor: '#092540',
          fill: true,
          tension: 0.25
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          y: { beginAtZero: true, ticks: { precision: 0 } }
        }
      }
    });
  }

  // 2. Jenis Pelanggaran Paling Sering Terjadi
  const ctxCat = document.getElementById('chartTopCategories');
  if (ctxCat) {
    new Chart(ctxCat, {
      type: 'bar',
      data: {
        labels: chartData.topCategories.labels,
        datasets: [{
          label: 'Jumlah Kasus',
          data: chartData.topCategories.counts,
          backgroundColor: ['#092540', '#1e73be', '#d97706', '#d32f2f', '#0284c7'],
          borderRadius: 8
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { precision: 0 } }
        }
      }
    });
  }

  // 3. Akumulasi Poin Berdasarkan Kelas
  const ctxClass = document.getElementById('chartPointsByClass');
  if (ctxClass) {
    new Chart(ctxClass, {
      type: 'bar',
      data: {
        labels: chartData.pointsByClass.labels,
        datasets: [{
          label: 'Total Akumulasi Poin',
          data: chartData.pointsByClass.points,
          backgroundColor: '#1e73be',
          borderRadius: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          y: { beginAtZero: true, ticks: { precision: 0 } }
        }
      }
    });
  }

  // 4. Jumlah Siswa Berdasarkan Total Poin Pelanggaran
  const ctxBracket = document.getElementById('chartStudentsBracket');
  if (ctxBracket) {
    new Chart(ctxBracket, {
      type: 'doughnut',
      data: {
        labels: chartData.studentsByPointBracket.labels,
        datasets: [{
          label: 'Jumlah Siswa',
          data: chartData.studentsByPointBracket.counts,
          backgroundColor: ['#f59e0b', '#ea580c', '#dc2626', '#7f1d1d'],
          borderWidth: 2,
          borderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' }
        }
      }
    });
  }
});
</script>
@endif
@endpush
