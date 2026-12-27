@extends('layouts.app')

@section('title', 'Surat Peringatan (SP) — Portal Guru EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .sp-alert-card {
      background: #fff7ed;
      border: 1.5px solid #fdba74;
      border-left: 6px solid #ea580c;
      border-radius: 14px;
      padding: 16px 20px;
      margin-bottom: 20px;
    }
    .sp-late-pill {
      display: inline-flex; align-items: center; gap: 6px;
      background: #ffffff; border: 1px solid #fed7aa; border-radius: 999px;
      padding: 5px 10px; font-size: 0.78rem; font-weight: 700; color: #9a3412;
      cursor: pointer;
    }
    .sp-late-pill:hover { background: #ffedd5; }
    .sp-summons-box {
      display: inline-flex; flex-direction: column; gap: 2px;
      background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
      padding: 6px 10px; font-size: 0.78rem; color: #991b1b; font-weight: 700;
    }
    .sp-form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 640px) { .sp-form-grid-2 { grid-template-columns: 1fr; } }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  @include('teacher.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <div>{{ session('status') }}</div>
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

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker"><i class="fa-solid fa-file-circle-exclamation"></i> Tindak Lanjut &amp; Pembinaan</span>
          <h1 class="v-page-title">Surat Peringatan (SP) &amp; Jadwal Pemanggilan</h1>
          <p class="v-page-subtitle">
            Kelola 3 tingkat SP: <strong>SP 1 (SP Wali Kelas)</strong>, <strong>SP 2 (SP Kesiswaan)</strong>, dan <strong>SP 3 (SP Kepala Sekolah)</strong> lengkap dengan keterangan, bukti surat, dan tanggal pemanggilan.
            @if(!empty($canIssueAnySp))
              <br><span style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;padding:3px 10px;border-radius:999px;font-size:0.78rem;font-weight:700;">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                Kewenangan Anda: {{ implode(', ', $allowedSpTypes) }}@if(!empty($isSp1Only) && !empty($homeroomClassIds)) (khusus siswa kelas perwalian Anda)@endif
              </span>
            @endif
          </p>
        </div>
        @if(!empty($canIssueAnySp))
          <div class="v-head-actions">
            <button type="button" class="v-btn v-btn-primary" id="btnOpenCreateSp">
              <i class="fa-solid fa-plus" aria-hidden="true"></i>
              <span>Terbitkan SP Siswa</span>
            </button>
          </div>
        @endif
      </div>

      @if(!empty($canIssueAnySp) && $alpaAlertStudents->isNotEmpty())
        <section class="sp-alert-card" id="alpaAlertBox" style="background:#fef2f2;border-color:#fca5a5;border-left-color:#dc2626;">
          <div style="display:flex;align-items:flex-start;gap:12px;">
            <i class="fa-solid fa-triangle-exclamation" style="color:#dc2626;font-size:1.2rem;margin-top:3px;"></i>
            <div style="flex:1;">
              <strong style="color:#991b1b;display:block;margin-bottom:4px;">
                Pengingat Alpa (&ge; 3 Kali) — {{ $alpaAlertStudents->count() }} Siswa
              </strong>
              <p style="margin:0 0 10px;font-size:0.82rem;color:#7f1d1d;">
                Klik nama siswa di bawah untuk langsung membuka form penerbitan Surat Peringatan (SP) beserta keterangan Alpa:
              </p>
              <div style="display:flex;flex-wrap:wrap;gap:8px;">
                @foreach($alpaAlertStudents as $as)
                  <button type="button"
                          class="sp-late-pill btn-quick-sp-alpa"
                          style="border-color:#fca5a5;color:#991b1b;"
                          data-student-id="{{ $as['id'] }}"
                          data-alpa-count="{{ $as['alpa_count'] }}">
                    <i class="fa-solid fa-user-xmark"></i>
                    <span>{{ $as['full_name'] }} ({{ $as['class_name'] }}) — Alpa {{ $as['alpa_count'] }}x</span>
                  </button>
                @endforeach
              </div>
            </div>
          </div>
        </section>
      @endif

      @if(!empty($canIssueAnySp) && $lateAlertStudents->isNotEmpty())
        <section class="sp-alert-card" id="lateAlertBox">
          <div style="display:flex;align-items:flex-start;gap:12px;">
            <i class="fa-solid fa-bell" style="color:#ea580c;font-size:1.2rem;margin-top:3px;"></i>
            <div style="flex:1;">
              <strong style="color:#9a3412;display:block;margin-bottom:4px;">
                Pengingat Keterlambatan (&gt; 3 Kali) — {{ $lateAlertStudents->count() }} Siswa
              </strong>
              <p style="margin:0 0 10px;font-size:0.82rem;color:#7c2d12;">
                Klik nama siswa di bawah untuk langsung membuka form penerbitan Surat Peringatan (SP) beserta keterangan keterlambatan:
              </p>
              <div style="display:flex;flex-wrap:wrap;gap:8px;">
                @foreach($lateAlertStudents as $ls)
                  <button type="button"
                          class="sp-late-pill btn-quick-sp-late"
                          data-student-id="{{ $ls['id'] }}"
                          data-late-count="{{ $ls['late_count'] }}">
                    <i class="fa-solid fa-clock"></i>
                    <span>{{ $ls['full_name'] }} ({{ $ls['class_name'] }}) — Terlambat {{ $ls['late_count'] }}x</span>
                  </button>
                @endforeach
              </div>
            </div>
          </div>
        </section>
      @endif

      <!-- KPI Cards -->
      <div class="v-stat-grid" aria-label="Ringkasan Surat Peringatan">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue"><i class="fa-solid fa-file-signature"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total SP Diterbitkan</span>
            <span class="v-stat-value">{{ number_format($summary['total']) }}</span>
          </div>
        </article>
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">SP Aktif / Pemanggilan</span>
            <span class="v-stat-value">{{ number_format($summary['active']) }}</span>
          </div>
        </article>
        <article class="v-stat-card">
          <div class="v-stat-icon" style="background:#dcfce7;color:#15803d;"><i class="fa-solid fa-circle-check"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">SP Selesai</span>
            <span class="v-stat-value">{{ number_format($summary['resolved']) }}</span>
          </div>
        </article>
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber"><i class="fa-solid fa-layer-group"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">SP 1 / SP 2 / SP 3</span>
            <span class="v-stat-value" style="font-size:1.05rem;">
              {{ $summary['by_type']['sp_wali_kelas'] ?? 0 }} /
              {{ $summary['by_type']['sp_kesiswaan'] ?? 0 }} /
              {{ $summary['by_type']['sp_kepala_sekolah'] ?? 0 }}
            </span>
          </div>
        </article>
      </div>

      <!-- Filter -->
      <section class="v-card" style="margin-bottom:18px;">
        <form action="{{ route('teacher.warnings.index') }}" method="GET" class="v-filter-grid">
          <div class="v-field">
            <label for="spSearch" class="v-label">Cari Siswa / Keterangan / No. Surat</label>
            <input type="search" id="spSearch" name="search" class="v-input" value="{{ $filters['search'] }}" placeholder="Nama siswa, NIS, atau alasan...">
          </div>
          <div class="v-field">
            <label for="spClass" class="v-label">Kelas</label>
            <select id="spClass" name="class_id" class="v-select">
              <option value="">Semua Kelas</option>
              @foreach($classes as $cls)
                <option value="{{ $cls->id }}" @selected((int) $filters['class_id'] === (int) $cls->id)>{{ $cls->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-field">
            <label for="spType" class="v-label">Jenis SP</label>
            <select id="spType" name="sp_type" class="v-select">
              <option value="">Semua Jenis SP</option>
              @foreach($spTypes as $code => $label)
                <option value="{{ $code }}" @selected($filters['sp_type'] === $code)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-field">
            <label for="spStatus" class="v-label">Status</label>
            <select id="spStatus" name="status" class="v-select">
              <option value="">Semua Status</option>
              <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
              <option value="resolved" @selected($filters['status'] === 'resolved')>Selesai</option>
            </select>
          </div>
          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-filter"></i><span>Terapkan</span></button>
            @if($filters['search'] || $filters['class_id'] || $filters['sp_type'] || $filters['status'])
              <a href="{{ route('teacher.warnings.index') }}" class="v-btn v-btn-outline">Reset</a>
            @endif
          </div>
        </form>
      </section>

      <!-- Tabel Daftar SP -->
      <section class="v-card">
        @if($warningLetters->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon"><i class="fa-solid fa-file-circle-check"></i></div>
            <h3 class="v-empty-title">Belum Ada Surat Peringatan (SP)</h3>
            <p class="v-empty-text">Klik tombol <strong>Terbitkan SP Siswa</strong> untuk mencatat SP beserta bukti dan tanggal pemanggilan.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>Tanggal SP</th>
                  <th>Siswa &amp; Kelas</th>
                  <th>Jenis SP</th>
                  <th>Keterangan</th>
                  <th>Warning Pemanggilan</th>
                  <th>Bukti SP</th>
                  <th>Status</th>
                  <th style="width:210px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($warningLetters as $wl)
                  <tr>
                    <td>
                      <strong>{{ $wl->issued_date->locale('id')->translatedFormat('d M Y') }}</strong>
                      @if($wl->letter_number)
                        <span class="v-student-nis">No: {{ $wl->letter_number }}</span>
                      @endif
                      <span class="v-student-nis">Oleh: {{ $wl->issuer_display_name }}</span>
                    </td>
                    <td>
                      <span class="v-student-name">{{ $wl->student?->full_name ?? '-' }}</span>
                      <span class="v-student-nis">NIS: {{ $wl->student?->nis ?? '-' }} • {{ $wl->schoolClass?->name ?? '-' }}</span>
                    </td>
                    <td>
                      <span class="v-badge" style="{{ $wl->type_badge_style }}">{{ $wl->type_label }}</span>
                    </td>
                    <td style="max-width:260px;">{{ $wl->reason }}</td>
                    <td>
                      @if($wl->summons_date)
                        <div class="sp-summons-box">
                          <span><i class="fa-solid fa-calendar-day"></i> {{ $wl->summons_date->locale('id')->translatedFormat('d F Y') }}</span>
                          @if($wl->summons_time || $wl->summons_location)
                            <span style="font-weight:600;color:#7f1d1d;">
                              {{ $wl->summons_time ?: '' }}{{ ($wl->summons_time && $wl->summons_location) ? ' • ' : '' }}{{ $wl->summons_location ?: '' }}
                            </span>
                          @endif
                        </div>
                      @else
                        <span style="color:#64748b;font-size:0.8rem;">-</span>
                      @endif
                    </td>
                    <td>
                      @if($wl->evidence_path)
                        <a href="{{ asset($wl->evidence_path) }}" target="_blank" rel="noopener" class="v-btn v-btn-outline v-btn-sm" style="text-decoration:none;white-space:nowrap;">
                          <i class="fa-solid fa-paperclip"></i><span>Lihat Bukti</span>
                        </a>
                      @else
                        <span style="color:#94a3b8;font-size:0.8rem;">Tidak ada file</span>
                      @endif
                    </td>
                    <td>
                      <span class="v-badge {{ $wl->status === 'active' ? 'v-badge--berat' : 'v-badge--active' }}">
                        {{ $wl->status === 'active' ? 'Aktif' : 'Selesai' }}
                      </span>
                    </td>
                    <td>
                      @if(array_key_exists($wl->sp_type, $allowedSpTypes))
                        <div class="v-actions-cell">
                          <button type="button"
                                  class="v-btn v-btn-warning-outline v-btn-sm btn-edit-sp"
                                  data-id="{{ $wl->id }}"
                                  data-student-label="{{ ($wl->student?->nis ?? '-') . ' — ' . ($wl->student?->full_name ?? '-') . ' (' . ($wl->schoolClass?->name ?? '-') . ')' }}"
                                  data-sp-type="{{ $wl->sp_type }}"
                                  data-letter-number="{{ $wl->letter_number }}"
                                  data-issued-date="{{ $wl->issued_date->format('Y-m-d') }}"
                                  data-summons-date="{{ $wl->summons_date?->format('Y-m-d') }}"
                                  data-summons-time="{{ $wl->summons_time }}"
                                  data-summons-location="{{ $wl->summons_location }}"
                                  data-reason="{{ $wl->reason }}"
                                  data-status="{{ $wl->status }}">
                            <i class="fa-solid fa-pen"></i><span>Edit</span>
                          </button>
                          <form action="{{ route('teacher.warnings.toggle', $wl->id) }}" method="POST">
                            @csrf @method('PATCH')
                            <button type="submit" class="v-btn v-btn-outline v-btn-sm" title="{{ $wl->status === 'active' ? 'Tandai Selesai' : 'Aktifkan Kembali' }}">
                              <i class="fa-solid {{ $wl->status === 'active' ? 'fa-check' : 'fa-rotate-left' }}"></i>
                            </button>
                          </form>
                          <form action="{{ route('teacher.warnings.destroy', $wl->id) }}" method="POST" onsubmit="return confirm('Hapus {{ $wl->type_label }} untuk {{ addslashes($wl->student?->full_name ?? 'siswa ini') }}?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm" title="Hapus SP">
                              <i class="fa-solid fa-trash"></i>
                            </button>
                          </form>
                        </div>
                      @else
                        <span style="color:#94a3b8;font-size:0.78rem;font-weight:600;">Hanya Lihat</span>
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="v-pagination-wrap">
            <div class="v-pagination-info">Menampilkan {{ $warningLetters->firstItem() }}–{{ $warningLetters->lastItem() }} dari {{ $warningLetters->total() }} SP</div>
            <div class="v-pagination-links">{{ $warningLetters->links() }}</div>
          </div>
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

<!-- Modal Terbitkan / Edit SP -->
<div class="v-modal-backdrop" id="spFormModal" role="dialog" aria-modal="true" aria-labelledby="spModalTitle">
  <div class="v-modal-dialog" style="max-width:620px;">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="spModalTitle"><i class="fa-solid fa-file-circle-exclamation"></i><span>Terbitkan Surat Peringatan (SP)</span></h2>
      <button type="button" class="v-modal-close" data-close-sp>&times;</button>
    </div>
    <form id="spForm" action="{{ route('teacher.warnings.store') }}" method="POST" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="_method" id="spFormMethod" value="POST">
      <div class="v-modal-body">
        <!-- Autocomplete Siswa -->
        <div class="v-field v-combobox" id="spStudentCombobox">
          <label for="spStudentInput" class="v-label">Pilih Siswa <span style="color:#b91c1c;">*</span></label>
          <input type="hidden" id="spStudentId" name="student_id" value="{{ old('student_id') }}">
          <div class="v-combobox-input-wrap">
            <i class="fa-solid fa-magnifying-glass v-combobox-icon" aria-hidden="true"></i>
            <input type="text" id="spStudentInput" class="v-input v-combobox-input" placeholder="Ketik nama siswa, NIS, atau kelas..." autocomplete="off">
            <button type="button" class="v-combobox-clear" id="btnClearSpStudent" hidden aria-label="Hapus pilihan">&times;</button>
          </div>
          <ul class="v-combobox-dropdown" id="spStudentDropdown" hidden></ul>
          <span class="v-search-hint" id="spStudentHint">Ketik untuk mencari siswa aktif (menampilkan riwayat terlambat &amp; poin pelanggaran).</span>
        </div>

        <div class="sp-form-grid-2">
          <div class="v-field">
            <label for="spTypeInput" class="v-label">Jenis SP <span style="color:#b91c1c;">*</span></label>
            <select id="spTypeInput" name="sp_type" class="v-select" required>
              @foreach($allowedSpTypes as $code => $label)
                <option value="{{ $code }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-field">
            <label for="spLetterNumber" class="v-label">Nomor Surat (Opsional)</label>
            <input type="text" id="spLetterNumber" name="letter_number" class="v-input" placeholder="Contoh: 421/015/SP/2026">
          </div>
        </div>

        <div class="sp-form-grid-2">
          <div class="v-field">
            <label for="spIssuedDate" class="v-label">Tanggal Penerbitan SP <span style="color:#b91c1c;">*</span></label>
            <input type="date" id="spIssuedDate" name="issued_date" class="v-input" value="{{ old('issued_date', now('Asia/Jakarta')->toDateString()) }}" required>
          </div>
          <div class="v-field">
            <label for="spSummonsDate" class="v-label">Tanggal Pemanggilan (Warning)</label>
            <input type="date" id="spSummonsDate" name="summons_date" class="v-input" value="{{ old('summons_date') }}">
          </div>
        </div>

        <div class="sp-form-grid-2">
          <div class="v-field">
            <label for="spSummonsTime" class="v-label">Jam Pemanggilan (Opsional)</label>
            <input type="text" id="spSummonsTime" name="summons_time" class="v-input" placeholder="Contoh: 09:00 WIB">
          </div>
          <div class="v-field">
            <label for="spSummonsLocation" class="v-label">Lokasi Pemanggilan (Opsional)</label>
            <input type="text" id="spSummonsLocation" name="summons_location" class="v-input" placeholder="Contoh: Ruang BK / Kesiswaan">
          </div>
        </div>

        <div class="v-field">
          <label for="spReason" class="v-label">Keterangan / Alasan SP <span style="color:#b91c1c;">*</span></label>
          <textarea id="spReason" name="reason" class="v-textarea" rows="3" placeholder="Contoh: Terlambat masuk sekolah lebih dari 3 kali. Mohon kehadiran orang tua/wali sesuai tanggal pemanggilan." required></textarea>
        </div>

        <div class="v-field">
          <label for="spEvidenceFile" class="v-label">Upload Bukti Surat Peringatan (PDF/JPG/PNG/WEBP, Maks 5 MB)</label>
          <input type="file" id="spEvidenceFile" name="evidence_file" class="v-input" accept=".pdf,.jpg,.jpeg,.png,.webp">
          <span class="v-search-hint" id="spEvidenceHint">Opsional saat draft, disarankan unggah scan/foto surat SP atau rekap bukti keterlambatan.</span>
        </div>

        <div class="v-field" id="spStatusGroup" hidden>
          <label for="spStatusSelect" class="v-label">Status SP</label>
          <select id="spStatusSelect" name="status" class="v-select">
            <option value="active">Aktif (Warning Tampil di Dashboard Siswa &amp; Orang Tua)</option>
            <option value="resolved">Selesai (Sudah Ditindaklanjuti)</option>
          </select>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close-sp>Batal</button>
        <button type="submit" class="v-btn v-btn-primary" id="btnSubmitSp"><i class="fa-solid fa-floppy-disk"></i><span>Simpan SP</span></button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const students = @json($studentOptions);
  const storeUrl = @json(route('teacher.warnings.store'));
  const baseUrl = @json(url('/dashboard-guru/sp'));
  const defaultDate = @json(now('Asia/Jakarta')->toDateString());

  const modal = document.getElementById('spFormModal');
  const form = document.getElementById('spForm');
  const methodInput = document.getElementById('spFormMethod');
  const titleSpan = document.querySelector('#spModalTitle span');
  const studentIdInput = document.getElementById('spStudentId');
  const studentInput = document.getElementById('spStudentInput');
  const studentClear = document.getElementById('btnClearSpStudent');
  const studentDropdown = document.getElementById('spStudentDropdown');
  const studentHint = document.getElementById('spStudentHint');
  const combobox = document.getElementById('spStudentCombobox');
  const statusGroup = document.getElementById('spStatusGroup');
  const evidenceHint = document.getElementById('spEvidenceHint');

  const closeModal = () => { modal.classList.remove('is-open'); studentDropdown.hidden = true; };
  modal.querySelectorAll('[data-close-sp]').forEach(b => b.addEventListener('click', closeModal));
  modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });

  function selectStudent(st) {
    if (!st) {
      studentIdInput.value = '';
      studentInput.value = '';
      studentClear.hidden = true;
      studentHint.textContent = 'Ketik untuk mencari siswa aktif (menampilkan riwayat terlambat & poin pelanggaran).';
      return;
    }
    studentIdInput.value = st.id;
    studentInput.value = `${st.nis} — ${st.full_name} (${st.class_name})`;
    studentClear.hidden = false;
    studentDropdown.hidden = true;
    studentHint.textContent = `Terpilih: ${st.full_name} • Alpa: ${st.alpa_count || 0}x • Terlambat: ${st.late_count || 0}x • Poin Pelanggaran: ${st.total_points}`;
  }

  function renderDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const list = students.filter(s => {
      if (!q) return true;
      return (`${s.nis} ${s.full_name} ${s.class_name}`).toLowerCase().includes(q);
    }).slice(0, 25);

    studentDropdown.innerHTML = '';
    if (list.length === 0) {
      const li = document.createElement('li');
      li.className = 'v-combobox-empty';
      li.textContent = 'Siswa tidak ditemukan.';
      studentDropdown.appendChild(li);
    } else {
      list.forEach(st => {
        const li = document.createElement('li');
        li.className = 'v-combobox-option';
        li.textContent = `${st.nis} — ${st.full_name} (${st.class_name}) • Alpa ${st.alpa_count || 0}x • Terlambat ${st.late_count || 0}x`;
        li.addEventListener('mousedown', e => {
          e.preventDefault();
          selectStudent(st);
        });
        studentDropdown.appendChild(li);
      });
    }
    studentDropdown.hidden = false;
  }

  studentInput.addEventListener('focus', () => {
    if (!studentInput.readOnly) renderDropdown(studentIdInput.value ? '' : studentInput.value);
  });
  studentInput.addEventListener('input', () => {
    if (studentInput.readOnly) return;
    studentIdInput.value = '';
    studentClear.hidden = studentInput.value.length === 0;
    renderDropdown(studentInput.value);
  });
  studentClear.addEventListener('click', () => { selectStudent(null); renderDropdown(''); studentInput.focus(); });
  document.addEventListener('click', e => { if (!combobox.contains(e.target)) studentDropdown.hidden = true; });

  const defaultSpType = @json(array_key_first($allowedSpTypes) ?? 'sp_wali_kelas');

  function openCreateModal(prefillStudent, prefillReason) {
    form.action = storeUrl;
    methodInput.value = 'POST';
    titleSpan.textContent = 'Terbitkan Surat Peringatan (SP)';
    studentInput.readOnly = false;
    selectStudent(prefillStudent || null);
    document.getElementById('spTypeInput').value = defaultSpType;
    document.getElementById('spLetterNumber').value = '';
    document.getElementById('spIssuedDate').value = defaultDate;
    document.getElementById('spSummonsDate').value = '';
    document.getElementById('spSummonsTime').value = '';
    document.getElementById('spSummonsLocation').value = '';
    document.getElementById('spReason').value = prefillReason || '';
    document.getElementById('spEvidenceFile').value = '';
    evidenceHint.textContent = 'Opsional saat draft, disarankan unggah scan/foto surat SP atau rekap bukti keterlambatan.';
    statusGroup.hidden = true;
    modal.classList.add('is-open');
  }

  document.getElementById('btnOpenCreateSp')?.addEventListener('click', () => openCreateModal(null, ''));

  document.querySelectorAll('.btn-quick-sp-alpa').forEach(btn => btn.addEventListener('click', () => {
    const sid = Number(btn.dataset.studentId);
    const alpaCount = Number(btn.dataset.alpaCount || 0);
    const st = students.find(s => Number(s.id) === sid) || null;
    openCreateModal(st, `Tidak hadir tanpa keterangan (Alpa) sebanyak ${alpaCount} kali (mencapai batas 3 kali). Dimohon kehadiran orang tua/wali sesuai tanggal pemanggilan.`);
  }));

  document.querySelectorAll('.btn-quick-sp-late').forEach(btn => btn.addEventListener('click', () => {
    const sid = Number(btn.dataset.studentId);
    const lateCount = Number(btn.dataset.lateCount || 0);
    const st = students.find(s => Number(s.id) === sid) || null;
    openCreateModal(st, `Terlambat masuk sekolah sebanyak ${lateCount} kali (melebihi batas 3 kali). Dimohon kehadiran orang tua/wali sesuai tanggal pemanggilan.`);
  }));

  document.querySelectorAll('.btn-edit-sp').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    form.action = baseUrl + '/' + d.id;
    methodInput.value = 'PUT';
    titleSpan.textContent = 'Edit Surat Peringatan (SP)';
    studentIdInput.value = 'keep';
    studentInput.value = d.studentLabel || '';
    studentInput.readOnly = true;
    studentClear.hidden = true;
    studentHint.textContent = 'Siswa penerima SP tidak dapat diubah saat mengedit.';
    document.getElementById('spTypeInput').value = d.spType || 'sp_wali_kelas';
    document.getElementById('spLetterNumber').value = d.letterNumber || '';
    document.getElementById('spIssuedDate').value = d.issuedDate || defaultDate;
    document.getElementById('spSummonsDate').value = d.summonsDate || '';
    document.getElementById('spSummonsTime').value = d.summonsTime || '';
    document.getElementById('spSummonsLocation').value = d.summonsLocation || '';
    document.getElementById('spReason').value = d.reason || '';
    document.getElementById('spEvidenceFile').value = '';
    document.getElementById('spStatusSelect').value = d.status || 'active';
    evidenceHint.textContent = 'Biarkan kosong jika tidak ingin mengganti file bukti sebelumnya.';
    statusGroup.hidden = false;
    modal.classList.add('is-open');
  }));

  form.addEventListener('submit', e => {
    if (methodInput.value === 'POST' && !studentIdInput.value) {
      e.preventDefault();
      studentHint.textContent = 'Silakan pilih siswa dari daftar pencarian terlebih dahulu.';
      renderDropdown(studentInput.value);
      studentInput.focus();
    }
  });
});
</script>
@endpush
