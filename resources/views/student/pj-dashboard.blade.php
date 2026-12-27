@extends('layouts.app')

@section('title', 'Dashboard PJ Siswa — Kelas ' . $pjClass->name . ' | EDUKARA')
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .pj-status-group { display: flex; flex-wrap: wrap; gap: 6px; }
    .pj-pill-label { position: relative; cursor: pointer; margin: 0; }
    .pj-pill-label input { position: absolute; opacity: 0; pointer-events: none; }
    .pj-pill-btn {
      display: inline-flex; align-items: center; gap: 5px;
      padding: 6px 11px; border-radius: 999px; font-size: 0.78rem; font-weight: 700;
      border: 1.5px solid #cbd5e1; background: #ffffff; color: #475569;
      transition: all 0.15s ease; user-select: none;
    }
    .pj-pill-label input:checked + .pj-pill-btn--hadir { background: #16a34a; border-color: #16a34a; color: #ffffff; }
    .pj-pill-label input:checked + .pj-pill-btn--sakit { background: #7c3aed; border-color: #7c3aed; color: #ffffff; }
    .pj-pill-label input:checked + .pj-pill-btn--izin { background: #0284c7; border-color: #0284c7; color: #ffffff; }
    .pj-pill-label input:checked + .pj-pill-btn--alpa { background: #dc2626; border-color: #dc2626; color: #ffffff; }
    .pj-pill-label input:checked + .pj-pill-btn--terlambat { background: #d97706; border-color: #d97706; color: #ffffff; }
    .pj-row--absent { background: #fff7ed; }
    .pj-row--alpa { background: #fef2f2; }
    .pj-summary-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .pj-chip {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 6px 12px; border-radius: 999px; font-size: 0.8rem; font-weight: 700;
      border: 1px solid transparent;
    }
    .pj-toolbar {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 10px; margin-bottom: 14px;
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  <!-- ============ NAVBAR PJ SISWA ============ -->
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
            <span class="brand-tag">Portal PJ Siswa • Kelas {{ $pjClass->name }}</span>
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
            <span class="user-nis">PJ Siswa Kelas {{ $pjClass->name }} • NIS: {{ $student->nis }}</span>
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

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <div>{{ session('status') }}</div>
        </div>
      @endif

      @if(session('import_warnings') && count(session('import_warnings')) > 0)
        <div class="v-alert v-alert--danger" role="alert" style="background:#fffbeb;color:#92400e;border-color:#fcd34d;">
          <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
          <div>
            <strong>Catatan Baris yang Dilewati Saat Import:</strong>
            <ul style="margin:6px 0 0;padding-left:18px;font-size:0.82rem;">
              @foreach(array_slice(session('import_warnings'), 0, 8) as $warn)
                <li>{{ $warn }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
          <div>
            <ul style="margin:0;padding-left:18px;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      <!-- ============ HEADER HALAMAN PJ SISWA ============ -->
      <div class="v-page-head">
        <div>
          <span class="v-page-kicker"><i class="fa-solid fa-clipboard-check"></i> Absensi Harian Kelas</span>
          <h1 class="v-page-title">Absensi Kelas {{ $pjClass->name }}</h1>
          <p class="v-page-subtitle">
            {{ $selectedDateFormatted }} • Wali Kelas: <strong>{{ $pjClass->homeroomTeacher?->full_name ?? 'Belum Ditugaskan' }}</strong>.
            Semua siswa otomatis diset <strong>Hadir</strong> — tandai siswa yang tidak hadir atau terlambat, lalu simpan.
          </p>
        </div>
        <div class="v-head-actions">
          <form action="{{ route('pj.dashboard') }}" method="GET" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <label for="pjDateInput" style="font-size:0.82rem;font-weight:700;color:#092540;">Tanggal:</label>
            <input type="date" id="pjDateInput" name="date" class="v-input" value="{{ $selectedDate }}" max="{{ $todayDate }}" style="width:auto;">
            <button type="submit" class="v-btn v-btn-navy v-btn-sm"><i class="fa-solid fa-calendar-day"></i><span>Tampilkan</span></button>
          </form>
        </div>
      </div>

      <!-- ============ KARTU ABSENSI HARIAN KELAS ============ -->
      <section class="v-card" style="margin-bottom:20px;">
        <div class="v-card-head" style="flex-wrap:wrap;gap:12px;">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-users-viewfinder"></i> Daftar Kehadiran Siswa Kelas {{ $pjClass->name }}
            </h2>
            <p class="v-card-desc">
              @if(($counts['pending_count'] ?? 0) > 0)
                <span class="v-badge" style="background:#fef3c7;color:#92400e;">Menunggu Verifikasi Wali Kelas ({{ $counts['pending_count'] }} siswa)</span>
                Absensi tanggal {{ $selectedDateFormatted }} sudah dikirim ke Wali Kelas. Data akan tampil di akun siswa setelah diverifikasi Wali Kelas.
              @elseif($isSavedForDate)
                <span class="v-badge" style="background:#dcfce7;color:#166534;">Sudah Diverifikasi Wali Kelas</span>
                Absensi tanggal {{ $selectedDateFormatted }} telah diverifikasi ({{ $counts['verified_count'] }} siswa). Perubahan baru akan meminta verifikasi ulang Wali Kelas.
              @else
                <span class="v-badge" style="background:#e0f2fe;color:#075985;">Belum Disimpan — Default Semua Hadir</span>
                Cukup ubah status siswa yang tidak hadir, lalu klik tombol <strong>Simpan Absensi Kelas {{ $pjClass->name }}</strong>.
              @endif
            </p>
          </div>
          <div class="pj-summary-chips" id="pjSummaryChips">
            <span class="pj-chip" style="background:#f1f5f9;color:#0f172a;border-color:#cbd5e1;">Total: <strong id="cntTotal">{{ $counts['total_students'] }}</strong></span>
            <span class="pj-chip" style="background:#dcfce7;color:#166534;border-color:#86efac;">Hadir: <strong id="cntHadir">{{ $counts['hadir'] }}</strong></span>
            <span class="pj-chip" style="background:#ede9fe;color:#5b21b6;border-color:#c4b5fd;">Sakit: <strong id="cntSakit">{{ $counts['sakit'] }}</strong></span>
            <span class="pj-chip" style="background:#e0f2fe;color:#075985;border-color:#7dd3fc;">Izin: <strong id="cntIzin">{{ $counts['izin'] }}</strong></span>
            <span class="pj-chip" style="background:#fee2e2;color:#991b1b;border-color:#fca5a5;">Alpa: <strong id="cntAlpa">{{ $counts['alpa'] }}</strong></span>
            <span class="pj-chip" style="background:#fef3c7;color:#92400e;border-color:#fcd34d;">Terlambat: <strong id="cntTerlambat">{{ $counts['terlambat'] }}</strong></span>
          </div>
        </div>

        @if(empty($roster))
          <div class="v-empty-state">
            <div class="v-empty-icon"><i class="fa-solid fa-user-graduate"></i></div>
            <h3 class="v-empty-title">Belum Ada Siswa Aktif di Kelas {{ $pjClass->name }}</h3>
            <p class="v-empty-text">Gunakan panel Import Excel Data Siswa di bawah ini untuk menambahkan data siswa kelas {{ $pjClass->name }}.</p>
          </div>
        @else
          <form action="{{ route('pj.attendance.store') }}" method="POST" id="formAbsensiPjSiswa">
            @csrf
            <input type="hidden" name="date" value="{{ $selectedDate }}">

            <div class="pj-toolbar">
              <input type="search" id="pjSearchInput" class="v-input" placeholder="Cari nama atau NIS siswa..." style="max-width:320px;">
              <button type="button" class="v-btn v-btn-outline v-btn-sm" id="btnSetAllHadir">
                <i class="fa-solid fa-check-double"></i><span>Set Semua Hadir</span>
              </button>
            </div>

            <div class="v-table-wrap">
              <table class="v-table" id="pjAttendanceTable">
                <thead>
                  <tr>
                    <th style="width:52px;">No</th>
                    <th>NIS &amp; Nama Siswa</th>
                    <th style="min-width:360px;">Status Kehadiran</th>
                    <th style="min-width:210px;">Catatan (Opsional)</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($roster as $idx => $item)
                    @php
                      $st = $item['student'];
                      $curType = $item['attendance_type'];
                      $rowClass = $curType === 'alpa' ? 'pj-row--alpa' : ($curType !== 'hadir' ? 'pj-row--absent' : '');
                    @endphp
                    <tr class="pj-student-row {{ $rowClass }}" data-search="{{ strtolower($st->full_name . ' ' . $st->nis) }}" data-student-id="{{ $st->id }}">
                      <td>{{ $idx + 1 }}</td>
                      <td>
                        <span class="v-student-name">{{ $st->full_name }}</span>
                        <span class="v-student-nis">NIS: {{ $st->nis }}</span>
                        @if(!empty($item['is_pending']))
                          <span class="v-badge" style="background:#fef3c7;color:#92400e;font-size:0.68rem;padding:2px 7px;margin-top:4px;display:inline-flex;">Menunggu Verifikasi</span>
                        @elseif(!empty($item['is_verified']))
                          <span class="v-badge" style="background:#dcfce7;color:#166534;font-size:0.68rem;padding:2px 7px;margin-top:4px;display:inline-flex;">Terverifikasi</span>
                        @endif
                      </td>
                      <td>
                        <div class="pj-status-group" role="radiogroup" aria-label="Status kehadiran {{ $st->full_name }}">
                          @foreach(['hadir' => 'Hadir', 'sakit' => 'Sakit', 'izin' => 'Izin', 'alpa' => 'Alpa', 'terlambat' => 'Terlambat'] as $val => $label)
                            <label class="pj-pill-label">
                              <input type="radio"
                                     class="pj-status-radio"
                                     name="students[{{ $st->id }}][attendance_type]"
                                     value="{{ $val }}"
                                     @checked($curType === $val)>
                              <span class="pj-pill-btn pj-pill-btn--{{ $val }}">{{ $label }}</span>
                            </label>
                          @endforeach
                        </div>
                      </td>
                      <td>
                        <input type="text"
                               name="students[{{ $st->id }}][notes]"
                               class="v-input"
                               value="{{ $item['notes'] }}"
                               maxlength="500"
                               placeholder="Catatan (opsional, mis. demam / urusan keluarga)">
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
              <span style="font-size:0.82rem;color:#475569;">
                <i class="fa-solid fa-circle-info"></i> Absensi yang disimpan akan dikirim ke Wali Kelas untuk diverifikasi terlebih dahulu sebelum masuk ke Monitoring Siswa &amp; Portal Orang Tua.
              </span>
              <button type="submit" class="v-btn v-btn-primary" style="padding:11px 22px;font-size:0.92rem;">
                <i class="fa-solid fa-floppy-disk"></i><span>Simpan Absensi Kelas {{ $pjClass->name }}</span>
              </button>
            </div>
          </form>
        @endif
      </section>

      <!-- ============ KARTU IMPORT EXCEL DATA SISWA (KHUSUS PJ SISWA) ============ -->
      <section class="v-card" id="cardImportPjKelas" style="border-color:#86efac;background:linear-gradient(180deg,#ffffff 0%,#f0fdf4 100%);">
        <div class="v-card-head" style="flex-wrap:wrap;gap:12px;">
          <div>
            <h2 class="v-card-title" style="color:#14532d;">
              <i class="fa-solid fa-file-excel"></i> Import Data Siswa Kelas {{ $pjClass->name }}
            </h2>
            <p class="v-card-desc" style="color:#166534;">
              Unggah file Excel (<code>.xlsx</code> / <code>.csv</code>) daftar siswa kelas {{ $pjClass->name }} (NIS, Nama Lengkap, TTL, Orang Tua) secara massal.
            </p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="{{ route('student.import.template') }}" class="v-btn v-btn-outline v-btn-sm" style="background:#ffffff;color:#15803d;border-color:#86efac;text-decoration:none;">
              <i class="fa-solid fa-download"></i><span>Unduh Template Excel (.xlsx)</span>
            </a>
            <button type="button" class="v-btn v-btn-success v-btn-sm" onclick="document.getElementById('modalImportSiswaPj').showModal()">
              <i class="fa-solid fa-file-arrow-up"></i><span>Upload Excel Kelas {{ $pjClass->name }}</span>
            </button>
          </div>
        </div>
      </section>

    </div>
  </main>

  <!-- ============ MODAL IMPORT EXCEL DATA SISWA ============ -->
  <dialog id="modalImportSiswaPj" class="app-dialog">
    <div class="dialog-content">
      <div class="dialog-header">
        <h3><i class="fa-solid fa-file-excel text-success"></i> Import Data Siswa Kelas {{ $pjClass->name }}</h3>
        <button type="button" class="btn-close-dialog" onclick="document.getElementById('modalImportSiswaPj').close()" aria-label="Tutup">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <form action="{{ route('student.import.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="dialog-body">
          <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin-bottom:14px;font-size:0.82rem;color:#14532d;line-height:1.5;">
            <strong>Panduan PJ Siswa ({{ $pjClass->name }}):</strong>
            <ul style="margin:6px 0 10px;padding-left:18px;">
              <li>Unduh template Excel, lalu kumpulkan data siswa kelas <strong>{{ $pjClass->name }}</strong> (<strong>NIS, Nama Lengkap, Jenis Kelamin, Tempat Lahir, Tanggal Lahir, Nama Orang Tua / Wali, No. HP Orang Tua</strong>).</li>
              <li>Nama Orang Tua yang diisi otomatis masuk ke <strong>Manajemen Orang Tua</strong> dan terhubung ke siswa terkait.</li>
              <li>Seluruh siswa dalam file otomatis masuk ke kelas <strong>{{ $pjClass->name }}</strong>.</li>
              <li>Jika NIS sudah ada, datanya akan diperbarui otomatis tanpa duplikat.</li>
            </ul>
            <a href="{{ route('student.import.template') }}" class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:6px;font-size:0.8rem;padding:7px 12px;text-decoration:none;background:#ffffff;color:#15803d;border:1px solid #86efac;">
              <i class="fa-solid fa-download"></i> Unduh Template Excel {{ $pjClass->name }} (.xlsx)
            </a>
          </div>

          <div style="display:flex;flex-direction:column;gap:6px;">
            <label for="pjExcelFile" style="font-size:0.82rem;font-weight:700;color:#0f172a;">Pilih File Excel (.xlsx) atau CSV *</label>
            <input type="file" id="pjExcelFile" name="excel_file" accept=".xlsx,.csv" required style="padding:10px;border:1.5px solid #cbd5e1;border-radius:10px;background:#ffffff;font-size:0.85rem;">
            <span style="font-size:0.75rem;color:#64748b;">Format: .xlsx atau .csv, ukuran maksimal 5 MB.</span>
          </div>
        </div>
        <div class="dialog-footer" style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
          <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalImportSiswaPj').close()">Batal</button>
          <button type="submit" class="btn btn-action-primary" style="background:#15803d;padding:10px 20px;font-size:0.9rem;">
            <i class="fa-solid fa-upload"></i> Upload &amp; Import Siswa
          </button>
        </div>
      </form>
    </div>
  </dialog>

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
document.addEventListener('DOMContentLoaded', function () {
  const rows = Array.from(document.querySelectorAll('.pj-student-row'));
  const searchInput = document.getElementById('pjSearchInput');
  const btnAllHadir = document.getElementById('btnSetAllHadir');

  function updateSummaryAndRowStyles() {
    const counts = { hadir: 0, sakit: 0, izin: 0, alpa: 0, terlambat: 0 };
    rows.forEach(row => {
      const checked = row.querySelector('.pj-status-radio:checked');
      const val = checked ? checked.value : 'hadir';
      if (Object.prototype.hasOwnProperty.call(counts, val)) {
        counts[val]++;
      }
      row.classList.remove('pj-row--absent', 'pj-row--alpa');
      if (val === 'alpa') {
        row.classList.add('pj-row--alpa');
      } else if (val !== 'hadir') {
        row.classList.add('pj-row--absent');
      }
    });

    const elTotal = document.getElementById('cntTotal');
    const elHadir = document.getElementById('cntHadir');
    const elSakit = document.getElementById('cntSakit');
    const elIzin = document.getElementById('cntIzin');
    const elAlpa = document.getElementById('cntAlpa');
    const elTerlambat = document.getElementById('cntTerlambat');
    if (elTotal) elTotal.textContent = String(rows.length);
    if (elHadir) elHadir.textContent = String(counts.hadir);
    if (elSakit) elSakit.textContent = String(counts.sakit);
    if (elIzin) elIzin.textContent = String(counts.izin);
    if (elAlpa) elAlpa.textContent = String(counts.alpa);
    if (elTerlambat) elTerlambat.textContent = String(counts.terlambat);
  }

  document.querySelectorAll('.pj-status-radio').forEach(radio => {
    radio.addEventListener('change', updateSummaryAndRowStyles);
  });

  if (btnAllHadir) {
    btnAllHadir.addEventListener('click', () => {
      rows.forEach(row => {
        const hadirRadio = row.querySelector('.pj-status-radio[value="hadir"]');
        if (hadirRadio) hadirRadio.checked = true;
      });
      updateSummaryAndRowStyles();
    });
  }

  if (searchInput) {
    searchInput.addEventListener('input', () => {
      const q = searchInput.value.trim().toLowerCase();
      rows.forEach(row => {
        const hay = row.dataset.search || '';
        row.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
      });
    });
  }

  updateSummaryAndRowStyles();
});
</script>
@endpush
