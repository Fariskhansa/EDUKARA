@if(!empty($pjClass) && !empty($hasStudentRole))
  <!-- ============ SUB-NAVIGASI DUA HALAMAN: PJ SISWA & MONITORING SISWA ============ -->
  <nav class="violation-subnav-wrap" aria-label="Navigasi Halaman PJ Siswa dan Siswa">
    <div class="violation-subnav">
      <a href="{{ route('pj.dashboard') }}"
         class="v-subnav-link {{ request()->routeIs('pj.dashboard') ? 'is-active' : '' }}">
        <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
        <span>PJ Siswa — Absensi Kelas {{ $pjClass->name }}</span>
      </a>

      <a href="{{ route('student.dashboard') }}"
         class="v-subnav-link {{ request()->routeIs('student.dashboard') ? 'is-active' : '' }}">
        <i class="fa-solid fa-eye" aria-hidden="true"></i>
        <span>Siswa — Monitoring Absen &amp; Pelanggaran</span>
      </a>
    </div>
  </nav>
@endif
