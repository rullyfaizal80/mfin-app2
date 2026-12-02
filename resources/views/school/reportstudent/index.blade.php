@extends('layouts.app')

@section('title', 'Pencarian Data Siswa | MIMHa Finance')

@push('styles')
<style>
    .table-loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        min-height: 220px;
        background: rgba(255, 255, 255, 0.85);
        display: flex;
        justify-content: center;
        align-items: flex-start; /* Membuat posisi naik ke atas */
        padding-top: 65px;       /* Jarak pas di bawah header tabel */
        z-index: 10;
    }
</style>
@endpush

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h3">Pencarian Data Siswa</h1>
    </div>

    {{-- FORM PENCARIAN --}}
    <form action="{{ route('school.reportstudent.index') }}" method="GET" id="filter-form">
        <div class="card mb-4 border-start border-4 border-primary">
            <div class="card-body p-3">
                <h6 class="card-title fw-bold text-primary mb-3">Filter Pencarian</h6>
                
                <div class="row g-2 mb-3 small">
                    <div class="col-md-3">
                        <label class="form-label fw-bold mb-1">Sekolah</label>
                        <select name="school_id" id="school_id" class="form-select form-select-sm border-primary">
                            <option value="0">- Semua Sekolah -</option>
                            @foreach($schools as $sc)
                                <option value="{{ $sc->id }}" {{ $req->school_id == $sc->id ? 'selected' : '' }}>
                                    {{ $sc->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold mb-1">NIS / NISN</label>
                        <input type="text" name="snis" id="snis" class="form-control form-control-sm" value="{{ $req->snis }}" placeholder="Cari NIS...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold mb-1">Nama Siswa</label>
                        <input type="text" name="snama" id="snama" class="form-control form-control-sm" value="{{ $req->snama }}" placeholder="Nama Siswa...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold mb-1">Nama Ortu</label>
                        <input type="text" name="sortu" id="sortu" class="form-control form-control-sm" value="{{ $req->sortu }}" placeholder="Ayah / Ibu...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold mb-1">Alamat</label>
                        <input type="text" name="salamat" id="salamat" class="form-control form-control-sm" value="{{ $req->salamat }}" placeholder="Jalan / Kota...">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center border-top pt-3">
                    <div class="d-flex align-items-center small">
                        <span class="me-2 text-muted">Tampilkan:</span>
                        <select name="per_page" id="per_page" class="form-select form-select-sm" style="width: 75px;">
                            <option value="10" {{ request('per_page') == 10 ? 'selected' : '' }}>10</option>
                            <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                            <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="button" id="btn-reset" class="btn btn-secondary btn-sm px-3">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            <i class="bi bi-search"></i> Cari Data
                        </button>
                        <button type="submit" 
                                id="btn-print"
                                formaction="{{ route('school.reportstudent.print') }}" 
                                formtarget="_blank" 
                                class="btn btn-outline-danger btn-sm px-4">
                            <i class="bi bi-printer"></i> Cetak Laporan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- CARD TABEL DATA (INITIAL KOSONG DENGAN LOADING OVERLAY) --}}
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center py-3">
            <span><i class="bi bi-people-fill me-2"></i> Hasil Pencarian</span>
            <span class="badge bg-secondary" id="total-badge">Memuat...</span>
        </div>
        
        <div class="card-body p-0 position-relative" id="table-wrapper" style="min-height: 220px;">
            {{-- Header Tabel Kosong saat awal load --}}
            <div class="table-responsive">
                <table class="table table-hover table-striped mb-0 align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-center" width="5%">No</th>
                            <th>NIS</th>
                            <th>Nama Siswa</th>
                            <th>Tgl Lahir</th>
                            <th>Kelas</th>
                            <th>Orang Tua</th>
                            <th>Alamat</th>
                            <th class="text-center" width="10%">Opsi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="8" style="height: 180px;"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Spinner Loading di bagian atas area isi tabel --}}
            <div class="table-loading-overlay">
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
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
        const filterForm   = document.getElementById('filter-form');
        const perPage      = document.getElementById('per_page');
        const btnReset     = document.getElementById('btn-reset');
        const totalBadge   = document.getElementById('total-badge');
        const btnPrint     = document.getElementById('btn-print');

        function showLoading() {
            const existingOverlay = tableWrapper.querySelector('.table-loading-overlay');
            if (!existingOverlay) {
                const overlay = document.createElement('div');
                overlay.className = 'table-loading-overlay';
                overlay.innerHTML = `
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
                            <span class="visually-hidden">Memuat data...</span>
                        </div>
                        <div class="fw-bold mt-2 text-primary">Memuat Data Siswa...</div>
                    </div>
                `;
                tableWrapper.appendChild(overlay);
            }
        }

        function loadTableData(url = null) {
            showLoading();

            if (!url) {
                const formData = new FormData(filterForm);
                const params   = new URLSearchParams(formData);
                url = `{{ route('school.reportstudent.index') }}?${params.toString()}`;
            }

            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.text())
            .then(html => {
                tableWrapper.innerHTML = html;

                // Update badge total data dari elemen hidden di partial
                const metaTotal = tableWrapper.querySelector('#ajax-total-records');
                if (metaTotal) {
                    const total = parseInt(metaTotal.value || 0);
                    totalBadge.textContent = `${total.toLocaleString('id-ID')} Data Ditemukan`;
                    btnPrint.disabled = (total === 0);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                tableWrapper.innerHTML = '<div class="p-4 text-center text-danger">Gagal memuat data. Silakan coba lagi.</div>';
                totalBadge.textContent = 'Error';
            });
        }

        // Load data otomatis tepat setelah halaman & tabel kosong selesai dirender
        loadTableData();

        // Submit form filter via AJAX (kecuali tombol Cetak Laporan)
        filterForm.addEventListener('submit', function (e) {
            if (e.submitter && e.submitter.getAttribute('formtarget') === '_blank') {
                return;
            }
            e.preventDefault();
            loadTableData();
        });

        // Ubah jumlah baris per halaman
        perPage.addEventListener('change', () => loadTableData());

        // Tombol Reset filter
        btnReset.addEventListener('click', function () {
            filterForm.reset();
            document.getElementById('school_id').value = '0';
            loadTableData();
        });

        // Delegasi klik untuk paginasi AJAX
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