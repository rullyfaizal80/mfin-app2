<div class="table-responsive">
    <table class="table table-hover table-striped table-sm mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th width="50" class="ps-3">No</th>
                <th>Nama Nasabah</th>
                <th width="160">ID (NIS/NIK)</th>
                <th width="150" class="text-center">Trans. Terakhir</th>
                <th width="180" class="text-end">Saldo Saat Ini</th>
                <th width="110" class="text-center">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($savings as $index => $row)
                <tr>
                    <td class="ps-3">{{ $savings->firstItem() + $index }}</td>
                    <td>
                        <strong>{{ $row->fullname }}</strong>
                    </td>
                    <td>{{ $row->identity_number }}</td>
                    <td class="text-center text-muted small">
                        {{ $row->last_transaction ? date('d-m-Y', strtotime($row->last_transaction)) : '-' }}
                    </td>
                    <td class="text-end fw-bold text-primary">
                        Rp {{ number_format($row->total_saldo, 0, ',', '.') }}
                    </td>
                    <td class="text-center">
                        <a href="{{ route('savings.show', $row->user_id) }}" class="btn btn-xs btn-info text-white" title="Lihat Rincian">
                            <i class="bi bi-list-ul"></i> Rincian
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center py-4 text-muted">Belum ada data tabungan yang cocok.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($savings->hasPages())
    <div class="p-3 border-top pagination-links d-flex justify-content-end">
        {{ $savings->links() }}
    </div>
@endif