@extends('layouts.app')

@section('title', 'Manajemen Pengguna — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-users-gear"></i> Administrasi Akun</span>
          <h1 class="v-page-title">Manajemen Pengguna</h1>
          <p class="v-page-subtitle">Kelola seluruh akun pengguna EDUKARA yang terhubung dengan profil Siswa, Guru, dan Orang Tua secara terpusat.</p>
        </div>
        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-primary" id="btnAddUser"><i class="fa-solid fa-user-plus"></i><span>Tambah Pengguna</span></button>
        </div>
      </div>

      <section class="v-card">
        <form action="{{ route('admin.users.index') }}" method="GET" class="v-filter-grid v-filter-grid--3">
          <div class="v-field">
            <label for="uSearch" class="v-label">Cari Nama / Username / NIS / NIP / Email</label>
            <input type="search" id="uSearch" name="search" class="v-input" value="{{ $filters['search'] }}" placeholder="Ketik identitas pengguna...">
          </div>
          <div class="v-field">
            <label for="uRole" class="v-label">Filter Role</label>
            <select id="uRole" name="role_id" class="v-select">
              <option value="">Semua Role</option>
              @foreach($roles as $role)
                <option value="{{ $role->id }}" @selected((int) $filters['role_id'] === (int) $role->id)>{{ $role->display_name }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-field">
            <label for="uStatus" class="v-label">Status Akun</label>
            <select id="uStatus" name="status" class="v-select">
              <option value="">Semua Status</option>
              <option value="1" @selected($filters['status'] === '1')>Aktif</option>
              <option value="0" @selected($filters['status'] === '0')>Nonaktif</option>
            </select>
          </div>
          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-filter"></i><span>Terapkan</span></button>
            @if($filters['search'] || $filters['role_id'] || $filters['status'] !== null && $filters['status'] !== '')
              <a href="{{ route('admin.users.index') }}" class="v-btn v-btn-outline"><i class="fa-solid fa-rotate-left"></i></a>
            @endif
          </div>
        </form>
      </section>

      <section class="v-card">
        @if($users->isEmpty())
          <div class="v-empty-state"><div class="v-empty-icon"><i class="fa-solid fa-users-slash"></i></div><h3 class="v-empty-title">Pengguna Tidak Ditemukan</h3><p class="v-empty-text">Coba ubah kata kunci pencarian atau filter role/status.</p></div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:52px;">No</th>
                  <th>Nama Lengkap</th>
                  <th>Username / NIS / NIP</th>
                  <th>Email</th>
                  <th>Role</th>
                  <th>Status Akun</th>
                  <th style="width:270px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($users as $idx => $u)
                  @php
                    $identity = $u->student?->nis
                        ? ('NIS: ' . $u->student->nis)
                        : ($u->teacher?->nip ? ('NIP: ' . $u->teacher->nip) : ($u->username ?? '-'));
                  @endphp
                  <tr>
                    <td>{{ $users->firstItem() + $idx }}</td>
                    <td><strong>{{ $u->name }}</strong></td>
                    <td>{{ $identity }}</td>
                    <td>{{ $u->email ?: '-' }}</td>
                    <td>
                      <div style="display:flex;gap:4px;flex-wrap:wrap;">
                        @forelse($u->roles as $r)
                          <span class="v-badge v-badge--class">{{ $r->display_name }}</span>
                        @empty
                          <span class="v-badge v-badge--inactive">Tanpa Role</span>
                        @endforelse
                      </div>
                    </td>
                    <td>
                      <span class="v-badge {{ $u->is_active ? 'v-badge--active' : 'v-badge--inactive' }}">
                        {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                      </span>
                    </td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-user"
                                data-id="{{ $u->id }}" data-name="{{ $u->name }}"
                                data-username="{{ $u->username }}" data-email="{{ $u->email }}"
                                data-active="{{ $u->is_active ? '1' : '0' }}"
                                data-roles='@json($u->roles->pluck("id"))'>
                          <i class="fa-solid fa-pen"></i><span>Edit</span>
                        </button>
                        <form action="{{ route('admin.users.toggle', $u->id) }}" method="POST">
                          @csrf @method('PATCH')
                          <button type="submit" class="v-btn v-btn-outline v-btn-sm">{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </form>
                        <form action="{{ route('admin.users.reset', $u->id) }}" method="POST" onsubmit="return confirm('Reset kredensial akun {{ addslashes($u->name) }}?');">
                          @csrf
                          <button type="submit" class="v-btn v-btn-outline v-btn-sm" title="Reset Kredensial"><i class="fa-solid fa-key"></i></button>
                        </form>
                        <form action="{{ route('admin.users.destroy', $u->id) }}" method="POST" onsubmit="return confirm('Hapus akun {{ addslashes($u->name) }}?');">
                          @csrf @method('DELETE')
                          <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm" title="Hapus Akun"><i class="fa-solid fa-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="v-pagination-wrap">
            <div class="v-pagination-info">Menampilkan {{ $users->firstItem() }}–{{ $users->lastItem() }} dari {{ $users->total() }} pengguna</div>
            <div class="v-pagination-links">{{ $users->links() }}</div>
          </div>
        @endif
      </section>
    </div>
  </main>
</div>

<!-- Modal Tambah Pengguna -->
<div class="v-modal-backdrop" id="addUserModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title"><i class="fa-solid fa-user-plus"></i><span>Tambah Pengguna Baru</span></h2>
      <button type="button" class="v-modal-close" data-close-modal>&times;</button>
    </div>
    <form action="{{ route('admin.users.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" name="name" class="v-input" required></div>
        <div class="v-field">
          <label class="v-label">Role Pengguna *</label>
          <select name="role_id" id="addUserRole" class="v-select" required>
            @foreach($roles as $role)
              <option value="{{ $role->id }}" data-name="{{ $role->name }}">{{ $role->display_name }}</option>
            @endforeach
          </select>
        </div>
        <div class="v-field"><label class="v-label">Username (Opsional untuk Siswa)</label><input type="text" name="username" class="v-input"></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" name="email" class="v-input"></div>
        <div class="v-field"><label class="v-label">NIS (Wajib jika Role Siswa)</label><input type="text" name="nis" class="v-input" placeholder="Contoh: 9926099"></div>
        <div class="v-field"><label class="v-label">NIP (Wajib jika Role Guru/Wakasek/Kepsek)</label><input type="text" name="nip" class="v-input" placeholder="18 digit NIP"></div>
        <div class="v-field"><label class="v-label">Password (Kosongkan untuk standar: situraja123 / admin123; Siswa tanpa password)</label><input type="password" name="password" class="v-input"></div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close-modal>Batal</button>
        <button type="submit" class="v-btn v-btn-primary">Simpan Pengguna</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Pengguna -->
<div class="v-modal-backdrop" id="editUserModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title"><i class="fa-solid fa-pen"></i><span>Edit Data Pengguna</span></h2>
      <button type="button" class="v-modal-close" data-close-modal>&times;</button>
    </div>
    <form id="editUserForm" method="POST">
      @csrf @method('PUT')
      <input type="hidden" name="_return_url" value="{{ request()->fullUrl() }}">
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" id="euName" name="name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Username</label><input type="text" id="euUsername" name="username" class="v-input"></div>
        <div class="v-field"><label class="v-label">Email</label><input type="email" id="euEmail" name="email" class="v-input"></div>
        <div class="v-field">
          <label class="v-label">Role Pengguna *</label>
          <div style="display:flex;flex-wrap:wrap;gap:8px;padding:8px;border:1px solid #cbd5e1;border-radius:10px;">
            @foreach($roles as $role)
              <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.84rem;font-weight:600;">
                <input type="checkbox" class="eu-role-cb" name="role_ids[]" value="{{ $role->id }}"> {{ $role->display_name }}
              </label>
            @endforeach
          </div>
          <div id="euRoleError" style="display:none;color:#b91c1c;font-size:0.8rem;font-weight:700;margin-top:4px;">Pilih minimal 1 role untuk pengguna.</div>
        </div>
        <div class="v-field">
          <label class="v-label">Status Akun</label>
          <select id="euActive" name="is_active" class="v-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select>
        </div>
      </div>
      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" data-close-modal>Batal</button>
        <button type="submit" class="v-btn v-btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const addM = document.getElementById('addUserModal');
  const editM = document.getElementById('editUserModal');
  const closeAll = () => { addM.classList.remove('is-open'); editM.classList.remove('is-open'); };
  document.querySelectorAll('[data-close-modal]').forEach(b => b.addEventListener('click', closeAll));
  [addM, editM].forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnAddUser')?.addEventListener('click', () => addM.classList.add('is-open'));
  const editForm = document.getElementById('editUserForm');
  const euRoleError = document.getElementById('euRoleError');
  document.querySelectorAll('.eu-role-cb').forEach(cb => cb.addEventListener('change', () => {
    if (euRoleError) euRoleError.style.display = 'none';
  }));
  editForm?.addEventListener('submit', e => {
    const checkedCount = editForm.querySelectorAll('.eu-role-cb:checked').length;
    if (checkedCount === 0) {
      e.preventDefault();
      if (euRoleError) euRoleError.style.display = 'block';
    }
  });
  document.querySelectorAll('.btn-edit-user').forEach(btn => btn.addEventListener('click', () => {
    editForm.action = '/admin/pengguna/' + btn.dataset.id;
    document.getElementById('euName').value = btn.dataset.name || '';
    document.getElementById('euUsername').value = btn.dataset.username || '';
    document.getElementById('euEmail').value = btn.dataset.email || '';
    document.getElementById('euActive').value = btn.dataset.active || '1';
    if (euRoleError) euRoleError.style.display = 'none';
    const roleIds = JSON.parse(btn.dataset.roles || '[]').map(String);
    document.querySelectorAll('.eu-role-cb').forEach(cb => { cb.checked = roleIds.includes(String(cb.value)); });
    editM.classList.add('is-open');
  }));
});
</script>
@endpush
