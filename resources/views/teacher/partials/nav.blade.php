<!-- ============ DASHBOARD NAVBAR GURU ============ -->
<header class="dashboard-header">
  <div class="dashboard-header-inner">
    <div class="header-brand">
      <a href="{{ route('home') }}" class="brand-link" title="Beranda EDUKARA {{ $schoolName }}">
        <img src="{{ $schoolLogoUrl }}"
             alt="Logo {{ $schoolName }}"
             class="brand-logo"
             width="40"
             height="40">
        <div class="brand-info">
          <span class="brand-title">EDUKARA</span>
          <span class="brand-tag">Portal Guru • {{ $schoolName }}</span>
        </div>
      </a>
    </div>

    <div class="header-user-menu">
      <a href="{{ route('teacher.profile.index') }}" class="user-pill" style="text-decoration:none;color:inherit;" title="Kelola Profil Saya">
        <div class="user-avatar" aria-hidden="true" style="overflow:hidden;">
          @if(!empty($teacher->photo_url))
            <img src="{{ $teacher->photo_url }}" alt="{{ $teacher->full_name }}" style="width:100%;height:100%;object-fit:cover;display:block;">
          @else
            {{ strtoupper(substr($teacher->full_name, 0, 1)) }}
          @endif
        </div>
        <div class="user-details">
          <span class="user-name">{{ $teacher->full_name }}</span>
          <span class="user-nis">NIP: {{ $teacher->nip }}</span>
        </div>
      </a>

      <form action="{{ route('teacher.logout') }}" method="POST" class="logout-form">
        @csrf
        <button type="submit" class="btn btn-logout" title="Keluar dari akun guru">
          <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
          <span class="logout-text">Keluar</span>
        </button>
      </form>
    </div>
  </div>
</header>

@php
  $navUser = Auth::user();
  $navCanAttendance = $navUser?->hasPermission('attendance.view_all') ?? false;
  $navCanViolation = $navUser?->hasPermission('violation.view') ?? false;
  $navCanWarnings = $navUser ? \App\Models\StudentWarningLetter::canUserView($navUser) : false;
@endphp

<!-- ============ SUB-NAVIGASI PORTAL GURU: SESUAI HAK AKSES ROLE ============ -->
<nav class="violation-subnav-wrap" aria-label="Navigasi Portal Guru">
  <div class="violation-subnav">
    @if($navCanAttendance)
      <a href="{{ route('teacher.dashboard') }}"
         class="v-subnav-link {{ request()->routeIs('teacher.dashboard') ? 'is-active' : '' }}">
        <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
        <span>Monitoring Absensi</span>
      </a>

      <a href="{{ route('teacher.class-ranking') }}"
         class="v-subnav-link {{ request()->routeIs('teacher.class-ranking') ? 'is-active' : '' }}">
        <i class="fa-solid fa-trophy" aria-hidden="true"></i>
        <span>Peringkat &amp; Grafik Kelas</span>
      </a>
    @endif

    @if($navCanViolation)
      <a href="{{ route('teacher.violations') }}"
         class="v-subnav-link {{ request()->routeIs('teacher.violations') ? 'is-active' : '' }}">
        <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
        <span>Pelanggaran Siswa</span>
        <span class="v-badge v-badge--berat" style="padding:1px 7px;">{{ $totalViolationsBadge ?? 0 }}</span>
      </a>
    @endif

    @if($navCanWarnings)
      <a href="{{ route('teacher.warnings.index') }}"
         class="v-subnav-link {{ request()->routeIs('teacher.warnings.*') ? 'is-active' : '' }}">
        <i class="fa-solid fa-file-circle-exclamation" aria-hidden="true"></i>
        <span>Surat Peringatan (SP)</span>
        <span class="v-badge v-badge--sedang" style="padding:1px 7px;">{{ $activeWarningsBadge ?? 0 }}</span>
      </a>
    @endif

    <a href="{{ route('teacher.profile.index') }}"
       class="v-subnav-link {{ request()->routeIs('teacher.profile.*') ? 'is-active' : '' }}">
      <i class="fa-solid fa-user-gear" aria-hidden="true"></i>
      <span>Profil Saya</span>
    </a>
  </div>
</nav>
