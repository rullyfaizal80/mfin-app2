<div class="table-responsive">
    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th width="5%" class="text-center">No</th>
                <th>Nama Siswa</th>
                <th width="350" class="text-center" style="white-space: nowrap;">Aksi Laporan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $index => $row)
                <tr>
                    <td class="text-center">{{ ($students->currentPage() - 1) * $students->perPage() + $index + 1 }}</td>
                    <td class="fw-bold">{{ $row->fullname }}</td>
                    <td class="text-center">
                        <div class="btn-group btn-group-sm">
                            <a href="{{ route('fincom.payment.listyear', ['user_id' => $row->user_id, 'year' => $year]) }}"
                               class="btn btn-outline-secondary"
                               title="Daftar Pembayaran"
                               target="_blank">
                                <i class="bi bi-card-list"></i> Daftar Pembayaran
                            </a>
                            <a href="{{ route('fincom.payment.recapyear', ['user_id' => $row->user_id, 'year' => $year]) }}"
                               class="btn btn-outline-primary"
                               title="Rekap Tahunan 12 Bulan"
                               target="_blank">
                                <i class="bi bi-calendar3"></i> Rekap Tahunan
                            </a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="text-center py-4 text-muted">
                        Tidak ada data transaksi pembayaran di tahun tersebut.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($students->hasPages())
    <div class="card-footer bg-body-tertiary py-1">
        {{ $students->links() }}
    </div>
@endif