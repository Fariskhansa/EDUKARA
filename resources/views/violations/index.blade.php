@extends('layouts.app')

@section('title', 'Data Pelanggaran Siswa — EDUKARA ' . $schoolName)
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
            <strong>Periksa Kembali Input Anda:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      <!-- Page Header -->
      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
            Halaman 1 &bull; Pencatatan Pelanggaran
          </span>
          <h1 class="v-page-title">Data Pelanggaran Siswa</h1>
          <p class="v-page-subtitle">Kelola pencatatan pelanggaran disiplin siswa, pantau akumulasi poin, dan periksa detail kronologi.</p>
        </div>

        @if($canCreate)
          <div class="v-head-actions">
            <button type="button" class="v-btn v-btn-primary" id="btnOpenCreateViolation">
              <i class="fa-solid fa-plus" aria-hidden="true"></i>
              <span>Catat Pelanggaran</span>
            </button>
          </div>
        @endif
      </div>

      <!-- Ringkasan Cepat Filter Aktif -->
      <section class="v-stat-grid" aria-label="Ringkasan Data Pelanggaran">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true">
            <i class="fa-solid fa-file-circle-exclamation"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Catatan Pelanggaran</span>
            <span class="v-stat-value">{{ number_format($summary['total_violations']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true">
            <i class="fa-solid fa-burst"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Akumulasi Poin</span>
            <span class="v-stat-value">{{ number_format($summary['total_points']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true">
            <i class="fa-solid fa-users"></i>
          </div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Siswa Tercatat</span>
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

      <!-- Filter & Pencarian -->
      <section class="v-card" aria-label="Filter Data Pelanggaran">
        <form action="{{ route('violations.index') }}" method="GET" class="v-filter-grid">
          <div class="v-field">
            <label for="searchFilter" class="v-label">Cari Siswa / Jenis / Keterangan</label>
            <input type="search"
                   id="searchFilter"
                   name="search"
                   class="v-input"
                   value="{{ $filters['search'] }}"
                   placeholder="NIS, nama siswa, atau jenis pelanggaran...">
          </div>

          <div class="v-field">
            <label for="startDateFilter" class="v-label">Tanggal Awal</label>
            <input type="date"
                   id="startDateFilter"
                   name="start_date"
                   class="v-input"
                   value="{{ $filters['start_date'] }}">
          </div>

          <div class="v-field">
            <label for="endDateFilter" class="v-label">Tanggal Akhir</label>
            <input type="date"
                   id="endDateFilter"
                   name="end_date"
                   class="v-input"
                   value="{{ $filters['end_date'] }}">
          </div>

          <div class="v-field">
            <label for="classFilter" class="v-label">Kelas</label>
            <select id="classFilter" name="class_id" class="v-select">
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
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <span>Terapkan</span>
            </button>
            @if($filters['search'] || $filters['start_date'] || $filters['end_date'] || $filters['class_id'])
              <a href="{{ route('violations.index') }}" class="v-btn v-btn-outline" title="Reset Filter">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
              </a>
            @endif
          </div>
        </form>
      </section>

      <!-- Tabel Data Pelanggaran -->
      <section class="v-card" aria-label="Daftar Catatan Pelanggaran Siswa">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-table-list" aria-hidden="true"></i>
              Daftar Catatan Pelanggaran
            </h2>
            <p class="v-card-desc">Menampilkan catatan pelanggaran aktif beserta akumulasi poin terkini setiap siswa.</p>
          </div>
        </div>

        @if($violations->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-folder-open"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Data Pelanggaran</h3>
            <p class="v-empty-text">
              Tidak ditemukan catatan pelanggaran yang sesuai dengan kriteria pencarian atau rentang filter saat ini.
            </p>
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
                    $rowNo = $violations->firstItem() + $idx;
                    $studentAccumulated = (int) ($studentPointsMap[$item->student_id]['total_points'] ?? $item->points);
                    $badgeClass = $item->points >= 40 ? 'v-badge--berat' : ($item->points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
                    $occurredDate = $item->occurred_at?->timezone('Asia/Jakarta')->format('Y-m-d') ?? '';
                    $occurredDisplay = $item->occurred_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB';
                  @endphp
                  <tr>
                    <td>{{ $rowNo }}</td>
                    <td style="white-space:nowrap;">{{ $item->occurred_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                    <td>
                      <span class="v-student-name">{{ $item->student?->full_name ?? '-' }}</span>
                      <span class="v-student-nis">NIS: {{ $item->student?->nis ?? '-' }}</span>
                    </td>
                    <td>
                      <span class="v-badge v-badge--class">{{ $item->schoolClass?->name ?? '-' }}</span>
                    </td>
                    <td>
                      <strong>{{ $item->category?->name ?? '-' }}</strong>
                      @if($item->description)
                        <div style="font-size:0.78rem;color:#475569;margin-top:2px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"
                             title="{{ $item->description }}">
                          {{ $item->description }}
                        </div>
                      @endif
                    </td>
                    <td>
                      <span class="v-badge {{ $badgeClass }}">+{{ $item->points }} Poin</span>
                    </td>
                    <td>
                      <strong>{{ $studentAccumulated }} Poin</strong>
                    </td>
                    <td>{{ $item->reporter_display_name }}</td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button"
                                class="v-btn v-btn-outline v-btn-sm btn-view-detail"
                                data-student="{{ $item->student?->full_name ?? '-' }}"
                                data-nis="{{ $item->student?->nis ?? '-' }}"
                                data-class="{{ $item->schoolClass?->name ?? '-' }}"
                                data-category="{{ $item->category?->name ?? '-' }}"
                                data-points="{{ $item->points }}"
                                data-total-points="{{ $studentAccumulated }}"
                                data-occurred="{{ $occurredDisplay }}"
                                data-description="{{ $item->description ?? '-' }}"
                                data-reporter="{{ $item->reporter_display_name }}">
                          <i class="fa-solid fa-eye" aria-hidden="true"></i>
                          <span>Detail</span>
                        </button>

                        @if($canCreate)
                          <button type="button"
                                  class="v-btn v-btn-warning-outline v-btn-sm btn-edit-violation"
                                  data-id="{{ $item->id }}"
                                  data-student-id="{{ $item->student_id }}"
                                  data-category-id="{{ $item->violation_category_id }}"
                                  data-occurred-date="{{ $occurredDate }}"
                                  data-description="{{ $item->description }}">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                            <span>Edit</span>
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
            <div class="v-pagination-links">
              {{ $violations->links() }}
            </div>
          </div>
        @endif
      </section>

    </div>
  </main>
</div>

@if($canCreate)
<!-- ============ MODAL PENCATATAN / EDIT PELANGGARAN ============ -->
<div class="v-modal-backdrop" id="violationFormModal" role="dialog" aria-modal="true" aria-labelledby="violationModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="violationModalTitle">
        <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
        <span>Catat Pelanggaran Siswa</span>
      </h2>
      <button type="button" class="v-modal-close" id="btnCloseFormModal" aria-label="Tutup dialog">&times;</button>
    </div>

    <form id="violationForm" action="{{ route('violations.store') }}" method="POST">
      @csrf
      <input type="hidden" name="_method" id="violationFormMethod" value="POST">

      <div class="v-modal-body">
        <!-- Live Autocomplete Pencarian & Pilih Siswa -->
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

        <!-- Info Otomatis Siswa & Bobot Poin (Read-Only) -->
        <div class="v-readonly-grid">
          <div class="v-readonly-box">
            <span class="v-readonly-label">NIS Siswa</span>
            <span class="v-readonly-val" id="infoStudentNis">-</span>
          </div>
          <div class="v-readonly-box">
            <span class="v-readonly-label">Kelas Siswa</span>
            <span class="v-readonly-val" id="infoStudentClass">-</span>
          </div>
          <div class="v-readonly-box v-readonly-box--points">
            <span class="v-readonly-label">Bobot Poin Pelanggaran</span>
            <span class="v-readonly-val" id="infoCategoryPoints">0 Poin</span>
          </div>
        </div>

        <div style="font-size:0.78rem;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px 12px;">
          Akumulasi poin siswa sebelum catatan ini: <strong id="infoStudentAccumulated">0 Poin</strong>
        </div>

        <!-- Jenis Pelanggaran -->
        <div class="v-field">
          <label for="categorySelect" class="v-label">Jenis Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <select id="categorySelect" name="violation_category_id" class="v-select" required>
            <option value="" data-points="0">-- Pilih Jenis Pelanggaran Resmi --</option>
            @foreach($activeCategories as $cat)
              <option value="{{ $cat->id }}"
                      data-points="{{ $cat->default_points }}"
                      @selected((string) old('violation_category_id') === (string) $cat->id)>
                {{ $cat->name }} (+{{ $cat->default_points }} Poin)
              </option>
            @endforeach
          </select>
          <span class="v-search-hint">Bobot poin diambil otomatis dari ketentuan resmi sekolah dan tidak dapat diubah manual.</span>
        </div>

        <!-- Tanggal Pelanggaran -->
        <div class="v-field">
          <label for="occurredAtInput" class="v-label">Tanggal Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <input type="date"
                 id="occurredAtInput"
                 name="occurred_at"
                 class="v-input"
                 value="{{ old('occurred_at', now('Asia/Jakarta')->format('Y-m-d')) }}"
                 required>
        </div>

        <!-- Keterangan -->
        <div class="v-field">
          <label for="descriptionInput" class="v-label">Keterangan Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <textarea id="descriptionInput"
                    name="description"
                    rows="3"
                    class="v-textarea"
                    placeholder="Jelaskan kronologi singkat, lokasi, atau konteks pelanggaran..."
                    required>{{ old('description') }}</textarea>
        </div>
      </div>

      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" id="btnCancelFormModal">Batal</button>
        <button type="submit" class="v-btn v-btn-primary" id="btnSubmitViolation">
          <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
          <span id="btnSubmitViolationText">Simpan</span>
        </button>
      </div>
    </form>
  </div>
</div>
@endif

<!-- ============ MODAL DETAIL PELANGGARAN ============ -->
<div class="v-modal-backdrop {{ $detailViolation ? 'is-open' : '' }}" id="violationDetailModal" role="dialog" aria-modal="true" aria-labelledby="detailModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="detailModalTitle">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <span>Detail Catatan Pelanggaran</span>
      </h2>
      <button type="button" class="v-modal-close" id="btnCloseDetailModal" aria-label="Tutup detail">&times;</button>
    </div>
    <div class="v-modal-body">
      <div class="v-detail-list">
        <div class="v-detail-item">
          <span class="v-readonly-label">Nama Siswa</span>
          <span class="v-readonly-val" id="detStudentName">{{ $detailViolation?->student?->full_name ?? '-' }}</span>
        </div>
        <div class="v-detail-item">
          <span class="v-readonly-label">NIS &amp; Kelas</span>
          <span class="v-readonly-val" id="detNisClass">
            {{ $detailViolation ? (($detailViolation->student?->nis ?? '-') . ' • ' . ($detailViolation->schoolClass?->name ?? '-')) : '-' }}
          </span>
        </div>
        <div class="v-detail-item">
          <span class="v-readonly-label">Tanggal Kejadian</span>
          <span class="v-readonly-val" id="detOccurred">
            {{ $detailViolation?->occurred_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') ?? '-' }}
          </span>
        </div>
        <div class="v-detail-item">
          <span class="v-readonly-label">Guru Pencatat</span>
          <span class="v-readonly-val" id="detReporter">{{ $detailViolation?->reporter_display_name ?? '-' }}</span>
        </div>
        <div class="v-detail-item">
          <span class="v-readonly-label">Jenis Pelanggaran</span>
          <span class="v-readonly-val" id="detCategory">{{ $detailViolation?->category?->name ?? '-' }}</span>
        </div>
        <div class="v-detail-item v-readonly-box--points">
          <span class="v-readonly-label">Bobot Poin / Total Akumulasi</span>
          <span class="v-readonly-val" id="detPoints">
            @if($detailViolation)
              +{{ $detailViolation->points }} Poin (Total: {{ $studentPointsMap[$detailViolation->student_id]['total_points'] ?? $detailViolation->points }} Poin)
            @else
              -
            @endif
          </span>
        </div>
        <div class="v-detail-item v-detail-item--full">
          <span class="v-readonly-label">Keterangan</span>
          <p id="detDescription" style="margin:4px 0 0 0;font-size:0.9rem;color:#0f172a;line-height:1.5;">
            {{ $detailViolation?->description ?? '-' }}
          </p>
        </div>
      </div>
    </div>
    <div class="v-modal-footer">
      <button type="button" class="v-btn v-btn-navy" id="btnCloseDetailFooter">Tutup</button>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const formModal = document.getElementById('violationFormModal');
  const detailModal = document.getElementById('violationDetailModal');
  const studentOptionsData = @json($studentOptions);
  const allCategoriesData = @json($allCategories);

  // --- Detail Modal Logic ---
  function closeDetailModal() {
    if (detailModal) detailModal.classList.remove('is-open');
  }
  document.getElementById('btnCloseDetailModal')?.addEventListener('click', closeDetailModal);
  document.getElementById('btnCloseDetailFooter')?.addEventListener('click', closeDetailModal);
  detailModal?.addEventListener('click', function (e) {
    if (e.target === detailModal) closeDetailModal();
  });

  document.querySelectorAll('.btn-view-detail').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('detStudentName').textContent = btn.dataset.student || '-';
      document.getElementById('detNisClass').textContent = (btn.dataset.nis || '-') + ' • ' + (btn.dataset.class || '-');
      document.getElementById('detOccurred').textContent = btn.dataset.occurred || '-';
      document.getElementById('detReporter').textContent = btn.dataset.reporter || '-';
      document.getElementById('detCategory').textContent = btn.dataset.category || '-';
      document.getElementById('detPoints').textContent = '+' + (btn.dataset.points || '0') + ' Poin (Total: ' + (btn.dataset.totalPoints || '0') + ' Poin)';
      document.getElementById('detDescription').textContent = btn.dataset.description || '-';
      detailModal.classList.add('is-open');
    });
  });

  if (!formModal) return;

  const form = document.getElementById('violationForm');
  const methodInput = document.getElementById('violationFormMethod');
  const modalTitleText = document.querySelector('#violationModalTitle span');
  const combobox = document.getElementById('studentCombobox');
  const cbInput = document.getElementById('studentComboboxInput');
  const cbList = document.getElementById('studentComboboxList');
  const cbClear = document.getElementById('btnClearStudent');
  const studentIdInput = document.getElementById('studentIdInput');
  const studentMatchHint = document.getElementById('studentMatchHint');
  const categorySelect = document.getElementById('categorySelect');
  const occurredAtInput = document.getElementById('occurredAtInput');
  const descriptionInput = document.getElementById('descriptionInput');
  const infoNis = document.getElementById('infoStudentNis');
  const infoClass = document.getElementById('infoStudentClass');
  const infoPoints = document.getElementById('infoCategoryPoints');
  const infoAcc = document.getElementById('infoStudentAccumulated');
  const submitBtn = document.getElementById('btnSubmitViolation');
  const submitText = document.getElementById('btnSubmitViolationText');

  const storeUrl = @json(route('violations.store'));
  const updateBaseUrl = @json(url('/pelanggaran'));
  const defaultDate = @json(now('Asia/Jakarta')->format('Y-m-d'));

  let filteredStudents = [];
  let activeIndex = -1;
  let selectedDisplayText = '';

  function formatStudentLabel(st) {
    return st.nis + ' — ' + st.full_name + ' (' + st.class_name + ')';
  }

  function setStudentInfo(st) {
    if (st) {
      infoNis.textContent = st.nis || '-';
      infoClass.textContent = st.class_name || '-';
      infoAcc.textContent = (st.total_points || '0') + ' Poin';
    } else {
      infoNis.textContent = '-';
      infoClass.textContent = '-';
      infoAcc.textContent = '0 Poin';
    }
  }

  function clearValidationError() {
    cbInput.classList.remove('is-invalid');
    studentMatchHint.classList.remove('is-error');
  }

  function closeDropdown() {
    cbList.hidden = true;
    cbInput.setAttribute('aria-expanded', 'false');
    activeIndex = -1;
  }

  function updateActiveHighlight(scrollIntoView) {
    const items = cbList.querySelectorAll('.v-combobox-option');
    items.forEach(function (el, idx) {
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
      studentMatchHint.textContent = 'Total ' + studentOptionsData.length + ' siswa aktif tersedia. Ketik untuk mencari.';
      return;
    }
    studentIdInput.value = st.id;
    selectedDisplayText = formatStudentLabel(st);
    cbInput.value = selectedDisplayText;
    cbClear.hidden = false;
    setStudentInfo(st);
    clearValidationError();
    studentMatchHint.textContent = 'Siswa dipilih: ' + st.full_name + ' (' + st.nis + ' • ' + st.class_name + ')';
    closeDropdown();
  }

  function selectStudentById(id) {
    if (!id) {
      selectStudent(null);
      return;
    }
    const found = studentOptionsData.find(function (st) {
      return String(st.id) === String(id);
    });
    selectStudent(found || null);
  }

  function renderDropdown(term, openAfter) {
    const t = (term || '').trim().toLowerCase();
    filteredStudents = studentOptionsData.filter(function (st) {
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
        ? filteredStudents.findIndex(function (st) { return String(st.id) === currentId; })
        : -1;
      activeIndex = existingIdx >= 0 ? existingIdx : 0;

      filteredStudents.forEach(function (st, idx) {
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

        opt.addEventListener('mouseenter', function () {
          activeIndex = idx;
          updateActiveHighlight(false);
        });
        opt.addEventListener('mousedown', function (e) {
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
      studentMatchHint.textContent = filteredStudents.length + ' siswa cocok dengan "' + term + '".';
    } else if (!studentIdInput.value) {
      studentMatchHint.textContent = 'Total ' + studentOptionsData.length + ' siswa aktif tersedia. Ketik untuk mencari.';
    }
  }

  function syncCategoryInfo() {
    const opt = categorySelect.options[categorySelect.selectedIndex];
    const pts = opt ? (opt.dataset.points || '0') : '0';
    infoPoints.textContent = pts + ' Poin';
  }

  function ensureCategoryOption(categoryId) {
    let exists = Array.from(categorySelect.options).some(o => String(o.value) === String(categoryId));
    if (!exists && categoryId) {
      const found = allCategoriesData.find(c => String(c.id) === String(categoryId));
      if (found) {
        const opt = document.createElement('option');
        opt.value = found.id;
        opt.dataset.points = found.default_points;
        opt.textContent = found.name + ' (+' + found.default_points + ' Poin - Nonaktif)';
        categorySelect.appendChild(opt);
      }
    }
  }

  function openCreateModal() {
    form.action = storeUrl;
    methodInput.value = 'POST';
    modalTitleText.textContent = 'Catat Pelanggaran Siswa';
    submitText.textContent = 'Simpan';
    submitBtn.disabled = false;
    selectStudent(null);
    closeDropdown();
    categorySelect.value = '';
    occurredAtInput.value = defaultDate;
    descriptionInput.value = '';
    syncCategoryInfo();
    formModal.classList.add('is-open');
    setTimeout(function () { cbInput.focus(); }, 60);
  }

  function openEditModal(btn) {
    const id = btn.dataset.id;
    form.action = updateBaseUrl + '/' + id;
    methodInput.value = 'PUT';
    modalTitleText.textContent = 'Perbarui Catatan Pelanggaran';
    submitText.textContent = 'Simpan Perubahan';
    submitBtn.disabled = false;
    selectStudentById(btn.dataset.studentId);
    closeDropdown();
    ensureCategoryOption(btn.dataset.categoryId);
    categorySelect.value = btn.dataset.categoryId || '';
    occurredAtInput.value = btn.dataset.occurredDate || defaultDate;
    descriptionInput.value = btn.dataset.description || '';
    syncCategoryInfo();
    formModal.classList.add('is-open');
  }

  function closeFormModal() {
    closeDropdown();
    formModal.classList.remove('is-open');
  }

  cbInput.addEventListener('focus', function () {
    const query = (studentIdInput.value && cbInput.value === selectedDisplayText) ? '' : cbInput.value;
    renderDropdown(query, true);
  });
  cbInput.addEventListener('input', function () {
    const val = cbInput.value;
    cbClear.hidden = val.length === 0;
    if (studentIdInput.value && val !== selectedDisplayText) {
      studentIdInput.value = '';
      selectedDisplayText = '';
      setStudentInfo(null);
    }
    renderDropdown(val, true);
  });
  cbInput.addEventListener('keydown', function (e) {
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
  cbClear.addEventListener('click', function () {
    selectStudent(null);
    renderDropdown('', true);
    cbInput.focus();
  });
  document.addEventListener('click', function (e) {
    if (!combobox.contains(e.target)) closeDropdown();
  });

  document.getElementById('btnOpenCreateViolation')?.addEventListener('click', openCreateModal);
  document.getElementById('btnCloseFormModal')?.addEventListener('click', closeFormModal);
  document.getElementById('btnCancelFormModal')?.addEventListener('click', closeFormModal);
  formModal.addEventListener('click', function (e) {
    if (e.target === formModal) closeFormModal();
  });

  document.querySelectorAll('.btn-edit-violation').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openEditModal(btn);
    });
  });

  categorySelect.addEventListener('change', syncCategoryInfo);

  form.addEventListener('submit', function (e) {
    if (!studentIdInput.value) {
      e.preventDefault();
      cbInput.classList.add('is-invalid');
      studentMatchHint.classList.add('is-error');
      studentMatchHint.textContent = 'Silakan pilih siswa dari daftar hasil pencarian.';
      renderDropdown(cbInput.value, true);
      cbInput.focus();
      return;
    }
    submitBtn.disabled = true;
    submitText.textContent = 'Menyimpan...';
  });

  // Inisialisasi awal
  selectStudentById(@json((string) old('student_id', '')));
  syncCategoryInfo();

  @if($errors->any() && (old('student_id') || old('violation_category_id') || old('description')))
    formModal.classList.add('is-open');
  @endif
});
</script>
@endpush
