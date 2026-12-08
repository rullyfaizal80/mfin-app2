@extends('layouts.app')

@section('title', $page_title)

@section('content')
<style>
    /* Styling form filter adaptif Light & Dark Mode */
    .filter-box {
        background-color: var(--bs-tertiary-bg);
        color: var(--bs-body-color);
        padding: 15px;
        border: 1px solid var(--bs-border-color);
        border-radius: 6px;
        margin-bottom: 20px;
    }

    /* Styling Dropdown Pencarian Siswa adaptif Light & Dark Mode */
    #student-list {
        display: none;
        position: absolute;
        background-color: var(--bs-body-bg);
        color: var(--bs-body-color);
        border: 1px solid var(--bs-border-color);
        min-width: 450px;
        max-width: 90vw;
        max-height: 240px;
        overflow-y: auto;
        overflow-x: auto;
        z-index: 1000;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
        border-radius: 0 0 6px 6px;
    }
    .res-fnis-item {
        padding: 8px 12px;
        border-bottom: 1px solid var(--bs-border-color-translucent);
        cursor: pointer;
        font-size: 13px;
        white-space: nowrap;
    }
    .res-fnis-item:hover {
        background-color: var(--bs-tertiary-bg);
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

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">{{ $page_title }}</h1>
</div>

{{-- FORM FILTER OTOMATIS (TANPA TOMBOL CARI & FILTER) --}}
<form id="filter-form" action="{{ route('fincom.payment.report') }}" method="GET" autocomplete="off">
    <div class="filter-box">
        <div class="row g-3 align-items-end">
            {{-- Pencarian Siswa Otomatis --}}
            <div class="col-md-6 position-relative">
                <label class="fw-bold mb-1">NIS / Nama :</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text text-muted" style="cursor: default;">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="fnis" id="fnis" class="form-control" value="{{ $fnis }}" placeholder="Ketik NIS atau Nama siswa...">
                    <button type="button"
                            id="btn-clear-fnis"
                            class="btn btn-outline-secondary {{ empty($userId) ? 'd-none' : '' }}"
                            title="Hapus pilihan siswa">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <input type="hidden" name="user_id" id="user_id" value="{{ $userId }}">
                </div>
                <div id="student-list"></div>
            </div>

            {{-- Tahun --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1">Tahun :</label>
                <select name="year" id="year" class="form-select form-select-sm auto-filter">
                    @for($y = date('Y') + 1; $y >= 2015; $y--)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>
        </div>
    </div>
</form>

{{-- TABEL DATA (INITIAL KOSONG + AJAX LOADING) --}}
<div class="card shadow-sm">
    <div class="card-body p-0 position-relative" id="table-wrapper" style="min-height: 220px;">
        <div class="table-responsive">
            <table class="table table-bordered table-striped mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th width="5%" class="text-center">No</th>
                        <th>Nama Siswa</th>
                        <th width="350" class="text-center" style="white-space: nowrap;">Aksi Laporan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="3" style="height: 180px;"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="table-loading-overlay">
            <div class="text-center">
                <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                    <span class="visually-hidden">Memuat data...</span>
                </div>
                <div class="fw-bold mt-2 text-primary">Memuat Rekap Siswa...</div>
            </div>
        </div>
    </div>
</div>

{{-- SCRIPT PENCARIAN & AUTO-LOAD AJAX --}}
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

        let searchTimer = null;
        let searchRequest = null;
        let tableRequest = null;

        function showLoading() {
            if ($("#table-wrapper .table-loading-overlay").length === 0) {
                $("#table-wrapper").append(`
                    <div class="table-loading-overlay">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                                <span class="visually-hidden">Memuat data...</span>
                            </div>
                            <div class="fw-bold mt-2 text-primary">Memuat Rekap Siswa...</div>
                        </div>
                    </div>
                `);
            }
        }

        function loadReportData(url = null) {
            showLoading();
            if (tableRequest) {
                tableRequest.abort();
            }

            if (!url) {
                url = "{{ route('fincom.payment.report') }}?" + $("#filter-form").serialize();
            }

            tableRequest = $.get(url, function(html) {
                $("#table-wrapper").html(html);
            }).fail(function(xhr, status) {
                if (status !== 'abort') {
                    $("#table-wrapper").html('<div class="p-4 text-center text-danger">Gagal memuat data rekap siswa.</div>');
                }
            });
        }

        // Load awal otomatis
        loadReportData();

        // Otomatis load saat dropdown Tahun diubah
        $(".auto-filter").on("change", function() {
            loadReportData();
        });

        // Cegah submit form manual saat menekan Enter
        $("#filter-form").on("submit", function(e) {
            e.preventDefault();
            $("#student-list").slideUp(150);
            loadReportData();
        });

        // Live Search Siswa Otomatis saat mengetik
        $("#fnis").on("input", function() {
            var keyword = $(this).val().trim();
            var prevUserId = $("#user_id").val();

            // Reset pilihan siswa & sembunyikan tombol X jika teks diubah manual
            $("#user_id").val("");
            $("#btn-clear-fnis").addClass("d-none");

            clearTimeout(searchTimer);

            if (keyword === "") {
                $("#student-list").slideUp(150).empty();
                if (prevUserId !== "") {
                    loadReportData();
                }
                return;
            }

            searchTimer = setTimeout(function() {
                if (searchRequest) {
                    searchRequest.abort();
                }

                $("#student-list").html('<div class="p-2 text-center text-muted small">Mencari...</div>').slideDown(100);

                searchRequest = $.post("{{ url('fincom/payment/ajax-getnis') }}", { nis: keyword }, function(data) {
                    $("#student-list").html(data);
                }).fail(function(xhr, status) {
                    if (status !== 'abort') {
                        $("#student-list").html('<div class="p-2 text-center text-danger small">Server Error.</div>');
                    }
                });
            }, 300);
        });

        // Munculkan kembali dropdown jika difokuskan
        $("#fnis").on("focus", function() {
            if ($(this).val().trim().length > 0 && $("#student-list").children().length > 0 && $("#user_id").val() === "") {
                $("#student-list").slideDown(150);
            }
        });

        // Pilih siswa dari hasil pencarian -> tampilkan tombol X & langsung filter tabel
        $(document).on("click", ".res-fnis-item", function() {
            var userId = $(this).attr('data-user_id');
            var userName = $(this).attr('data-user_name');
            var userNis = $(this).attr('data-user_nis');

            $("#fnis").val(userNis + ' - ' + userName);
            $("#user_id").val(userId);
            $("#btn-clear-fnis").removeClass("d-none");
            $("#student-list").slideUp(150);

            loadReportData();
        });

        // Klik tombol X -> hapus nama siswa terpilih & muat ulang semua data tahun aktif
        $("#btn-clear-fnis").on("click", function() {
            $("#fnis").val("").focus();
            $("#user_id").val("");
            $("#student-list").slideUp(150).empty();
            $(this).addClass("d-none");

            loadReportData();
        });

        // Tutup dropdown jika klik di luar
        $(document).mouseup(function(e) {
            var container = $("#student-list");
            var input = $("#fnis");
            if (!container.is(e.target) && container.has(e.target).length === 0 && !input.is(e.target)) {
                container.slideUp(150);
            }
        });

        // Paginasi via AJAX (pertahankan filter aktif)
        $(document).on("click", "#table-wrapper .pagination a", function(e) {
            e.preventDefault();
            var href = $(this).attr("href");
            if (!href) return;

            var pageUrl = new URL(href, window.location.origin);
            var pageNum = pageUrl.searchParams.get("page") || 1;
            var targetUrl = "{{ route('fincom.payment.report') }}?" + $("#filter-form").serialize() + "&page=" + pageNum;

            loadReportData(targetUrl);
        });
    });
</script>
@endsection