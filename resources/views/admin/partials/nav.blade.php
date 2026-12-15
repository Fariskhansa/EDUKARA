@php
  $authUser = Auth::user();
  $schoolName = \App\Models\SchoolSetting::where('key', 'school.name')->value('value');
  $schoolName = is_string($schoolName) ? trim($schoolName, '"') : 'SMA Negeri Situraja';
  $schoolLogo = \App\Models\SchoolSetting::where('key', 'school.logo_path')->value('value');
  $schoolLogo = is_string($schoolLogo) && trim($schoolLogo, '"') !== '' ? trim($schoolLogo, '"') : 'assets/images/logo-sma-situraja.png';
@endphp

<!-- ============ HEADER NAVBAR ADMINISTRATOR EDUKARA ============ -->
<header class="dashboard-header">
  <div class="dashboard-header-inner">
    <div class="header-brand">
      <a href="{{ route('admin.dashboard') }}" class="brand-link" title="Dashboard Administrasi EDUKARA">
        <img src="{{ asset($schoolLogo) }}"
             alt="Logo {{ $schoolName }}"
             class="brand-logo"
             width="40"
             height="40">
        <div class="brand-info">
          <span class="brand-title">EDUKARA</span>
          <span class="brand-tag">Administrasi Sistem &bull; {{ $schoolName }}</span>
        </div>
      </a>
    </div>

    <div class="header-user-menu">
      <div class="user-pill">
        <div class="user-avatar" aria-hidden="true">
          {{ strtoupper(substr($authUser->name, 0, 1)) }}
        </div>
        <div class="user-details">
          <span class="user-name">{{ $authUser->name }}</span>
          <span class="user-nis">Administrator Sistem</span>
        </div>
      </div>

      <form action="{{ route('teacher.logout') }}" method="POST" class="logout-form">
        @csrf
        <button type="submit" class="btn btn-logout" title="Keluar dari akun Administrator">
          <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
          <span class="logout-text">Keluar</span>
        </button>
      </form>
    </div>
  </div>
</header>

<!-- ============ NAVIGASI ADMINISTRASI SISTEM EDUKARA ============ -->
<nav class="violation-subnav-wrap" aria-label="Navigasi Administrasi Sistem EDUKARA">
  <div class="violation-subnav">
    <a href="{{ route('admin.dashboard') }}"
       class="v-subnav-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
      <i class="fa-solid fa-gauge-high" aria-hidden="true"></i>
      <span>Dashboard</span>
    </a>

    @if($authUser->hasPermission('user.manage'))
      <a href="{{ route('admin.users.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-users-gear" aria-hidden="true"></i>
        <span>Pengguna</span>
      </a>
    @endif

    @if($authUser->hasPermission('master.students'))
      <a href="{{ route('admin.students.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.students.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-user-graduate" aria-hidden="true"></i>
        <span>Siswa</span>
      </a>
    @endif

    @if($authUser->hasPermission('master.teachers'))
      <a href="{{ route('admin.teachers.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.teachers.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i>
        <span>Guru</span>
      </a>
    @endif

    @if($authUser->hasPermission('master.guardians'))
      <a href="{{ route('admin.guardians.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.guardians.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-people-roof" aria-hidden="true"></i>
        <span>Orang Tua</span>
      </a>
    @endif

    @if($authUser->hasPermission('master.academic'))
      <a href="{{ route('admin.classes.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.classes.*', 'admin.academic-years.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-school" aria-hidden="true"></i>
        <span>Kelas</span>
      </a>

      <a href="{{ route('admin.assignments.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.assignments.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-user-check" aria-hidden="true"></i>
        <span>Penugasan</span>
      </a>
    @endif

    @if($authUser->hasPermission('role.manage'))
      <a href="{{ route('admin.roles.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.roles.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <span>Role &amp; Akses</span>
      </a>
    @endif

    @if($authUser->hasPermission('settings.manage'))
      <a href="{{ route('admin.settings.index') }}"
         class="v-subnav-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-gear" aria-hidden="true"></i>
        <span>Pengaturan</span>
      </a>
    @endif
  </div>
</nav>
