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
      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><div><ul style="margin:0;padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
      @endif

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker"><i class="fa-solid fa-user-graduate"></i> Master Kesiswaan</span>
          <h1 class="v-page-title">Manajemen Data Siswa</h1>
          <p class="v-page-subtitle">Kelola data siswa terhubung dengan akun User (login NIS tanpa password) dan penempatan kelas.</p>
        </div>
        <div class="v-head-actions">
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
                  <th>Jenis Kelamin</th>
                  <th>Kelas</th>
                  <th>Status Akun</th>
                  <th style="width:270px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($students as $st)
                  @php
                    $activeClass = $st->enrollments->first()?->schoolClass;
                    $guardianNames = $st->guardians->pluck('full_name')->implode(', ') ?: '-';
                  @endphp
                  <tr>
                    <td><strong>{{ $st->nis }}</strong></td>
                    <td>
                      <span class="v-student-name">{{ $st->full_name }}</span>
                      @if($st->nisn)<span class="v-student-nis">NISN: {{ $st->nisn }}</span>@endif
                    </td>
                    <td>{{ $st->gender === 'L' ? 'Laki-laki' : 'Perempuan' }}</td>
                    <td><span class="v-badge v-badge--class">{{ $activeClass?->name ?? 'Belum Ditempatkan' }}</span></td>
                    <td><span class="v-badge {{ $st->status === 'aktif' ? 'v-badge--active' : 'v-badge--inactive' }}">{{ ucfirst($st->status) }}</span></td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button" class="v-btn v-btn-outline v-btn-sm btn-detail-student"
                                data-name="{{ $st->full_name }}" data-nis="{{ $st->nis }}" data-nisn="{{ $st->nisn ?: '-' }}"
                                data-gender="{{ $st->gender === 'L' ? 'Laki-laki' : 'Perempuan' }}"
                                data-class="{{ $activeClass?->name ?? '-' }}" data-status="{{ ucfirst($st->status) }}"
                                data-guardians="{{ $guardianNames }}">
                          <i class="fa-solid fa-eye"></i><span>Detail</span>
                        </button>
                        <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-student"
                                data-id="{{ $st->id }}" data-nis="{{ $st->nis }}" data-nisn="{{ $st->nisn }}"
                                data-name="{{ $st->full_name }}" data-gender="{{ $st->gender }}" data-status="{{ $st->status }}">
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
        <div class="v-field"><label class="v-label">Jenis Kelamin *</label><select name="gender" class="v-select" required><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
        <div class="v-field">
          <label class="v-label">Penempatan Kelas</label>
          <select name="class_id" class="v-select">
            <option value="">-- Belum Ditempatkan --</option>
            @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
          </select>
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
        <div class="v-field"><label class="v-label">Jenis Kelamin *</label><select id="esGender" name="gender" class="v-select"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
        <div class="v-field"><label class="v-label">Status Kesiswaan *</label><select id="esStatus" name="status" class="v-select"><option value="aktif">Aktif</option><option value="lulus">Lulus</option><option value="pindah">Pindah</option><option value="nonaktif">Nonaktif</option></select></div>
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
  const modals = ['addStudentModal', 'editStudentModal', 'classStudentModal', 'detailStudentModal'].map(id => document.getElementById(id));
  const closeAll = () => modals.forEach(m => m.classList.remove('is-open'));
  document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeAll));
  modals.forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnAddStudent')?.addEventListener('click', () => modals[0].classList.add('is-open'));
  document.querySelectorAll('.btn-edit-student').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('editStudentForm').action = @json(url('/admin/siswa')) + '/' + btn.dataset.id;
    document.getElementById('esNis').value = btn.dataset.nis || '';
    document.getElementById('esNisn').value = btn.dataset.nisn || '';
    document.getElementById('esName').value = btn.dataset.name || '';
    document.getElementById('esGender').value = btn.dataset.gender || 'L';
    document.getElementById('esStatus').value = btn.dataset.status || 'aktif';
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
    document.getElementById('dsGender').textContent = btn.dataset.gender;
    document.getElementById('dsClass').textContent = btn.dataset.class + ' (' + btn.dataset.status + ')';
    document.getElementById('dsGuardians').textContent = btn.dataset.guardians;
    modals[3].classList.add('is-open');
  }));
});
</script>
@endpush
