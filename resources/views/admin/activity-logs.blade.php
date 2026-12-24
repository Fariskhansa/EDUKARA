@extends('layouts.app')

@section('title', 'Log Aktivitas — Admin EDUKARA ' . $schoolName)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .audit-stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 20px;
    }
    .audit-filter-grid {
      display: grid;
      grid-template-columns: 1.5fr 1fr 1.2fr 1fr 0.9fr 0.9fr auto;
      gap: 12px;
      align-items: end;
    }
    .audit-props {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
      max-width: 320px;
    }
    .audit-prop-chip {
      display: inline-block;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      color: #334155;
      border-radius: 6px;
      padding: 2px 6px;
      font-size: 0.72rem;
      line-height: 1.35;
      word-break: break-word;
    }
    .audit-prop-chip strong {
      color: #092540;
    }
    @media (max-width: 1200px) {
      .audit-filter-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }
    }
    @media (max-width: 1024px) {
      .audit-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    @media (max-width: 640px) {
      .audit-stats-grid,
      .audit-filter-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
@endpush

@section('content')
@php
  use App\Http\Controllers\Admin\AdminActivityLogController;
  use Illuminate\Support\Str;
  $hasActiveFilter = $filters['search'] !== ''
      || $filters['category'] !== ''
      || $filters['action'] !== ''
      || !empty($filters['user_id'])
      || $filters['date_from'] !== ''
      || $filters['date_to'] !== '';
@endphp

<div class="dashboard-wrapper">
  @include('admin.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            Audit Trail &amp; Keamanan Sistem
          </span>
          <h1 class="v-page-title">Log Aktivitas Sistem</h1>
          <p class="v-page-subtitle">
            Pantau seluruh riwayat login, perubahan data master, pengaturan hak akses, absensi, dan aktivitas administrasi pada EDUKARA.
          </p>
        </div>
      </div>

      <!-- Ringkasan Statistik Log -->
      <section class="audit-stats-grid" aria-label="Ringkasan Log Aktivitas">
        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--navy" aria-hidden="true"><i class="fa-solid fa-database"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Total Log Tercatat</span>
            <span class="v-stat-value">{{ number_format($stats['total']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--blue" aria-hidden="true"><i class="fa-solid fa-calendar-day"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Aktivitas Hari Ini</span>
            <span class="v-stat-value">{{ number_format($stats['today']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon" style="background:#dcfce7;color:#15803d;" aria-hidden="true"><i class="fa-solid fa-right-to-bracket"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Log Autentikasi</span>
            <span class="v-stat-value">{{ number_format($stats['auth_count']) }}</span>
          </div>
        </article>

        <article class="v-stat-card">
          <div class="v-stat-icon v-stat-icon--amber" aria-hidden="true"><i class="fa-solid fa-screwdriver-wrench"></i></div>
          <div class="v-stat-meta">
            <span class="v-stat-label">Perubahan Admin</span>
            <span class="v-stat-value">{{ number_format($stats['admin_count']) }}</span>
          </div>
        </article>
      </section>

      <!-- Filter Log Aktivitas -->
      <section class="v-card">
        <form action="{{ route('admin.activity-logs.index') }}" method="GET" class="audit-filter-grid">
          <div class="v-field">
            <label for="logSearch" class="v-label">Cari Pengguna / Aksi / IP / Detail</label>
            <input type="search" id="logSearch" name="search" class="v-input" value="{{ $filters['search'] }}" placeholder="Nama, IP, atau kode aksi...">
          </div>

          <div class="v-field">
            <label for="logCategory" class="v-label">Kategori</label>
            <select id="logCategory" name="category" class="v-select">
              <option value="">Semua Kategori</option>
              @foreach($categories as $catKey => $catLabel)
                <option value="{{ $catKey }}" @selected($filters['category'] === $catKey)>{{ $catLabel }}</option>
              @endforeach
            </select>
          </div>

          <div class="v-field">
            <label for="logAction" class="v-label">Aksi Spesifik</label>
            <select id="logAction" name="action" class="v-select">
              <option value="">Semua Aksi</option>
              @foreach($distinctActions as $act)
                <option value="{{ $act }}" @selected($filters['action'] === $act)>
                  {{ AdminActivityLogController::formatActionLabel($act) }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="v-field">
            <label for="logUser" class="v-label">Pengguna</label>
            <select id="logUser" name="user_id" class="v-select">
              <option value="">Semua Pengguna</option>
              @foreach($actors as $actor)
                <option value="{{ $actor->id }}" @selected((int) $filters['user_id'] === (int) $actor->id)>
                  {{ $actor->name }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="v-field">
            <label for="logDateFrom" class="v-label">Dari Tanggal</label>
            <input type="date" id="logDateFrom" name="date_from" class="v-input" value="{{ $filters['date_from'] }}">
          </div>

          <div class="v-field">
            <label for="logDateTo" class="v-label">Sampai Tanggal</label>
            <input type="date" id="logDateTo" name="date_to" class="v-input" value="{{ $filters['date_to'] }}">
          </div>

          <div class="v-filter-actions" style="display:flex;gap:6px;">
            <button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-filter"></i><span>Terapkan</span></button>
            @if($hasActiveFilter)
              <a href="{{ route('admin.activity-logs.index') }}" class="v-btn v-btn-outline" title="Reset Filter">
                <i class="fa-solid fa-rotate-left"></i>
              </a>
            @endif
          </div>
        </form>
      </section>

      <!-- Tabel Log Aktivitas -->
      <section class="v-card">
        @if($logs->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon"><i class="fa-solid fa-inbox"></i></div>
            <h3 class="v-empty-title">Tidak Ada Log Aktivitas</h3>
            <p class="v-empty-text">Tidak ditemukan riwayat aktivitas yang cocok dengan filter Anda.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table" style="min-width:920px;">
              <thead>
                <tr>
                  <th style="width:140px;">Waktu (WIB)</th>
                  <th>Pengguna</th>
                  <th>Aksi</th>
                  <th>Target</th>
                  <th>Detail</th>
                  <th style="width:120px;">IP Address</th>
                </tr>
              </thead>
              <tbody>
                @foreach($logs as $log)
                  @php
                    $actionLabel = AdminActivityLogController::formatActionLabel($log->action);
                    $badgeClass = AdminActivityLogController::actionBadgeClass($log->action);
                    $subjectLabel = AdminActivityLogController::formatSubjectLabel($log->subject_type, $log->subject_id ? (int) $log->subject_id : null);
                    $props = is_array($log->properties) ? $log->properties : [];
                  @endphp
                  <tr>
                    <td style="white-space:nowrap;font-size:0.8rem;">
                      <div style="font-weight:700;color:#092540;">
                        {{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y') ?? '-' }}
                      </div>
                      <div style="color:#64748b;font-size:0.75rem;">
                        {{ $log->created_at?->timezone('Asia/Jakarta')->format('H:i:s') ?? '' }} WIB
                      </div>
                    </td>
                    <td>
                      <div style="font-weight:700;color:#092540;">{{ $log->user?->name ?? 'Sistem' }}</div>
                      @if($log->user?->username)
                        <div style="font-size:0.74rem;color:#64748b;">{{ $log->user->username }}</div>
                      @endif
                    </td>
                    <td>
                      <span class="v-badge {{ $badgeClass }}">{{ $actionLabel }}</span>
                      <div style="font-size:0.7rem;color:#64748b;margin-top:3px;"><code>{{ $log->action }}</code></div>
                    </td>
                    <td style="font-size:0.82rem;color:#334155;">{{ $subjectLabel }}</td>
                    <td>
                      @if(empty($props))
                        <span style="color:#94a3b8;font-size:0.8rem;">—</span>
                      @else
                        <div class="audit-props">
                          @foreach($props as $pKey => $pVal)
                            @php
                              if (is_array($pVal) || is_object($pVal)) {
                                  $formattedVal = json_encode($pVal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                              } elseif (is_bool($pVal)) {
                                  $formattedVal = $pVal ? 'Ya' : 'Tidak';
                              } elseif ($pVal === null || $pVal === '') {
                                  $formattedVal = '-';
                              } else {
                                  $formattedVal = (string) $pVal;
                              }
                            @endphp
                            <span class="audit-prop-chip">
                              <strong>{{ Str::limit((string) $pKey, 24) }}:</strong>
                              {{ Str::limit($formattedVal, 48) }}
                            </span>
                          @endforeach
                        </div>
                      @endif
                    </td>
                    <td style="font-size:0.78rem;color:#475569;font-family:monospace;">
                      {{ $log->ip_address ?: '—' }}
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="v-pagination-wrap">
            <div class="v-pagination-info">
              Menampilkan {{ $logs->firstItem() }}–{{ $logs->lastItem() }} dari {{ $logs->total() }} log aktivitas
            </div>
            <div class="v-pagination-links">{{ $logs->links() }}</div>
          </div>
        @endif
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
