@extends('layouts.app')

@section('title', 'Laporan Pelanggaran Siswa — EDUKARA ' . $schoolName)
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

      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true" style="margin-top:2px;"></i>
          <div>
            <strong>Filter Laporan Tidak Valid:</strong>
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
            <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
            Halaman 2 &bull; FR-16 &amp; FR-17
          </span>
          <h1 class="v-page-title">Laporan Pelanggaran Siswa</h1>
          <p class="v-page-subtitle">
            Laporan resmi pelanggaran dan akumulasi poin siswa berdasarkan periode tanggal dan kelas.
            @if($selectedClass)
              <strong>Kelas: {{ $selectedClass->name }}</strong>
            @else
              <strong>Semua Kelas</strong>
            @endif
          </p>
        </div>

        @if($canExport)
          <div class="v-head-actions">
            <a href="{{ route('violations.report.export', array_filter(['start_date' => $filters['start_date'], 'end_date' => $filters['end_date'], 'month' => $filters['month'] ?? null, 'grade_level' => $filters['grade_level'] ?? null, 'class_id' => $filters['class_id']])) }}"
               class="v-btn v-btn-excel"
               id="btnExportViolationExcel">
              <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
              <span>Ekspor Excel (.xlsx)</span>
            </a>
          </div>
        @endif
      </div>

      <!-- Filter Periode & Kelas -->
      <section class="v-card" aria-label="Filter Laporan Pelanggaran">
        <form action="{{ route('violations.report') }}" method="GET" class="v-filter-grid v-filter-grid--3">
          <div class="v-field">
            <label for="reportStartDate" class="v-label">Tanggal Awal</label>
            <input type="date"
                   id="reportStartDate"
                   name="start_date"
                   class="v-input"
                   value="{{ $filters['start_date'] }}">
          </div>

          <div class="v-field">
            <label for="reportEndDate" class="v-label">Tanggal Akhir</label>
            <input type="date"
                   id="reportEndDate"
                   name="end_date"
                   class="v-input"
                   value="{{ $filters['end_date'] }}">
          </div>

          <div class="v-field">
            <label for="reportMonth" class="v-label">Bulan</label>
            <input type="month"
                   id="reportMonth"
                   name="month"
                   class="v-input"
                   value="{{ $filters['month'] ?? '' }}">
          </div>

          <div class="v-field">
            <label for="reportGradeLevel" class="v-label">Angkatan</label>
            <select id="reportGradeLevel" name="grade_level" class="v-select">
              <option value="">Semua Angkatan</option>
              <option value="10" @selected((int) ($filters['grade_level'] ?? 0) === 10)>Kelas X</option>
              <option value="11" @selected((int) ($filters['grade_level'] ?? 0) === 11)>Kelas XI</option>
              <option value="12" @selected((int) ($filters['grade_level'] ?? 0) === 12)>Kelas XII</option>
            </select>
          </div>

          <div class="v-field">
            <label for="reportClassId" class="v-label">Kelas</label>
            <select id="reportClassId" name="class_id" class="v-select">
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
              <span>Tampilkan Laporan</span>
            </button>
            @if($filters['start_date'] || $filters['end_date'] || $filters['class_id'] || !empty($filters['grade_level']) || !empty($filters['month']))
              <a href="{{ route('violations.report') }}" class="v-btn v-btn-outline" title="Reset Filter">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
              </a>
            @endif
          </div>
        </form>
      </section>

      <!-- 4 Kartu Ringkasan -->
      <section class="v-stat-grid" aria-label="Ringkasan Laporan Pelanggaran">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true">
            <i class="fa-solid fa-file-lines"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Catatan Pelanggaran</span>
            <span class="v-stat-value">{{ number_format($summary['total_violations']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true">
            <i class="fa-solid fa-triangle-exclamation"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Akumulasi Poin</span>
            <span class="v-stat-value">{{ number_format($summary['total_points']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true">
            <i class="fa-solid fa-user-check"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Siswa Memiliki Pelanggaran</span>
            <span class="v-stat-value">{{ number_format($summary['students_with_violations']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true">
            <i class="fa-solid fa-tags"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Jenis Pelanggaran Tercatat</span>
            <span class="v-stat-value">{{ number_format($summary['distinct_categories_recorded']) }}</span>
          </div>
        </article>
      </section>

      <!-- Tabel Laporan Utama (9 Kolom) -->
      <section class="v-card" aria-label="Tabel Detail Laporan Pelanggaran">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-table" aria-hidden="true"></i>
              Rincian Catatan Pelanggaran Siswa
            </h2>
            <p class="v-card-desc">Seluruh data pada tabel dan file ekspor Excel mengikuti filter periode dan kelas yang aktif.</p>
          </div>
        </div>

        @if($violations->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-clipboard-check"></i>
            </div>
            <h3 class="v-empty-title">Tidak Ada Data Pelanggaran pada Filter Ini</h3>
            <p class="v-empty-text">Belum ada catatan pelanggaran siswa yang tercatat pada periode tanggal atau kelas yang dipilih.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">Nomor</th>
                  <th>NIS</th>
                  <th>Nama Siswa</th>
                  <th>Kelas</th>
                  <th>Tanggal Pelanggaran</th>
                  <th>Jenis Pelanggaran</th>
                  <th>Bobot Poin</th>
                  <th>Keterangan</th>
                  <th>Guru Pencatat</th>
                </tr>
              </thead>
              <tbody>
                @foreach($violations as $idx => $item)
                  @php
                    $rowNo = $violations->firstItem() + $idx;
                    $badgeClass = $item->points >= 40 ? 'v-badge--berat' : ($item->points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
                  @endphp
                  <tr>
                    <td>{{ $rowNo }}</td>
                    <td>{{ $item->student?->nis ?? '-' }}</td>
                    <td><strong>{{ $item->student?->full_name ?? '-' }}</strong></td>
                    <td><span class="v-badge v-badge--class">{{ $item->schoolClass?->name ?? '-' }}</span></td>
                    <td style="white-space:nowrap;">{{ $item->occurred_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                    <td>{{ $item->category?->name ?? '-' }}</td>
                    <td><span class="v-badge {{ $badgeClass }}">+{{ $item->points }} Poin</span></td>
                    <td>{{ $item->description ?: '-' }}</td>
                    <td>{{ $item->reporter_display_name }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="v-pagination-wrap">
            <div class="v-pagination-info">
              Menampilkan {{ $violations->firstItem() }}–{{ $violations->lastItem() }} dari {{ $violations->total() }} data laporan
            </div>
            <div class="v-pagination-links">
              {{ $violations->links() }}
            </div>
          </div>
        @endif
      </section>

      <!-- Rekap Akumulasi Poin Per Siswa -->
      <section class="v-card" aria-label="Rekap Akumulasi Poin Per Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-ranking-star" aria-hidden="true"></i>
              Rekap Akumulasi Poin per Siswa
            </h2>
            <p class="v-card-desc">Total pelanggaran dan total poin setiap siswa berdasarkan filter periode dan kelas aktif.</p>
          </div>
        </div>

        @if($studentRecap->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-user-shield"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Akumulasi Poin Siswa</h3>
            <p class="v-empty-text">Belum ada siswa dengan catatan pelanggaran pada filter aktif.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">No</th>
                  <th>NIS</th>
                  <th>Nama Siswa</th>
                  <th>Kelas</th>
                  <th>Jumlah Pelanggaran</th>
                  <th>Total Akumulasi Poin</th>
                </tr>
              </thead>
              <tbody>
                @foreach($studentRecap as $rIdx => $rec)
                  @php
                    $totalBadge = $rec->total_points >= 50 ? 'v-badge--berat' : ($rec->total_points >= 20 ? 'v-badge--sedang' : 'v-badge--ringan');
                  @endphp
                  <tr>
                    <td>{{ $rIdx + 1 }}</td>
                    <td>{{ $rec->nis }}</td>
                    <td><strong>{{ $rec->full_name }}</strong></td>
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
