<div class="card-body">
    <div class="table-responsive">
        <table class="table table-hover table-striped">
            <thead>
                <tr>
                    <th scope="col">No</th>
                    <th scope="col">NIS</th>
                    <th scope="col">Nama</th>
                    <th scope="col">Tgl Lahir</th>
                    <th scope="col">L/P</th>
                    <th scope="col">Telp / HP</th>
                    <th scope="col" class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                <tr>
                    <td>{{ $loop->iteration + $students->firstItem() - 1 }}</td>
                    <td>{{ $student->nis }}</td>
                    <td>{{ $student->fullname }}</td>
                    <td>
                        {{ $student->dateofbirth ? date('d-m-Y', strtotime($student->dateofbirth)) : '-' }}
                    </td>
                    <td>
                        {{ $student->gender == 'M' ? 'L' : 'P' }}
                    </td>
                    <td>
                        {{-- Logika Penanganan No HP / Rumah (Mengatasi String Kosong) --}}
                        @if (!empty($student->home_phone) && !empty($student->mobile_phone))
                            {{ $student->home_phone }} / {{ $student->mobile_phone }}
                        @elseif (!empty($student->mobile_phone))
                            {{ $student->mobile_phone }}
                        @elseif (!empty($student->home_phone))
                            {{ $student->home_phone }}
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center">
                        <a href="{{ route('student.edit', $student->id) }}" class="btn btn-sm btn-outline-warning" title="Edit">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <form action="{{ route('student.destroy', $student->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data siswa ini?');">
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
                    <td colspan="7" class="text-center text-muted">Data tidak ditemukan.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Komponen Paginasi Laravel (Menyamakan Tampilan Baku) --}}
@if ($students->hasPages())
<div class="card-footer bg-body-tertiary">
    {{ $students->links() }}
</div>
@endif