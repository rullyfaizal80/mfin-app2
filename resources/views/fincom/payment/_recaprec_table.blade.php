@if(count($receivables) == 0)
    <div class="alert alert-warning text-center m-3">
        <i class="bi bi-info-circle fs-4 d-block mb-2"></i>
        Tidak ada data piutang (tunggakan) pada komponen dan tahun tersebut.
    </div>
@else
    {{-- DIV KHUSUS GRAND TOTAL PIUTANG DI ATAS TABEL --}}
    <div class="p-3 pb-0">
        <div class="p-3 rounded border shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2"
             style="background-color: var(--bs-tertiary-bg); border-left: 5px solid #dc3545 !important;">
            <div>
                <div class="fw-bold text-uppercase" style="letter-spacing: 0.5px;">Grand Total Piutang</div>
                <small class="text-muted">Akumulasi seluruh tunggakan siswa sesuai filter terpilih</small>
            </div>
            <h4 class="mb-0 fw-bold text-danger">
                Rp {{ number_format($grandTotal, 0, ',', '.') }}
            </h4>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-end px-3 pt-3 pb-2 border-bottom">
        <h5 class="mb-0 text-danger">Daftar Tunggakan Siswa</h5>
        <span class="badge bg-danger">Total: {{ $receivables->total() }} Data</span>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-striped table-hover mb-0 align-middle">
            <thead class="table-light text-center">
                <tr>
                    <th width="16%">Komponen</th>
                    <th width="10%">Tanggal</th>
                    <th width="15%">Referensi</th>
                    <th width="21%">Nama Siswa</th>
                    <th width="10%">Kelas</th>
                    <th>Keterangan</th>
                    <th width="13%">Nilai Piutang (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($receivables as $row)
                    <tr>
                        <td>{{ $row->komponen }}</td>
                        <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td class="text-center text-nowrap">{{ $row->ref_no }}</td>
                        <td class="fw-bold">{{ $row->fullname }}</td>
                        <td class="text-center text-nowrap">{{ $row->class ?? '-' }}</td>
                        <td>{{ $row->note }}</td>
                        <td class="text-end fw-bold text-danger text-nowrap">{{ number_format($row->payment, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if(method_exists($receivables, 'hasPages') && $receivables->hasPages())
        <div class="card-footer d-flex justify-content-end pb-0 pt-3 pagination-container">
            {{ $receivables->links() }}
        </div>
    @endif
@endif