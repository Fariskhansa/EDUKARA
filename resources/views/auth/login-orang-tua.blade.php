@extends('layouts.app')

@section('title', 'Login Orang Tua — EDUKARA SMAN Situraja')
@section('body-class', 'login-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/login-siswa.css') }}">
@endpush

@section('content')
<main class="login-wrapper">

  <!-- Tombol Kembali ke Beranda -->
  <a href="{{ route('home') }}" class="login-back-link" title="Kembali ke Beranda">
    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
    <span>Kembali ke Beranda</span>
  </a>

  <!-- Kartu Login Orang Tua -->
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
      <p class="login-subtitle">Portal Orang Tua / Wali &mdash; SI Kesiswaan SMAN Situraja</p>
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

    <!-- Form Login Orang Tua (Khusus NIS Siswa) -->
    <form action="{{ route('parent.login.post') }}" method="POST" class="login-form" id="parentLoginForm" novalidate>
      @csrf

      <div class="form-group @error('nis') has-error @enderror" id="groupNis">
        <label for="nisInput" class="form-label">
          Nomor Induk Siswa (NIS) Anak
          <span class="required-mark" aria-hidden="true">*</span>
        </label>
        <div class="input-container">
          <span class="input-icon" aria-hidden="true">
            <i class="fa-solid fa-users"></i>
          </span>
          <input
            type="text"
            id="nisInput"
            name="nis"
            class="form-input"
            value="{{ old('nis') }}"
            placeholder="Contoh: 9926001"
            autocomplete="username"
            inputmode="numeric"
            pattern="[0-9]*"
            maxlength="20"
            required
            autofocus
            @error('nis') aria-invalid="true" aria-describedby="nisError" @enderror
          >
        </div>
        <span class="form-hint" id="nisHint">Masukkan NIS putra/putri Anda yang terdaftar aktif di SMAN Situraja.</span>
        @error('nis')
          <span class="error-message" id="nisError" role="alert">{{ $message }}</span>
        @enderror
      </div>

      <!-- Tombol Login -->
      <button type="submit" class="btn-login-submit" id="btnSubmit">
        <span class="btn-text">Login</span>
      </button>
    </form>

    <!-- Tautan Portal Lain -->
    <div style="text-align:center;margin-bottom:16px;font-size:0.825rem;color:#475569;">
      <a href="{{ route('student.login') }}" style="color:#1e73be;font-weight:700;text-decoration:none;">Login Siswa</a>
      <span style="margin:0 6px;">&bull;</span>
      <a href="{{ route('teacher.login') }}" style="color:#092540;font-weight:700;text-decoration:none;">Login Guru</a>
    </div>

    <!-- Informasi Catatan Keamanan -->
    <div class="login-info-box">
      <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
      <p>Portal ini bersifat baca-saja (read-only) untuk memantau kehadiran dan catatan kedisiplinan anak sesuai NIS yang digunakan saat masuk.</p>
    </div>

    <!-- Footer Kartu -->
    <div class="login-footer">
      <p class="motto-text">"Kawignyan Askaraning Tyas"</p>
      <p class="copyright-text">&copy; 2026 EDUKARA &mdash; SMA Negeri Situraja</p>
    </div>

  </div>
</main>
@endsection
