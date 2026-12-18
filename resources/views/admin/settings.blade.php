@extends('layouts.app')

@section('title', 'Pengaturan Sistem — Admin EDUKARA')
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
          <span class="v-page-kicker"><i class="fa-solid fa-gear"></i> Konfigurasi Dasar</span>
          <h1 class="v-page-title">Pengaturan Sistem EDUKARA</h1>
          <p class="v-page-subtitle">Kelola identitas sekolah, logo, tahun ajaran aktif, dan informasi profil akun Administrator.</p>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(340px, 1fr));gap:18px;">
        <!-- Informasi Sekolah -->
        <section class="v-card">
          <div class="v-card-head"><h2 class="v-card-title"><i class="fa-solid fa-school"></i> Informasi Sekolah &amp; Tahun Ajaran</h2></div>
          <form action="{{ route('admin.settings.school.update') }}" method="POST" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:14px;">
            @csrf @method('PUT')
            <div style="display:flex;align-items:center;gap:12px;">
              <img src="{{ $schoolLogoUrl }}" alt="Logo {{ $schoolName }}" width="56" height="56" style="object-fit:contain;border:1px solid #e2e8f0;border-radius:10px;padding:4px;">
              <div class="v-field" style="flex:1;">
                <label class="v-label">Ganti Logo Sekolah (PNG/JPG, maks 2MB)</label>
                <input type="file" name="school_logo" class="v-input" accept="image/*">
              </div>
            </div>
            <div class="v-field">
              <label class="v-label">Nama Sekolah *</label>
              <input type="text" name="school_name" class="v-input" value="{{ old('school_name', $schoolName) }}" required>
            </div>
            <div class="v-field">
              <label class="v-label">Alamat Sekolah *</label>
              <textarea name="school_address" rows="2" class="v-textarea" required>{{ old('school_address', $schoolAddress) }}</textarea>
            </div>
            <div class="v-field">
              <label class="v-label">Tahun Ajaran Aktif</label>
              <select name="active_academic_year_id" class="v-select">
                @foreach($academicYears as $ay)
                  <option value="{{ $ay->id }}" @selected($ay->is_active)>{{ $ay->name }}</option>
                @endforeach
              </select>
            </div>
            <div><button type="submit" class="v-btn v-btn-primary"><i class="fa-solid fa-floppy-disk"></i><span>Simpan Pengaturan Sekolah</span></button></div>
          </form>
        </section>

        <!-- Profil Admin -->
        <section class="v-card">
          <div class="v-card-head"><h2 class="v-card-title"><i class="fa-solid fa-user-shield"></i> Profil &amp; Akun Administrator</h2></div>
          <form action="{{ route('admin.settings.profile.update') }}" method="POST" style="display:flex;flex-direction:column;gap:14px;">
            @csrf @method('PUT')
            <div class="v-field"><label class="v-label">Nama Lengkap *</label><input type="text" name="name" class="v-input" value="{{ old('name', $adminUser->name) }}" required></div>
            <div class="v-field"><label class="v-label">Username *</label><input type="text" name="username" class="v-input" value="{{ old('username', $adminUser->username) }}" required></div>
            <div class="v-field"><label class="v-label">Email</label><input type="email" name="email" class="v-input" value="{{ old('email', $adminUser->email) }}"></div>
            <div class="v-field"><label class="v-label">Password Baru (Kosongkan jika tidak diubah)</label><input type="password" name="new_password" class="v-input"></div>
            <div class="v-field"><label class="v-label">Konfirmasi Password Baru</label><input type="password" name="new_password_confirmation" class="v-input"></div>
            <div><button type="submit" class="v-btn v-btn-navy"><i class="fa-solid fa-floppy-disk"></i><span>Simpan Profil Admin</span></button></div>
          </form>
        </section>
      </div>
    </div>
  </main>
</div>
@endsection
