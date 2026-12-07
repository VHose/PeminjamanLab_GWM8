@php
    if ($item->is_active) {
        $toggleConfirmMsg = 'Nonaktifkan ' . $item->name . '?';
    } else {
        $toggleConfirmMsg = 'Aktifkan kembali ' . $item->name . '?';
    }
@endphp
<div class="d-flex justify-content-end gap-1 flex-nowrap">
    <a href="{{ route('master.edit', [$rowType, $item->id]) }}"
       class="btn btn-sm btn-outline-primary"
       title="Ubah {{ $label }}"
       aria-label="Ubah {{ $label }}">
        @include('partials.icon', ['name' => 'edit', 'size' => 14])
    </a>

    <form method="POST"
          action="{{ route('master.toggle', [$rowType, $item->id]) }}"
          class="d-inline"
          data-confirm="{{ $toggleConfirmMsg }}">
        @csrf
        @if ($item->is_active)
            <button type="submit"
                    class="btn btn-sm btn-outline-warning"
                    title="Nonaktifkan"
                    aria-label="Nonaktifkan">
                @include('partials.icon', ['name' => 'close', 'size' => 14])
            </button>
        @else
            <button type="submit"
                    class="btn btn-sm btn-outline-success"
                    title="Aktifkan"
                    aria-label="Aktifkan">
                @include('partials.icon', ['name' => 'check', 'size' => 14])
            </button>
        @endif
    </form>

    @if (!empty($canDelete))
        <form method="POST"
              action="{{ route('master.destroy', [$rowType, $item->id]) }}"
              class="d-inline"
              data-confirm="Hapus permanen {{ $item->name }} ({{ $item->id }})?">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="btn btn-sm btn-outline-danger"
                    title="Hapus"
                    aria-label="Hapus">
                @include('partials.icon', ['name' => 'trash', 'size' => 14])
            </button>
        </form>
    @endif
</div>
