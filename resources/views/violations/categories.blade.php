@extends('layouts.app')

@section('title', 'Manajemen Jenis Pelanggaran — EDUKARA ' . $schoolName)
@section('body-class', 'dashboard-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/dashboard-siswa.css') }}?v={{ filemtime(public_path('css/dashboard-siswa.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pelanggaran.css') }}?v={{ filemtime(public_path('css/pelanggaran.css')) }}">
@endpush

@section('content')
<div class="dashboard-wrapper">
  @include('violations.partials.nav')

  <main class="dashboard-main">
    <div class="container">

      @if(session('status'))
        <div class="v-alert v-alert--success" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true" style="margin-top:2px;"></i>
          <div>{{ session('status') }}</div>
        </div>
      @endif

      @if($errors->any())
        <div class="v-alert v-alert--danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" aria-hidden="true" style="margin-top:2px;"></i>
          <div>
            <strong>Gagal Memproses Jenis Pelanggaran:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      <div class="v-page-head">
        <div>
          <span class="v-page-kicker">
            <i class="fa-solid fa-sliders" aria-hidden="true"></i>
            Master Ketentuan Tata Tertib Sekolah
          </span>
          <h1 class="v-page-title">Manajemen Jenis Pelanggaran</h1>
          <p class="v-page-subtitle">Atur daftar jenis pelanggaran resmi sekolah beserta deskripsi dan bobot poinnya.</p>
        </div>

        <div class="v-head-actions">
          <button type="button" class="v-btn v-btn-primary" id="btnOpenAddCategory">
            <i class="fa-solid fa-plus" aria-hidden="true"></i>
            <span>Tambah Jenis Pelanggaran</span>
          </button>
        </div>
      </div>

      <section class="v-card" aria-label="Daftar Jenis Pelanggaran">
        <div class="v-card-head">
          <div>
            <h2 class="v-card-title">
              <i class="fa-solid fa-list-check" aria-hidden="true"></i>
              Daftar Jenis Pelanggaran {{ $schoolName }}
            </h2>
            <p class="v-card-desc">
              Jenis pelanggaran yang sudah digunakan dalam catatan siswa tidak dapat dihapus untuk menjaga histori poin, namun dapat dinonaktifkan.
            </p>
          </div>
        </div>

        @if($categories->isEmpty())
          <div class="v-empty-state">
            <div class="v-empty-icon" aria-hidden="true">
              <i class="fa-solid fa-sliders"></i>
            </div>
            <h3 class="v-empty-title">Belum Ada Jenis Pelanggaran</h3>
            <p class="v-empty-text">Tambahkan jenis pelanggaran resmi sekolah menggunakan tombol di atas.</p>
          </div>
        @else
          <div class="v-table-wrap">
            <table class="v-table">
              <thead>
                <tr>
                  <th style="width:64px;">Nomor</th>
                  <th>Nama Pelanggaran</th>
                  <th>Deskripsi</th>
                  <th style="width:130px;">Bobot Poin</th>
                  <th style="width:130px;">Status &amp; Pakai</th>
                  <th style="width:210px;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($categories as $index => $cat)
                  @php
                    $badgeClass = $cat->default_points >= 40 ? 'v-badge--berat' : ($cat->default_points >= 15 ? 'v-badge--sedang' : 'v-badge--ringan');
                    $isUsed = (int) $cat->total_usage_count > 0;
                  @endphp
                  <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                      <strong>{{ $cat->name }}</strong>
                      <div style="margin-top:4px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <span class="v-badge v-badge--class">Kode: {{ $cat->code }}</span>
                        @if($cat->is_active)
                          <span class="v-badge v-badge--active">Aktif</span>
                        @else
                          <span class="v-badge v-badge--inactive">Nonaktif</span>
                        @endif
                      </div>
                    </td>
                    <td>{{ $cat->description ?: 'Sesuai ketentuan tata tertib resmi sekolah.' }}</td>
                    <td>
                      <span class="v-badge {{ $badgeClass }}">{{ $cat->default_points }} Poin</span>
                    </td>
                    <td>
                      <span style="font-size:0.82rem;font-weight:700;color:#334155;">
                        {{ $cat->recorded_violations_count }} catatan
                      </span>
                    </td>
                    <td>
                      <div class="v-actions-cell">
                        <button type="button"
                                class="v-btn v-btn-warning-outline v-btn-sm btn-edit-category"
                                data-id="{{ $cat->id }}"
                                data-code="{{ $cat->code }}"
                                data-name="{{ $cat->name }}"
                                data-description="{{ $cat->description }}"
                                data-points="{{ $cat->default_points }}">
                          <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                          <span>Edit</span>
                        </button>

                        @if(!$isUsed)
                          <form action="{{ route('violation-categories.destroy', $cat->id) }}"
                                method="POST"
                                onsubmit="return confirm('Hapus jenis pelanggaran \'{{ addslashes($cat->name) }}\'?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="v-btn v-btn-danger-outline v-btn-sm">
                              <i class="fa-solid fa-trash" aria-hidden="true"></i>
                              <span>Hapus</span>
                            </button>
                          </form>
                        @else
                          <form action="{{ route('violation-categories.toggle', $cat->id) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="v-btn v-btn-outline v-btn-sm"
                                    title="Jenis pelanggaran sudah digunakan dalam histori, gunakan nonaktif/aktif aman">
                              <i class="fa-solid {{ $cat->is_active ? 'fa-ban' : 'fa-check' }}" aria-hidden="true"></i>
                              <span>{{ $cat->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                            </button>
                          </form>
                        @endif
                      </div>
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

<!-- ============ MODAL TAMBAH / EDIT JENIS PELANGGARAN ============ -->
<div class="v-modal-backdrop" id="categoryModal" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
  <div class="v-modal-dialog">
    <div class="v-modal-header">
      <h2 class="v-modal-title" id="categoryModalTitle">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
        <span>Tambah Jenis Pelanggaran</span>
      </h2>
      <button type="button" class="v-modal-close" id="btnCloseCategoryModal" aria-label="Tutup dialog">&times;</button>
    </div>

    <form id="categoryForm" action="{{ route('violation-categories.store') }}" method="POST">
      @csrf
      <input type="hidden" name="_method" id="categoryFormMethod" value="POST">

      <div class="v-modal-body">
        <div class="v-field">
          <label for="catNameInput" class="v-label">Nama Pelanggaran <span style="color:#b91c1c;">*</span></label>
          <input type="text"
                 id="catNameInput"
                 name="name"
                 class="v-input"
                 value="{{ old('name') }}"
                 placeholder="Masukkan nama jenis pelanggaran resmi"
                 required>
        </div>

        <div class="v-field">
          <label for="catPointsInput" class="v-label">Bobot Poin (Bilangan Bulat &ge; 0) <span style="color:#b91c1c;">*</span></label>
          <input type="number"
                 id="catPointsInput"
                 name="default_points"
                 class="v-input"
                 min="0"
                 max="1000"
                 step="1"
                 value="{{ old('default_points', 5) }}"
                 required>
          <span class="v-search-hint">Perubahan bobot poin berlaku untuk pencatatan baru dan tidak mengubah histori poin catatan lama.</span>
        </div>

        <div class="v-field">
          <label for="catDescInput" class="v-label">Deskripsi Pelanggaran</label>
          <textarea id="catDescInput"
                    name="description"
                    rows="3"
                    class="v-textarea"
                    placeholder="Keterangan atau cakupan tata tertib sekolah...">{{ old('description') }}</textarea>
        </div>
      </div>

      <div class="v-modal-footer">
        <button type="button" class="v-btn v-btn-outline" id="btnCancelCategoryModal">Batal</button>
        <button type="submit" class="v-btn v-btn-primary" id="btnSubmitCategory">
          <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
          <span>Simpan</span>
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modal = document.getElementById('categoryModal');
  const form = document.getElementById('categoryForm');
  const methodInput = document.getElementById('categoryFormMethod');
  const titleSpan = document.querySelector('#categoryModalTitle span');
  const nameInput = document.getElementById('catNameInput');
  const pointsInput = document.getElementById('catPointsInput');
  const descInput = document.getElementById('catDescInput');

  const storeUrl = @json(route('violation-categories.store'));
  const baseUrl = @json(url('/pelanggaran/jenis'));

  function openAddModal() {
    form.action = storeUrl;
    methodInput.value = 'POST';
    titleSpan.textContent = 'Tambah Jenis Pelanggaran';
    nameInput.value = '';
    pointsInput.value = 5;
    descInput.value = '';
    modal.classList.add('is-open');
  }

  function openEditModal(btn) {
    form.action = baseUrl + '/' + btn.dataset.id;
    methodInput.value = 'PUT';
    titleSpan.textContent = 'Edit Jenis Pelanggaran';
    nameInput.value = btn.dataset.name || '';
    pointsInput.value = btn.dataset.points || 0;
    descInput.value = btn.dataset.description || '';
    modal.classList.add('is-open');
  }

  function closeModal() {
    modal.classList.remove('is-open');
  }

  document.getElementById('btnOpenAddCategory')?.addEventListener('click', openAddModal);
  document.getElementById('btnCloseCategoryModal')?.addEventListener('click', closeModal);
  document.getElementById('btnCancelCategoryModal')?.addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeModal();
  });

  document.querySelectorAll('.btn-edit-category').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openEditModal(btn);
    });
  });

  @if($errors->any() && old('name'))
    modal.classList.add('is-open');
  @endif
});
</script>
@endpush
