@extends('layouts.app')

@section('title', 'Pelanggaran Siswa — Portal Guru EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .teacher-module-card {
      background: #ffffff;
      border: 1px solid var(--color-border, #e2e8f0);
      border-radius: 16px;
      padding: 24px 28px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .module-step-flow {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      font-size: 0.75rem;
      font-weight: 800;
      padding: 4px 12px;
      border-radius: 9999px;
      margin-bottom: 10px;
      border: 1px solid transparent;
    }
    @media (max-width: 640px) {
      .teacher-module-card { padding: 18px 16px; }
    }
  </style>
@endpush

@section('content')
<div class="dashboard-wrapper">

  @include('teacher.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="alert alert-success" role="status" style="margin-bottom:20px;">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span>{{ session('status') }}</span>
        </div>
      @endif

      @if($errors->any())
        <div class="alert alert-danger" role="alert" style="background:#fef2f2;color:#991b1b;border:1px solid #f87171;padding:12px 16px;border-radius:10px;margin-bottom:20px;">
          <strong style="display:block;margin-bottom:4px;"><i class="fa-solid fa-triangle-exclamation"></i> Periksa Kembali Input Anda:</strong>
          <ul style="margin:0;padding-left:20px;font-size:0.85rem;">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @include('teacher.partials.violation-module')

    </div>
  </main>

  <footer class="dashboard-footer">
    <div class="container footer-content">
      <p>&copy; 2026 EDUKARA — Portal Guru &amp; Wali Kelas {{ $schoolName }}</p>
      <p class="footer-motto-small">"Kawignyan Askaraning Tyas"</p>
    </div>
  </footer>

</div>
@endsection
