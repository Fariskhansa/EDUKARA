@extends('layouts.app')

@section('title', 'Manajemen Data Orang Tua — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-people-roof"></i> Master Wali &amp; Relasi Siswa</span>
          <h1 class="v-page-title">Manajemen Data Orang Tua</h1>
          <p class="v-page-subtitle">Kelola akun orang tua dan hubungkan dengan satu atau beberapa siswa yang menjadi tanggung jawabnya.</p>
        </div>
        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-primary" id="btnAddGuardian"><i class="fa-solid fa-plus"></i><span>Tambah Orang Tua</span></button>
        </div>
      </div>

      <section class="v-card">
        <form action="{{ route('admin.guardians.index') }}" method="GET" style="display:flex;gap:10px;flex-wrap:wrap;">
          <input type="search" name="search" class="v-input" style="flex:1;min-width:220px;" value="{{ $search }}" placeholder="Cari nama orang tua, nomor telepon, email, atau nama/NIS anak...">
          <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-magnifying-glass"></i><span>Cari</span></button>
          @if($search)<a href="{{ route('admin.guardians.index') }}" class="v-btn v-btn-outline">Reset</a>@endif
        </form>
      </section>

      <section class="v-card">
        @if($guardians->isEmpty())
          <div class="v-empty-state"><div class="v-empty-icon"><i class="fa-solid fa-people-roof"></i></div><h3 class="v-empty-title">Data Orang Tua Tidak Ditemukan</h3><p class="v-empty-text">Tambahkan data orang tua atau ubah kata kunci pencarian.</p></div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th>Nama Orang Tua</th>
                  <th>Nomor Telepon</th>
                  <th>Email</th>
                  <th>Siswa yang Terhubung</th>
                  <th>Status Akun</th>
                  <th style="width:240px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($guardians as $g)
                  <tr>
                    <td><strong>{{ $g->full_name }}</strong></td>
                    <td>{{ $g->phone ?: '-' }}</td>
                    <td>{{ $g->email ?: '-' }}</td>
                    <td>
                      @forelse($g->students as $st)
                        <div style="display:inline-flex;align-items:center;gap:6px;margin:2px 4px 2px 0;background:#eff6ff;border:1px solid #bfdbfe;padding:3px 8px;border-radius:8px;font-size:0.78rem;">
                          <span><strong>{{ $st->full_name }}</strong> ({{ $st->nis }} &bull; {{ ucfirst($st->pivot->relationship ?? 'wali') }})</span>
                          <form action="{{ route('admin.guardians.detach', [$g->id, $st->id]) }}" method="POST" style="display:inline;" onsubmit="return confirm('Putus relasi dengan {{ addslashes($st->full_name) }}?');">
                            @csrf @method('DELETE')
                            <button type="submit" style="border:none;background:none;color:#b91c1c;cursor:pointer;font-weight:800;" title="Putus Relasi">&times;</button>
                          </form>
                        </div>
                      @empty
                        <span style="color:#64748b;font-size:0.8rem;">Belum terhubung</span>
                      @endforelse
                    </td>
                    <td><span class="v-badge {{ $g->is_active ? 'v-badge--active' : 'v-badge--inactive' }}">{{ $g->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-guardian"
                                data-id="{{ $g->id }}" data-name="{{ $g->full_name }}"
                                data-phone="{{ $g->phone }}" data-email="{{ $g->email }}"
                                data-active="{{ $g->is_active ? '1' : '0' }}">
                          <i class="fa-solid fa-pen"></i><span>Edit</span>
                        </button>
                        <button type="button" class="v-btn v-btn-outline v-btn-sm btn-link-student"
                                data-id="{{ $g->id }}" data-name="{{ $g->full_name }}">
                          <i class="fa-solid fa-link"></i><span>Hubungkan Siswa</span>
                        </button>
                        <form action="{{ route('admin.guardians.destroy', $g->id) }}" method="POST" onsubmit="return confirm('Hapus data orang tua {{ addslashes($g->full_name) }} beserta seluruh relasi siswanya?');">
                          @csrf @method('DELETE')
                          <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm" title="Hapus Orang Tua"><i class="fa-solid fa-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="v-pagination-wrap">
            <div class="v-pagination-info">Menampilkan {{ $guardians->firstItem() }}–{{ $guardians->lastItem() }} dari {{ $guardians->total() }} orang tua</div>
            <div class="v-pagination-links">{{ $guardians->links() }}</div>
          </div>
        @endif
      </section>
    </div>
  </main>
</div>

<!-- Modal Tambah Orang Tua -->
<div class="v-modal-backdrop" id="addGuardianModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-plus"></i><span>Tambah Akun Orang Tua</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.guardians.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Nama Lengkap Orang Tua *</label><input type="text" name="full_name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Nomor Telepon</label><input type="text" name="phone" class="v-input"></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" name="email" class="v-input"></div>
        <div class="v-field">
          <label class="v-label">Hubungkan Awal ke Siswa (Opsional)</label>
          <select name="student_id" class="v-select">
            <option value="">-- Belum Dihubungkan --</option>
            @foreach($students as $st)<option value="{{ $st->id }}">{{ $st->full_name }} ({{ $st->nis }})</option>@endforeach
          </select>
        </div>
        <div class="v-field">
          <label class="v-label">Hubungan Keluarga</label>
          <select name="relationship" class="v-select"><option value="ayah">Ayah</option><option value="ibu">Ibu</option><option value="wali" selected>Wali</option><option value="lainnya">Lainnya</option></select>
        </div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit Orang Tua -->
<div class="v-modal-backdrop" id="editGuardianModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-pen"></i><span>Edit Data Orang Tua</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="editGuardianForm" method="POST">
      @csrf @method('PUT')
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" id="egName" name="full_name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Nomor Telepon</label><input type="text" id="egPhone" name="phone" class="v-input"></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" id="egEmail" name="email" class="v-input"></div>
        <div class="v-field"><label class="v-label">Status Akun</label><select id="egActive" name="is_active" class="v-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Hubungkan Siswa -->
<div class="v-modal-backdrop" id="linkStudentModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-link"></i><span id="linkModalTitle">Hubungkan Siswa</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="linkStudentForm" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field">
          <label class="v-label">Pilih Siswa *</label>
          <select name="student_id" class="v-select" required>
            <option value="">-- Pilih Siswa --</option>
            @foreach($students as $st)<option value="{{ $st->id }}">{{ $st->full_name }} ({{ $st->nis }})</option>@endforeach
          </select>
        </div>
        <div class="v-field">
          <label class="v-label">Hubungan *</label>
          <select name="relationship" class="v-select" required><option value="ayah">Ayah</option><option value="ibu">Ibu</option><option value="wali">Wali</option><option value="lainnya">Lainnya</option></select>
        </div>
        <label style="display:inline-flex;align-items:center;gap:8px;font-size:0.85rem;font-weight:700;">
          <input type="checkbox" name="is_primary_contact" value="1"> Jadikan Kontak Utama
        </label>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Hubungkan</button></div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modals = [document.getElementById('addGuardianModal'), document.getElementById('editGuardianModal'), document.getElementById('linkStudentModal')];
  const closeAll = () => modals.forEach(m => m.classList.remove('is-open'));
  document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeAll));
  modals.forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnAddGuardian')?.addEventListener('click', () => modals[0].classList.add('is-open'));
  document.querySelectorAll('.btn-edit-guardian').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('editGuardianForm').action = @json(url('/admin/orang-tua')) + '/' + btn.dataset.id;
    document.getElementById('egName').value = btn.dataset.name || '';
    document.getElementById('egPhone').value = btn.dataset.phone || '';
    document.getElementById('egEmail').value = btn.dataset.email || '';
    document.getElementById('egActive').value = btn.dataset.active || '1';
    modals[1].classList.add('is-open');
  }));
  document.querySelectorAll('.btn-link-student').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('linkStudentForm').action = @json(url('/admin/orang-tua')) + '/' + btn.dataset.id + '/hubungkan';
    document.getElementById('linkModalTitle').textContent = 'Hubungkan Siswa ke ' + btn.dataset.name;
    modals[2].classList.add('is-open');
  }));
});
</script>
@endpush
