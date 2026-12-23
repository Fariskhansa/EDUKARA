@extends('layouts.app')

@section('title', 'Dashboard Siswa — EDUKARA | ' . $student->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
@endpush

@section('content')
@php
  $statusMetaMap = [
    'hadir' => ['label' => 'Hadir', 'pill' => 'status-pill--success', 'badge_style' => 'background:#dcfce7;color:#166534;', 'icon' => 'fa-circle-check'],
    'terlambat' => ['label' => 'Terlambat', 'pill' => 'status-pill--warning', 'badge_style' => 'background:#fef3c7;color:#92400e;', 'icon' => 'fa-clock'],
    'izin' => ['label' => 'Izin', 'pill' => 'status-pill--primary', 'badge_style' => 'background:#e0f2fe;color:#075985;', 'icon' => 'fa-envelope-open-text'],
    'sakit' => ['label' => 'Sakit', 'pill' => 'status-pill--primary', 'badge_style' => 'background:#ede9fe;color:#5b21b6;', 'icon' => 'fa-notes-medical'],
    'alpa' => ['label' => 'Alpa', 'pill' => 'status-pill--danger', 'badge_style' => 'background:#fee2e2;color:#991b1b;', 'icon' => 'fa-circle-xmark'],
  ];
  $todayMeta = $todayEffectiveType ? ($statusMetaMap[$todayEffectiveType] ?? $statusMetaMap['hadir']) : null;
  $absentCount = ($attendanceSummary['sakit'] ?? 0) + ($attendanceSummary['izin'] ?? 0) + ($attendanceSummary['alpa'] ?? 0);
@endphp

<div class="dashboard-wrapper">

  <!-- ============ DASHBOARD NAVBAR ============ -->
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
            <span class="brand-tag">{{ $schoolName }}</span>
          </div>
        </a>
      </div>

      <div class="header-user-menu">
        <div class="user-pill">
          <div class="user-avatar" aria-hidden="true">
            {{ strtoupper(substr($student->full_name, 0, 1)) }}
          </div>
          <div class="user-details">
            <span class="user-name">{{ $student->full_name }}</span>
            <span class="user-nis">NIS: {{ $student->nis }} • {{ $currentClass ? $currentClass->name : 'Siswa' }}</span>
          </div>
        </div>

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

  @include('student.partials.subnav', ['pjClass' => $pjClass, 'hasStudentRole' => $hasStudentRole])

  <!-- ============ DASHBOARD MAIN CONTENT (MONITORING ONLY) ============ -->
  <main class="dashboard-main">
    <div class="container">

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
           PRIORITAS 1: SAPAAN PERSONAL & STATUS KEHADIRAN HARI INI (READ-ONLY)
           ============================================================ -->
      <section class="action-hero-section">
        <div class="greeting-bar">
          <div class="greeting-left">
            <div class="greeting-meta-row">
              <span class="greeting-meta-badge">
                <i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
                <span class="meta-date-text">{{ $currentDateFormatted }} • {{ $academicYearShort ?? 'TA 2026/2027' }}</span>
              </span>
              <span class="badge-identity">
                <i class="fa-solid fa-chalkboard-user"></i>
                <span>Kelas: <strong>{{ $currentClass ? $currentClass->name : '-' }}</strong></span>
              </span>
              <span class="badge-identity" style="background:#f1f5f9;color:#334155;border-color:#cbd5e1;">
                <i class="fa-solid fa-eye"></i>
                <span>Mode Monitoring Siswa</span>
              </span>
            </div>
            <h1 class="greeting-title">Halo, {{ $firstName }}!</h1>
            <p class="greeting-subtitle">Pantau catatan kehadiran dan rekam kedisiplinan Anda secara langsung dari sekolah.</p>
          </div>
        </div>

        <div class="today-action-card">
          <div class="today-action-content">
            @if($todaySubmission && $todayMeta)
              <div class="status-indicator">
                <div class="status-icon-wrap {{ $todayEffectiveType === 'alpa' ? 'status-icon-wrap--danger' : ($todayEffectiveType === 'terlambat' ? 'status-icon-wrap--warning' : 'status-icon-wrap--success') }}">
                  <i class="fa-solid {{ $todayMeta['icon'] }}"></i>
                </div>
                <div class="status-text-wrap">
                  <div class="status-header-line">
                    <span class="status-pill {{ $todayMeta['pill'] }}">
                      <i class="fa-solid {{ $todayMeta['icon'] }}"></i> {{ $todayMeta['label'] }}
                    </span>
                    <span class="status-time">Diperbarui: {{ \Carbon\Carbon::parse($todaySubmission->submitted_at)->format('H:i') }} WIB</span>
                  </div>
                  <h2 class="status-heading">Status Kehadiran Hari Ini: {{ $todayMeta['label'] }}</h2>
                  <p class="status-desc">
                    Data kehadiran hari ini dicatat oleh PJ Siswa atau Wali Kelas.
                    @if(!empty($todaySubmission->notes))
                      Keterangan: <em>{{ $todaySubmission->notes }}</em>
                    @endif
                  </p>
                </div>
              </div>
            @else
              <div class="status-indicator status-indicator--notyet">
                <div class="status-icon-wrap status-icon-wrap--primary">
                  <i class="fa-regular fa-calendar-check"></i>
                </div>
                <div class="status-text-wrap">
                  <div class="status-header-line">
                    <span class="status-pill" style="background:#e2e8f0;color:#334155;">
                      <i class="fa-regular fa-clock"></i> Menunggu Pencatatan
                    </span>
                  </div>
                  <h2 class="status-heading">Belum Ada Catatan Kehadiran Hari Ini</h2>
                  <p class="status-desc">
                    Absensi harian kelas dicatat oleh <strong>PJ Siswa</strong> kelas {{ $currentClass ? $currentClass->name : 'Anda' }} dan diperiksa oleh Wali Kelas. Status Anda akan otomatis tampil di sini setelah disimpan.
                  </p>
                </div>
              </div>
            @endif
          </div>
        </div>
      </section>

      <!-- ============================================================
           PRIORITAS 2: MENU MONITORING SISWA (2 KARTU SAJA)
           ============================================================ -->
      <section class="action-services-section">
        <div class="section-title-wrap">
          <div>
            <h2 class="section-heading-action">
              <i class="fa-solid fa-chart-simple text-primary" aria-hidden="true"></i> Monitoring Siswa
            </h2>
            <p class="section-desc-action">Pantau riwayat kehadiran dan catatan kedisiplinan tata tertib Anda.</p>
          </div>
        </div>

        <div class="action-cards-grid" style="grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));">

          <!-- 1. MONITORING KEHADIRAN -->
          <article class="action-card" id="cardRiwayat">
            <div class="card-body-content">
              <div class="action-card-icon action-card-icon--success">
                <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
              </div>
              <h3 class="action-card-title">Monitoring Kehadiran</h3>
              <p class="action-card-desc">
                Hadir: <strong>{{ $attendanceSummary['hadir'] ?? 0 }}</strong> •
                Terlambat: <strong>{{ $attendanceSummary['terlambat'] ?? 0 }}</strong> •
                Izin: <strong>{{ $attendanceSummary['izin'] ?? 0 }}</strong> •
                Sakit: <strong>{{ $attendanceSummary['sakit'] ?? 0 }}</strong> •
                Alpa: <strong>{{ $attendanceSummary['alpa'] ?? 0 }}</strong>
              </p>
            </div>
            <div class="action-card-footer">
              <button type="button" class="btn btn-outline-action btn-block-action" onclick="bukaModalRiwayat()">
                <i class="fa-solid fa-clock-rotate-left"></i> Lihat Riwayat Kehadiran ({{ $attendanceCount }})
              </button>
            </div>
          </article>

          <!-- 2. MONITORING PELANGGARAN -->
          <article class="action-card" id="cardPelanggaran">
            <div class="card-body-content">
              <div class="action-card-icon {{ $totalViolationPoints > 0 ? 'action-card-icon--danger' : 'action-card-icon--clean' }}">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
              </div>
              <h3 class="action-card-title">Monitoring Pelanggaran</h3>
              <p class="action-card-desc">
                Pantau catatan kedisiplinan tata tertib sekolah dan akumulasi poin pelanggaran Anda.
              </p>
            </div>
            <div class="action-card-footer">
              <button type="button" class="btn btn-outline-action btn-block-action" onclick="document.getElementById('modalPelanggaran').showModal()">
                <i class="fa-solid fa-list-check"></i> Lihat Catatan Pelanggaran ({{ $totalViolationPoints }} Poin)
              </button>
            </div>
          </article>

        </div>
      </section>

      <!-- ============================================================
           PRIORITAS 3: RINGKASAN INFORMASI SISWA
           ============================================================ -->
      <section class="compact-summary-section">
        <h2 class="compact-section-heading">Ringkasan Informasi Siswa</h2>

        <div class="compact-summary-strip">
          <div class="summary-item">
            <div class="summary-item-icon text-success">
              <i class="fa-solid fa-user-check"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Total Hadir</span>
              <strong class="summary-item-value">{{ ($attendanceSummary['hadir'] ?? 0) + ($attendanceSummary['terlambat'] ?? 0) }} Hari</strong>
              <span class="summary-item-sub">{{ $attendanceSummary['terlambat'] ?? 0 }} terlambat</span>
            </div>
          </div>

          <div class="summary-item">
            <div class="summary-item-icon text-warning">
              <i class="fa-solid fa-calendar-minus"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Tidak Hadir</span>
              <strong class="summary-item-value">{{ $absentCount }} Hari</strong>
              <span class="summary-item-sub">Sakit {{ $attendanceSummary['sakit'] ?? 0 }} • Izin {{ $attendanceSummary['izin'] ?? 0 }} • Alpa {{ $attendanceSummary['alpa'] ?? 0 }}</span>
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
            <div class="summary-item-icon text-info">
              <i class="fa-solid fa-id-card"></i>
            </div>
            <div class="summary-item-content">
              <span class="summary-item-label">Kelas &amp; Status</span>
              <strong class="summary-item-value">{{ $currentClass ? $currentClass->name : '-' }}</strong>
              <span class="summary-item-sub">{{ ucfirst($student->status) }} • NIS: {{ $student->nis }}</span>
            </div>
          </div>
        </div>
      </section>

      <!-- ============================================================
           PRIORITAS 4: TABEL RINGKAS KEHADIRAN & PELANGGARAN TERBARU
           ============================================================ -->
      <section class="v-card" style="margin-bottom:20px;">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title"><i class="fa-solid fa-clock-rotate-left"></i> Riwayat Kehadiran Terbaru</h2>
            <p class="v-card-desc">Menampilkan hingga 30 catatan kehadiran terakhir Anda.</p>
          </div>
        </div>
        @if($recentAttendance->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon"><i class="fa-regular fa-calendar-xmark"></i></div>
            <h3 class="v-empty-title">Belum Ada Riwayat Kehadiran</h3>
            <p class="v-empty-text">Catatan kehadiran akan muncul otomatis setelah PJ Siswa atau Wali Kelas menyimpan absensi kelas.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>Tanggal</th>
                  <th>Status</th>
                  <th>Keterangan</th>
                </tr>
              </thead>
              <tbody>
                @foreach($recentAttendance as $submission)
                  @php
                    $rowType = $submission->attendance_type ?: ($submission->status === 'rejected' ? 'alpa' : ($submission->is_late ? 'terlambat' : 'hadir'));
                    $rowMeta = $statusMetaMap[$rowType] ?? $statusMetaMap['hadir'];
                  @endphp
                  <tr>
                    <td><strong>{{ \Carbon\Carbon::parse($submission->submitted_at)->locale('id')->translatedFormat('l, d F Y') }}</strong></td>
                    <td><span class="v-badge" style="{{ $rowMeta['badge_style'] }}">{{ $rowMeta['label'] }}</span></td>
                    <td>{{ $submission->notes ?: '-' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

      <section class="v-card">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title"><i class="fa-solid fa-shield-halved"></i> Catatan Pelanggaran Terbaru</h2>
            <p class="v-card-desc">Akumulasi poin kedisiplinan Anda saat ini: <strong>{{ $totalViolationPoints }} Poin</strong>.</p>
          </div>
        </div>
        @if($recentViolations->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" style="color:#16a34a;"><i class="fa-solid fa-award"></i></div>
            <h3 class="v-empty-title">Rekor Kedisiplinan Bersih</h3>
            <p class="v-empty-text">Tidak ada catatan pelanggaran tata tertib (0 Poin).</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>Tanggal</th>
                  <th>Jenis Pelanggaran</th>
                  <th>Keterangan</th>
                  <th style="width:110px;">Poin</th>
                </tr>
              </thead>
              <tbody>
                @foreach($recentViolations as $violation)
                  <tr>
                    <td><strong>{{ ($violation->occurred_at ?: $violation->created_at)->locale('id')->translatedFormat('d M Y') }}</strong></td>
                    <td>{{ $violation->category?->name ?? 'Pelanggaran Tata Tertib' }}</td>
                    <td>{{ $violation->description ?: '-' }}</td>
                    <td><span class="v-badge" style="background:#fee2e2;color:#991b1b;">+{{ $violation->points }} Poin</span></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

    </div>
  </main>

  <!-- ============ MODAL DIALOG: RIWAYAT KEHADIRAN ============ -->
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
            <p>Data kehadiran akan tampil di sini setelah PJ Siswa atau Wali Kelas mencatat absensi.</p>
          </div>
        @else
          <ul class="attendance-list">
            @foreach($recentAttendance as $submission)
              @php
                $mType = $submission->attendance_type ?: ($submission->status === 'rejected' ? 'alpa' : ($submission->is_late ? 'terlambat' : 'hadir'));
                $mMeta = $statusMetaMap[$mType] ?? $statusMetaMap['hadir'];
              @endphp
              <li class="attendance-item">
                <div class="att-info">
                  <strong class="att-date">{{ \Carbon\Carbon::parse($submission->submitted_at)->locale('id')->translatedFormat('l, d F Y') }}</strong>
                  @if($submission->notes)
                    <span class="att-time">{{ $submission->notes }}</span>
                  @endif
                </div>
                <div class="att-badge-wrap">
                  <span class="v-badge" style="{{ $mMeta['badge_style'] }}">{{ $mMeta['label'] }}</span>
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

  <!-- ============ MODAL DIALOG: POIN KEDISIPLINAN ============ -->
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
            <p>Rekor kedisiplinan bersih tanpa catatan pelanggaran tata tertib (0 Poin).</p>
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

  <!-- ============ FOOTER ============ -->
  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA — {{ $schoolName }}</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection

@push('scripts')
<script>
  function bukaModalRiwayat() {
    const modal = document.getElementById('modalRiwayat');
    if (modal) modal.showModal();
  }
</script>
@endpush
