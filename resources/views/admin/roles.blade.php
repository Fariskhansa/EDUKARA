@extends('layouts.app')

@section('title', 'Role dan Hak Akses — Admin EDUKARA')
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

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker"><i class="fa-solid fa-shield-halved"></i> Role-Based Access Control (RBAC)</span>
          <h1 class="v-page-title">Role dan Hak Akses Sistem</h1>
          <p class="v-page-subtitle">Tinjau role resmi EDUKARA, atur izin akses per role, dan lihat daftar pengguna pada setiap role.</p>
        </div>
      </div>

      <!-- Daftar Role -->
      <section class="v-card">
        <div class="v-card-head"><h2 class="v-card-title"><i class="fa-solid fa-user-shield"></i> Daftar Role EDUKARA</h2></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          @foreach($roles as $role)
            <a href="{{ route('admin.roles.index', ['role_id' => $role->id]) }}"
               class="v-btn {{ $selectedRole && $selectedRole->id === $role->id ? 'v-btn-navy' : 'v-btn-outline' }} v-btn-sm">
              <span>{{ $role->display_name }}</span>
              <span class="v-badge v-badge--class" style="padding:1px 7px;">{{ $role->users_count }}</span>
            </a>
          @endforeach
        </div>
      </section>

      @if($selectedRole)
        @php $activePermIds = $selectedRole->permissions->pluck('id')->all(); @endphp

        <!-- Matriks Izin Role Terpilih -->
        <section class="v-card">
          <div class="v-card-head">
            <div>
              <h2 class="v-card-title"><i class="fa-solid fa-key"></i> Hak Akses Role: {{ $selectedRole->display_name }} (<code>{{ $selectedRole->name }}</code>)</h2>
              <p class="v-card-desc">Centang izin akses yang sesuai dengan tanggung jawab role ini.</p>
            </div>
          </div>

          <form action="{{ route('admin.roles.permissions.update', $selectedRole->id) }}" method="POST">
            @csrf @method('PUT')
            <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));gap:14px;margin-bottom:18px;">
              @foreach($permissionsByModule as $module => $perms)
                <div style="border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;background:#f8fafc;">
                  <strong style="display:block;text-transform:uppercase;font-size:0.75rem;color:#092540;margin-bottom:8px;">Modul: {{ $module }}</strong>
                  @foreach($perms as $perm)
                    <label style="display:flex;align-items:flex-start;gap:8px;font-size:0.82rem;margin-bottom:6px;cursor:pointer;">
                      <input type="checkbox" name="permission_ids[]" value="{{ $perm->id }}" @checked(in_array($perm->id, $activePermIds, true)) style="margin-top:3px;">
                      <span><strong>{{ $perm->display_name }}</strong><br><code style="font-size:0.72rem;color:#475569;">{{ $perm->name }}</code></span>
                    </label>
                  @endforeach
                </div>
              @endforeach
            </div>
            <button type="submit" class="v-btn v-btn-primary"><i class="fa-solid fa-floppy-disk"></i><span>Simpan Hak Akses {{ $selectedRole->display_name }}</span></button>
          </form>
        </section>

        <!-- Pengguna pada Role Terpilih -->
        <section class="v-card">
          <div class="v-card-head"><h2 class="v-card-title"><i class="fa-solid fa-users"></i> Pengguna dengan Role {{ $selectedRole->display_name }} ({{ $selectedRole->users->count() }})</h2></div>
          @if($selectedRole->users->isEmpty())
            <div class="v-empty-state"><p class="v-empty-text">Belum ada pengguna yang memiliki role ini.</p></div>
          @else
            <div class="v-table-wrap">
              <table class="v-table">
                <thead><tr><th>No</th><th>Nama Pengguna</th><th>Username</th><th>Email</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach($selectedRole->users->take(50) as $idx => $u)
                    <tr>
                      <td>{{ $idx + 1 }}</td>
                      <td><strong>{{ $u->name }}</strong></td>
                      <td>{{ $u->username ?: '-' }}</td>
                      <td>{{ $u->email ?: '-' }}</td>
                      <td><span class="v-badge {{ $u->is_active ? 'v-badge--active' : 'v-badge--inactive' }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </section>
      @endif
    </div>
  </main>
</div>
@endsection
