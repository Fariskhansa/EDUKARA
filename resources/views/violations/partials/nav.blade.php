@php
  $authUser = Auth::user();
  $displayName = $authUser->teacher?->full_name ?? $authUser->name;
  $displayRoleLabel = $authUser->teacher
      ? ('NIP: ' . $authUser->teacher->nip)
      : ($authUser->roles->pluck('display_name')->first() ?? 'Staf Kesiswaan');
  $canManageCategories = $authUser->hasPermission('violation.manage_categories');
  $hasTeacherProfile = $authUser->teacher !== null;
@endphp

<!-- ============ HEADER NAVBAR MODUL PELANGGARAN ============ -->
<header class="dashboard-header">
  <div class="dashboard-header-inner">
    <div class="header-brand">
      <a href="{{ route('home') }}" class="brand-link" title="Beranda EDUKARA SMA Negeri Situraja">
        <img src="{{ asset('assets/images/logo-sma-situraja.png') }}"
             alt="Logo SMAN Situraja"
             class="brand-logo"
             width="40"
             height="40">
        <div class="brand-info">
          <span class="brand-title">EDUKARA</span>
          <span class="brand-tag">Modul Kesiswaan &amp; Pelanggaran &bull; SMAN Situraja</span>
        </div>
      </a>
    </div>

    <div class="header-user-menu">
      <div class="user-pill">
        <div class="user-avatar" aria-hidden="true">
          {{ strtoupper(substr($displayName, 0, 1)) }}
        </div>
        <div class="user-details">
          <span class="user-name">{{ $displayName }}</span>
          <span class="user-nis">{{ $displayRoleLabel }}</span>
        </div>
      </div>

      <form action="{{ route('teacher.logout') }}" method="POST" class="logout-form">
        @csrf
        <button type="submit" class="btn btn-logout" title="Keluar dari akun">
          <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
          <span class="logout-text">Keluar</span>
        </button>
      </form>
    </div>
  </div>
</header>

<!-- ============ SUB-NAVIGASI MODUL PELANGGARAN ============ -->
<nav class="violation-subnav-wrap" aria-label="Navigasi Modul Pelanggaran Siswa">
  <div class="violation-subnav">
    <a href="{{ route('violations.dashboard') }}"
       class="v-subnav-link {{ request()->routeIs('violations.dashboard') ? 'is-active' : '' }}">
      <i class="fa-solid fa-chart-pie" aria-hidden="true"></i>
      <span>Dashboard Pelanggaran</span>
    </a>

    <a href="{{ route('violations.index') }}"
       class="v-subnav-link {{ request()->routeIs('violations.index', 'violations.show') ? 'is-active' : '' }}">
      <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
      <span>Data Pelanggaran</span>
    </a>

    <a href="{{ route('violations.report') }}"
       class="v-subnav-link {{ request()->routeIs('violations.report') ? 'is-active' : '' }}">
      <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
      <span>Laporan Pelanggaran</span>
    </a>

    @if($canManageCategories)
      <a href="{{ route('violation-categories.index') }}"
         class="v-subnav-link {{ request()->routeIs('violation-categories.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
        <span>Jenis Pelanggaran</span>
      </a>
    @endif

    @if($hasTeacherProfile)
      <a href="{{ route('teacher.dashboard') }}"
         class="v-subnav-link v-subnav-link--secondary">
        <i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i>
        <span>Pemeriksaan Wali Kelas</span>
      </a>
    @endif
  </div>
</nav>
