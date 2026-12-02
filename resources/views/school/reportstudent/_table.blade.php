<input type="hidden" id="ajax-total-records" value="{{ $students->total() }}">

<div class="table-responsive">
    <table class="table table-hover table-striped mb-0 align-middle">
        <thead class="table-dark">
            <tr>
                <th class="text-center" width="5%">No</th>
                <th>NIS</th>
                <th>Nama Siswa</th>
                <th>Tgl Lahir</th>
                <th>Kelas</th>
                <th>Orang Tua</th>
                <th>Alamat</th>
                <th class="text-center" width="10%">Opsi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $index => $row)
                <tr>
                    <td class="text-center">{{ $students->firstItem() + $index }}</td>
                    <td>{{ $row->nis ?? '-' }}</td>
                    <td class="fw-bold">{{ $row->fullname }}</td>
                    <td class="text-nowrap">
                        @if($row->dateofbirth)
                            {{ date('d M Y', strtotime($row->dateofbirth)) }}
                        @else
                            -
                        @endif
                    </td>
                    <td>
                        @if($row->class_name)
                            <span class="badge bg-info text-dark">{{ $row->class_name }}</span><br>
                            <small class="text-muted" style="font-size: 0.75rem;">{{ $row->school_name }}</small>
                        @else
                            <span class="text-muted small">-</span>
                        @endif
                    </td>
                    <td>
                        <small style="font-size: 0.8rem">
                            A: {{ $row->father_name ?? '-' }}<br>
                            I: {{ $row->mother_name ?? '-' }}
                        </small>
                    </td>
                    <td>
                        <small class="text-muted" style="font-size: 0.8rem">
                            {{ $row->full_address ? \Illuminate\Support\Str::limit($row->full_address, 30) : '-' }}
                        </small>
                    </td>
                    <td class="text-center">
                        <a href="{{ route('school.report.detail', $row->user_id) }}" target="_blank" class="btn btn-sm btn-info text-white" title="Lihat Detail">
                            <i class="bi bi-file-earmark-person"></i> Detail
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-muted">
                        <i class="bi bi-search fs-2 d-block mb-2"></i>
                        Tidak ada data siswa yang cocok.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- FOOTER PAGINASI --}}
<div class="card-footer bg-body-tertiary">
    <div>
        {{ $students->links() }}
    </div>
</div>