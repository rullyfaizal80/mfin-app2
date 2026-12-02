<div class="table-responsive">
    <table class="table table-hover table-striped mb-0 align-middle">
        <thead class="table-dark">
            <tr>
                <th class="text-center" width="5%">No</th>
                @if($req->nis) <th>NIS</th> @endif
                @if($req->fullname_sis) <th>Nama Siswa</th> @endif
                @if($req->old) <th>Tanggal Lahir</th> @endif 
                @if($req->adress) <th>Alamat</th> @endif
                @if($req->no_hp) <th>No HP</th> @endif
                @if($req->fullname_par) <th>Orang Tua</th> @endif
                <th class="text-center" width="10%">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $index => $row)
                <tr>
                    <td class="text-center">{{ $students->firstItem() + $index }}</td>
                    @if($req->nis) <td>{{ $row->nis ?? '-' }}</td> @endif
                    @if($req->fullname_sis) <td class="fw-bold">{{ $row->fullname }}</td> @endif
                    @if($req->old) <td>{{ $row->dateofbirth ? date('d-m-Y', strtotime($row->dateofbirth)) : '-' }}</td> @endif
                    @if($req->adress) <td>{{ \Illuminate\Support\Str::limit($row->full_address, 40) }}</td> @endif
                    @if($req->no_hp) <td>{{ $row->mobile_phone ?? '-' }}</td> @endif
                    @if($req->fullname_par) <td>{{ $row->father_name ?? '-' }}</td> @endif
                    <td class="text-center">
                        <a href="{{ route('school.report.detail', $row->user_id) }}" target="_blank" class="btn btn-sm btn-info text-white" title="Lihat Report Siswa">
                            <i class="bi bi-file-earmark-person"></i> Report
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center py-5 text-muted">
                        <i class="bi bi-folder-x fs-2 d-block mb-2"></i>
                        Data tidak ditemukan.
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