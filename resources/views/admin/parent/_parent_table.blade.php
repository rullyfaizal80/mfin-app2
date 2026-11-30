<div class="card-body">
    <div class="table-responsive">
        <table class="table table-hover table-striped">
            <thead>
                <tr>
                    <th scope="col" style="width: 50px;">No</th>
                    <th scope="col">Nama</th>
                    <th scope="col" style="width: 100px;">L/P</th>
                    <th scope="col">Telp Rumah / HP</th>
                    <th scope="col">Telp Kantor</th>
                    <th scope="col" class="text-center" style="width: 100px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($parents as $parent)
                <tr>
                    <td>{{ $loop->iteration + $parents->firstItem() - 1 }}</td>
                    <td>{{ $parent->fullname }}</td>
                    <td>
                        {{ $parent->gender == 'M' ? 'L' : 'P' }}
                    </td>
                    <td>
                        {{-- Logika Penanganan No HP / Rumah (Mengatasi String Kosong) --}}
                        @if (!empty($parent->home_phone) && !empty($parent->mobile_phone))
                            {{ $parent->home_phone }} / {{ $parent->mobile_phone }}
                        @elseif (!empty($parent->mobile_phone))
                            {{ $parent->mobile_phone }}
                        @elseif (!empty($parent->home_phone))
                            {{ $parent->home_phone }}
                        @else
                            -
                        @endif
                    </td>
                    <td>{{ !empty($parent->company_phone) ? $parent->company_phone : '-' }}</td>
                    <td class="text-center">
                        <a href="{{ route('parent.edit', $parent->id) }}" class="btn btn-sm btn-outline-warning" title="Edit">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <form action="{{ route('parent.destroy', $parent->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center text-muted">Data orang tua tidak ditemukan.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($parents->hasPages())
<div class="card-footer bg-body-tertiary">
    {{ $parents->links() }}
</div>
@endif