@extends('layouts.app')

@section('title', 'Laporan Data Kelas | MIMHa Finance')

@push('styles')
<style>
    /* Styling Loading State khusus di tengah area tabel */
    .table-loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        min-height: 250px;
        background: rgba(255, 255, 255, 0.85);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 10;
    }
</style>
@endpush

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h3">Report Data Kelas Siswa</h1>
    </div>

    {{-- ========================================================== --}}
    {{-- FORM FILTER & CETAK (TAMPIL LANGSUNG / BUKAN DI KETENGAHIN) --}}
    {{-- ========================================================== --}}
    <form action="{{ route('school.report.index') }}" method="GET" id="filter-form">
        <div class="card mb-4 border-start border-4 border-primary">
            <div class="card-body p-3"> 
                <h6 class="card-title fw-bold text-primary mb-3">Filter Tampilan & Cetak</h6>
                
                {{-- AREA CHECKBOX --}}
                <div class="row g-2 mb-3 small"> 
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="nis" id="nis" {{ $req->nis ? 'checked' : '' }}>
                            <label class="form-check-label fw-bold" for="nis">NIS</label>
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="fullname_sis" id="fullname_sis" {{ $req->fullname_sis ? 'checked' : '' }}>
                            <label class="form-check-label fw-bold" for="fullname_sis">Nama Siswa</label>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="old" id="old" {{ $req->old ? 'checked' : '' }}>
                            <label class="form-check-label" for="old">Tanggal Lahir</label>
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="adress" id="adress" {{ $req->adress ? 'checked' : '' }}>
                            <label class="form-check-label" for="adress">Alamat</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="no_hp" id="no_hp" {{ $req->no_hp ? 'checked' : '' }}>
                            <label class="form-check-label text-muted" for="no_hp">No HP</label>
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="fullname_par" id="fullname_par" {{ $req->fullname_par ? 'checked' : '' }}>
                            <label class="form-check-label text-muted" for="fullname_par">Nama Orang Tua</label>
                        </div>
                    </div>
                </div>

                {{-- DROPDOWN KELAS & TOMBOL --}}
                <div class="row align-items-end border-top pt-3">
                    <div class="col-md-5">
                        <label class="form-label fw-bold small mb-1">Pilih Kelas</label>
                        <select name="fclass_list" id="fclass_list" class="form-select form-select-sm border-primary">
                            <option value="">- Semua Siswa Aktif -</option>
                            @foreach($classList as $cl)
                                <option value="{{ $cl->id }}" {{ $req->fclass_list == $cl->id ? 'selected' : '' }}>
                                    {{ $cl->title }} - {{ $cl->subject }} ({{ $cl->year_title }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-7 d-flex gap-2">
                        <button type="submit" name="filter_btn" value="1" class="btn btn-primary btn-sm px-3">
                            <i class="bi bi-search me-1"></i> Tampilkan
                        </button>

                        <button type="submit" 
                                formaction="{{ route('school.report.print') }}" 
                                formtarget="_blank" 
                                class="btn btn-outline-danger btn-sm px-3">
                            <i class="bi bi-printer me-1"></i> Cetak PDF
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- ========================================================== --}}
    {{-- CARD TABEL UTAMA                                           --}}
    {{-- ========================================================== --}}
    <div class="card shadow-sm">
        
        {{-- TOOLBAR PENCARIAN --}}
        <div class="card-body py-3 border-bottom bg-light">
            <div class="row justify-content-center"> 
                <div class="col-md-10">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <div class="input-group me-3" style="max-width: 60%;"> 
                            <input type="text" name="search" id="search-input" class="form-control" placeholder="Cari Nama Siswa atau NIS..." value="{{ request('search') }}">
                            <button class="btn btn-primary" type="button" id="btn-search"><i class="bi bi-search"></i> Cari</button>
                        </div>

                        <div class="d-flex align-items-center">
                            <span class="me-2 text-nowrap text-muted">Tampilkan:</span>
                            <select name="per_page" id="per_page" class="form-select" style="width: 80px;">
                                <option value="10" {{ request('per_page') == 10 ? 'selected' : '' }}>10</option>
                                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-people-fill me-2"></i> Data Siswa
        </div>
        
        {{-- AREA TABEL KUSUS DIKASI ANIMASI LOADING DI TENGAH --}}
        <div class="card-body p-0 position-relative" id="table-wrapper" style="min-height: 300px;">
            <div class="table-loading-overlay">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                        <span class="visually-hidden">Memuat data...</span>
                    </div>
                    <div class="fw-bold mt-2 text-primary">Memuat Data Siswa...</div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tableWrapper = document.getElementById('table-wrapper');
        const filterForm = document.getElementById('filter-form');
        const searchInput = document.getElementById('search-input');
        const btnSearch = document.getElementById('btn-search');
        const perPageSelect = document.getElementById('per_page');

        // FUNGSI UNTUK MENGAMBIL DATA VIA AJAX DENGAN ANIMASI LOADING DI TENGAH TABEL
        function loadTableData(url = null) {
            tableWrapper.innerHTML = `
                <div class="table-loading-overlay">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Memuat data...</span>
                        </div>
                        <div class="fw-bold mt-2 text-primary">Memuat Data Siswa...</div>
                    </div>
                </div>
            `;

            if (!url) {
                const formData = new FormData(filterForm);
                const params = new URLSearchParams(formData);
                
                if (searchInput.value) {
                    params.append('search', searchInput.value);
                }
                if (perPageSelect.value) {
                    params.append('per_page', perPageSelect.value);
                }
                
                url = `{{ route('school.report.index') }}?${params.toString()}`;
            }

            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.text())
            .then(html => {
                tableWrapper.innerHTML = html;
            })
            .catch(error => {
                console.error('Error:', error);
                tableWrapper.innerHTML = '<div class="p-4 text-center text-danger">Gagal memuat data. Silakan coba lagi.</div>';
            });
        }

        // Jalankan AJAX loading data pertama kali
        loadTableData();

        // Event listener Form Filter
        filterForm.addEventListener('submit', function (e) {
            if (e.submitter && e.submitter.getAttribute('formtarget') === '_blank') {
                return;
            }
            e.preventDefault();
            loadTableData();
        });

        // Event listener Pencarian & Per Page
        btnSearch.addEventListener('click', () => loadTableData());
        searchInput.addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadTableData();
            }
        });
        perPageSelect.addEventListener('change', () => loadTableData());

        // Event listener Paginasi
        tableWrapper.addEventListener('click', function (e) {
            const paginationLink = e.target.closest('.pagination a');
            if (paginationLink) {
                e.preventDefault();
                loadTableData(paginationLink.href);
            }
        });
    });
</script>
@endpush