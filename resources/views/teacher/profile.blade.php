@extends('layouts.app')

@section('title', 'Profil Saya — Portal Guru EDUKARA | ' . $teacher->full_name)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
  <style>
    .profile-hero-card {
      display: flex; align-items: center; gap: 18px; flex-wrap: wrap;
      background: linear-gradient(135deg, #092540 0%, #1e4b7a 100%);
      color: #ffffff; border-radius: 16px; padding: 22px 26px; margin-bottom: 20px;
    }
    .profile-hero-card h1,
    .profile-hero-card h2,
    .profile-hero-card h3,
    .profile-hero-card h4,
    .profile-hero-card strong {
      color: #ffffff;
    }
    .profile-hero-card p {
      color: rgba(255, 255, 255, 0.92);
    }
    .profile-hero-avatar {
      width: 78px; height: 78px; border-radius: 50%; overflow: hidden;
      display: flex; align-items: center; justify-content: center;
      background: rgba(255,255,255,0.18); border: 3px solid rgba(255,255,255,0.6);
      font-size: 2rem; font-weight: 800; color: #ffffff; flex-shrink: 0;
    }
    .profile-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 18px;
    }
  </style>
@endpush

@section('content')
@php
  $homeroomNames = $teacher->homeroomClasses->pluck('name')->implode(', ') ?: 'Tidak ada kelas wali aktif';
  $roleLabels = $user->roles->pluck('display_name')->all();
  if (empty($roleLabels)) { $roleLabels = ['Guru']; }
@endphp

<div class="dashboard-wrapper">

  @include('teacher.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <div>{{ session('status') }}</div>
        </div>
      @endif

      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
          <div>
            <ul style="margin:0;padding-left:18px;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      <!-- Ringkasan Identitas Guru -->
      <section class="profile-hero-card">
        <div class="profile-hero-avatar">
          @if($teacher->photo_url)
            <img src="{{ $teacher->photo_url }}" alt="{{ $teacher->full_name }}" style="width:100%;height:100%;object-fit:cover;display:block;">
          @else
            {{ strtoupper(substr($teacher->full_name, 0, 1)) }}
          @endif
        </div>
        <div style="flex:1;min-width:220px;">
          <h1 style="margin:0 0 4px;font-size:1.45rem;font-weight:800;color:#ffffff;">{{ $teacher->full_name }}</h1>
          <p style="margin:0 0 8px;font-size:0.9rem;opacity:0.9;">
            NIP: <strong>{{ $teacher->nip ?: '-' }}</strong>
            @if($user->email) • {{ $user->email }} @endif
            @if($teacher->phone) • {{ $teacher->phone }} @endif
          </p>
          <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
            @foreach($roleLabels as $rl)
              <span style="background:rgba(255,255,255,0.2);color:#fff;padding:3px 10px;border-radius:999px;font-size:0.75rem;font-weight:700;">{{ $rl }}</span>
            @endforeach
            <span style="background:rgba(16,185,129,0.25);color:#ecfdf5;padding:3px 10px;border-radius:999px;font-size:0.75rem;font-weight:700;">
              Wali Kelas: {{ $homeroomNames }}
            </span>
          </div>
        </div>
        <div style="font-size:0.78rem;opacity:0.85;text-align:right;">
          <div>Login terakhir</div>
          <strong>{{ $user->last_login_at ? $user->last_login_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}</strong>
        </div>
      </section>

      <div class="profile-grid">
        <!-- Kartu 1: Ubah Data Profil Guru -->
        <section class="v-card">
          <div class="v-card-head">
            <div>
              <h2 class="v-card-title"><i class="fa-solid fa-id-card"></i> Data Profil Guru</h2>
              <p class="v-card-desc">Perbarui nama lengkap &amp; gelar, foto profil, email, dan nomor telepon Anda.</p>
            </div>
          </div>

          <form action="{{ route('teacher.profile.update') }}" method="POST" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:14px;">
            @csrf @method('PUT')

            <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
              <div style="width:64px;height:64px;border-radius:50%;overflow:hidden;border:1.5px solid #cbd5e1;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:1.4rem;color:#092540;flex-shrink:0;">
                @if($teacher->photo_url)
                  <img src="{{ $teacher->photo_url }}" alt="{{ $teacher->full_name }}" style="width:100%;height:100%;object-fit:cover;display:block;">
                @else
                  {{ strtoupper(substr($teacher->full_name, 0, 1)) }}
                @endif
              </div>
              <div class="v-field" style="flex:1;min-width:200px;">
                <label for="teacherPhotoInput" class="v-label">Foto Profil (JPG/PNG/WEBP, maks 2 MB)</label>
                <input type="file" id="teacherPhotoInput" name="photo" class="v-input" accept="image/jpeg,image/png,image/webp">
                @if($teacher->photo_url)
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.8rem;color:#991b1b;margin-top:4px;cursor:pointer;">
                    <input type="checkbox" name="remove_photo" value="1">
                    <span>Hapus foto profil saat ini</span>
                  </label>
                @endif
              </div>
            </div>

            <div class="v-field">
              <label for="teacherFullName" class="v-label">Nama Lengkap &amp; Gelar <span style="color:#b91c1c;">*</span></label>
              <input type="text" id="teacherFullName" name="full_name" class="v-input" value="{{ old('full_name', $teacher->full_name) }}" required>
            </div>

            <div class="v-field">
              <label for="teacherNip" class="v-label">NIP (Identitas Login)</label>
              <input type="text" id="teacherNip" class="v-input" value="{{ $teacher->nip }}" readonly style="background:#f1f5f9;color:#475569;cursor:not-allowed;">
              <span class="v-search-hint">NIP dikelola oleh Administrator Sistem dan tidak dapat diubah sendiri.</span>
            </div>

            <div class="v-field">
              <label for="teacherEmail" class="v-label">Email</label>
              <input type="email" id="teacherEmail" name="email" class="v-input" value="{{ old('email', $user->email) }}" placeholder="nama@sman-situraja.sch.id">
            </div>

            <div class="v-field">
              <label for="teacherPhone" class="v-label">Nomor Telepon / WhatsApp</label>
              <input type="text" id="teacherPhone" name="phone" class="v-input" value="{{ old('phone', $teacher->phone) }}" placeholder="0812xxxxxxxx">
            </div>

            <div>
              <button type="submit" class="v-btn v-btn-primary">
                <i class="fa-solid fa-floppy-disk"></i><span>Simpan Perubahan Profil</span>
              </button>
            </div>
          </form>
        </section>

        <!-- Kartu 2: Keamanan & Ubah Password -->
        <section class="v-card">
          <div class="v-card-head">
            <div>
              <h2 class="v-card-title"><i class="fa-solid fa-lock"></i> Keamanan &amp; Ubah Password</h2>
              <p class="v-card-desc">Gunakan password baru minimal 6 karakter agar akun Anda tetap aman.</p>
            </div>
          </div>

          <form action="{{ route('teacher.profile.password') }}" method="POST" style="display:flex;flex-direction:column;gap:14px;">
            @csrf @method('PUT')

            <div class="v-field">
              <label for="currentPasswordInput" class="v-label">Password Saat Ini <span style="color:#b91c1c;">*</span></label>
              <input type="password" id="currentPasswordInput" name="current_password" class="v-input teacher-pw-field" required autocomplete="current-password">
            </div>

            <div class="v-field">
              <label for="newPasswordInput" class="v-label">Password Baru <span style="color:#b91c1c;">*</span></label>
              <input type="password" id="newPasswordInput" name="new_password" class="v-input teacher-pw-field" minlength="6" required autocomplete="new-password">
            </div>

            <div class="v-field">
              <label for="newPasswordConfirmInput" class="v-label">Konfirmasi Password Baru <span style="color:#b91c1c;">*</span></label>
              <input type="password" id="newPasswordConfirmInput" name="new_password_confirmation" class="v-input teacher-pw-field" minlength="6" required autocomplete="new-password">
            </div>

            <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;color:#475569;cursor:pointer;width:fit-content;">
              <input type="checkbox" id="toggleShowPasswords">
              <span>Tampilkan password</span>
            </label>

            <div>
              <button type="submit" class="v-btn v-btn-navy">
                <i class="fa-solid fa-key"></i><span>Perbarui Password</span>
              </button>
            </div>
          </form>
        </section>
      </div>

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

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const toggle = document.getElementById('toggleShowPasswords');
  if (toggle) {
    toggle.addEventListener('change', () => {
      document.querySelectorAll('.teacher-pw-field').forEach(inp => {
        inp.type = toggle.checked ? 'text' : 'password';
      });
    });
  }
});
</script>
@endpush
