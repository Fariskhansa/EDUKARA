@extends('layouts.app')

@section('title', 'Dashboard Admin — EDUKARA ' . $schoolName)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .admin-stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 22px;
    }
    .admin-two-col {
      display: grid;
      grid-template-columns: 1fr 1.25fr;
      gap: 18px;
      margin-bottom: 22px;
    }
    .v-stat-icon--green {
      background: #dcfce7;
      color: #15803d;
    }
    @media (max-width: 1024px) {
      .admin-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
      .admin-two-col {
        grid-template-columns: 1fr;
      }
    }
    @media (max-width: 640px) {
      .admin-stats-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">
  @include('admin.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true" style="margin-top:2px;"></i>
          <div>{{ session('status') }}</div>
        </div>
      @endif

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            Pusat Administrasi Sistem EDUKARA
          </span>
          <h1 class="v-page-title">Dashboard Administrasi Sistem</h1>
          <p class="v-page-subtitle">
            Kelola akun pengguna, data master siswa, guru, orang tua, kelas, penugasan, hak akses, dan pengaturan sekolah.
            @if($activeAcademicYear)
              &bull; Tahun Ajaran Aktif: <strong>{{ $activeAcademicYear->name }}</strong>
            @endif
          </p>
        </div>
      </div>

      <!-- Ringkasan Statistik Administrasi -->
      <section class="admin-stats-grid" aria-label="Ringkasan Administrasi Sistem">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Seluruh Pengguna</span>
            <span class="v-stat-value">{{ number_format($stats['total_users']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true"><i class="fa-solid fa-user-graduate"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Siswa</span>
            <span class="v-stat-value">{{ number_format($stats['total_students']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true"><i class="fa-solid fa-chalkboard-user"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Guru</span>
            <span class="v-stat-value">{{ number_format($stats['total_teachers']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true"><i class="fa-solid fa-people-roof"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Orang Tua</span>
            <span class="v-stat-value">{{ number_format($stats['total_guardians']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true"><i class="fa-solid fa-school"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Kelas Aktif</span>
            <span class="v-stat-value">{{ number_format($stats['total_classes']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--green" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Akun Aktif</span>
            <span class="v-stat-value">{{ number_format($stats['active_accounts']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--danger" aria-hidden="true"><i class="fa-solid fa-user-slash"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Akun Nonaktif</span>
            <span class="v-stat-value">{{ number_format($stats['inactive_accounts']) }}</span>
          </div>
        </article>
      </section>

      <!-- Visualisasi Distribusi Role & Aktivitas Terbaru -->
      <section class="admin-two-col">
        <article class="v-card" style="margin-bottom:0;">
          <div class="v-card-head">
            <div>
              <h2 class="v-card-title"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Distribusi Pengguna per Role</h2>
              <p class="v-card-desc">Sebaran akun pengguna berdasarkan role yang aktif di sistem.</p>
            </div>
          </div>
          <div class="v-chart-box" style="height:260px;">
            <canvas id="adminRoleChart" aria-label="Grafik distribusi pengguna per role"></canvas>
          </div>
        </article>

        <article class="v-card" style="margin-bottom:0;">
          <div class="v-card-head">
            <div>
              <h2 class="v-card-title"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Aktivitas Sistem Terbaru</h2>
              <p class="v-card-desc">Riwayat aktivitas administrasi terbaru yang tercatat pada sistem.</p>
            </div>
            <a href="{{ route('admin.activity-logs.index') }}" class="v-btn v-btn-outline v-btn-sm" style="white-space:nowrap;">
              <span>Lihat Semua</span>
              <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
          </div>

          @if($recentActivities->isEmpty())
            <div class="v-empty-state">
              <div class="v-empty-icon"><i class="fa-solid fa-inbox"></i></div>
              <h3 class="v-empty-title">Belum Ada Log Aktivitas</h3>
              <p class="v-empty-text">Aktivitas administrasi dan autentikasi akan tampil otomatis di sini.</p>
            </div>
          @else
            <div class="v-table-wrap">
              <table class="v-table" style="min-width:460px;">
                <thead>
                  <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($recentActivities as $log)
                    <tr>
                      <td style="white-space:nowrap;font-size:0.8rem;">
                        {{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
                      </td>
                      <td><strong>{{ $log->user?->name ?? 'Sistem' }}</strong></td>
                      <td><span class="v-badge v-badge--class">{{ $log->action }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </article>
      </section>

    </div>
  </main>

  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA &mdash; Administrasi Sistem {{ $schoolName }}</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof Chart === 'undefined') return;
  const ctx = document.getElementById('adminRoleChart');
  if (!ctx) return;

  const labels = @json($roleDistribution->pluck('display_name'));
  const counts = @json($roleDistribution->pluck('users_count'));

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Jumlah Akun',
        data: counts,
        backgroundColor: '#1e73be',
        borderRadius: 8
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });
});
</script>
@endpush
