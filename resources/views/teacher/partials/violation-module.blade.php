{{-- ============================================================
     MODUL PELANGGARAN SISWA — TERINTEGRASI LANGSUNG DI DASHBOARD GURU
     Tab: Data & Pencatatan | Laporan & Rekap | Grafik & Analitik | Jenis Pelanggaran
     ============================================================ --}}
@php
  $vHasFilter = $vFilters['search'] || $vFilters['start_date'] || $vFilters['end_date'] || $vFilters['class_id'] || !empty($vFilters['grade_level']) || !empty($vFilters['month']);
  $vExportParams = array_filter([
      'start_date' => $vFilters['start_date'],
      'end_date' => $vFilters['end_date'],
      'class_id' => $vFilters['class_id'],
      'grade_level' => $vFilters['grade_level'] ?? null,
      'month' => $vFilters['month'] ?? null,
  ]);
  $vSelectedClassName = $vFilters['class_id'] ? optional($classes->firstWhere('id', $vFilters['class_id']))->name : null;
  $vSelectedGradeLabel = !empty($vFilters['grade_level']) ? ($vAvailableGrades[$vFilters['grade_level']] ?? ('Kelas ' . $vFilters['grade_level'])) : 'Semua Angkatan';
  $vSelectedMonthLabel = !empty($vFilters['month']) ? ($vAvailableMonths[$vFilters['month']] ?? $vFilters['month']) : null;
@endphp

<section class="teacher-module-card" id="modulPelanggaranSiswa" style="border-left:6px solid #b91c1c;">
  <div class="module-step-flow" style="background:#fef2f2;border-color:#fecaca;color:#991b1b;">
    <span>1. Pilih Siswa</span>
    <i class="fa-solid fa-arrow-right"></i>
    <span>2. Pilih Jenis Pelanggaran</span>
    <i class="fa-solid fa-arrow-right"></i>
    <span>3. Isi Tanggal &amp; Keterangan</span>
    <i class="fa-solid fa-arrow-right"></i>
    <span>4. Simpan &amp; Poin Terakumulasi</span>
  </div>

  <div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
    <div>
      <h2 class="section-heading-action" style="margin-bottom:4px;">
        <i class="fa-solid fa-scale-balanced" style="color:#b91c1c;"></i> Pengelolaan &amp; Rekapitulasi Pelanggaran Siswa
      </h2>
      <p class="section-desc-action">
        Catat pelanggaran siswa, pantau akumulasi poin, lihat laporan dan grafik, serta ekspor ke Excel langsung dari Dashboard Guru.
      </p>
    </div>
    <div class="v-head-actions">
      @if($canCreateViolation)
        <button type="button" class="v-btn v-btn-primary" id="btnOpenCreateViolation">
          <i class="fa-solid fa-plus" aria-hidden="true"></i>
          <span>Catat Pelanggaran Siswa</span>
        </button>
      @endif
      @if($canExportViolation)
        <a href="{{ route('violations.report.export', $vExportParams) }}" class="v-btn v-btn-excel" id="btnExportViolationExcel">
          <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
          <span>Ekspor Excel + Grafik (.xlsx)</span>
        </a>
      @endif
    </div>
  </div>

  <!-- Filter Pelanggaran -->
  <form action="{{ route('teacher.violations') }}" method="GET" class="v-filter-grid" style="margin-bottom:18px;" id="violationFilterForm">
    <input type="hidden" name="v_tab" id="vTabInput" value="{{ $vTab }}">

    <div class="v-field">
      <label for="vSearchInput" class="v-label">Cari Siswa / Jenis / Keterangan</label>
      <input type="search" id="vSearchInput" name="v_search" class="v-input" value="{{ $vFilters['search'] }}" placeholder="NIS, nama, atau jenis...">
    </div>
    <div class="v-field">
      <label for="vStartDateInput" class="v-label">Tanggal Awal</label>
      <input type="date" id="vStartDateInput" name="v_start_date" class="v-input" value="{{ $vFilters['start_date'] }}">
    </div>
    <div class="v-field">
      <label for="vEndDateInput" class="v-label">Tanggal Akhir</label>
      <input type="date" id="vEndDateInput" name="v_end_date" class="v-input" value="{{ $vFilters['end_date'] }}">
    </div>
    <div class="v-field">
      <label for="vGradeSelect" class="v-label">Angkatan</label>
      <select id="vGradeSelect" name="v_grade_level" class="v-select">
        <option value="">Semua Angkatan</option>
        @foreach(($vAvailableGrades ?? [10 => 'Kelas X', 11 => 'Kelas XI', 12 => 'Kelas XII']) as $gVal => $gLabel)
          <option value="{{ $gVal }}" @selected((int) ($vFilters['grade_level'] ?? 0) === (int) $gVal)>{{ $gLabel }}</option>
        @endforeach
      </select>
    </div>
    <div class="v-field">
      <label for="vMonthSelect" class="v-label">Bulan</label>
      <select id="vMonthSelect" name="v_month" class="v-select">
        <option value="">Semua Bulan</option>
        @foreach(($vAvailableMonths ?? []) as $ym => $mLabel)
          <option value="{{ $ym }}" @selected(($vFilters['month'] ?? '') === $ym)>{{ $mLabel }}</option>
        @endforeach
      </select>
    </div>
    <div class="v-field">
      <label for="vClassSelect" class="v-label">Kelas</label>
      <select id="vClassSelect" name="v_class_id" class="v-select">
        <option value="">Semua Kelas</option>
        @foreach($classes as $cls)
          <option value="{{ $cls->id }}" @selected((int) $vFilters['class_id'] === (int) $cls->id)>{{ $cls->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="v-filter-actions">
      <button type="submit" class="v-btn v-btn-navy">
        <i class="fa-solid fa-filter" aria-hidden="true"></i>
        <span>Terapkan</span>
      </button>
      @if($vHasFilter)
        <a href="{{ route('teacher.violations', ['v_tab' => $vTab]) }}" class="v-btn v-btn-outline" title="Reset Filter Pelanggaran">
          <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
        </a>
      @endif
    </div>
  </form>

  <!-- 4 Kartu Ringkasan -->
  <div class="v-stat-grid" aria-label="Ringkasan Pelanggaran">
    <article class="v-stat-card">
      <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true"><i class="fa-solid fa-file-circle-exclamation"></i></div>
      <div class="v-stat-meta">
        <span class="v-stat-label">Total Catatan Pelanggaran</span>
        <span class="v-stat-value">{{ number_format($violationSummary['total_violations']) }}</span>
      </div>
    </article>
    <article class="v-stat-card">
      <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true"><i class="fa-solid fa-burst"></i></div>
      <div class="v-stat-meta">
        <span class="v-stat-label">Total Akumulasi Poin</span>
        <span class="v-stat-value">{{ number_format($violationSummary['total_points']) }}</span>
      </div>
    </article>
    <article class="v-stat-card">
      <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
      <div class="v-stat-meta">
        <span class="v-stat-label">Siswa Memiliki Pelanggaran</span>
        <span class="v-stat-value">{{ number_format($violationSummary['students_with_violations']) }}</span>
      </div>
    </article>
    <article class="v-stat-card">
      <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true"><i class="fa-solid fa-tags"></i></div>
      <div class="v-stat-meta">
        <span class="v-stat-label">Jenis Pelanggaran Tercatat</span>
        <span class="v-stat-value">{{ number_format($violationSummary['distinct_categories_recorded']) }}</span>
      </div>
    </article>
  </div>

  <!-- Panel Grafik Ringkas (Grafik Batang + Grafik Pie sesuai filter aktif) -->
  <section id="modulGrafikPelanggaran" style="margin:18px 0 22px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;">
    @php
      $vDateRangeLabel = $vSelectedMonthLabel
          ? $vSelectedMonthLabel
          : (($vFilters['start_date'] && $vFilters['end_date'])
              ? ($vFilters['start_date'] . ' s.d. ' . $vFilters['end_date'])
              : ($vFilters['start_date'] ? ('Mulai ' . $vFilters['start_date']) : ($vFilters['end_date'] ? ('Hingga ' . $vFilters['end_date']) : 'Semua Periode')));
    @endphp
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
      <div>
        <h3 style="margin:0 0 2px;font-size:1.05rem;font-weight:800;color:#092540;">
          <i class="fa-solid fa-chart-pie" style="color:#b91c1c;" aria-hidden="true"></i> Grafik Monitoring Pelanggaran Siswa
        </h3>
        <p style="margin:0;font-size:0.82rem;color:#475569;">
          Filter aktif: <strong>{{ $vSelectedGradeLabel }}</strong> &bull; <strong>{{ $vSelectedClassName ? ('Kelas ' . $vSelectedClassName) : 'Semua Kelas' }}</strong> — <strong>{{ $vDateRangeLabel }}</strong>.
        </p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span class="v-badge v-badge--berat" style="padding:5px 12px;">Total: {{ number_format($violationSummary['total_violations']) }} Kasus</span>
        @if($violationSummary['total_violations'] > 0 && !empty($violationCharts['topCategories']['labels']))
          <button type="button" id="btnDownloadAllViolationCharts" class="v-btn v-btn-navy v-btn-sm">
            <i class="fa-solid fa-image" aria-hidden="true"></i><span>Unduh Semua (PNG)</span>
          </button>
        @endif
      </div>
    </div>

    @if($violationSummary['total_violations'] === 0 || empty($violationCharts['topCategories']['labels']))
      <div style="background:#ffffff;border:1.5px dashed #cbd5e1;border-radius:12px;padding:24px 18px;text-align:center;color:#475569;">
        <i class="fa-solid fa-chart-column" style="font-size:1.6rem;color:#94a3b8;margin-bottom:6px;display:block;" aria-hidden="true"></i>
        <strong>Belum Ada Data Pelanggaran untuk Divisualisasikan</strong>
        <p style="margin:4px 0 0;font-size:0.82rem;">Grafik batang dan grafik pie akan tampil otomatis saat terdapat catatan pelanggaran pada filter yang dipilih.</p>
      </div>
    @else
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(300px, 1fr));gap:16px;">
        <article style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
            <h4 style="margin:0;font-size:0.9rem;font-weight:800;color:#092540;">
              <i class="fa-solid fa-chart-column" style="color:#b91c1c;" aria-hidden="true"></i> Grafik Batang — Jumlah Pelanggaran per Jenis
            </h4>
            <button type="button" id="btnDownloadViolationBar" class="v-btn v-btn-outline v-btn-sm" title="Unduh Grafik Batang sebagai PNG">
              <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
            </button>
          </div>
          <div style="position:relative;height:260px;">
            <canvas id="violationQuickBarChart"></canvas>
          </div>
        </article>
        <article style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
            <h4 style="margin:0;font-size:0.9rem;font-weight:800;color:#092540;">
              <i class="fa-solid fa-chart-pie" style="color:#b91c1c;" aria-hidden="true"></i> Grafik Pie — Proporsi Pelanggaran per Jenis (%)
            </h4>
            <button type="button" id="btnDownloadViolationPie" class="v-btn v-btn-outline v-btn-sm" title="Unduh Grafik Pie sebagai PNG">
              <i class="fa-solid fa-download" aria-hidden="true"></i><span>Unduh PNG</span>
            </button>
          </div>
          <div style="position:relative;height:260px;">
            <canvas id="violationQuickPieChart"></canvas>
          </div>
        </article>
      </div>
    @endif
  </section>

  <!-- Sub-Tab Navigasi -->
  <div class="violation-subnav" role="tablist" aria-label="Tab Modul Pelanggaran" style="padding:0 0 14px 0;max-width:none;">
    <button type="button" class="v-subnav-link v-tab-btn {{ $vTab === 'data' ? 'is-active' : '' }}" data-tab="data" role="tab">
      <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i><span>Data &amp; Pencatatan</span>
    </button>
    <button type="button" class="v-subnav-link v-tab-btn {{ $vTab === 'laporan' ? 'is-active' : '' }}" data-tab="laporan" role="tab">
      <i class="fa-solid fa-file-lines" aria-hidden="true"></i><span>Laporan &amp; Rekap Poin</span>
    </button>
    <button type="button" class="v-subnav-link v-tab-btn {{ $vTab === 'analitik' ? 'is-active' : '' }}" data-tab="analitik" role="tab">
      <i class="fa-solid fa-chart-pie" aria-hidden="true"></i><span>Grafik &amp; Analitik</span>
    </button>
    @if($canManageCategories)
      <button type="button" class="v-subnav-link v-tab-btn {{ $vTab === 'jenis' ? 'is-active' : '' }}" data-tab="jenis" role="tab">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Manajemen Jenis Pelanggaran</span>
      </button>
    @endif
  </div>

  <!-- TAB 1: DATA & PENCATATAN -->
  <div class="v-tab-panel" data-panel="data" @if($vTab !== 'data') hidden @endif>
    @if($violations->isEmpty())
      <div class="v-empty-state">
        <div class="v-empty-icon" aria-hidden="true"><i class="fa-solid fa-folder-open"></i></div>
        <h3 class="v-empty-title">Belum Ada Data Pelanggaran</h3>
        <p class="v-empty-text">Tidak ditemukan catatan pelanggaran yang sesuai dengan pencarian atau filter saat ini.</p>
      </div>
    @else
      <div class="v-table-wrap">
        <table class="v-table">
          <thead>
            <tr>
              <th style="width:52px;">No</th>
              <th>Tanggal</th>
              <th>Siswa</th>
              <th>Kelas</th>
              <th>Jenis Pelanggaran</th>
              <th>Bobot Poin</th>
              <th>Akumulasi Siswa</th>
              <th>Guru Pencatat</th>
              <th style="width:155px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach($violations as $idx => $item)
              @php
                $studentAccumulated = (int) ($studentPointsMap[$item->student_id]['total_points'] ?? $item->points);
                $badgeClass = $item->points >= 40 ? 'v-badge--berat' : ($item->points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
              @endphp
              <tr>
                <td>{{ $violations->firstItem() + $idx }}</td>
                <td style="white-space:nowrap;">{{ $item->occurred_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                <td>
                  <span class="v-student-name">{{ $item->student?->full_name ?? '-' }}</span>
                  <span class="v-student-nis">NIS: {{ $item->student?->nis ?? '-' }}</span>
                </td>
                <td><span class="v-badge v-badge--class">{{ $item->schoolClass?->name ?? '-' }}</span></td>
                <td>
                  <strong>{{ $item->category?->name ?? '-' }}</strong>
                  @if($item->description)
                    <div style="font-size:0.78rem;color:#475569;margin-top:2px;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $item->description }}">{{ $item->description }}</div>
                  @endif
                </td>
                <td><span class="v-badge {{ $badgeClass }}">+{{ $item->points }} Poin</span></td>
                <td><strong>{{ $studentAccumulated }} Poin</strong></td>
                <td>{{ $item->reporter_display_name }}</td>
                <td>
                  <div class="v-actions-cell">
                    <button type="button" class="v-btn v-btn-outline v-btn-sm btn-view-detail"
                            data-student="{{ $item->student?->full_name ?? '-' }}"
                            data-nis="{{ $item->student?->nis ?? '-' }}"
                            data-class="{{ $item->schoolClass?->name ?? '-' }}"
                            data-category="{{ $item->category?->name ?? '-' }}"
                            data-points="{{ $item->points }}"
                            data-total-points="{{ $studentAccumulated }}"
                            data-occurred="{{ $item->occurred_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB"
                            data-description="{{ $item->description ?? '-' }}"
                            data-reporter="{{ $item->reporter_display_name }}">
                      <i class="fa-solid fa-eye" aria-hidden="true"></i><span>Detail</span>
                    </button>
                    @if($canCreateViolation)
                      <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-violation"
                              data-id="{{ $item->id }}"
                              data-student-id="{{ $item->student_id }}"
                              data-category-id="{{ $item->violation_category_id }}"
                              data-occurred-date="{{ $item->occurred_at?->timezone('Asia/Jakarta')->format('Y-m-d') }}"
                              data-description="{{ $item->description }}">
                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span>Edit</span>
                      </button>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="v-pagination-wrap">
        <div class="v-pagination-info">
          Menampilkan {{ $violations->firstItem() }}–{{ $violations->lastItem() }} dari {{ $violations->total() }} catatan pelanggaran
        </div>
        <div class="v-pagination-links">{{ $violations->links() }}</div>
      </div>
    @endif
  </div>

  <!-- TAB 2: LAPORAN & REKAP POIN (FR-16 & FR-17) -->
  <div class="v-tab-panel" data-panel="laporan" @if($vTab !== 'laporan') hidden @endif>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
      <div>
        <h3 class="v-card-title"><i class="fa-solid fa-table" aria-hidden="true"></i> Laporan Pelanggaran Siswa</h3>
        <p class="v-card-desc">
          Periode: <strong>{{ $vFilters['start_date'] ?: 'Awal' }} s.d. {{ $vFilters['end_date'] ?: 'Sekarang' }}</strong> •
          Kelas: <strong>{{ $vSelectedClassName ?? 'Semua Kelas' }}</strong>
        </p>
      </div>
      @if($canExportViolation)
        <a href="{{ route('violations.report.export', $vExportParams) }}" class="v-btn v-btn-excel v-btn-sm">
          <i class="fa-solid fa-file-excel" aria-hidden="true"></i><span>Ekspor Excel</span>
        </a>
      @endif
    </div>

    @if($violationReportRows->isEmpty())
      <div class="v-empty-state">
        <div class="v-empty-icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></div>
        <h3 class="v-empty-title">Tidak Ada Data Pelanggaran pada Filter Ini</h3>
        <p class="v-empty-text">Belum ada catatan pelanggaran pada periode atau kelas yang dipilih.</p>
      </div>
    @else
      <div class="v-table-wrap" style="max-height:420px;overflow-y:auto;">
        <table class="v-table">
          <thead>
            <tr>
              <th>Nomor</th><th>NIS</th><th>Nama Siswa</th><th>Kelas</th><th>Tanggal Pelanggaran</th>
              <th>Jenis Pelanggaran</th><th>Bobot Poin</th><th>Keterangan</th><th>Guru Pencatat</th>
            </tr>
          </thead>
          <tbody>
            @foreach($violationReportRows as $rIdx => $row)
              <tr>
                <td>{{ $rIdx + 1 }}</td>
                <td>{{ $row->student?->nis ?? '-' }}</td>
                <td><strong>{{ $row->student?->full_name ?? '-' }}</strong></td>
                <td><span class="v-badge v-badge--class">{{ $row->schoolClass?->name ?? '-' }}</span></td>
                <td style="white-space:nowrap;">{{ $row->occurred_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                <td>{{ $row->category?->name ?? '-' }}</td>
                <td>+{{ $row->points }}</td>
                <td>{{ $row->description ?: '-' }}</td>
                <td>{{ $row->reporter_display_name }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      @if($violationSummary['total_violations'] > $violationReportRows->count())
        <p class="v-card-desc" style="margin-top:8px;">
          Menampilkan {{ $violationReportRows->count() }} data terbaru dari {{ $violationSummary['total_violations'] }}.
          <a href="{{ route('violations.report', $vExportParams) }}" style="color:#1e73be;font-weight:700;">Buka laporan lengkap ber-pagination</a> atau gunakan Ekspor Excel untuk seluruh data.
        </p>
      @endif
    @endif

    <h3 class="v-card-title" style="margin-top:22px;margin-bottom:10px;"><i class="fa-solid fa-ranking-star" aria-hidden="true"></i> Rekap Akumulasi Poin per Siswa</h3>
    @if($violationStudentRecap->isEmpty())
      <div class="v-empty-state">
        <div class="v-empty-icon" aria-hidden="true"><i class="fa-solid fa-user-shield"></i></div>
        <h3 class="v-empty-title">Belum Ada Akumulasi Poin Siswa</h3>
        <p class="v-empty-text">Belum ada siswa dengan catatan pelanggaran pada filter aktif.</p>
      </div>
    @else
      <div class="v-table-wrap">
        <table class="v-table">
          <thead>
            <tr><th>No</th><th>NIS</th><th>Nama Siswa</th><th>Kelas</th><th>Jumlah Pelanggaran</th><th>Total Akumulasi Poin</th></tr>
          </thead>
          <tbody>
            @foreach($violationStudentRecap as $sIdx => $rec)
              @php $tb = $rec->total_points >= 50 ? 'v-badge--berat' : ($rec->total_points >= 20 ? 'v-badge--sedang' : 'v-badge--ringan'); @endphp
              <tr>
                <td>{{ $sIdx + 1 }}</td>
                <td>{{ $rec->nis }}</td>
                <td><strong>{{ $rec->full_name }}</strong></td>
                <td><span class="v-badge v-badge--class">{{ $rec->class_name }}</span></td>
                <td>{{ $rec->violations_count }} kali</td>
                <td><span class="v-badge {{ $tb }}">{{ $rec->total_points }} Poin</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  <!-- TAB 3: GRAFIK & ANALITIK (FR-18) -->
  <div class="v-tab-panel" data-panel="analitik" @if($vTab !== 'analitik') hidden @endif>
    @if($violationSummary['total_violations'] === 0)
      <div class="v-empty-state">
        <div class="v-empty-icon" aria-hidden="true"><i class="fa-solid fa-chart-simple"></i></div>
        <h3 class="v-empty-title">Belum Ada Data Pelanggaran untuk Divisualisasikan</h3>
        <p class="v-empty-text">Grafik akan muncul otomatis saat terdapat catatan pelanggaran pada filter yang dipilih.</p>
      </div>
    @else
      <div class="v-charts-grid">
        <article class="v-chart-card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 class="v-card-title" style="margin:0;"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Jumlah Pelanggaran per Periode ({{ $violationCharts['periodTrend']['granularity'] }})</h3>
            <button type="button" class="v-btn v-btn-outline v-btn-sm btn-download-v-chart" data-canvas-id="chartPeriodTrend" data-chart-title="Tren Pelanggaran per Periode ({{ $violationCharts['periodTrend']['granularity'] }})"><i class="fa-solid fa-download" aria-hidden="true"></i><span>PNG</span></button>
          </div>
          <div class="v-chart-box"><canvas id="chartPeriodTrend"></canvas></div>
        </article>
        <article class="v-chart-card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 class="v-card-title" style="margin:0;"><i class="fa-solid fa-chart-bar" aria-hidden="true"></i> Jenis Pelanggaran Paling Sering</h3>
            <button type="button" class="v-btn v-btn-outline v-btn-sm btn-download-v-chart" data-canvas-id="chartTopCategories" data-chart-title="Jenis Pelanggaran Paling Sering"><i class="fa-solid fa-download" aria-hidden="true"></i><span>PNG</span></button>
          </div>
          <div class="v-chart-box"><canvas id="chartTopCategories"></canvas></div>
        </article>
        <article class="v-chart-card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 class="v-card-title" style="margin:0;"><i class="fa-solid fa-school" aria-hidden="true"></i> Akumulasi Poin per Kelas</h3>
            <button type="button" class="v-btn v-btn-outline v-btn-sm btn-download-v-chart" data-canvas-id="chartPointsByClass" data-chart-title="Akumulasi Poin Pelanggaran per Kelas"><i class="fa-solid fa-download" aria-hidden="true"></i><span>PNG</span></button>
          </div>
          <div class="v-chart-box"><canvas id="chartPointsByClass"></canvas></div>
        </article>
        <article class="v-chart-card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 class="v-card-title" style="margin:0;"><i class="fa-solid fa-chart-pie" aria-hidden="true"></i> Jumlah Siswa per Total Poin</h3>
            <button type="button" class="v-btn v-btn-outline v-btn-sm btn-download-v-chart" data-canvas-id="chartStudentsBracket" data-chart-title="Jumlah Siswa per Kategori Total Poin"><i class="fa-solid fa-download" aria-hidden="true"></i><span>PNG</span></button>
          </div>
          <div class="v-chart-box"><canvas id="chartStudentsBracket"></canvas></div>
        </article>
      </div>
    @endif
  </div>

  <!-- TAB 4: MANAJEMEN JENIS PELANGGARAN -->
  @if($canManageCategories)
    <div class="v-tab-panel" data-panel="jenis" @if($vTab !== 'jenis') hidden @endif>
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <div>
          <h3 class="v-card-title"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Manajemen Jenis Pelanggaran</h3>
          <p class="v-card-desc">Jenis yang sudah dipakai tidak dapat dihapus untuk menjaga histori poin, tetapi dapat dinonaktifkan.</p>
        </div>
        <button type="button" class="v-btn v-btn-primary v-btn-sm" id="btnOpenAddCategory">
          <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Tambah Jenis Pelanggaran</span>
        </button>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead>
            <tr><th>Nomor</th><th>Nama Pelanggaran</th><th>Deskripsi</th><th>Bobot Poin</th><th>Status &amp; Pakai</th><th style="width:210px;">Aksi</th></tr>
          </thead>
          <tbody>
            @foreach($allViolationCategories as $cIdx => $cat)
              @php
                $cb = $cat->default_points >= 40 ? 'v-badge--berat' : ($cat->default_points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
                $isUsed = (int) $cat->total_usage_count > 0;
              @endphp
              <tr>
                <td>{{ $cIdx + 1 }}</td>
                <td>
                  <strong>{{ $cat->name }}</strong>
                  <div style="margin-top:4px;display:flex;gap:6px;flex-wrap:wrap;">
                    <span class="v-badge v-badge--class">Kode: {{ $cat->code }}</span>
                    <span class="v-badge {{ $cat->is_active ? 'v-badge--active' : 'v-badge--inactive' }}">{{ $cat->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                  </div>
                </td>
                <td>{{ $cat->description ?: 'Sesuai ketentuan tata tertib resmi sekolah.' }}</td>
                <td><span class="v-badge {{ $cb }}">{{ $cat->default_points }} Poin</span></td>
                <td>{{ $cat->recorded_violations_count }} catatan</td>
                <td>
                  <div class="v-actions-cell">
                    <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-category"
                            data-id="{{ $cat->id }}" data-name="{{ $cat->name }}"
                            data-description="{{ $cat->description }}" data-points="{{ $cat->default_points }}">
                      <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span>Edit</span>
                    </button>
                    @if(!$isUsed)
                      <form action="{{ route('violation-categories.destroy', $cat->id) }}" method="POST" onsubmit="return confirm('Hapus jenis pelanggaran ini?');">
                        @csrf @method('DELETE')
                        <input type="hidden" name="redirect_to" value="teacher.violations">
                        <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm"><i class="fa-solid fa-trash" aria-hidden="true"></i><span>Hapus</span></button>
                      </form>
                    @else
                      <form action="{{ route('violation-categories.toggle', $cat->id) }}" method="POST">
                        @csrf @method('PATCH')
                        <input type="hidden" name="redirect_to" value="teacher.violations">
                        <button type="submit" class="v-btn v-btn-outline v-btn-sm" title="Sudah dipakai dalam histori, gunakan nonaktif/aktif">
                          <i class="fa-solid {{ $cat->is_active ? 'fa-ban' : 'fa-check' }}" aria-hidden="true"></i>
                          <span>{{ $cat->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                        </button>
                      </form>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @endif
</section>

{{-- ============ MODAL CATAT / EDIT PELANGGARAN ============ --}}
@if($canCreateViolation)
<div class="v-modal-backdrop" id="violationFormModal" role="dialog" aria-modal="true" aria-labelledby="violationModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="violationModalTitle"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i><span>Catat Pelanggaran Siswa</span></h2>
      <button type="button" class="v-modal-close" id="btnCloseFormModal" aria-label="Tutup dialog">&times;</button>
    </div>
    <form id="violationForm" action="{{ route('violations.store') }}" method="POST">
      @csrf
      <input type="hidden" name="_method" id="violationFormMethod" value="POST">
      <input type="hidden" name="redirect_to" value="teacher.violations">
      <div class="v-modal-body">
        <div class="v-field v-combobox" id="studentCombobox">
          <label for="studentComboboxInput" class="v-label">Cari &amp; Pilih Siswa <span style="color:#b91c1c;">*</span></label>
          <input type="hidden" id="studentIdInput" name="student_id" value="{{ old('student_id') }}">
          <div class="v-combobox-input-wrap">
            <i class="fa-solid fa-magnifying-glass v-combobox-icon" aria-hidden="true"></i>
            <input type="text"
                   id="studentComboboxInput"
                   class="v-input v-combobox-input"
                   placeholder="Ketik nama siswa, NIS, atau kelas..."
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   aria-expanded="false"
                   aria-controls="studentComboboxList">
            <button type="button" class="v-combobox-clear" id="btnClearStudent" aria-label="Hapus pilihan siswa" hidden>&times;</button>
            <div class="v-combobox-dropdown" id="studentComboboxList" role="listbox" hidden></div>
          </div>
          <span class="v-search-hint" id="studentMatchHint"></span>
        </div>
        <div class="v-readonly-grid">
          <div class="v-readonly-box"><span class="v-readonly-label">NIS Siswa</span><span class="v-readonly-val" id="infoStudentNis">-</span></div>
          <div class="v-readonly-box"><span class="v-readonly-label">Kelas Siswa</span><span class="v-readonly-val" id="infoStudentClass">-</span></div>
          <div class="v-readonly-box v-readonly-box--points"><span class="v-readonly-label">Bobot Poin</span><span class="v-readonly-val" id="infoCategoryPoints">0 Poin</span></div>
        </div>
        <div style="font-size:0.78rem;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px 12px;">
          Akumulasi poin siswa saat ini: <strong id="infoStudentAccumulated">0 Poin</strong>
        </div>
        <div class="v-field">
          <label for="categorySelect" class="v-label">Jenis Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <select id="categorySelect" name="violation_category_id" class="v-select" required>
            <option value="" data-points="0">-- Pilih Jenis Pelanggaran Resmi --</option>
            @foreach($activeViolationCategories as $cat)
              <option value="{{ $cat->id }}" data-points="{{ $cat->default_points }}" @selected((string) old('violation_category_id') === (string) $cat->id)>{{ $cat->name }} (+{{ $cat->default_points }} Poin)</option>
            @endforeach
          </select>
          <span class="v-search-hint">Bobot poin diambil otomatis dari ketentuan resmi sekolah dan tidak dapat diubah manual.</span>
        </div>
        <div class="v-field">
          <label for="occurredAtInput" class="v-label">Tanggal Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <input type="date" id="occurredAtInput" name="occurred_at" class="v-input" value="{{ old('occurred_at', now('Asia/Jakarta')->format('Y-m-d')) }}" required>
        </div>
        <div class="v-field">
          <label for="descriptionInput" class="v-label">Keterangan Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <textarea id="descriptionInput" name="description" rows="3" class="v-textarea" placeholder="Jelaskan kronologi singkat pelanggaran..." required>{{ old('description') }}</textarea>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" id="btnCancelFormModal">Batal</button>
        <button type="submit" class="v-btn v-btn-primary" id="btnSubmitViolation"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span id="btnSubmitViolationText">Simpan</span></button>
      </div>
    </form>
  </div>
</div>
@endif

{{-- ============ MODAL DETAIL PELANGGARAN ============ --}}
<div class="v-modal-backdrop" id="violationDetailModal" role="dialog" aria-modal="true" aria-labelledby="detailModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="detailModalTitle"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Detail Catatan Pelanggaran</span></h2>
      <button type="button" class="v-modal-close" data-close-detail aria-label="Tutup detail">&times;</button>
    </div>
    <div class="v-modal-body">
      <div class="v-detail-list">
        <div class="v-detail-item"><span class="v-readonly-label">Nama Siswa</span><span class="v-readonly-val" id="detStudentName">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">NIS &amp; Kelas</span><span class="v-readonly-val" id="detNisClass">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Tanggal Kejadian</span><span class="v-readonly-val" id="detOccurred">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Guru Pencatat</span><span class="v-readonly-val" id="detReporter">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Jenis Pelanggaran</span><span class="v-readonly-val" id="detCategory">-</span></div>
        <div class="v-detail-item v-readonly-box--points"><span class="v-readonly-label">Bobot Poin / Total Akumulasi</span><span class="v-readonly-val" id="detPoints">-</span></div>
        <div class="v-detail-item v-detail-item--full"><span class="v-readonly-label">Keterangan</span><p id="detDescription" style="margin:4px 0 0;font-size:0.9rem;color:#0f172a;line-height:1.5;">-</p></div>
      </div>
    </div>
    <div class="v-modal-footer"><button type="button" class="v-btn v-btn-navy" data-close-detail>Tutup</button></div>
  </div>
</div>

{{-- ============ MODAL TAMBAH / EDIT JENIS PELANGGARAN ============ --}}
@if($canManageCategories)
<div class="v-modal-backdrop" id="categoryModal" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="categoryModalTitle"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Tambah Jenis Pelanggaran</span></h2>
      <button type="button" class="v-modal-close" data-close-category aria-label="Tutup dialog">&times;</button>
    </div>
    <form id="categoryForm" action="{{ route('violation-categories.store') }}" method="POST">
      @csrf
      <input type="hidden" name="_method" id="categoryFormMethod" value="POST">
      <input type="hidden" name="redirect_to" value="teacher.violations">
      <div class="v-modal-body">
        <div class="v-field">
          <label for="catNameInput" class="v-label">Nama Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <input type="text" id="catNameInput" name="name" class="v-input" required>
        </div>
        <div class="v-field">
          <label for="catPointsInput" class="v-label">Bobot Poin (Bilangan Bulat &ge; 0) <span style="color:#b91c1c;">*</span></label>
          <input type="number" id="catPointsInput" name="default_points" class="v-input" min="0" max="1000" step="1" value="5" required>
          <span class="v-search-hint">Perubahan bobot hanya berlaku untuk pencatatan baru; histori poin lama tetap.</span>
        </div>
        <div class="v-field">
          <label for="catDescInput" class="v-label">Deskripsi Pelanggaran</label>
          <textarea id="catDescInput" name="description" rows="3" class="v-textarea"></textarea>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close-category>Batal</button>
        <button type="submit" class="v-btn v-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Simpan</span></button>
      </div>
    </form>
  </div>
</div>
@endif

@push('scripts')
@if($violationSummary['total_violations'] > 0)
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <script src="{{ asset('js/chart-export.js') }}?v={{ filemtime(public_path('js/chart-export.js')) }}"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
  const chartData = @json($violationCharts);
  const studentOptionsData = @json($violationStudentOptions);
  const allCategoriesData = @json($allViolationCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'default_points' => $c->default_points])->values());
  const charts = [];
  let chartsBuilt = false;

  // ---------- Tab Switching ----------
  const tabInput = document.getElementById('vTabInput');
  function activateTab(tab) {
    document.querySelectorAll('.v-tab-btn').forEach(b => b.classList.toggle('is-active', b.dataset.tab === tab));
    document.querySelectorAll('.v-tab-panel').forEach(p => { p.hidden = p.dataset.panel !== tab; });
    if (tabInput) tabInput.value = tab;
    try {
      const url = new URL(window.location.href);
      url.searchParams.set('v_tab', tab);
      window.history.replaceState({}, '', url.toString());
    } catch (e) {}
    if (tab === 'analitik') buildCharts();
  }
  document.querySelectorAll('.v-tab-btn').forEach(btn => btn.addEventListener('click', () => activateTab(btn.dataset.tab)));

  // ---------- Grafik Ringkas Batang & Pie (Langsung Tampil di Halaman Pelanggaran) ----------
  (function buildQuickViolationCharts() {
    if (typeof Chart === 'undefined' || !chartData || !chartData.topCategories) return;
    const labels = chartData.topCategories.labels || [];
    const counts = (chartData.topCategories.counts || []).map(v => Number(v || 0));
    const totalCases = counts.reduce((sum, v) => sum + v, 0) || 1;
    if (labels.length === 0 || totalCases === 0) return;

    const palette = ['#b91c1c', '#d97706', '#1e73be', '#7c3aed', '#0284c7', '#16a34a', '#0f766e', '#db2777'];
    const colors = labels.map((_, i) => palette[i % palette.length]);

    const barEl = document.getElementById('violationQuickBarChart');
    if (barEl) {
      new Chart(barEl, {
        type: 'bar',
        data: {
          labels,
          datasets: [{
            label: 'Jumlah Kasus',
            data: counts,
            backgroundColor: colors,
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
                label: (ctx) => {
                  const val = Number(ctx.raw || 0);
                  const pct = ((val / totalCases) * 100).toFixed(1);
                  return `${ctx.label}: ${val} kasus (${pct}%)`;
                },
              },
            },
          },
          scales: {
            y: { beginAtZero: true, ticks: { precision: 0 } },
          },
        },
      });
    }

    const pieEl = document.getElementById('violationQuickPieChart');
    if (pieEl) {
      new Chart(pieEl, {
        type: 'pie',
        data: {
          labels,
          datasets: [{
            data: counts,
            backgroundColor: colors,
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
                label: (ctx) => {
                  const val = Number(ctx.raw || 0);
                  const pct = ((val / totalCases) * 100).toFixed(1);
                  return `${ctx.label}: ${val} kasus (${pct}%)`;
                },
              },
            },
          },
        },
      });
    }

    const vioGradeLabel = @json($vSelectedGradeLabel);
    const vioClassLabel = @json($vSelectedClassName ? ('Kelas ' . $vSelectedClassName) : 'Semua Kelas');
    const vioPeriodLabel = @json($vDateRangeLabel);
    const vioSubtitle = `${vioGradeLabel} • ${vioClassLabel} • ${vioPeriodLabel} • Total ${totalCases} kasus`;
    const vioSlug = `${vioGradeLabel}_${vioClassLabel}`;

    document.getElementById('btnDownloadViolationBar')?.addEventListener('click', () => {
      window.EdukaraChartExport?.downloadSingle('violationQuickBarChart', {
        title: 'Grafik Batang — Jumlah Pelanggaran per Jenis',
        subtitle: vioSubtitle,
        filename: `Grafik_Batang_Pelanggaran_${vioSlug}.png`,
      });
    });

    document.getElementById('btnDownloadViolationPie')?.addEventListener('click', () => {
      window.EdukaraChartExport?.downloadSingle('violationQuickPieChart', {
        title: 'Grafik Pie — Proporsi Pelanggaran per Jenis (%)',
        subtitle: vioSubtitle,
        filename: `Grafik_Pie_Pelanggaran_${vioSlug}.png`,
      });
    });

    document.getElementById('btnDownloadAllViolationCharts')?.addEventListener('click', () => {
      window.EdukaraChartExport?.downloadCombined([
        { canvasId: 'violationQuickBarChart', label: 'Grafik Batang — Jumlah Pelanggaran' },
        { canvasId: 'violationQuickPieChart', label: 'Grafik Pie — Proporsi Pelanggaran (%)' },
      ], {
        title: 'Laporan Grafik Monitoring Pelanggaran Siswa',
        subtitle: vioSubtitle,
        filename: `Grafik_Pelanggaran_Lengkap_${vioSlug}.png`,
      });
    });

    document.querySelectorAll('.btn-download-v-chart').forEach(btn => {
      btn.addEventListener('click', () => {
        const cid = btn.dataset.canvasId;
        const cTitle = btn.dataset.chartTitle || 'Grafik Analitik Pelanggaran';
        window.EdukaraChartExport?.downloadSingle(cid, {
          title: cTitle,
          subtitle: vioSubtitle,
          filename: `${cTitle}_${vioSlug}.png`,
        });
      });
    });
  })();

  // ---------- Charts (FR-18) ----------
  function buildCharts() {
    if (chartsBuilt) { charts.forEach(c => c.resize()); return; }
    if (typeof Chart === 'undefined' || !document.getElementById('chartPeriodTrend')) return;
    chartsBuilt = true;
    Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
    Chart.defaults.color = '#334155';
    const base = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } };
    charts.push(new Chart(document.getElementById('chartPeriodTrend'), {
      type: 'line',
      data: { labels: chartData.periodTrend.labels, datasets: [{ label: 'Jumlah Pelanggaran', data: chartData.periodTrend.counts, borderColor: '#1e73be', backgroundColor: 'rgba(30,115,190,0.14)', borderWidth: 3, pointBackgroundColor: '#092540', fill: true, tension: 0.25 }] },
      options: { ...base, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    }));
    charts.push(new Chart(document.getElementById('chartTopCategories'), {
      type: 'bar',
      data: { labels: chartData.topCategories.labels, datasets: [{ label: 'Jumlah Kasus', data: chartData.topCategories.counts, backgroundColor: ['#092540', '#1e73be', '#d97706', '#d32f2f', '#0284c7'], borderRadius: 8 }] },
      options: { ...base, indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
    }));
    charts.push(new Chart(document.getElementById('chartPointsByClass'), {
      type: 'bar',
      data: { labels: chartData.pointsByClass.labels, datasets: [{ label: 'Total Poin', data: chartData.pointsByClass.points, backgroundColor: '#1e73be', borderRadius: 8 }] },
      options: { ...base, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    }));
    charts.push(new Chart(document.getElementById('chartStudentsBracket'), {
      type: 'doughnut',
      data: { labels: chartData.studentsByPointBracket.labels, datasets: [{ label: 'Jumlah Siswa', data: chartData.studentsByPointBracket.counts, backgroundColor: ['#f59e0b', '#ea580c', '#dc2626', '#7f1d1d'], borderColor: '#ffffff', borderWidth: 2 }] },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    }));
  }
  if ((tabInput?.value || 'data') === 'analitik') buildCharts();

  // ---------- Detail Modal ----------
  const detailModal = document.getElementById('violationDetailModal');
  const closeDetail = () => detailModal.classList.remove('is-open');
  detailModal.querySelectorAll('[data-close-detail]').forEach(b => b.addEventListener('click', closeDetail));
  detailModal.addEventListener('click', e => { if (e.target === detailModal) closeDetail(); });
  document.querySelectorAll('.btn-view-detail').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    document.getElementById('detStudentName').textContent = d.student || '-';
    document.getElementById('detNisClass').textContent = (d.nis || '-') + ' • ' + (d.class || '-');
    document.getElementById('detOccurred').textContent = d.occurred || '-';
    document.getElementById('detReporter').textContent = d.reporter || '-';
    document.getElementById('detCategory').textContent = d.category || '-';
    document.getElementById('detPoints').textContent = '+' + (d.points || 0) + ' Poin (Total: ' + (d.totalPoints || 0) + ' Poin)';
    document.getElementById('detDescription').textContent = d.description || '-';
    detailModal.classList.add('is-open');
  }));

  // ---------- Form Catat / Edit Pelanggaran ----------
  const formModal = document.getElementById('violationFormModal');
  if (formModal) {
    const form = document.getElementById('violationForm');
    const methodInput = document.getElementById('violationFormMethod');
    const titleSpan = document.querySelector('#violationModalTitle span');
    const combobox = document.getElementById('studentCombobox');
    const cbInput = document.getElementById('studentComboboxInput');
    const cbList = document.getElementById('studentComboboxList');
    const cbClear = document.getElementById('btnClearStudent');
    const studentIdInput = document.getElementById('studentIdInput');
    const hint = document.getElementById('studentMatchHint');
    const categorySelect = document.getElementById('categorySelect');
    const dateInput = document.getElementById('occurredAtInput');
    const descInput = document.getElementById('descriptionInput');
    const submitBtn = document.getElementById('btnSubmitViolation');
    const submitText = document.getElementById('btnSubmitViolationText');
    const storeUrl = @json(route('violations.store'));
    const baseUrl = @json(url('/pelanggaran'));
    const defaultDate = @json(now('Asia/Jakarta')->format('Y-m-d'));

    let filteredStudents = [];
    let activeIndex = -1;
    let selectedDisplayText = '';

    function formatStudentLabel(st) {
      return st.nis + ' — ' + st.full_name + ' (' + st.class_name + ')';
    }

    function setStudentInfo(st) {
      document.getElementById('infoStudentNis').textContent = st ? st.nis : '-';
      document.getElementById('infoStudentClass').textContent = st ? st.class_name : '-';
      document.getElementById('infoStudentAccumulated').textContent = (st ? st.total_points : 0) + ' Poin';
    }

    function clearValidationError() {
      cbInput.classList.remove('is-invalid');
      hint.classList.remove('is-error');
    }

    function closeDropdown() {
      cbList.hidden = true;
      cbInput.setAttribute('aria-expanded', 'false');
      activeIndex = -1;
    }

    function updateActiveHighlight(scrollIntoView) {
      const items = cbList.querySelectorAll('.v-combobox-option');
      items.forEach((el, idx) => {
        const isAct = idx === activeIndex;
        el.classList.toggle('is-active', isAct);
        el.setAttribute('aria-selected', isAct ? 'true' : 'false');
        if (isAct && scrollIntoView) {
          el.scrollIntoView({ block: 'nearest' });
        }
      });
    }

    function selectStudent(st) {
      if (!st) {
        studentIdInput.value = '';
        cbInput.value = '';
        selectedDisplayText = '';
        cbClear.hidden = true;
        setStudentInfo(null);
        clearValidationError();
        hint.textContent = 'Total ' + studentOptionsData.length + ' siswa aktif tersedia. Ketik untuk mencari.';
        return;
      }
      studentIdInput.value = st.id;
      selectedDisplayText = formatStudentLabel(st);
      cbInput.value = selectedDisplayText;
      cbClear.hidden = false;
      setStudentInfo(st);
      clearValidationError();
      hint.textContent = 'Siswa dipilih: ' + st.full_name + ' (' + st.nis + ' • ' + st.class_name + ')';
      closeDropdown();
    }

    function selectStudentById(id) {
      if (!id) {
        selectStudent(null);
        return;
      }
      const found = studentOptionsData.find(st => String(st.id) === String(id));
      selectStudent(found || null);
    }

    function renderDropdown(term, openAfter) {
      const t = (term || '').trim().toLowerCase();
      filteredStudents = studentOptionsData.filter(st => {
        if (!t) return true;
        const hay = (st.nis + ' ' + st.full_name + ' ' + st.class_name).toLowerCase();
        return hay.includes(t);
      });

      cbList.innerHTML = '';
      if (filteredStudents.length === 0) {
        const emptyEl = document.createElement('div');
        emptyEl.className = 'v-combobox-empty';
        emptyEl.textContent = 'Tidak ada siswa yang cocok dengan "' + term + '".';
        cbList.appendChild(emptyEl);
        activeIndex = -1;
      } else {
        const currentId = String(studentIdInput.value || '');
        const existingIdx = currentId
          ? filteredStudents.findIndex(st => String(st.id) === currentId)
          : -1;
        activeIndex = existingIdx >= 0 ? existingIdx : 0;

        filteredStudents.forEach((st, idx) => {
          const opt = document.createElement('div');
          opt.className = 'v-combobox-option' + (idx === activeIndex ? ' is-active' : '');
          opt.setAttribute('role', 'option');
          opt.setAttribute('aria-selected', idx === activeIndex ? 'true' : 'false');

          const main = document.createElement('span');
          main.className = 'v-combobox-option-main';

          const nisSpan = document.createElement('span');
          nisSpan.className = 'v-cb-nis';
          nisSpan.textContent = st.nis;

          const nameSpan = document.createElement('span');
          nameSpan.className = 'v-cb-name';
          nameSpan.textContent = st.full_name;

          const classSpan = document.createElement('span');
          classSpan.className = 'v-cb-class';
          classSpan.textContent = st.class_name;

          main.appendChild(nisSpan);
          main.appendChild(nameSpan);
          opt.appendChild(main);
          opt.appendChild(classSpan);

          opt.addEventListener('mouseenter', () => {
            activeIndex = idx;
            updateActiveHighlight(false);
          });
          opt.addEventListener('mousedown', e => {
            e.preventDefault();
            selectStudent(st);
          });

          cbList.appendChild(opt);
        });
      }

      if (openAfter) {
        cbList.hidden = false;
        cbInput.setAttribute('aria-expanded', 'true');
        updateActiveHighlight(true);
      }

      clearValidationError();
      if (t) {
        hint.textContent = filteredStudents.length + ' siswa cocok dengan "' + term + '".';
      } else if (!studentIdInput.value) {
        hint.textContent = 'Total ' + studentOptionsData.length + ' siswa aktif tersedia. Ketik untuk mencari.';
      }
    }

    function syncCategory() {
      const o = categorySelect.options[categorySelect.selectedIndex];
      document.getElementById('infoCategoryPoints').textContent = (o ? (o.dataset.points || 0) : 0) + ' Poin';
    }
    function ensureCategory(id) {
      if (!id || Array.from(categorySelect.options).some(o => String(o.value) === String(id))) return;
      const c = allCategoriesData.find(x => String(x.id) === String(id));
      if (!c) return;
      const op = document.createElement('option');
      op.value = c.id; op.dataset.points = c.default_points;
      op.textContent = c.name + ' (+' + c.default_points + ' Poin - Nonaktif)';
      categorySelect.appendChild(op);
    }
    function closeForm() {
      closeDropdown();
      formModal.classList.remove('is-open');
    }

    cbInput.addEventListener('focus', () => {
      const query = (studentIdInput.value && cbInput.value === selectedDisplayText) ? '' : cbInput.value;
      renderDropdown(query, true);
    });
    cbInput.addEventListener('input', () => {
      const val = cbInput.value;
      cbClear.hidden = val.length === 0;
      if (studentIdInput.value && val !== selectedDisplayText) {
        studentIdInput.value = '';
        selectedDisplayText = '';
        setStudentInfo(null);
      }
      renderDropdown(val, true);
    });
    cbInput.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (cbList.hidden) {
          const query = (studentIdInput.value && cbInput.value === selectedDisplayText) ? '' : cbInput.value;
          renderDropdown(query, true);
          return;
        }
        if (filteredStudents.length > 0) {
          activeIndex = (activeIndex + 1) % filteredStudents.length;
          updateActiveHighlight(true);
        }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (!cbList.hidden && filteredStudents.length > 0) {
          activeIndex = (activeIndex - 1 + filteredStudents.length) % filteredStudents.length;
          updateActiveHighlight(true);
        }
      } else if (e.key === 'Enter') {
        if (!cbList.hidden && activeIndex >= 0 && filteredStudents[activeIndex]) {
          e.preventDefault();
          selectStudent(filteredStudents[activeIndex]);
        }
      } else if (e.key === 'Escape') {
        if (!cbList.hidden) {
          e.preventDefault();
          e.stopPropagation();
          closeDropdown();
        }
      }
    });
    cbClear.addEventListener('click', () => {
      selectStudent(null);
      renderDropdown('', true);
      cbInput.focus();
    });
    document.addEventListener('click', e => {
      if (!combobox.contains(e.target)) closeDropdown();
    });

    document.getElementById('btnOpenCreateViolation')?.addEventListener('click', () => {
      form.action = storeUrl; methodInput.value = 'POST';
      titleSpan.textContent = 'Catat Pelanggaran Siswa'; submitText.textContent = 'Simpan';
      submitBtn.disabled = false;
      selectStudent(null); closeDropdown(); categorySelect.value = '';
      dateInput.value = defaultDate; descInput.value = '';
      syncCategory(); formModal.classList.add('is-open');
      setTimeout(() => cbInput.focus(), 60);
    });
    document.querySelectorAll('.btn-edit-violation').forEach(btn => btn.addEventListener('click', () => {
      const d = btn.dataset;
      form.action = baseUrl + '/' + d.id; methodInput.value = 'PUT';
      titleSpan.textContent = 'Perbarui Catatan Pelanggaran'; submitText.textContent = 'Simpan Perubahan';
      submitBtn.disabled = false;
      selectStudentById(d.studentId); closeDropdown();
      ensureCategory(d.categoryId); categorySelect.value = d.categoryId || '';
      dateInput.value = d.occurredDate || defaultDate; descInput.value = d.description || '';
      syncCategory(); formModal.classList.add('is-open');
    }));
    document.getElementById('btnCloseFormModal').addEventListener('click', closeForm);
    document.getElementById('btnCancelFormModal').addEventListener('click', closeForm);
    formModal.addEventListener('click', e => { if (e.target === formModal) closeForm(); });
    categorySelect.addEventListener('change', syncCategory);
    form.addEventListener('submit', e => {
      if (!studentIdInput.value) {
        e.preventDefault();
        cbInput.classList.add('is-invalid');
        hint.classList.add('is-error');
        hint.textContent = 'Silakan pilih siswa dari daftar hasil pencarian.';
        renderDropdown(cbInput.value, true);
        cbInput.focus();
        return;
      }
      submitBtn.disabled = true;
      submitText.textContent = 'Menyimpan...';
    });

    selectStudentById(@json((string) old('student_id', '')));
    syncCategory();
    @if($errors->any() && (old('student_id') || old('violation_category_id') || old('description')))
      formModal.classList.add('is-open');
    @endif
  }

  // ---------- Modal Jenis Pelanggaran ----------
  const catModal = document.getElementById('categoryModal');
  if (catModal) {
    const catForm = document.getElementById('categoryForm');
    const catMethod = document.getElementById('categoryFormMethod');
    const catTitle = document.querySelector('#categoryModalTitle span');
    const nameIn = document.getElementById('catNameInput');
    const ptsIn = document.getElementById('catPointsInput');
    const descIn = document.getElementById('catDescInput');
    const catStore = @json(route('violation-categories.store'));
    const catBase = @json(url('/pelanggaran/jenis'));
    const closeCat = () => catModal.classList.remove('is-open');

    document.getElementById('btnOpenAddCategory')?.addEventListener('click', () => {
      catForm.action = catStore; catMethod.value = 'POST'; catTitle.textContent = 'Tambah Jenis Pelanggaran';
      nameIn.value = ''; ptsIn.value = 5; descIn.value = '';
      catModal.classList.add('is-open');
    });
    document.querySelectorAll('.btn-edit-category').forEach(btn => btn.addEventListener('click', () => {
      catForm.action = catBase + '/' + btn.dataset.id; catMethod.value = 'PUT'; catTitle.textContent = 'Edit Jenis Pelanggaran';
      nameIn.value = btn.dataset.name || ''; ptsIn.value = btn.dataset.points || 0; descIn.value = btn.dataset.description || '';
      catModal.classList.add('is-open');
    }));
    catModal.querySelectorAll('[data-close-category]').forEach(b => b.addEventListener('click', closeCat));
    catModal.addEventListener('click', e => { if (e.target === catModal) closeCat(); });
  }
});
</script>
@endpush
