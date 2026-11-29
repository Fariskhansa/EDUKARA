@extends('layouts.app')

@section('title', 'Login Guru — EDUKARA SMAN Situraja')
@section('body-class', 'login-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/login-siswa.css') }}">
@endpush

@section('content')
<main class="login-wrapper">

  <!-- Tombol Toggle Light / Dark Mode -->
  <button type="button" class="btn-theme-toggle btn-theme-toggle--floating js-theme-toggle" onclick="toggleEdukaraTheme()" aria-label="Ganti Tema Light/Dark">
    <i class="fa-solid fa-moon"></i> <span class="theme-toggle-label">Dark</span>
  </button>

  <!-- Tombol Kembali ke Beranda -->
  <a href="{{ route('home') }}" class="login-back-link" title="Kembali ke Beranda">
    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
    <span>Kembali ke Beranda</span>
  </a>

  <!-- Kartu Login Guru -->
  <div class="login-card">

    <!-- Header Identitas -->
    <div class="login-header">
      <a href="{{ route('home') }}" class="login-logo-link" title="Beranda EDUKARA SMA Negeri Situraja">
        <img src="{{ asset('assets/images/logo-sma-situraja.png') }}"
             alt="Logo SMA Negeri Situraja"
             class="login-logo"
             width="64"
             height="64">
      </a>
      <h1 class="login-title">EDUKARA</h1>
      <p class="login-subtitle">Portal Guru &amp; Wali Kelas — SMAN Situraja</p>
    </div>

    <!-- Alert Status Berhasil / Notifikasi Umum -->
    @if(session('status'))
      <div class="alert-status-success" role="status">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        <span>{{ session('status') }}</span>
      </div>
    @endif

    <!-- Alert Error Validasi Server -->
    @if($errors->any())
      <div class="alert-status-danger" role="alert" id="serverAlert">
        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
        <div class="alert-content">
          @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
          @endforeach
        </div>
      </div>
    @endif

    <!-- Form Login Guru (NIP & Password) -->
    <form action="{{ route('teacher.login.post') }}" method="POST" class="login-form" id="teacherLoginForm" novalidate>
      @csrf

      <div class="form-group @error('nip') has-error @enderror" id="groupNip">
        <label for="nipInput" class="form-label">
          Nomor Induk Pegawai (NIP)
          <span class="required-mark" aria-hidden="true">*</span>
        </label>
        <div class="input-container">
          <span class="input-icon" aria-hidden="true">
            <i class="fa-solid fa-id-badge"></i>
          </span>
          <input
            type="text"
            id="nipInput"
            name="nip"
            class="form-input"
            value="{{ old('nip') }}"
            placeholder="Contoh: 999000000000000003"
            autocomplete="username"
            inputmode="numeric"
            maxlength="30"
            required
            autofocus
            @error('nip') aria-invalid="true" aria-describedby="nipError" @enderror
          >
        </div>
        <span class="form-hint">Masukkan 18 digit NIP guru terdaftar di SMAN Situraja.</span>
        @error('nip')
          <span class="error-message" id="nipError" role="alert">{{ $message }}</span>
        @enderror
      </div>

      <div class="form-group @error('password') has-error @enderror" id="groupPassword">
        <label for="passwordInput" class="form-label">
          Password
          <span class="required-mark" aria-hidden="true">*</span>
        </label>
        <div class="input-container">
          <span class="input-icon" aria-hidden="true">
            <i class="fa-solid fa-lock"></i>
          </span>
          <input
            type="password"
            id="passwordInput"
            name="password"
            class="form-input"
            placeholder="Masukkan kata sandi akun guru"
            autocomplete="current-password"
            required
            @error('password') aria-invalid="true" aria-describedby="passwordError" @enderror
          >
        </div>
        @error('password')
          <span class="error-message" id="passwordError" role="alert">{{ $message }}</span>
        @enderror
      </div>

      <!-- Tombol Masuk -->
      <button type="submit" class="btn-login-submit" id="btnSubmit">
        <span class="btn-text">Masuk sebagai Guru</span>
      </button>
    </form>

    <!-- Tautan Pindah ke Login Siswa -->
    <div style="text-align:center;margin-bottom:16px;font-size:0.825rem;color:#475569;">
      Masuk sebagai siswa? <a href="{{ route('student.login') }}" style="color:#1e73be;font-weight:700;text-decoration:none;">Buka Login Siswa</a>
    </div>

    <!-- Informasi Catatan Keamanan Guru -->
    <div class="login-info-box">
      <i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i>
      <p>Portal ini khusus bagi Pendidik &amp; Wali Kelas SMAN Situraja untuk melakukan Pemeriksaan Kehadiran Siswa dan Export Rekapitulasi Bulanan lintas kelas.</p>
    </div>

    <!-- Footer Kartu -->
    <div class="login-footer">
      <p class="motto-text">"Kawignyan Askaraning Tyas"</p>
      <p class="copyright-text">&copy; 2026 EDUKARA — SMA Negeri Situraja</p>
    </div>

  </div>
</main>
@endsection
