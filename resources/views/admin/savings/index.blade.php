@extends('layouts.app')

@section('title', 'Tabungan | MFIN')

@section('content')
<style>
    .table-loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        min-height: 200px;
        background: rgba(255, 255, 255, 0.82);
        display: flex;
        justify-content: center;
        align-items: flex-start;
        padding-top: 55px;
        z-index: 20;
    }
</style>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">Tabungan Siswa & Guru</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="{{ route('savings.create_new') }}" class="btn btn-sm btn-success me-2">
            <i class="bi bi-arrow-down-circle"></i> Setoran
        </a>
        <a href="{{ route('savings.create') }}" class="btn btn-sm btn-danger">
            <i class="bi bi-arrow-up-circle"></i> Penarikan
        </a>
    </div>
</div>

{{-- DIV 1 (ATAS): FILTER TANGGAL & CETAK GLOBAL --}}
<div class="card shadow-sm mb-3" id="date-filter-box">
    <div class="card-body py-2 px-3 bg-body-tertiary">
        <form id="date-filter-form" class="row g-2 align-items-center">
            <div class="col-auto">
                <span class="fw-bold small text-muted">Periode Transaksi :</span>
            </div>
            <div class="col-auto">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Dari</span>
                    <input type="date" class="form-control" id="ffrom" name="ffrom" value="{{ request('ffrom') }}">
                    <span class="input-group-text">Sampai</span>
                    <input type="date" class="form-control" id="fto" name="fto" value="{{ request('fto') }}">
                    <button class="btn btn-primary px-3" type="submit">Filter</button>
                    <button class="btn btn-outline-secondary" type="button" id="btn-reset-date" title="Reset Periode">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </button>
                </div>
            </div>
            <div class="col text-md-end">
                <a href="{{ route('savings.global_report', ['ffrom' => request('ffrom'), 'fto' => request('fto')]) }}"
                   id="btn-global-report"
                   target="_blank"
                   class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-printer"></i> Cetak Global
                </a>
            </div>
        </form>
    </div>
</div>

{{-- DIV 2 (BAWAH): SEARCH NAMA DI ATAS TABEL --}}
<div class="card shadow-sm">
    <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2" id="search-box">
        <span class="fw-bold small text-secondary">
            <i class="bi bi-people-fill me-1"></i> Daftar Nasabah Tabungan
        </span>
        <div class="input-group input-group-sm" style="max-width: 320px;">
            <span class="input-group-text bg-white text-muted" id="search-icon" style="cursor: default;">
                <i class="bi bi-search"></i>
            </span>
            <input type="text"
                   class="form-control"
                   id="search-input"
                   name="search"
                   placeholder="Cari Nama / NIS / NIK..."
                   autocomplete="off">
            <button type="button" id="btn-clear-search" class="btn btn-outline-secondary d-none" title="Hapus pencarian">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    {{-- CARD BODY: INITIAL TABEL KOSONG + AJAX LOADING --}}
    <div class="card-body position-relative p-0" id="table-wrapper" style="min-height: 220px;">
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
                    <tr>
                        <td colspan="6" style="height: 170px;"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="table-loading-overlay">
            <div class="text-center bg-white px-4 py-2 rounded shadow-sm border">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                <span class="fw-bold text-primary small">Memuat Data Tabungan...</span>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const tableWrapper    = document.getElementById('table-wrapper');
        const searchInput     = document.getElementById('search-input');
        const searchIcon      = document.getElementById('search-icon');
        const btnClearSearch  = document.getElementById('btn-clear-search');
        const dateFilterForm  = document.getElementById('date-filter-form');
        const ffromInput      = document.getElementById('ffrom');
        const ftoInput        = document.getElementById('fto');
        const btnResetDate    = document.getElementById('btn-reset-date');
        const btnGlobalReport = document.getElementById('btn-global-report');

        let searchTimer = null;
        let fetchController = null;

        function setLoadingState(isLoading) {
            if (isLoading) {
                searchIcon.innerHTML = '<span class="spinner-border spinner-border-sm text-primary" role="status"></span>';
                if (!tableWrapper.querySelector('.table-loading-overlay')) {
                    const overlay = document.createElement('div');
                    overlay.className = 'table-loading-overlay';
                    overlay.innerHTML = `
                        <div class="text-center bg-white px-4 py-2 rounded shadow-sm border">
                            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                            <span class="fw-bold text-primary small">Memuat Data Tabungan...</span>
                        </div>
                    `;
                    tableWrapper.appendChild(overlay);
                }
            } else {
                searchIcon.innerHTML = '<i class="bi bi-search"></i>';
            }
        }

        function updateGlobalReportUrl() {
            const baseUrl = "{{ route('savings.global_report') }}";
            const params = new URLSearchParams();
            if (ffromInput.value) params.set('ffrom', ffromInput.value);
            if (ftoInput.value)   params.set('fto', ftoInput.value);
            const qs = params.toString();
            btnGlobalReport.href = qs ? `${baseUrl}?${qs}` : baseUrl;
        }

        function clearSearchBox() {
            searchInput.value = '';
            btnClearSearch.classList.add('d-none');
        }

        function loadSavings(customUrl = null) {
            if (fetchController) {
                fetchController.abort();
            }
            fetchController = new AbortController();

            setLoadingState(true);
            updateGlobalReportUrl();

            let url = customUrl;
            if (!url) {
                const params = new URLSearchParams();
                if (ffromInput.value) params.set('ffrom', ffromInput.value);
                if (ftoInput.value)   params.set('fto', ftoInput.value);
                if (searchInput.value.trim() !== '') params.set('search', searchInput.value.trim());
                url = `{{ route('savings.index') }}?${params.toString()}`;
            }

            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: fetchController.signal
            })
            .then(res => res.text())
            .then(html => {
                setLoadingState(false);
                tableWrapper.innerHTML = html;
            })
            .catch(err => {
                if (err.name !== 'AbortError') {
                    setLoadingState(false);
                    tableWrapper.innerHTML = '<div class="p-4 text-center text-danger">Gagal memuat data tabungan.</div>';
                }
            });
        }

        // 1. Load data awal via AJAX
        loadSavings();

        // 2. Klik Filter Tanggal -> Otomatis kosongkan search nama lalu muat ulang data
        dateFilterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            clearSearchBox();
            loadSavings();
        });

        // Reset Periode Tanggal -> Kosongkan search nama juga & muat ulang
        btnResetDate.addEventListener('click', function() {
            ffromInput.value = '';
            ftoInput.value = '';
            clearSearchBox();
            loadSavings();
        });

        // 3. Live Search Nama di dalam data hasil filter tanggal
        searchInput.addEventListener('input', function() {
            const val = this.value.trim();
            btnClearSearch.classList.toggle('d-none', val === '');

            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                loadSavings();
            }, 250);
        });

        // Tombol X untuk hapus pencarian nama
        btnClearSearch.addEventListener('click', function() {
            clearSearchBox();
            searchInput.focus();
            loadSavings();
        });

        // 4. Paginasi via AJAX
        tableWrapper.addEventListener('click', function(e) {
            const link = e.target.closest('.pagination-links a');
            if (link) {
                e.preventDefault();
                loadSavings(link.href);
            }
        });
    });
</script>
@endsection