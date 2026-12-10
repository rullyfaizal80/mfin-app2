@extends('layouts.app')

@section('title', 'Rincian Tabungan | MIMHa Finance')

@section('content')
    {{-- LOADING OVERLAY --}}
    <div id="loading-overlay" style="display:none; position: fixed; top:0; left:0; width:100%; height:100%; background:rgba(255,255,255,0.8); z-index:9999; flex-direction:column; justify-content:center; align-items:center;">
        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>
        <div class="mt-2 fw-bold text-dark fs-5">Memuat Data...</div>
    </div>

    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <div>
            <h1 class="h3 mb-0">Rincian Tabungan</h1>
            <span class="text-muted">Nasabah: <strong>{{ $user->fullname }}</strong></span>
        </div>
        <div class="btn-toolbar mb-2 mb-md-0">
            <a href="{{ route('savings.index') }}" class="btn btn-sm btn-outline-secondary btn-loading">
                <i class="bi bi-arrow-left"></i> Kembali ke Daftar
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Info Saldo Header (Saldo Total Semua Waktu) --}}
    <div class="alert alert-info d-flex justify-content-between align-items-center py-2 shadow-sm">
        <span class="fw-semibold"><i class="bi bi-wallet2 me-2"></i>Total Saldo Saat Ini:</span>
        <span class="fs-5 fw-bold">Rp {{ number_format($saldo_total, 0, ',', '.') }}</span>
    </div>

    {{-- Filter Tanggal --}}
    <div class="card mb-3 border-start border-4 border-primary shadow-sm">
        <div class="card-body py-2">            
            <form action="{{ route('savings.show', $user->id) }}" method="GET" class="row g-2 align-items-end" id="filter-form">
                <div class="col-auto">
                    <label class="form-label small fw-bold mb-1">Dari Tanggal</label>
                    <input type="date" name="ffrom" id="input_ffrom" class="form-control form-control-sm" value="{{ $ffrom }}">
                </div>
                <div class="col-auto">
                    <label class="form-label small fw-bold mb-1">Sampai Tanggal</label>
                    <input type="date" name="fto" id="input_fto" class="form-control form-control-sm" value="{{ $fto }}">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-search"></i> Filter
                    </button>
                    <button type="button" onclick="printRecap()" class="btn btn-sm btn-outline-danger px-3">
                        <i class="bi bi-printer"></i> Cetak Mutasi
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Tabel Transaksi --}}
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-striped table-sm mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" width="120">Tanggal</th>
                            <th width="240">No. Ref</th>
                            <th>Uraian / Catatan</th>
                            <th class="text-end text-success" width="200">Masuk (Kredit)</th>
                            <th class="text-end text-danger" width="200">Keluar (Debit)</th>
                            <th class="text-center" width="100">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transactions as $row)
                            <tr>
                                <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                                <td class="text-nowrap fw-semibold">{{ $row->ref_no }}</td>
                                <td>{{ $row->note ?: '-' }}</td>
                                <td class="text-end text-nowrap {{ $row->credit > 0 ? 'text-success fw-bold' : 'text-muted' }}">
                                    {{ $row->credit > 0 ? number_format($row->credit, 0, ',', '.') : '-' }}
                                </td>
                                <td class="text-end text-nowrap {{ $row->debit > 0 ? 'text-danger fw-bold' : 'text-muted' }}">
                                    {{ $row->debit > 0 ? number_format($row->debit, 0, ',', '.') : '-' }}
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-xs btn-outline-danger py-0" title="Hapus Transaksi" 
                                            data-bs-toggle="modal" data-bs-target="#deleteModal" 
                                            data-id="{{ $row->treceivable_id }}">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">Tidak ada transaksi pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($transactions->hasPages())
            <div class="card-footer bg-white d-flex justify-content-end pagination-links">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Otorisasi Hapus Transaksi --}}
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteModalLabel">Otorisasi Hapus Transaksi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formDeleteTransaction" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body">
                        <p>Masukkan username dan kata sandi Admin Anda untuk membatalkan dan menghapus transaksi ini. Saldo akan dikalkulasi ulang.</p>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Username Admin</label>
                            <input type="text" name="admin_username" class="form-control" required autocomplete="off">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Password Admin</label>
                            <input type="password" name="admin_password" class="form-control" required autocomplete="off">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">Hapus Transaksi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const loader = document.getElementById('loading-overlay');

            // 1. Loading saat klik Filter
            const form = document.getElementById('filter-form');
            if (form) {
                form.addEventListener('submit', () => loader.style.display = 'flex');
            }

            // 2. Loading saat klik tombol Kembali
            document.querySelectorAll('.btn-loading').forEach(btn => {
                btn.addEventListener('click', () => loader.style.display = 'flex');
            });

            // 3. Loading saat klik Pagination
            document.querySelectorAll('.pagination-links a').forEach(link => {
                link.addEventListener('click', () => loader.style.display = 'flex');
            });

            // 4. Set action URL pada Modal Hapus Transaksi
            const deleteModal = document.getElementById('deleteModal');
            if (deleteModal) {
                deleteModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    const recordId = button.getAttribute('data-id');
                    const deleteForm = document.getElementById('formDeleteTransaction');
                    deleteForm.action = "{{ url('fincom/savings/delete') }}/" + recordId;
                });
            }
        });

        // Fix Back Button Browser
        window.addEventListener('pageshow', function(event) {
            const loader = document.getElementById('loading-overlay');
            if (event.persisted && loader) {
                loader.style.display = 'none';
            }
        });

        // Fungsi Cetak dengan Filter Tanggal
        function printRecap() {
            const ffrom = document.getElementById('input_ffrom').value;
            const fto = document.getElementById('input_fto').value;
            const url = "{{ route('savings.print', $user->id) }}" + "?ffrom=" + encodeURIComponent(ffrom) + "&fto=" + encodeURIComponent(fto);
            window.open(url, '_blank');
        }
    </script>
@endpush