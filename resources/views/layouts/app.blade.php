<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'EDUKARA — Sistem Informasi Kesiswaan SMA Negeri Situraja')</title>

  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- Font Awesome Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <!-- Anti-flicker Theme Init (Light / Dark Mode) -->
  <script>
    (function() {
      try {
        var savedTheme = localStorage.getItem('edukara-theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
      } catch (e) {}
    })();
  </script>

  <!-- Core Base Stylesheet -->
  <link rel="stylesheet" href="{{ asset('css/styles.css') }}?v={{ filemtime(public_path('css/styles.css')) }}">

  @stack('styles')
</head>
<body class="@yield('body-class', '')">

  @yield('content')

  <!-- Core Script -->
  <script src="{{ asset('js/main.js') }}"></script>
  <script>
    function updateThemeToggleButtons() {
      var current = document.documentElement.getAttribute('data-theme') || 'light';
      document.querySelectorAll('.js-theme-toggle').forEach(function(btn) {
        if (current === 'dark') {
          btn.innerHTML = '<i class="fa-solid fa-sun" style="color:#fbbf24;"></i> <span class="theme-toggle-label">Light</span>';
          btn.setAttribute('title', 'Ubah ke Light Mode');
        } else {
          btn.innerHTML = '<i class="fa-solid fa-moon"></i> <span class="theme-toggle-label">Dark</span>';
          btn.setAttribute('title', 'Ubah ke Dark Mode');
        }
      });
    }

    function toggleEdukaraTheme() {
      var current = document.documentElement.getAttribute('data-theme') || 'light';
      var next = current === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try {
        localStorage.setItem('edukara-theme', next);
      } catch (e) {}
      updateThemeToggleButtons();
    }

    document.addEventListener('DOMContentLoaded', updateThemeToggleButtons);
  </script>

  @stack('scripts')
</body>
</html>
