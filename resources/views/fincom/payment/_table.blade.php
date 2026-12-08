<div class="table-responsive">
    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th class="text-center" width="105">Tanggal</th>
                <th width="175">Referensi</th>
                <th width="320">Nama Siswa</th>
                <th>Keterangan</th>
                <th class="text-end" width="125">Nilai</th>
                <th class="text-center" width="70">Opsi</th>
                <th class="text-center" width="70">Cetak</th>
            </tr>
        </thead>
        <tbody>
            @forelse($payments as $row)
                <tr>
                    <td class="text-center text-nowrap">{{ date('d M Y', strtotime($row->tdate)) }}</td>
                    <td class="text-nowrap">
                        <span class="fw-bold d-block">{{ $row->ref_no }}</span>
                        <small class="text-muted" style="font-size: 0.75rem;">
                            <i class="bi bi-person"></i> {{ $row->cashier_name ?? 'Sistem' }}
                        </small>
                    </td>
                    <td class="fw-semibold">{{ $row->student_name }}</td>
                    <td>{{ $row->note }}</td>
                    <td class="text-end fw-bold text-nowrap">{{ number_format($row->credit, 0, ',', '.') }}</td>
                    <td class="text-center">
                        <a href="{{ route('fincom.payment.edit', $row->item_id) }}" class="btn btn-xs btn-warning" title="Retur / Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                    </td>
                    <td class="text-center">
                        <a href="{{ route('fincom.payment.reportall', $row->item_id) }}" target="_blank" class="btn btn-xs btn-secondary" title="Cetak Struk">
                            <i class="bi bi-printer"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center py-5 text-muted">
                        Tidak ada data pembayaran ditemukan.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-body-tertiary">
    {{ $payments->links('pagination::bootstrap-5') }}
</div>