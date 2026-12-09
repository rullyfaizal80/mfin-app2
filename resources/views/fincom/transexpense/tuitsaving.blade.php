@extends('layouts.app')

@section('title', $page_title)

@section('content')
<style>
    .filter-box {
        background-color: var(--bs-tertiary-bg);
        color: var(--bs-body-color);
        padding: 15px;
        border: 1px solid var(--bs-border-color);
        border-radius: 6px;
        margin-bottom: 20px;
    }

    .grand-total-box {
        background-color: var(--bs-tertiary-bg);
        color: var(--bs-body-color);
        border: 1px solid var(--bs-border-color);
        border-left: 5px solid #198754;
        border-radius: 6px;
        padding: 14px 18px;
        margin-bottom: 20px;
    }

    /* Loading Overlay adaptif Light & Dark Mode (posisi atas) */
    .table-loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        min-height: 220px;
        background-color: rgba(var(--bs-body-bg-rgb), 0.85);
        display: flex;
        justify-content: center;
        align-items: flex-start;
        padding-top: 65px;
        z-index: 20;
        border-radius: 6px;
    }
</style>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">{{ $page_title }}</h1>
</div>

{{-- FORM FILTER --}}
<form id="filter-form" action="{{ route('fincom.transexpense.tuitsaving') }}" method="GET" autocomplete="off" class="d-print-none">
    <input type="hidden" name="filter" value="1">
    <div class="filter-box">
        <div class="row g-2 align-items-end">
            
            {{-- Jenis Pembayaran --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1 small">Jenis Pembayaran :</label>
                <select name="fpayitem" class="form-select form-select-sm">
                    <option value="0">-- Semua Jenis --</option>
                    @foreach($payitems as $pitem)
                        <option value="{{ $pitem->id }}" {{ $fpayitem == $pitem->id ? 'selected' : '' }}>{{ $pitem->title }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Tanggal Awal --}}
            <div class="col-auto" style="width: 145px;">
                <label class="fw-bold mb-1 small">Dari :</label>
                <input type="date" name="awal" class="form-control form-control-sm" value="{{ $awal }}">
            </div>

            {{-- Tanggal Akhir --}}
            <div class="col-auto" style="width: 145px;">
                <label class="fw-bold mb-1 small">Sampai :</label>
                <input type="date" name="akhir" class="form-control form-control-sm" value="{{ $akhir }}">
            </div>

            {{-- Kasir --}}
            <div class="col-md-2">
                <label class="fw-bold mb-1 small">Kasir :</label>
                <select name="cas_id" class="form-select form-select-sm">
                    <option value="0">-- Semua Kasir --</option>
                    @foreach($cass as $cas)
                        <option value="{{ $cas->id }}" {{ $cas_id == $cas->id ? 'selected' : '' }}>{{ $cas->fullname }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Tipe Transaksi --}}
            <div class="col-md-2">
                <label class="fw-bold mb-1 small">Tipe :</label>
                <select name="iscash" class="form-select form-select-sm">
                    <option value="all" {{ $iscash == 'all' ? 'selected' : '' }}>Semua</option>
                    <option value="yes" {{ $iscash == 'yes' ? 'selected' : '' }}>Tunai</option>
                    <option value="no" {{ $iscash == 'no' ? 'selected' : '' }}>Non-Tunai</option>
                </select>
            </div>

            {{-- Tombol Aksi --}}
            <div class="col">
                <div class="d-flex gap-2 justify-content-end">
                    <button type="submit" id="btn-tampilkan" class="btn btn-primary btn-sm w-100">
                        Tampilkan
                    </button>
                    
                    <span id="print-btn-wrapper" class="{{ ($isFilter && (count($terima) > 0 || count($keluar) > 0 || count($retur) > 0)) ? 'w-100' : 'd-none' }}">
                        <a href="{{ route('fincom.transexpense.tuitsaving.print', request()->query()) }}" target="_blank" class="btn btn-outline-danger btn-sm w-100" title="Cetak Laporan">
                            <i class="bi bi-printer"></i> Cetak
                        </a>
                    </span>
                </div>
            </div>

        </div>
    </div>
</form>

{{-- AREA HASIL PENCARIAN (DIBUNGKUS #result-wrapper UNTUK LOADING OVERLAY & AJAX) --}}
<div id="result-wrapper" class="position-relative" style="min-height: 220px;">
    @if($isFilter)

        @php
            $grandTotal = ($totalTerima ?? 0) - ($totalKeluar ?? 0) - ($totalRetur ?? 0);
        @endphp

        {{-- DIV KHUSUS GRAND TOTAL DI ATAS TABEL PENERIMAAN --}}
        <div class="grand-total-box shadow-sm">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="fw-bold text-uppercase" style="letter-spacing: 0.5px;">Grand Total (Saldo Bersih)</div>
                    <small class="text-muted">Penerimaan &minus; Pengeluaran &minus; Retur</small>
                </div>
                <h4 class="mb-0 fw-bold {{ $grandTotal >= 0 ? 'text-success' : 'text-danger' }}">
                    Rp {{ number_format($grandTotal, 0, ',', '.') }}
                </h4>
            </div>
        </div>

        {{-- BAGIAN 1: PENERIMAAN --}}
        <div class="d-flex justify-content-between align-items-end mb-2 mt-3 border-bottom pb-2">
            <h5 class="mb-0 text-primary">A. Penerimaan</h5>
            <h5 class="mb-0 text-primary fw-bold">Total: Rp {{ number_format($totalTerima, 0, ',', '.') }}</h5>
        </div>
        <div class="card shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="50">No</th>
                                <th class="text-center" width="100">Tanggal</th>
                                <th width="160">Referensi</th>
                                <th width="220">Nama Siswa</th>
                                <th width="160">Komponen</th>
                                <th>Note</th>
                                <th class="text-end" width="135">Nilai (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($terima as $index => $row)
                                <tr>
                                    <td class="text-center">{{ $terima->firstItem() + $index }}</td>
                                    <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                                    <td class="text-nowrap">{{ $row->ref_no }}</td>
                                    <td class="fw-bold">{{ $row->fullname }}</td>
                                    <td>{{ $row->payitem }}</td>
                                    <td>{{ $row->note }}</td>
                                    <td class="text-end fw-bold text-success text-nowrap">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Tidak ada data penerimaan pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($terima->hasPages())
                <div class="card-footer d-flex justify-content-end pb-0 pt-3">{{ $terima->links() }}</div>
            @endif
        </div>

        {{-- BAGIAN 2: PENGELUARAN / PENARIKAN TABUNGAN --}}
        <div class="d-flex justify-content-between align-items-end mb-2 mt-4 border-bottom pb-2">
            <h5 class="mb-0 text-danger">B. Pengeluaran</h5>
            <h5 class="mb-0 text-danger fw-bold">Total: Rp {{ number_format($totalKeluar, 0, ',', '.') }}</h5>
        </div>
        <div class="card shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="50">No</th>
                                <th class="text-center" width="100">Tanggal</th>
                                <th width="160">Referensi</th>
                                <th width="220">Nama Siswa</th>
                                <th width="160">Komponen</th>
                                <th>Note</th>
                                <th class="text-end" width="135">Nilai (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($keluar as $index => $row)
                                <tr>
                                    <td class="text-center">{{ $keluar->firstItem() + $index }}</td>
                                    <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                                    <td class="text-nowrap">{{ $row->ref_no }}</td>
                                    <td class="fw-bold">{{ $row->fullname }}</td>
                                    <td>{{ $row->payitem }}</td>
                                    <td>{{ $row->note }}</td>
                                    <td class="text-end fw-bold text-danger text-nowrap">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Tidak ada data penarikan tabungan pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($keluar->hasPages())
                <div class="card-footer d-flex justify-content-end pb-0 pt-3">{{ $keluar->links() }}</div>
            @endif
        </div>

        {{-- BAGIAN 3: RETUR TRANSAKSI --}}
        <div class="d-flex justify-content-between align-items-end mb-2 mt-4 border-bottom pb-2">
            <h5 class="mb-0 text-warning">C. Retur</h5>
            <h5 class="mb-0 text-warning fw-bold">Total: Rp {{ number_format($totalRetur, 0, ',', '.') }}</h5>
        </div>
        <div class="card shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="50">No</th>
                                <th class="text-center" width="100">Tanggal</th>
                                <th width="160">Referensi</th>
                                <th width="220">Nama Siswa</th>
                                <th width="160">Komponen</th>
                                <th>Note</th>
                                <th class="text-end" width="135">Nilai (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($retur as $index => $row)
                                <tr>
                                    <td class="text-center">{{ $retur->firstItem() + $index }}</td>
                                    <td class="text-center text-nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                                    <td class="text-nowrap">{{ $row->ref_no }}</td>
                                    <td class="fw-bold">{{ $row->fullname }}</td>
                                    <td>{{ $row->payitem }}</td>
                                    <td>{{ $row->note }}</td>
                                    <td class="text-end fw-bold text-warning text-nowrap">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Tidak ada data retur transaksi pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($retur->hasPages())
                <div class="card-footer d-flex justify-content-end pb-0 pt-3">{{ $retur->links() }}</div>
            @endif
        </div>

    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-search text-secondary" style="font-size: 3rem;"></i>
            <h5 class="mt-3">Pilih Filter Pencarian</h5>
            <p>Silakan sesuaikan jenis, tanggal, dan kasir, lalu klik "Tampilkan".</p>
        </div>
    @endif
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        let activeRequest = null;

        function showLoading() {
            $("#btn-tampilkan")
                .prop("disabled", true)
                .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memuat...');

            if ($("#result-wrapper .table-loading-overlay").length === 0) {
                $("#result-wrapper").append(`
                    <div class="table-loading-overlay">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                                <span class="visually-hidden">Memuat data...</span>
                            </div>
                            <div class="fw-bold mt-2 text-primary">Memuat Rekap Transaksi...</div>
                        </div>
                    </div>
                `);
            }
        }

        function hideLoading() {
            $("#btn-tampilkan").prop("disabled", false).html('Tampilkan');
            $("#result-wrapper .table-loading-overlay").remove();
        }

        function fetchReport(targetUrl) {
            showLoading();

            if (activeRequest) {
                activeRequest.abort();
            }

            activeRequest = $.get(targetUrl, function(responseHtml) {
                const $parsed = $("<div>").html(responseHtml);
                const newResult = $parsed.find("#result-wrapper").html();
                const newPrintBtn = $parsed.find("#print-btn-wrapper").html();
                const newPrintClass = $parsed.find("#print-btn-wrapper").attr("class");

                if (newResult !== undefined) {
                    $("#result-wrapper").html(newResult);
                }
                if (newPrintBtn !== undefined) {
                    $("#print-btn-wrapper").attr("class", newPrintClass).html(newPrintBtn);
                }

                // Perbarui URL di address bar agar state filter tetap sinkron
                window.history.replaceState({}, "", targetUrl);
            }).fail(function(xhr, status) {
                if (status !== 'abort') {
                    $("#result-wrapper").html('<div class="alert alert-danger text-center my-4">Gagal memuat data transaksi. Silakan coba lagi.</div>');
                }
            }).always(function() {
                hideLoading();
            });
        }

        // Submit form filter via AJAX dengan animasi loading
        $("#filter-form").on("submit", function(e) {
            e.preventDefault();
            const url = $(this).attr("action") + "?" + $(this).serialize();
            fetchReport(url);
        });

        // Klik paginasi tabel A, B, atau C via AJAX dengan animasi loading
        $(document).on("click", "#result-wrapper .pagination a", function(e) {
            e.preventDefault();
            const href = $(this).attr("href");
            if (href) {
                fetchReport(href);
            }
        });
    });
</script>
@endsection