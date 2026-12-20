@if ($paginator->hasPages())
  <nav class="v-pagination-nav" role="navigation" aria-label="Navigasi Halaman">
    <ul class="pagination">
      {{-- Tombol Sebelumnya --}}
      @if ($paginator->onFirstPage())
        <li class="page-item disabled" aria-disabled="true" aria-label="Sebelumnya">
          <span class="page-link" aria-hidden="true">&lsaquo; Sebelumnya</span>
        </li>
      @else
        <li class="page-item">
          <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Sebelumnya">&lsaquo; Sebelumnya</a>
        </li>
      @endif

      {{-- Nomor Halaman --}}
      @foreach ($elements as $element)
        @if (is_string($element))
          <li class="page-item disabled" aria-disabled="true"><span class="page-link">{{ $element }}</span></li>
        @endif

        @if (is_array($element))
          @foreach ($element as $page => $url)
            @if ($page == $paginator->currentPage())
              <li class="page-item active" aria-current="page"><span class="page-link">{{ $page }}</span></li>
            @else
              <li class="page-item"><a class="page-link" href="{{ $url }}">{{ $page }}</a></li>
            @endif
          @endforeach
        @endif
      @endforeach

      {{-- Tombol Berikutnya --}}
      @if ($paginator->hasMorePages())
        <li class="page-item">
          <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Berikutnya">Berikutnya &rsaquo;</a>
        </li>
      @else
        <li class="page-item disabled" aria-disabled="true" aria-label="Berikutnya">
          <span class="page-link" aria-hidden="true">Berikutnya &rsaquo;</span>
        </li>
      @endif
    </ul>
  </nav>
@endif
