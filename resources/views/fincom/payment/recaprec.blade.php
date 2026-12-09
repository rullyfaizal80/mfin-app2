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
<form id="filterForm" data-is-filter="{{ $isFilter ? '1' : '0' }}" action="{{ route('fincom.payment.recaprec') }}" method="GET" autocomplete="off" class="d-print-none">
    <input type="hidden" name="filter" value="1">
    <div class="filter-box">
        <div class="row g-2 align-items-end">
            
            {{-- Jenis Pembayaran --}}
            <div class="col-md-5">
                <label class="fw-bold mb-1 small">Jenis Pembayaran :</label>
                <select name="fpayitem" id="fpayitem" class="form-select form-select-sm">
                    <option value="all">-- Semua Jenis Pembayaran --</option>
                    @foreach($payitems as $pitem)
                        <option value="{{ $pitem->id }}" {{ $fpayitem == $pitem->id ? 'selected' : '' }}>
                            {{ $pitem->title }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Tahun (Dropdown) --}}
            <div class="col-auto" style="width: 150px;">
                <label class="fw-bold mb-1 small">Tahun :</label>
                <select name="year" id="year" class="form-select form-select-sm text-center">
                    @for($y = date('Y') + 1; $y >= 2015; $y--)
                        <option value="{{ $y }}" {{ (string)$year === (string)$y ? 'selected' : '' }}>
                            {{ $y }}
                        </option>
                    @endfor
                </select>
            </div>

            {{-- Tombol --}}
            <div class="col">
                <div class="d-flex gap-2 justify-content-start">
                    <button type="submit" id="btnFilter" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-search"></i> Filter
                    </button>
                    
                    <a id="btnPrint" href="{{ route('fincom.payment.recaprec.print', request()->query()) }}" target="_blank" class="btn btn-outline-danger btn-sm px-4 {{ $isFilter ? '' : 'd-none' }}" title="Cetak Laporan">
                        <i class="bi bi-printer"></i> Print
                    </a>
                </div>
            </div>

        </div>
    </div>
</form>

{{-- AREA HASIL PENCARIAN (AJAX + LOADING OVERLAY) --}}
<div class="card shadow-sm">
    <div class="card-body p-0 position-relative" id="table-wrapper" style="min-height: 220px;">
        <div class="text-center py-5 text-muted">
            <i class="bi bi-search text-secondary" style="font-size: 3rem;"></i>
            <h5 class="mt-3">Pilih Filter Pencarian</h5>
            <p class="mb-0">Silakan pilih jenis pembayaran dan tahun, lalu klik "Filter".</p>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        let activeRequest = null;

        function showLoading() {
            $("#btnFilter")
                .prop("disabled", true)
                .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memuat...');

            if ($("#table-wrapper .table-loading-overlay").length === 0) {
                $("#table-wrapper").append(`
                    <div class="table-loading-overlay">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                                <span class="visually-hidden">Memuat data...</span>
                            </div>
                            <div class="fw-bold mt-2 text-primary">Sedang Merekap Piutang...</div>
                        </div>
                    </div>
                `);
            }
        }

        function hideLoading() {
            $("#btnFilter")
                .prop("disabled", false)
                .html('<i class="bi bi-search"></i> Filter');
            $("#table-wrapper .table-loading-overlay").remove();
        }

        function loadRecapRec(url = null) {
            showLoading();

            const queryStr = $("#filterForm").serialize();
            if (!url) {
                url = "{{ route('fincom.payment.recaprec') }}?" + queryStr;
            }

            if (activeRequest) {
                activeRequest.abort();
            }

            activeRequest = $.get(url, function(html) {
                $("#table-wrapper").html(html);

                const printUrl = "{{ route('fincom.payment.recaprec.print') }}?" + queryStr;
                $("#btnPrint").attr("href", printUrl).removeClass("d-none");

                window.history.replaceState({}, "", url);
            }).fail(function(xhr, status) {
                if (status !== 'abort') {
                    $("#table-wrapper").html('<div class="p-4 text-center text-danger">Gagal memuat data piutang. Silakan coba lagi.</div>');
                }
            }).always(function() {
                hideLoading();
            });
        }

        $("#filterForm").on("submit", function(e) {
            e.preventDefault();
            loadRecapRec();
        });

        $(document).on("click", "#table-wrapper .pagination a", function(e) {
            e.preventDefault();
            const href = $(this).attr("href");
            if (href) {
                loadRecapRec(href);
            }
        });

        if ($("#filterForm").data("is-filter") == 1) {
            loadRecapRec();
        }
    });
</script>
@endsection