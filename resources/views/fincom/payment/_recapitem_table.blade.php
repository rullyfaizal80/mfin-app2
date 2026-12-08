<input type="hidden" id="ajax-total-records" value="{{ $reports->total() }}">

<div class="table-responsive">
    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th class="text-center" width="50">No</th>
                <th class="text-center" width="105">Tanggal</th>
                <th width="165">Referensi</th>
                <th width="230">Nama Siswa</th>
                <th width="110">Kelas</th>
                <th width="160">Komponen</th>
                <th>Note</th>
                <th class="text-end" width="135">Nilai (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($reports as $index => $row)
                <tr>
                    <td class="text-center">{{ ($reports->currentPage() - 1) * $reports->perPage() + $index + 1 }}</td>
                    <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                    <td class="text-nowrap">{{ $row->ref_no }}</td>
                    <td class="fw-semibold">{{ $row->fullname }}</td>
                    <td class="text-nowrap">{{ $row->class_title ?? '-' }}</td>
                    <td>{{ $row->payitem }}</td>
                    <td>{{ $row->note }}</td>
                    <td class="text-end fw-bold text-nowrap">{{ number_format($row->payment, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-muted">
                        Tidak ada data pembayaran untuk periode & komponen ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if($reports->total() > 0)
            <tfoot class="table-light">
                <tr>
                    <th colspan="7" class="text-end">GRAND TOTAL :</th>
                    <th class="text-end text-primary text-nowrap">Rp {{ number_format($grandTotal, 0, ',', '.') }}</th>
                </tr>
            </tfoot>
        @endif
    </table>
</div>

@if($reports->hasPages())
    <div class="card-footer bg-body-tertiary py-1">
        {{ $reports->links() }}
    </div>
@endif