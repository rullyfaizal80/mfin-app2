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

    /* Loading Overlay adaptif Light & Dark Mode */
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
        z-index: 10;
    }
</style>

{{-- HEADER HALAMAN --}}
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">{{ $page_title }}</h1>
    <a href="{{ route('fincom.payment.recapitem.print', ['month' => $month, 'year' => $year, 'fpayitem' => $fpayitem]) }}"
       id="btn-print"
       target="_blank"
       class="btn btn-secondary btn-sm disabled"
       aria-disabled="true"
       title="Cetak Laporan">
        <i class="bi bi-printer"></i> Cetak Laporan
    </a>
</div>

{{-- FORM FILTER OTOMATIS (TANPA TOMBOL TAMPILKAN) --}}
<form id="filter-form" action="{{ route('fincom.payment.recapitem') }}" method="GET" autocomplete="off">
    <div class="filter-box">
        <div class="row g-3 align-items-end">
            {{-- Filter Bulan --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1">Bulan :</label>
                <select name="month" id="month" class="form-select form-select-sm auto-filter">
                    <option value="">- Semua Bulan -</option>
                    <option value="01" {{ $month == '01' ? 'selected' : '' }}>Januari</option>
                    <option value="02" {{ $month == '02' ? 'selected' : '' }}>Februari</option>
                    <option value="03" {{ $month == '03' ? 'selected' : '' }}>Maret</option>
                    <option value="04" {{ $month == '04' ? 'selected' : '' }}>April</option>
                    <option value="05" {{ $month == '05' ? 'selected' : '' }}>Mei</option>
                    <option value="06" {{ $month == '06' ? 'selected' : '' }}>Juni</option>
                    <option value="07" {{ $month == '07' ? 'selected' : '' }}>Juli</option>
                    <option value="08" {{ $month == '08' ? 'selected' : '' }}>Agustus</option>
                    <option value="09" {{ $month == '09' ? 'selected' : '' }}>September</option>
                    <option value="10" {{ $month == '10' ? 'selected' : '' }}>Oktober</option>
                    <option value="11" {{ $month == '11' ? 'selected' : '' }}>November</option>
                    <option value="12" {{ $month == '12' ? 'selected' : '' }}>Desember</option>
                </select>
            </div>

            {{-- Filter Tahun --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1">Tahun :</label>
                <select name="year" id="year" class="form-select form-select-sm auto-filter">
                    @for($y = date('Y') + 1; $y >= 2015; $y--)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>

            {{-- Filter Komponen --}}
            <div class="col-md-6">
                <label class="fw-bold mb-1">Komponen Pembayaran :</label>
                <select name="fpayitem" id="fpayitem" class="form-select form-select-sm auto-filter">
                    <option value="0">- Semua Komponen -</option>
                    @foreach($payitems as $pi)
                        <option value="{{ $pi->id }}" {{ (string) $fpayitem === (string) $pi->id ? 'selected' : '' }}>
                            {{ $pi->title }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
</form>

{{-- CARD TABEL DATA (INITIAL KOSONG + AJAX LOADING) --}}
<div class="card shadow-sm">
    <div class="card-body p-0 position-relative" id="table-wrapper" style="min-height: 220px;">
        <div class="table-responsive">
            <table class="table table-bordered table-striped mb-0 align-middle">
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
                    <tr>
                        <td colspan="8" style="height: 180px;"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="table-loading-overlay">
            <div class="text-center">
                <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                    <span class="visually-hidden">Memuat data...</span>
                </div>
                <div class="fw-bold mt-2 text-primary">Memuat Rekap Pembayaran...</div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        let currentRequest = null;

        function showLoading() {
            if ($("#table-wrapper .table-loading-overlay").length === 0) {
                $("#table-wrapper").append(`
                    <div class="table-loading-overlay">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                                <span class="visually-hidden">Memuat data...</span>
                            </div>
                            <div class="fw-bold mt-2 text-primary">Memuat Rekap Pembayaran...</div>
                        </div>
                    </div>
                `);
            }
        }

        function updatePrintButton(totalRecords) {
            const queryStr = $("#filter-form").serialize();
            const printUrl = "{{ route('fincom.payment.recapitem.print') }}?" + queryStr;
            const $btnPrint = $("#btn-print");

            $btnPrint.attr("href", printUrl);
            if (totalRecords > 0) {
                $btnPrint.removeClass("disabled btn-secondary").addClass("btn-outline-danger").removeAttr("aria-disabled");
            } else {
                $btnPrint.addClass("disabled btn-secondary").removeClass("btn-outline-danger").attr("aria-disabled", "true");
            }
        }

        function loadRecapItems(url = null) {
            showLoading();
            if (currentRequest) {
                currentRequest.abort();
            }

            if (!url) {
                url = "{{ route('fincom.payment.recapitem') }}?" + $("#filter-form").serialize();
            }

            currentRequest = $.get(url, function(html) {
                $("#table-wrapper").html(html);
                const total = parseInt($("#ajax-total-records").val() || 0);
                updatePrintButton(total);
            }).fail(function(xhr, status) {
                if (status !== 'abort') {
                    $("#table-wrapper").html('<div class="p-4 text-center text-danger">Gagal memuat data rekap pembayaran.</div>');
                    updatePrintButton(0);
                }
            });
        }

        // Load data otomatis saat halaman pertama kali dibuka
        loadRecapItems();

        // Auto-load setiap kali dropdown Bulan, Tahun, atau Komponen diubah
        $(".auto-filter").on("change", function() {
            loadRecapItems();
        });

        // Paginasi via AJAX (pertahankan filter aktif + nomor halaman)
        $(document).on("click", "#table-wrapper .pagination a", function(e) {
            e.preventDefault();
            var href = $(this).attr("href");
            if (!href) return;

            var pageUrl = new URL(href, window.location.origin);
            var pageNum = pageUrl.searchParams.get("page") || 1;
            var targetUrl = "{{ route('fincom.payment.recapitem') }}?" + $("#filter-form").serialize() + "&page=" + pageNum;

            loadRecapItems(targetUrl);
        });
    });
</script>
@endsection