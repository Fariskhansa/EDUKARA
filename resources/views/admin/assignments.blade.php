@extends('layouts.app')

@section('title', 'Manajemen Penugasan — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-user-check"></i> Penugasan Operasional Sekolah</span>
          <h1 class="v-page-title">Manajemen Penugasan</h1>
          <p class="v-page-subtitle">Atur penugasan Wali Kelas dan Guru Piket untuk mendukung operasional harian sekolah.</p>
        </div>
      </div>

      <!-- 1. PENUGASAN WALI KELAS -->
      <section class="v-card">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title"><i class="fa-solid fa-chalkboard-user"></i> 1. Penugasan Wali Kelas</h2>
            <p class="v-card-desc">Pilih kelas dan guru yang ditugaskan sebagai Wali Kelas pada tahun ajaran aktif.</p>
          </div>
        </div>
        <form action="{{ route('admin.assignments.homeroom') }}" method="POST" class="v-filter-grid v-filter-grid--3" style="margin-bottom:18px;">
          @csrf
          <div class="v-field">
            <label class="v-label">Pilih Kelas *</label>
            <select name="class_id" class="v-select" required>
              @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->academicYear?->name ?? '-' }})</option>@endforeach
            </select>
          </div>
          <div class="v-field">
            <label class="v-label">Pilih Guru Wali Kelas</label>
            <select name="teacher_id" class="v-select">
              <option value="">-- Kosongkan Wali Kelas --</option>
              @foreach($teachers as $t)<option value="{{ $t->id }}">{{ $t->full_name }} ({{ $t->nip }})</option>@endforeach
            </select>
          </div>
          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-primary">Simpan Wali Kelas</button>
          </div>
        </form>

        <div class="v-table-wrap">
          <table class="v-table">
            <thead><tr><th>Kelas</th><th>Tingkat</th><th>Wali Kelas Saat Ini</th></tr></thead>
            <tbody>
              @foreach($classes as $c)
                <tr>
                  <td><strong>{{ $c->name }}</strong></td>
                  <td>Kelas {{ $c->grade_level }}</td>
                  <td>{{ $c->homeroomTeacher?->full_name ?? 'Belum Ditugaskan' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </section>

      <!-- 2. PENUGASAN GURU PIKET -->
      <section class="v-card">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title"><i class="fa-solid fa-clipboard-user"></i> 2. Penugasan Guru Piket</h2>
            <p class="v-card-desc">Atur guru yang mendapatkan penugasan sebagai Guru Piket (disimpan pada pengaturan sistem <code>assignments.duty_teachers</code>).</p>
          </div>
        </div>

        <form action="{{ route('admin.assignments.duty.store') }}" method="POST" class="v-filter-grid v-filter-grid--3" style="margin-bottom:18px;">
          @csrf
          <div class="v-field">
            <label class="v-label">Pilih Guru *</label>
            <select name="teacher_id" class="v-select" required>
              @foreach($teachers as $t)<option value="{{ $t->id }}">{{ $t->full_name }} ({{ $t->nip }})</option>@endforeach
            </select>
          </div>
          <div class="v-field">
            <label class="v-label">Keterangan Penugasan (Opsional)</label>
            <input type="text" name="notes" class="v-input" placeholder="Contoh: Piket Harian Sesi Pagi">
          </div>
          <div class="v-filter-actions">
            <button type="submit" class="v-btn v-btn-primary">Tugaskan Guru Piket</button>
          </div>
        </form>

        @if($dutyTeachers->isEmpty())
          <div class="v-empty-state"><div class="v-empty-icon"><i class="fa-solid fa-clipboard-user"></i></div><h3 class="v-empty-title">Belum Ada Guru Piket Ditugaskan</h3><p class="v-empty-text">Pilih guru di atas untuk menetapkan penugasan Guru Piket.</p></div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead><tr><th>NIP</th><th>Nama Guru Piket</th><th>Keterangan</th><th style="width:120px;">Aksi</th></tr></thead>
              <tbody>
                @foreach($dutyTeachers as $dt)
                  <tr>
                    <td>{{ $dt['teacher']->nip }}</td>
                    <td><strong>{{ $dt['teacher']->full_name }}</strong></td>
                    <td>{{ $dt['notes'] ?: '-' }}</td>
                    <td>
                      <form action="{{ route('admin.assignments.duty.destroy', $dt['teacher']->id) }}" method="POST">
                        @csrf @method('DELETE')
                        <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm">Cabut</button>
                      </form>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>
    </div>
  </main>
</div>
@endsection
