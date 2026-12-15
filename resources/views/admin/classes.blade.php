@extends('layouts.app')

@section('title', 'Manajemen Data Kelas — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-school"></i> Master Akademik</span>
          <h1 class="v-page-title">Manajemen Data Kelas &amp; Tahun Ajaran</h1>
          <p class="v-page-subtitle">Kelola kelas, tingkat, tahun ajaran aktif, daftar siswa, dan Wali Kelas.</p>
        </div>
        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-outline" id="btnAddYear"><i class="fa-solid fa-calendar-plus"></i><span>Tambah Tahun Ajaran</span></button>
          <button type="button" class="v-btn v-btn-primary" id="btnAddClass"><i class="fa-solid fa-plus"></i><span>Tambah Kelas</span></button>
        </div>
      </div>

      <!-- Tahun Ajaran -->
      <section class="v-card">
        <div class="v-card-head">
          <h2 class="v-card-title"><i class="fa-regular fa-calendar-days"></i> Daftar Tahun Ajaran</h2>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          @foreach($academicYears as $ay)
            <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;border:1px solid {{ $ay->is_active ? '#1e73be' : '#e2e8f0' }};border-radius:12px;background:{{ $ay->is_active ? '#eff6ff' : '#f8fafc' }};">
              <div>
                <strong style="color:#092540;">{{ $ay->name }}</strong>
                <div style="font-size:0.75rem;color:#475569;">{{ $ay->starts_on?->format('d M Y') }} &ndash; {{ $ay->ends_on?->format('d M Y') }}</div>
              </div>
              @if($ay->is_active)
                <span class="v-badge v-badge--active">Aktif</span>
              @else
                <form action="{{ route('admin.academic-years.activate', $ay->id) }}" method="POST">
                  @csrf @method('PATCH')
                  <button type="submit" class="v-btn v-btn-outline v-btn-sm">Aktifkan</button>
                </form>
              @endif
            </div>
          @endforeach
        </div>
      </section>

      <!-- Daftar Kelas -->
      <section class="v-card">
        <div class="v-card-head">
          <h2 class="v-card-title"><i class="fa-solid fa-table"></i> Daftar Kelas</h2>
          <form action="{{ route('admin.classes.index') }}" method="GET" style="display:flex;gap:8px;align-items:center;">
            <select name="academic_year_id" class="v-select" style="width:auto;" onchange="this.form.submit()">
              <option value="">Semua Tahun Ajaran</option>
              @foreach($academicYears as $ay)
                <option value="{{ $ay->id }}" @selected((int) $selectedYearId === (int) $ay->id)>{{ $ay->name }}</option>
              @endforeach
            </select>
          </form>
        </div>

        <div class="v-table-wrap">
          <table class="v-table">
            <thead>
              <tr>
                <th>Nama Kelas</th>
                <th>Tingkat</th>
                <th>Tahun Ajaran</th>
                <th>Wali Kelas</th>
                <th>Jumlah Siswa</th>
                <th style="width:220px;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach($classes as $cls)
                @php
                  $activeStudents = $cls->enrollments->map(fn ($e) => $e->student)->filter(fn ($s) => $s && $s->status === 'aktif')->values();
                @endphp
                <tr>
                  <td>
                    <strong>{{ $cls->name }}</strong>
                    <span class="v-badge {{ $cls->is_active ? 'v-badge--active' : 'v-badge--inactive' }}" style="margin-left:6px;">{{ $cls->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                  </td>
                  <td>Kelas {{ $cls->grade_level }} ({{ $cls->program ?? 'Umum' }})</td>
                  <td>{{ $cls->academicYear?->name ?? '-' }}</td>
                  <td>{{ $cls->homeroomTeacher?->full_name ?? '-' }}</td>
                  <td><strong>{{ $activeStudents->count() }} Siswa</strong></td>
                  <td>
                    <div class="v-actions-cell">
                      <button type="button" class="v-btn v-btn-outline v-btn-sm btn-roster"
                              data-name="{{ $cls->name }}"
                              data-students='@json($activeStudents->map(fn($s) => ["nis" => $s->nis, "name" => $s->full_name]))'>
                        <i class="fa-solid fa-users"></i><span>Siswa</span>
                      </button>
                      <button type="button" class="v-btn v-btn-warning-outline v-btn-sm btn-edit-class"
                              data-id="{{ $cls->id }}" data-name="{{ $cls->name }}" data-grade="{{ $cls->grade_level }}"
                              data-program="{{ $cls->program }}" data-year="{{ $cls->academic_year_id }}"
                              data-homeroom="{{ $cls->homeroom_teacher_id }}" data-active="{{ $cls->is_active ? '1' : '0' }}">
                        <i class="fa-solid fa-pen"></i><span>Edit</span>
                      </button>
                      <form action="{{ route('admin.classes.destroy', $cls->id) }}" method="POST" onsubmit="return confirm('Hapus kelas {{ addslashes($cls->name) }}?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm"><i class="fa-solid fa-trash"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</div>

<!-- Modal Tambah Kelas -->
<div class="v-modal-backdrop" id="addClassModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-plus"></i><span>Tambah Kelas Baru</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.classes.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Tahun Ajaran *</label><select name="academic_year_id" class="v-select" required>@foreach($academicYears as $ay)<option value="{{ $ay->id }}" @selected($ay->is_active)>{{ $ay->name }}</option>@endforeach</select></div>
        <div class="v-field"><label class="v-label">Tingkat *</label><select name="grade_level" class="v-select" required><option value="10">10 (X)</option><option value="11">11 (XI)</option><option value="12">12 (XII)</option></select></div>
        <div class="v-field"><label class="v-label">Nama Kelas *</label><input type="text" name="name" class="v-input" placeholder="Contoh: X-3" required></div>
        <div class="v-field"><label class="v-label">Program / Jurusan</label><input type="text" name="program" class="v-input" placeholder="Contoh: Umum / MIPA / IPS"></div>
        <div class="v-field"><label class="v-label">Wali Kelas (Opsional)</label><select name="homeroom_teacher_id" class="v-select"><option value="">-- Belum Ditentukan --</option>@foreach($teachers as $t)<option value="{{ $t->id }}">{{ $t->full_name }}</option>@endforeach</select></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit Kelas -->
<div class="v-modal-backdrop" id="editClassModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-pen"></i><span>Edit Kelas</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form id="editClassForm" method="POST">
      @csrf @method('PUT')
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Tahun Ajaran *</label><select id="ecYear" name="academic_year_id" class="v-select" required>@foreach($academicYears as $ay)<option value="{{ $ay->id }}">{{ $ay->name }}</option>@endforeach</select></div>
        <div class="v-field"><label class="v-label">Tingkat *</label><select id="ecGrade" name="grade_level" class="v-select" required><option value="10">10 (X)</option><option value="11">11 (XI)</option><option value="12">12 (XII)</option></select></div>
        <div class="v-field"><label class="v-label">Nama Kelas *</label><input type="text" id="ecName" name="name" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Program</label><input type="text" id="ecProgram" name="program" class="v-input"></div>
        <div class="v-field"><label class="v-label">Wali Kelas</label><select id="ecHomeroom" name="homeroom_teacher_id" class="v-select"><option value="">-- Belum Ditentukan --</option>@foreach($teachers as $t)<option value="{{ $t->id }}">{{ $t->full_name }}</option>@endforeach</select></div>
        <div class="v-field"><label class="v-label">Status</label><select id="ecActive" name="is_active" class="v-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Tambah Tahun Ajaran -->
<div class="v-modal-backdrop" id="addYearModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-calendar-plus"></i><span>Tambah Tahun Ajaran</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <form action="{{ route('admin.academic-years.store') }}" method="POST">
      @csrf
      <div class="v-modal-body">
        <div class="v-field"><label class="v-label">Nama Tahun Ajaran *</label><input type="text" name="name" class="v-input" placeholder="Contoh: 2027/2028" required></div>
        <div class="v-field"><label class="v-label">Tanggal Mulai *</label><input type="date" name="starts_on" class="v-input" required></div>
        <div class="v-field"><label class="v-label">Tanggal Selesai *</label><input type="date" name="ends_on" class="v-input" required></div>
      </div>
      <div class="v-modal-footer"><button type="button" class="v-btn v-btn-outline" data-close>Batal</button><button type="submit" class="v-btn v-btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Daftar Siswa Kelas -->
<div class="v-modal-backdrop" id="rosterModal" role="dialog" aria-modal="true">
  <div class="v-modal-dialog">
    <div class="v-modal-header"><h2 class="v-modal-title"><i class="fa-solid fa-users"></i><span id="rosterTitle">Daftar Siswa</span></h2><button type="button" class="v-modal-close" data-close>&times;</button></div>
    <div class="v-modal-body" id="rosterBody"></div>
    <div class="v-modal-footer"><button type="button" class="v-btn v-btn-navy" data-close>Tutup</button></div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modals = ['addClassModal', 'editClassModal', 'addYearModal', 'rosterModal'].map(id => document.getElementById(id));
  const closeAll = () => modals.forEach(m => m.classList.remove('is-open'));
  document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeAll));
  modals.forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));
  document.getElementById('btnAddClass')?.addEventListener('click', () => modals[0].classList.add('is-open'));
  document.getElementById('btnAddYear')?.addEventListener('click', () => modals[2].classList.add('is-open'));
  document.querySelectorAll('.btn-edit-class').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('editClassForm').action = @json(url('/admin/kelas')) + '/' + btn.dataset.id;
    document.getElementById('ecYear').value = btn.dataset.year || '';
    document.getElementById('ecGrade').value = btn.dataset.grade || '10';
    document.getElementById('ecName').value = btn.dataset.name || '';
    document.getElementById('ecProgram').value = btn.dataset.program || '';
    document.getElementById('ecHomeroom').value = btn.dataset.homeroom || '';
    document.getElementById('ecActive').value = btn.dataset.active || '1';
    modals[1].classList.add('is-open');
  }));
  document.querySelectorAll('.btn-roster').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('rosterTitle').textContent = 'Daftar Siswa Kelas ' + btn.dataset.name;
    const list = JSON.parse(btn.dataset.students || '[]');
    const body = document.getElementById('rosterBody');
    if (list.length === 0) {
      body.innerHTML = '<p style="color:#475569;margin:0;">Belum ada siswa aktif terdaftar di kelas ini.</p>';
    } else {
      body.innerHTML = '<ol style="margin:0;padding-left:20px;line-height:1.8;">' + list.map(s => '<li><strong>' + s.name + '</strong> (NIS: ' + s.nis + ')</li>').join('') + '</ol>';
    }
    modals[3].classList.add('is-open');
  }));
});
</script>
@endpush
