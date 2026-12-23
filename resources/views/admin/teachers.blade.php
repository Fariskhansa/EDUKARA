@extends('layouts.app')

@section('title', 'Manajemen Data Guru — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-chalkboard-user"></i> Master Pendidik</span>
          <h1 class="v-page-title">Manajemen Data Guru</h1>
          <p class="v-page-subtitle">Kelola identitas pendidik secara massal melalui import Excel maupun tambah manual untuk akses Portal Guru, Wali Kelas, dan Penugasan.</p>
        </div>
        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-success" id="btnImportTeacher"><i class="fa-solid fa-file-excel"></i><span>Import Excel Guru</span></button>
          <button type="button" class="v-btn v-btn-primary" id="btnAddTeacher"><i class="fa-solid fa-plus"></i><span>Tambah Guru</span></button>
        </div>
      </div>

      <section class="v-card">
        <form action="{{ route('admin.teachers.index') }}" method="GET" style="display:flex;gap:10px;flex-wrap:wrap;">
          <input type="search" name="search" class="v-input" style="flex:1;min-width:220px;" value="{{ $search }}" placeholder="Cari nama guru, NIP, nomor telepon, atau email...">
          <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-magnifying-glass"></i><span>Cari</span></button>
          @if($search)<a href="{{ route('admin.teachers.index') }}" class="v-btn v-btn-outline">Reset</a>@endif
        </form>
      </section>

      <section class="v-card">
        @if($teachers->isEmpty())
          <div class="v-empty-state"><div class="v-empty-icon"><i class="fa-solid fa-chalkboard-user"></i></div><h3 class="v-empty-title">Data Guru Tidak Ditemukan</h3><p class="v-empty-text">Ubah pencarian atau tambahkan data guru baru.</p></div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>NIP</th>
                  <th>Nama Guru</th>
                  <th>Email</th>
                  <th>Status Akun</th>
                  <th style="width:210px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($teachers as $t)
                  @php
                    $homeroomList = $t->homeroomClasses->where('is_active', true)->pluck('name')->implode(', ') ?: '-';
                    $roleNames = $t->user?->roles->pluck('display_name')->implode(', ') ?: 'Guru';
                  @endphp
                  <tr>
                    <td><strong>{{ $t->nip ?: '-' }}</strong></td>
                    <td>
                      <span class="v-student-name">{{ $t->full_name }}</span>
                      @if($t->phone)<span class="v-student-nis">Telp: {{ $t->phone }}</span>@endif
                    </td>
                    <td>{{ $t->user?->email ?: '-' }}</td>
                    <td><span class="v-badge {{ $t->is_active ? 'v-badge--active' : 'v-badge--inactive' }}">{{ $t->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button" class="v-btn v-btn-outline v-btn-sm btn-detail-teacher"
                                data-name="{{ $t->full_name }}" data-nip="{{ $t->nip ?: '-' }}"
                                data-email="{{ $t->user?->email ?: '-' }}" data-phone="{{ $t->phone ?: '-' }}"
                                data-roles="{{ $roleNames }}" data-homeroom="{{ $homeroomList }}">
                          <i class="fa-solid fa-eye"></i><span>Detail</span>
                        </button>
                        <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-teacher"
                                data-id="{{ $t->id }}" data-nip="{{ $t->nip }}" data-name="{{ $t->full_name }}"
                                data-email="{{ $t->user?->email }}" data-phone="{{ $t->phone }}"
                                data-active="{{ $t->is_active ? '1' : '0' }}">
                          <i class="fa-solid fa-pen"></i><span>Edit</span>
                        </button>
                        <form action="{{ route('admin.teachers.destroy', $t->id) }}" method="POST" onsubmit="return confirm('Hapus data guru {{ addslashes($t->full_name) }}?');">
                          @csrf @method('DELETE')
                          <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm" title="Hapus Guru"><i class="fa-solid fa-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="v-pagination-wrap">
            <div class="v-pagination-info">Menampilkan {{ $teachers->firstItem() }}–{{ $teachers->lastItem() }} dari {{ $teachers->total() }} guru</div>
            <div class="v-pagination-links">{{ $teachers->links() }}</div>
          </div>
        @endif
      </section>
    </div>
  </main>
</div>

<!-- Modal Import Excel Data Guru -->
<div class="v-modal-backdrop" id="importTeacherModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-file-excel"></i><span>Import Data Guru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.teachers.import') }}" method="POST" enctype="multipart/form-data">
      @csrf
      <div class="v-modal-body">
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;font-size:0.82rem;color:#14532d;line-height:1.5;">
          <strong>Panduan Import Excel:</strong>
          <ul style="margin:6px 0 8px;padding-left:18px;">
            <li>Unduh template Excel, lalu isi daftar guru (<strong>NIP, Nama Lengkap &amp; Gelar, Email, Nomor Telepon, Jabatan / Role, Password Awal</strong>).</li>
            <li>Kolom <strong>Jabatan / Role</strong> bersifat opsional: <em>Guru</em>, <em>Wakasek Kesiswaan</em>, <em>Wakasek Kurikulum</em>, atau <em>Kepala Sekolah</em> (default: <em>Guru</em>).</li>
            <li>Password default akun guru baru adalah <code>situraja123</code> (jika kolom Password Awal dikosongkan). Guru yang sudah ada akan tetap menyimpan password lamanya kecuali diisi baru.</li>
            <li>Mendukung file <code>.xlsx</code> maupun <code>.csv</code>. Jika NIP sudah terdaftar, data guru akan <strong>diperbarui otomatis</strong> tanpa membuat duplikat.</li>
          </ul>
          <a href="{{ route('admin.teachers.import-template') }}" id="btnDownloadTeacherTemplate" class="v-btn v-btn-outline v-btn-sm" style="background:#ffffff;color:#15803d;border-color:#86efac;">
            <i class="fa-solid fa-download"></i><span>Unduh Template Excel (.xlsx)</span>
          </a>
        </div>

        <div class="v-field">
          <label for="impTeacherExcelFile" class="v-label">File Excel / CSV Data Guru *</label>
          <input type="file" id="impTeacherExcelFile" name="excel_file" class="v-input" accept=".xlsx,.csv" required>
          <span class="v-search-hint">Format: .xlsx atau .csv (maksimal 5 MB).</span>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close>Batal</button>
        <button type="submit" class="v-btn v-btn-success"><i class="fa-solid fa-upload"></i><span>Mulai Import Guru</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tambah Guru -->
<div class="v-modal-backdrop" id="addTeacherModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-plus"></i><span>Tambah Guru Baru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.teachers.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">NIP *</label><input type="text" name="nip" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Nama Lengkap &amp; Gelar *</label><input type="text" name="full_name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" name="email" class="v-input"></div>
        <div class="v-field"><label class="v-label">Nomor Telepon</label><input type="text" name="phone" class="v-input"></div>
        <div class="v-field"><label class="v-label">Password Awal (Kosongkan = situraja123)</label><input type="password" name="password" class="v-input"></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit Guru -->
<div class="v-modal-backdrop" id="editTeacherModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-pen"></i><span>Edit Data Guru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="editTeacherForm" method="POST">
      @csrf @method('PUT')
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">NIP *</label><input type="text" id="etNip" name="nip" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" id="etName" name="full_name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" id="etEmail" name="email" class="v-input"></div>
        <div class="v-field"><label class="v-label">Nomor Telepon</label><input type="text" id="etPhone" name="phone" class="v-input"></div>
        <div class="v-field"><label class="v-label">Status Akun</label><select id="etActive" name="is_active" class="v-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Detail Guru -->
<div class="v-modal-backdrop" id="detailTeacherModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-circle-info"></i><span>Detail Guru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <div class="v-modal-body">
      <div class="v-detail-list">
        <div class="v-detail-item"><span class="v-readonly-label">Nama Guru</span><span class="v-readonly-val" id="dtName">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">NIP</span><span class="v-readonly-val" id="dtNip">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Email</span><span class="v-readonly-val" id="dtEmail">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Telepon</span><span class="v-readonly-val" id="dtPhone">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Role Akses</span><span class="v-readonly-val" id="dtRoles">-</span></div>
        <div class="v-detail-item"><span class="v-readonly-label">Wali Kelas</span><span class="v-readonly-val" id="dtHomeroom">-</span></div>
      </div>
    </div>
    <div class="v-modal-footer"><button type="button" class="v-btn v-btn-navy" data-close>Tutup</button></div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const importModal = document.getElementById('importTeacherModal');
  const addModal = document.getElementById('addTeacherModal');
  const editModal = document.getElementById('editTeacherModal');
  const detailModal = document.getElementById('detailTeacherModal');
  const modals = [importModal, addModal, editModal, detailModal].filter(Boolean);
  const closeAll = () => modals.forEach(m => m.classList.remove('is-open'));
  document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeAll));
  modals.forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnImportTeacher')?.addEventListener('click', () => importModal?.classList.add('is-open'));
  document.getElementById('btnAddTeacher')?.addEventListener('click', () => addModal?.classList.add('is-open'));
  document.querySelectorAll('.btn-edit-teacher').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('editTeacherForm').action = @json(url('/admin/guru')) + '/' + btn.dataset.id;
    document.getElementById('etNip').value = btn.dataset.nip || '';
    document.getElementById('etName').value = btn.dataset.name || '';
    document.getElementById('etEmail').value = btn.dataset.email || '';
    document.getElementById('etPhone').value = btn.dataset.phone || '';
    document.getElementById('etActive').value = btn.dataset.active || '1';
    editModal?.classList.add('is-open');
  }));
  document.querySelectorAll('.btn-detail-teacher').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('dtName').textContent = btn.dataset.name;
    document.getElementById('dtNip').textContent = btn.dataset.nip;
    document.getElementById('dtEmail').textContent = btn.dataset.email;
    document.getElementById('dtPhone').textContent = btn.dataset.phone;
    document.getElementById('dtRoles').textContent = btn.dataset.roles;
    document.getElementById('dtHomeroom').textContent = btn.dataset.homeroom;
    detailModal?.classList.add('is-open');
  }));
});
</script>
@endpush
