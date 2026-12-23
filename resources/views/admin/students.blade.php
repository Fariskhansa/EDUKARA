@extends('layouts.app')

@section('title', 'Manajemen Data Siswa — Admin EDUKARA')
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
@endpush

@section('content')
<div class="dashboard-wrapper">
  @include('admin.partials.nav')

  <main class="dashboard-main">
    <div class="container">
      @if(session('status'))
        <div class="v-alert v-alert--success" role="status"><i class="fa-solid fa-circle-check"></i><div>{{ session('status') }}</div></div>
      @endif
      @if(session('import_warnings') && count(session('import_warnings')) > 0)
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-circle-exclamation"></i>
          <div>
            <strong>Catatan Baris yang Dilewati Saat Import:</strong>
            <ul style="margin:6px 0 0;padding-left:18px;font-size:0.82rem;">
              @foreach(array_slice(session('import_warnings'), 0, 10) as $warn)
                <li>{{ $warn }}</li>
              @endforeach
              @if(count(session('import_warnings')) > 10)
                <li><em>...dan {{ count(session('import_warnings')) - 10 }} catatan lainnya.</em></li>
              @endif
            </ul>
          </div>
        </div>
      @endif
      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><div><ul style="margin:0;padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
      @endif

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker"><i class="fa-solid fa-user-graduate"></i> Master Kesiswaan</span>
          <h1 class="v-page-title">Manajemen Data Siswa</h1>
          <p class="v-page-subtitle">Kelola data siswa secara massal melalui import Excel per kelas maupun tambah manual (login NIS tanpa password).</p>
        </div>
        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-success" id="btnImportStudent"><i class="fa-solid fa-file-excel"></i><span>Import Excel Siswa</span></button>
          <button type="button" class="v-btn v-btn-primary" id="btnAddStudent"><i class="fa-solid fa-plus"></i><span>Tambah Siswa</span></button>
        </div>
      </div>

      <section class="v-card">
        <form action="{{ route('admin.students.index') }}" method="GET" class="v-filter-grid v-filter-grid--3">
          <div class="v-field">
            <label for="stSearch" class="v-label">Cari NIS / NISN / Nama Siswa</label>
            <input type="search" id="stSearch" name="search" class="v-input" value="{{ $filters['search'] }}" placeholder="Ketik NIS atau nama siswa...">
          </div>
          <div class="v-field">
            <label for="stClass" class="v-label">Filter Kelas</label>
            <select id="stClass" name="class_id" class="v-select">
              <option value="">Semua Kelas</option>
              @foreach($classes as $c)
                <option value="{{ $c->id }}" @selected((int) $filters['class_id'] === (int) $c->id)>{{ $c->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-filter"></i><span>Terapkan</span></button>
            @if($filters['search'] || $filters['class_id'])
              <a href="{{ route('admin.students.index') }}" class="v-btn v-btn-outline">Reset</a>
            @endif
          </div>
        </form>
      </section>

      <section class="v-card">
        @if($students->isEmpty())
          <div class="v-empty-state"><div class="v-empty-icon"><i class="fa-solid fa-user-graduate"></i></div><h3 class="v-empty-title">Data Siswa Tidak Ditemukan</h3><p class="v-empty-text">Ubah pencarian atau tambahkan data siswa baru.</p></div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>NIS</th>
                  <th>Nama Siswa</th>
                  <th>Tempat, Tanggal Lahir</th>
                  <th>Jenis Kelamin</th>
                  <th>Orang Tua / Wali</th>
                  <th>Kelas</th>
                  <th>Status Akun</th>
                  <th style="width:270px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($students as $st)
                  @php
                    $activeClass = $st->enrollments->first()?->schoolClass;
                    $primaryGuardian = $st->guardians->first();
                    $guardianNames = $st->guardians->pluck('full_name')->implode(', ') ?: '-';
                    $birthDateFormatted = $st->birth_date ? $st->birth_date->locale('id')->translatedFormat('d M Y') : null;
                    $ttlText = ($st->birth_place && $birthDateFormatted)
                        ? ($st->birth_place . ', ' . $birthDateFormatted)
                        : ($st->birth_place ?: ($birthDateFormatted ?: '-'));
                  @endphp
                  <tr>
                    <td><strong>{{ $st->nis }}</strong></td>
                    <td>
                      <span class="v-student-name">{{ $st->full_name }}</span>
                      @if($st->nisn)<span class="v-student-nis">NISN: {{ $st->nisn }}</span>@endif
                    </td>
                    <td style="font-size:0.84rem;color:#334155;">{{ $ttlText }}</td>
                    <td>{{ $st->gender === 'L' ? 'Laki-laki' : 'Perempuan' }}</td>
                    <td style="font-size:0.84rem;color:#334155;">
                      @if($primaryGuardian)
                        <span class="v-student-name" style="font-size:0.84rem;">{{ $guardianNames }}</span>
                        @if($primaryGuardian->phone)<span class="v-student-nis">{{ $primaryGuardian->phone }}</span>@endif
                      @else
                        <span style="color:#94a3b8;font-size:0.8rem;">Belum terhubung</span>
                      @endif
                    </td>
                    <td><span class="v-badge v-badge--class">{{ $activeClass?->name ?? 'Belum Ditempatkan' }}</span></td>
                    <td><span class="v-badge {{ $st->status === 'aktif' ? 'v-badge--active' : 'v-badge--inactive' }}">{{ ucfirst($st->status) }}</span></td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button" class="v-btn v-btn-outline v-btn-sm btn-detail-student"
                                data-name="{{ $st->full_name }}" data-nis="{{ $st->nis }}" data-nisn="{{ $st->nisn ?: '-' }}"
                                data-ttl="{{ $ttlText }}"
                                data-gender="{{ $st->gender === 'L' ? 'Laki-laki' : 'Perempuan' }}"
                                data-class="{{ $activeClass?->name ?? '-' }}" data-status="{{ ucfirst($st->status) }}"
                                data-guardians="{{ $guardianNames }}">
                          <i class="fa-solid fa-eye"></i><span>Detail</span>
                        </button>
                        <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-student"
                                data-id="{{ $st->id }}" data-nis="{{ $st->nis }}" data-nisn="{{ $st->nisn }}"
                                data-name="{{ $st->full_name }}"
                                data-birth-place="{{ $st->birth_place }}"
                                data-birth-date="{{ $st->birth_date?->format('Y-m-d') }}"
                                data-gender="{{ $st->gender }}" data-status="{{ $st->status }}"
                                data-guardian-name="{{ $primaryGuardian?->full_name ?? '' }}"
                                data-guardian-phone="{{ $primaryGuardian?->phone ?? '' }}"
                                data-guardian-rel="{{ $primaryGuardian?->pivot?->relationship ?? 'wali' }}">
                          <i class="fa-solid fa-pen"></i><span>Edit</span>
                        </button>
                        <button type="button" class="v-btn v-btn-outline v-btn-sm btn-class-student"
                                data-id="{{ $st->id }}" data-name="{{ $st->full_name }}" data-class-id="{{ $activeClass?->id ?? '' }}">
                          <i class="fa-solid fa-school"></i><span>Kelas</span>
                        </button>
                        <form action="{{ route('admin.students.destroy', $st->id) }}" method="POST" onsubmit="return confirm('Hapus data siswa {{ addslashes($st->full_name) }} ({{ $st->nis }})?');">
                          @csrf @method('DELETE')
                          <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm" title="Hapus Siswa"><i class="fa-solid fa-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="v-pagination-wrap">
            <div class="v-pagination-info">Menampilkan {{ $students->firstItem() }}–{{ $students->lastItem() }} dari {{ $students->total() }} siswa</div>
            <div class="v-pagination-links">{{ $students->links() }}</div>
          </div>
        @endif
      </section>
    </div>
  </main>
</div>

<!-- Modal Import Excel Data Siswa Per Kelas -->
<div class="v-modal-backdrop" id="importStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-file-excel"></i><span>Import Data Siswa per Kelas</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.students.import') }}" method="POST" enctype="multipart/form-data">
      @csrf
      <div class="v-modal-body">
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;font-size:0.82rem;color:#14532d;line-height:1.5;">
          <strong>Panduan Import Excel:</strong>
          <ul style="margin:6px 0 8px;padding-left:18px;">
            <li>Pilih kelas tujuan, unduh template Excel, lalu minta kelas mengisi data siswa (<strong>NIS, Nama Lengkap, Jenis Kelamin, Tempat Lahir, Tanggal Lahir, Kelas, Nama Orang Tua / Wali, No. HP Orang Tua</strong>).</li>
            <li>Nama Orang Tua yang diisi akan <strong>otomatis masuk ke Manajemen Orang Tua</strong> dan langsung terhubung ke siswa terkait (akun kakak-adik dengan nama &amp; nomor HP sama otomatis digabung).</li>
            <li>Mendukung file <code>.xlsx</code> maupun <code>.csv</code> (kolom <em>Tempat, Tanggal Lahir</em> digabung maupun terpisah).</li>
            <li>Jika NIS sudah terdaftar di sistem, data siswa akan <strong>diperbarui otomatis</strong> tanpa membuat duplikat.</li>
          </ul>
          <a href="{{ route('admin.students.import-template') }}" id="btnDownloadStudentTemplate" class="v-btn v-btn-outline v-btn-sm" style="background:#ffffff;color:#15803d;border-color:#86efac;">
            <i class="fa-solid fa-download"></i><span>Unduh Template Excel (.xlsx)</span>
          </a>
        </div>

        <div class="v-field">
          <label for="impClassId" class="v-label">Pilih Kelas Tujuan *</label>
          <select id="impClassId" name="class_id" class="v-select" required>
            @if($classes->isEmpty())
              <option value="">-- Belum ada kelas aktif (buat kelas dulu di menu Kelas) --</option>
            @else
              @foreach($classes as $c)
                <option value="{{ $c->id }}" @selected((int) $filters['class_id'] === (int) $c->id)>{{ $c->name }}</option>
              @endforeach
            @endif
          </select>
        </div>

        <div class="v-field">
          <label for="impExcelFile" class="v-label">File Excel / CSV Data Siswa *</label>
          <input type="file" id="impExcelFile" name="excel_file" class="v-input" accept=".xlsx,.csv" required>
          <span class="v-search-hint">Format: .xlsx atau .csv (maksimal 5 MB).</span>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close>Batal</button>
        <button type="submit" class="v-btn v-btn-success" @disabled($classes->isEmpty())><i class="fa-solid fa-upload"></i><span>Mulai Import Siswa</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tambah Siswa -->
<div class="v-modal-backdrop" id="addStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-plus"></i><span>Tambah Siswa Baru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.students.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">NIS (Identitas Login Tanpa Password) *</label><input type="text" name="nis" class="v-input" required></div>
        <div class="v-field"><label class="v-label">NISN</label><input type="text" name="nisn" class="v-input"></div>
        <div class="v-field"><label class="v-label">Nama Lengkap Siswa *</label><input type="text" name="full_name" class="v-input" required></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="v-field"><label class="v-label">Tempat Lahir</label><input type="text" name="birth_place" class="v-input" placeholder="Contoh: Sumedang"></div>
          <div class="v-field"><label class="v-label">Tanggal Lahir</label><input type="date" name="birth_date" class="v-input"></div>
        </div>
        <div class="v-field"><label class="v-label">Jenis Kelamin *</label><select name="gender" class="v-select" required><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
        <div class="v-field">
          <label class="v-label">Penempatan Kelas</label>
          <select name="class_id" class="v-select">
            <option value="">-- Belum Ditempatkan --</option>
            @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
          </select>
        </div>
        <div style="border-top:1px solid #e2e8f0;padding-top:12px;margin-top:4px;display:flex;flex-direction:column;gap:10px;">
          <div class="v-field">
            <label class="v-label">Nama Orang Tua / Wali (Opsional)</label>
            <input type="text" name="guardian_name" class="v-input" placeholder="Contoh: Bapak Hendra Fauzi">
            <span class="v-search-hint">Jika diisi, otomatis masuk ke Manajemen Orang Tua dan langsung terhubung ke siswa ini.</span>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="v-field"><label class="v-label">No. HP Orang Tua (Opsional)</label><input type="text" name="guardian_phone" class="v-input" placeholder="0812xxxxxxxx"></div>
            <div class="v-field"><label class="v-label">Hubungan</label><select name="guardian_relationship" class="v-select"><option value="wali" selected>Wali</option><option value="ayah">Ayah</option><option value="ibu">Ibu</option><option value="lainnya">Lainnya</option></select></div>
          </div>
        </div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit Siswa -->
<div class="v-modal-backdrop" id="editStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-pen"></i><span>Edit Data Siswa</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="editStudentForm" method="POST">
      @csrf @method('PUT')
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">NIS *</label><input type="text" id="esNis" name="nis" class="v-input" required></div>
        <div class="v-field"><label class="v-label">NISN</label><input type="text" id="esNisn" name="nisn" class="v-input"></div>
        <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" id="esName" name="full_name" class="v-input" required></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="v-field"><label class="v-label">Tempat Lahir</label><input type="text" id="esBirthPlace" name="birth_place" class="v-input"></div>
          <div class="v-field"><label class="v-label">Tanggal Lahir</label><input type="date" id="esBirthDate" name="birth_date" class="v-input"></div>
        </div>
        <div class="v-field"><label class="v-label">Jenis Kelamin *</label><select id="esGender" name="gender" class="v-select"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
        <div class="v-field"><label class="v-label">Status Kesiswaan *</label><select id="esStatus" name="status" class="v-select"><option value="aktif">Aktif</option><option value="lulus">Lulus</option><option value="pindah">Pindah</option><option value="nonaktif">Nonaktif</option></select></div>
        <div style="border-top:1px solid #e2e8f0;padding-top:12px;margin-top:4px;display:flex;flex-direction:column;gap:10px;">
          <div class="v-field">
            <label class="v-label">Nama Orang Tua / Wali (Opsional)</label>
            <input type="text" id="esGuardianName" name="guardian_name" class="v-input" placeholder="Contoh: Bapak Hendra Fauzi">
            <span class="v-search-hint">Jika diisi, otomatis masuk ke Manajemen Orang Tua dan langsung terhubung ke siswa ini.</span>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="v-field"><label class="v-label">No. HP Orang Tua (Opsional)</label><input type="text" id="esGuardianPhone" name="guardian_phone" class="v-input" placeholder="0812xxxxxxxx"></div>
            <div class="v-field"><label class="v-label">Hubungan</label><select id="esGuardianRel" name="guardian_relationship" class="v-select"><option value="wali">Wali</option><option value="ayah">Ayah</option><option value="ibu">Ibu</option><option value="lainnya">Lainnya</option></select></div>
          </div>
        </div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Atur Kelas Siswa -->
<div class="v-modal-backdrop" id="classStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-school"></i><span id="csTitle">Atur Kelas Siswa</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="classStudentForm" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field">
          <label class="v-label">Pilih Kelas Aktif *</label>
          <select id="csSelect" name="class_id" class="v-select" required>
            @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
          </select>
        </div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan Kelas</button></div>
    </form>
  </div>
</div>

<!-- Modal Detail Siswa -->
<div class="v-modal-backdrop" id="detailStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-circle-info"></i><span>Detail Siswa</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <div class="v-modal-body">
      <div class="v-detail-list">
        <div class="v-detail-item"><span class="v-readonly-label">Nama Siswa</span><span class="v-readonly-val" id="dsName">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">NIS / NISN</span><span class="v-readonly-val" id="dsNis">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Tempat, Tanggal Lahir</span><span class="v-readonly-val" id="dsTtl">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Jenis Kelamin</span><span class="v-readonly-val" id="dsGender">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Kelas &amp; Status</span><span class="v-readonly-val" id="dsClass">-</span></div>
        <div class="v-detail-item v-detail-item--full"><span class="v-readonly-label">Orang Tua / Wali Terhubung</span><span class="v-readonly-val" id="dsGuardians">-</span></div>
      </div>
    </div>
    <div class="v-modal-footer"><button type="button" class="v-btn v-btn-navy" data-close>Tutup</button></div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modals = ['addStudentModal', 'editStudentModal', 'classStudentModal', 'detailStudentModal', 'importStudentModal'].map(id => document.getElementById(id));
  const closeAll = () => modals.forEach(m => m?.classList.remove('is-open'));
  document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeAll));
  modals.forEach(m => m?.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnAddStudent')?.addEventListener('click', () => modals[0].classList.add('is-open'));
  document.getElementById('btnImportStudent')?.addEventListener('click', () => modals[4].classList.add('is-open'));

  const impClass = document.getElementById('impClassId');
  const tplLink = document.getElementById('btnDownloadStudentTemplate');
  const tplBase = @json(route('admin.students.import-template'));
  const syncTplHref = () => {
    if (!tplLink || !impClass) return;
    tplLink.href = impClass.value ? (tplBase + '?class_id=' + encodeURIComponent(impClass.value)) : tplBase;
  };
  impClass?.addEventListener('change', syncTplHref);
  syncTplHref();

  document.querySelectorAll('.btn-edit-student').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('editStudentForm').action = @json(url('/admin/siswa')) + '/' + btn.dataset.id;
    document.getElementById('esNis').value = btn.dataset.nis || '';
    document.getElementById('esNisn').value = btn.dataset.nisn || '';
    document.getElementById('esName').value = btn.dataset.name || '';
    document.getElementById('esBirthPlace').value = btn.dataset.birthPlace || '';
    document.getElementById('esBirthDate').value = btn.dataset.birthDate || '';
    document.getElementById('esGender').value = btn.dataset.gender || 'L';
    document.getElementById('esStatus').value = btn.dataset.status || 'aktif';
    document.getElementById('esGuardianName').value = btn.dataset.guardianName || '';
    document.getElementById('esGuardianPhone').value = btn.dataset.guardianPhone || '';
    document.getElementById('esGuardianRel').value = btn.dataset.guardianRel || 'wali';
    modals[1].classList.add('is-open');
  }));
  document.querySelectorAll('.btn-class-student').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('classStudentForm').action = @json(url('/admin/siswa')) + '/' + btn.dataset.id + '/kelas';
    document.getElementById('csTitle').textContent = 'Atur Kelas: ' + btn.dataset.name;
    if (btn.dataset.classId) document.getElementById('csSelect').value = btn.dataset.classId;
    modals[2].classList.add('is-open');
  }));
  document.querySelectorAll('.btn-detail-student').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('dsName').textContent = btn.dataset.name;
    document.getElementById('dsNis').textContent = btn.dataset.nis + ' / ' + btn.dataset.nisn;
    document.getElementById('dsTtl').textContent = btn.dataset.ttl || '-';
    document.getElementById('dsGender').textContent = btn.dataset.gender;
    document.getElementById('dsClass').textContent = btn.dataset.class + ' (' + btn.dataset.status + ')';
    document.getElementById('dsGuardians').textContent = btn.dataset.guardians;
    modals[3].classList.add('is-open');
  }));
});
</script>
@endpush
