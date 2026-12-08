@extends('layouts.app')

@section('title', 'Daftar Pembayaran')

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
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
        border-radius: 0 0 6px 6px;
    }
    .res-fnis-item {
        padding: 8px 12px;
        border-bottom: 1px solid var(--bs-border-color);
        color: var(--bs-body-color);
        cursor: pointer;
        font-size: 13px;
        white-space: nowrap;
    }
    .res-fnis-item:hover {
        background-color: var(--bs-tertiary-bg);
    }
    .res-fnis-item strong {
        color: var(--bs-primary);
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

@php
    $currentYear = (int) date('Y');
    $minDbYear   = \Illuminate\Support\Facades\DB::table('sis_treceivable')
        ->where('ttype', 'tuition_payment')
        ->min(\Illuminate\Support\Facades\DB::raw('YEAR(tdate)'));
    $startYear   = $minDbYear ? min((int) $minDbYear, $currentYear - 15) : ($currentYear - 15);
@endphp

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">Daftar Pembayaran</h1>
    <a href="{{ route('fincom.payment.create') }}" class="btn btn-success btn-sm">
        <i class="bi bi-plus-lg"></i> Tambah Pembayaran
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show d-flex justify-content-between align-items-center" role="alert">
        <div>
            <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
            @if(session('print_receipt_url'))
                <a href="{{ session('print_receipt_url') }}" target="_blank" class="btn btn-sm btn-outline-success ms-2 btn-open-receipt">
                    <i class="bi bi-printer"></i> Buka Struk Pembayaran
                </a>
            @endif
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('print_receipt_url'))
    <div id="auto-print-receipt" data-url="{{ session('print_receipt_url') }}" class="d-none"></div>
@endif

{{-- FORM FILTER OTOMATIS (TANPA TOMBOL FILTER) --}}
<form id="filter-form" action="{{ route('fincom.payment.index') }}" method="GET" autocomplete="off">
    <div class="filter-box">
        <div class="row g-3 align-items-end">
            {{-- KOLOM 1: PENCARIAN SISWA OTOMATIS --}}
            <div class="col-md-6 position-relative">
                <label class="fw-bold mb-1">NIS / Nama Siswa :</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text text-muted" style="cursor: default;">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="fnis" id="fnis" class="form-control" value="{{ $fnis }}" placeholder="Ketik NIS atau Nama siswa...">
                    <button type="button" id="clear-student" class="btn btn-outline-secondary {{ empty($fnis) ? 'd-none' : '' }}" title="Hapus filter siswa">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <input type="hidden" name="user_id" id="user_id" value="{{ $user_id }}">
                </div>
                <div id="student-list"></div>
            </div>

            {{-- KOLOM 2: BULAN --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1">Bulan :</label>
                <select name="month" id="month" class="form-select form-select-sm auto-filter">
                    <option value="">- Semua Bulan -</option>
                    <option value="01" {{ $curMonth == '01' ? 'selected' : '' }}>Januari</option>
                    <option value="02" {{ $curMonth == '02' ? 'selected' : '' }}>Februari</option>
                    <option value="03" {{ $curMonth == '03' ? 'selected' : '' }}>Maret</option>
                    <option value="04" {{ $curMonth == '04' ? 'selected' : '' }}>April</option>
                    <option value="05" {{ $curMonth == '05' ? 'selected' : '' }}>Mei</option>
                    <option value="06" {{ $curMonth == '06' ? 'selected' : '' }}>Juni</option>
                    <option value="07" {{ $curMonth == '07' ? 'selected' : '' }}>Juli</option>
                    <option value="08" {{ $curMonth == '08' ? 'selected' : '' }}>Agustus</option>
                    <option value="09" {{ $curMonth == '09' ? 'selected' : '' }}>September</option>
                    <option value="10" {{ $curMonth == '10' ? 'selected' : '' }}>Oktober</option>
                    <option value="11" {{ $curMonth == '11' ? 'selected' : '' }}>November</option>
                    <option value="12" {{ $curMonth == '12' ? 'selected' : '' }}>Desember</option>
                </select>
            </div>

            {{-- KOLOM 3: TAHUN --}}
            <div class="col-md-3">
                <label class="fw-bold mb-1">Tahun :</label>
                <select name="year" id="year" class="form-select form-select-sm auto-filter">
                    <option value="">- Semua Tahun -</option>
                    @for($y = $currentYear; $y >= $startYear; $y--)
                        <option value="{{ $y }}" {{ (string) $curYear === (string) $y ? 'selected' : '' }}>
                            {{ $y }}
                        </option>
                    @endfor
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
                    <tr>
                        <td colspan="7" style="height: 180px;"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="table-loading-overlay">
            <div class="text-center">
                <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                    <span class="visually-hidden">Memuat data...</span>
                </div>
                <div class="fw-bold mt-2 text-primary">Memuat Data Pembayaran...</div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        $.ajaxSetup({
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
        });

        let searchTimer = null;
        let currentRequest = null;

        function showLoading() {
            if ($("#table-wrapper .table-loading-overlay").length === 0) {
                $("#table-wrapper").append(`
                    <div class="table-loading-overlay">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                                <span class="visually-hidden">Memuat data...</span>
                            </div>
                            <div class="fw-bold mt-2 text-primary">Memuat Data Pembayaran...</div>
                        </div>
                    </div>
                `);
            }
        }

        function loadPayments(url = null) {
            showLoading();
            if (!url) {
                url = "{{ route('fincom.payment.index') }}?" + $("#filter-form").serialize();
            }

            $.get(url, function(html) {
                $("#table-wrapper").html(html);
            }).fail(function() {
                $("#table-wrapper").html('<div class="p-4 text-center text-danger">Gagal memuat data pembayaran.</div>');
            });
        }

        // Load data pertama kali secara otomatis via AJAX
        loadPayments();

        // Buka otomatis struk pembayaran di tab baru setelah Simpan & Print
        const printUrl = $("#auto-print-receipt").data("url");
        if (printUrl) {
            window.open(printUrl, "_blank");
        }

        // Cegah submit form tradisional jika menekan Enter
        $("#filter-form").on("submit", function(e) {
            e.preventDefault();
            $("#student-list").slideUp(150);
            loadPayments();
        });

        // Auto-load saat dropdown Bulan atau Tahun diubah
        $(".auto-filter").on("change", function() {
            loadPayments();
        });

        // Paginasi via AJAX (selalu pertahankan filter aktif + nomor halaman)
        $(document).on("click", "#table-wrapper .pagination a", function(e) {
            e.preventDefault();
            var href = $(this).attr("href");
            if (!href) return;

            var pageUrl = new URL(href, window.location.origin);
            var pageNum = pageUrl.searchParams.get("page") || 1;
            var targetUrl = "{{ route('fincom.payment.index') }}?" + $("#filter-form").serialize() + "&page=" + pageNum;

            loadPayments(targetUrl);
        });

        // Pencarian Siswa Otomatis saat mengetik
        $("#fnis").on("input", function() {
            var keyword = $(this).val().trim();
            var hadSelectedStudent = $("#user_id").val() !== "";

            $("#user_id").val("");
            clearTimeout(searchTimer);

            if (keyword.length === 0) {
                $("#clear-student").addClass("d-none");
                $("#student-list").slideUp(150).empty();
                if (hadSelectedStudent) {
                    loadPayments();
                }
                return;
            }

            $("#clear-student").removeClass("d-none");

            searchTimer = setTimeout(function() {
                if (currentRequest) {
                    currentRequest.abort();
                }

                $("#student-list").html('<div class="p-2 text-center text-muted small">Mencari...</div>').slideDown(100);

                currentRequest = $.post("{{ url('fincom/payment/ajax-getnis') }}", { nis: keyword }, function(data) {
                    $("#student-list").html(data);
                }).fail(function(xhr, status) {
                    if (status !== 'abort') {
                        $("#student-list").html('<div class="p-2 text-center text-danger small">Gagal menghubungi server.</div>');
                    }
                });
            }, 300);
        });

        // Tombol silang (×) untuk menghapus filter siswa & langsung muat ulang tabel
        $("#clear-student").on("click", function() {
            $("#fnis").val("");
            $("#user_id").val("");
            $(this).addClass("d-none");
            $("#student-list").slideUp(150).empty();
            loadPayments();
        });

        // Munculkan kembali dropdown jika input difokuskan dan belum ada siswa terpilih
        $("#fnis").on("focus", function() {
            if ($(this).val().trim().length > 0 && $("#student-list").children().length > 0 && $("#user_id").val() === "") {
                $("#student-list").slideDown(150);
            }
        });

        // Pilih siswa dari dropdown -> langsung isi input & auto-load tabel pembayaran
        $(document).on("click", ".res-fnis-item", function() {
            var userId = $(this).attr('data-user_id');
            var userName = $(this).attr('data-user_name');
            var userNis = $(this).attr('data-user_nis');

            $("#fnis").val(userNis + ' - ' + userName);
            $("#user_id").val(userId);
            $("#clear-student").removeClass("d-none");
            $("#student-list").slideUp(150);

            loadPayments();
        });

        // Sembunyikan list jika klik di luar area input & dropdown
        $(document).mouseup(function(e) {
            var container = $("#student-list");
            var input = $("#fnis");
            if (!container.is(e.target) && container.has(e.target).length === 0 && !input.is(e.target)) {
                container.slideUp(150);
            }
        });

        // Tutup alert sukses saat tombol Buka Struk Pembayaran diklik
        $(document).on("click", ".btn-open-receipt", function() {
            $(this).closest(".alert").alert("close");
        });
    });
</script>
@endsection