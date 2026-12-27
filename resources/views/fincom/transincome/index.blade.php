@extends('layouts.app')

@section('title', 'Daftar Pemasukan | MIMHa Finance')

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom border-success border-opacity-25">
        <h1 class="h3 text-success fw-bold">
            <i class="bi bi-arrow-down-left-circle me-1"></i> Daftar Pemasukan
        </h1>
        <a href="{{ route('fincom.transincome.create') }}" class="btn btn-success btn-sm shadow-sm">
            <i class="bi bi-plus-lg"></i> Tambah Pemasukan
        </a>
    </div>

    {{-- ALERT NOTIFIKASI --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 small shadow-sm d-flex align-items-center" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-6"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show py-2 small shadow-sm d-flex align-items-center" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- BARIS FILTER TANGGAL, KASIR & PRINT LAPORAN --}}
    <form action="{{ route('fincom.transincome.index') }}" method="GET" class="mb-3">
        @if(request('search'))
            <input type="hidden" name="search" value="{{ request('search') }}">
        @endif

        <div class="card border-start border-4 border-success shadow-sm">
            <div class="card-body p-3">
                <div class="row align-items-end g-2 small">

                    {{-- 1. Filter Tanggal (Dari & Sampai) --}}
                    <div class="col-md-5">
                        <label class="form-label fw-bold mb-1">Tanggal</label>
                        <div class="input-group input-group-sm">
                            <input type="date" name="awal" id="awal" class="form-control" value="{{ request('awal') }}" placeholder="Dari">
                            <span class="input-group-text bg-body-tertiary">s.d</span>
                            <input type="date" name="akhir" id="akhir" class="form-control" value="{{ request('akhir') }}" placeholder="Sampai">
                        </div>
                    </div>

                    {{-- 2. Filter Kasir --}}
                    <div class="col-md-4">
                        <label class="form-label fw-bold mb-1">Kasir</label>
                        <select name="cas_id" id="cas_id" class="form-select form-select-sm">
                            <option value="0" {{ request('cas_id', '0') == '0' ? 'selected' : '' }}>-- Semua Kasir --</option>
                            @foreach($cashiers as $cas)
                                <option value="{{ $cas->id }}" {{ request('cas_id') == $cas->id ? 'selected' : '' }}>
                                    {{ $cas->fullname }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 3. Tombol Filter & Print Laporan --}}
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" name="filter_btn" value="1" class="btn btn-success btn-sm flex-fill">
                            <i class="bi bi-funnel"></i> Filter
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm flex-fill" onclick="cetakLaporan()" title="Cetak Laporan">
                            <i class="bi bi-printer"></i> Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- CARD TABEL DATA PEMASUKAN --}}
    <div class="card border-success border-opacity-25 shadow-sm">
        {{-- KOTAK CARI TERPISAH DI ATAS TABEL --}}
        <div class="card-header bg-body-tertiary py-2">
            <div class="row align-items-center justify-content-between g-2">
                <div class="col-md-4">
                    <form action="{{ route('fincom.transincome.index') }}" method="GET" autocomplete="off">
                        @if(request('awal'))
                            <input type="hidden" name="awal" value="{{ request('awal') }}">
                        @endif
                        @if(request('akhir'))
                            <input type="hidden" name="akhir" value="{{ request('akhir') }}">
                        @endif
                        @if(request('cas_id'))
                            <input type="hidden" name="cas_id" value="{{ request('cas_id') }}">
                        @endif

                        <div class="input-group input-group-sm">
                            <input type="text"
                                   name="search"
                                   id="search"
                                   class="form-control border-success border-opacity-50"
                                   value="{{ request('search') }}"
                                   placeholder="Cari Referensi / Dari / Ket...">
                            @if(request('search'))
                                <a href="{{ route('fincom.transincome.index', request()->except(['search', 'page'])) }}"
                                   class="btn btn-outline-secondary" title="Hapus pencarian">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            @endif
                            <button type="submit" class="btn btn-outline-success" title="Cari">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped mb-0 align-middle small">
                    <thead class="bg-success text-white">
                        <tr>
                            <th width="10%" class="text-center bg-success text-white">Tanggal</th>
                            <th width="12%" class="bg-success text-white">Referensi</th>
                            <th width="15%" class="bg-success text-white">Kasir</th>
                            <th width="15%" class="bg-success text-white">Dari</th>
                            <th class="bg-success text-white">Keterangan</th>
                            <th width="12%" class="text-end bg-success text-white">Nilai</th>
                            <th width="8%" class="text-center bg-success text-white">Edit</th>
                            <th width="5%" class="text-center bg-success text-white">Print</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($incomes as $row)
                            <tr>
                                <td class="text-center text-nowrap">{{ date('d M Y', strtotime($row->tdate)) }}</td>
                                <td class="fw-bold text-success text-nowrap">{{ $row->ref_no }}</td>
                                <td>{{ $row->cashier_name ?? '-' }}</td>
                                <td>{{ $row->payto ?? '-' }}</td>
                                <td>
                                    <small class="text-muted">{{ $row->note }}</small>
                                </td>
                                <td class="text-end fw-bold text-success text-nowrap">
                                    {{ number_format($row->debit > 0 ? $row->debit : $row->credit, 0, ',', '.') }}
                                </td>

                                {{-- Kolom 7: Edit Transaksi --}}
                                <td class="text-center">
                                    <a href="javascript:void(0);"
                                       data-id="{{ $row->id }}"
                                       data-url="{{ route('fincom.transincome.edit', $row->id) }}"
                                       onclick="confirmEdit(this)"
                                       class="btn btn-warning btn-sm py-0 px-2" title="Edit">
                                        <i class="bi bi-pencil-square"></i> Edit
                                    </a>
                                </td>

                                {{-- Kolom 8: Print Kwitansi Per Baris --}}
                                <td class="text-center">
                                    <a href="{{ route('fincom.transincome.print_kwitansi', $row->id) }}" target="_blank"
                                       class="btn btn-info btn-sm text-white py-0 px-2" title="Print Kwitansi">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                    Tidak ada data transaksi pemasukan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- PAGINATION LARAVEL --}}
            <div class="card-footer bg-body-tertiary py-1">
                {{ $incomes->links() }}
            </div>
        </div>
    </div>

    {{-- MODAL 1: PERINGATAN / ALERT PROFESIONAL --}}
    <div class="modal fade" id="modalAlert" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <div class="modal-body text-center p-4">
                    <div class="mb-2">
                        <i id="modalAlertIcon" class="bi bi-exclamation-circle-fill text-warning" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="fw-bold mb-2" id="modalAlertTitle">Perhatian</h6>
                    <p class="text-muted small mb-4" id="modalAlertMessage"></p>
                    <button type="button" class="btn btn-success btn-sm px-4" data-bs-dismiss="modal">Mengerti</button>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL 2: KONFIRMASI SEBELUM EDIT --}}
    <div class="modal fade" id="modalConfirmEdit" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <div class="modal-body text-center p-4">
                    <div class="mb-2">
                        <i class="bi bi-exclamation-triangle-fill text-warning" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="fw-bold mb-2">Konfirmasi Edit</h6>
                    <p class="text-muted small mb-4">
                        Mengedit data akan menghapus rincian lama dan menggantinya dengan yang baru. Lanjutkan?
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-light btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-warning btn-sm px-3 fw-semibold" id="btnProceedToAuth">
                            Lanjutkan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL 3: OTORISASI ADMIN UNTUK EDIT --}}
    <div class="modal fade" id="modalAuthEdit" tabindex="-1" aria-labelledby="modalAuthEditLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <form id="formAuthEdit" class="modal-content border-0 shadow">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6 fw-bold" id="modalAuthEditLabel">
                        <i class="bi bi-shield-lock text-danger me-1"></i> Otorisasi Edit
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Masukkan kredensial <strong>Administrator</strong> untuk mengedit transaksi yang sudah di-posting.
                    </p>

                    {{-- Inline Alert Error di dalam Modal --}}
                    <div id="authErrorAlert" class="alert alert-danger py-2 px-2 small d-none" role="alert"></div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-1">Username</label>
                        <input type="text" id="auth_username" class="form-control form-control-sm" autocomplete="off" placeholder="Username">
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-bold mb-1">Password</label>
                        <input type="password" id="auth_password" class="form-control form-control-sm" placeholder="••••••••">
                    </div>
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm px-3" id="btnConfirmEditAuth">Verifikasi</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
let targetEditUrl = '';
let targetEditId  = '';

function showAlert(message, title = 'Perhatian', type = 'warning') {
    const modalEl = document.getElementById('modalAlert');
    const iconEl  = document.getElementById('modalAlertIcon');
    const titleEl = document.getElementById('modalAlertTitle');
    const msgEl   = document.getElementById('modalAlertMessage');

    titleEl.textContent = title;
    msgEl.textContent   = message;

    if (type === 'danger') {
        iconEl.className = 'bi bi-x-circle-fill text-danger';
    } else if (type === 'info') {
        iconEl.className = 'bi bi-info-circle-fill text-success';
    } else {
        iconEl.className = 'bi bi-exclamation-circle-fill text-warning';
    }

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function cetakLaporan() {
    let casId = document.getElementById('cas_id').value;
    let awal  = document.getElementById('awal').value || 'all';
    let akhir = document.getElementById('akhir').value || 'all';

    if (awal === 'all' || akhir === 'all') {
        showAlert('Silakan pilih rentang Tanggal Awal dan Akhir terlebih dahulu sebelum mencetak laporan.', 'Filter Tanggal Kosong', 'warning');
        return;
    }

    let startDate = new Date(awal);
    let endDate   = new Date(akhir);
    let diffDays  = (endDate.getTime() - startDate.getTime()) / (1000 * 3600 * 24);

    if (diffDays < 0) {
        showAlert('Tanggal Akhir tidak boleh lebih kecil dari Tanggal Awal.', 'Rentang Tanggal Tidak Valid', 'danger');
        return;
    }

    if (diffDays > 366) {
        showAlert('Rentang waktu cetak laporan maksimal adalah 1 Tahun (365 Hari). Silakan persempit filter tanggal Anda.', 'Rentang Terlalu Panjang', 'warning');
        return;
    }

    let baseUrl  = "{{ url('fincom/transincome/p_income') }}";
    let printUrl = `${baseUrl}/${casId}/${awal}/${akhir}`;
    window.open(printUrl, '_blank');
}

function confirmEdit(element) {
    targetEditId  = element.getAttribute('data-id');
    targetEditUrl = element.getAttribute('data-url');

    const confirmModalEl = document.getElementById('modalConfirmEdit');
    bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
}

document.addEventListener('DOMContentLoaded', function () {
    const btnProceed     = document.getElementById('btnProceedToAuth');
    const confirmModalEl = document.getElementById('modalConfirmEdit');
    const authModalEl    = document.getElementById('modalAuthEdit');
    const formAuth       = document.getElementById('formAuthEdit');
    const btnConfirm     = document.getElementById('btnConfirmEditAuth');
    const authErrorAlert = document.getElementById('authErrorAlert');

    function showAuthError(msg) {
        authErrorAlert.textContent = msg;
        authErrorAlert.classList.remove('d-none');
    }

    function hideAuthError() {
        authErrorAlert.textContent = '';
        authErrorAlert.classList.add('d-none');
    }

    if (btnProceed) {
        btnProceed.addEventListener('click', function () {
            const confirmModal = bootstrap.Modal.getOrCreateInstance(confirmModalEl);
            confirmModal.hide();

            hideAuthError();
            const authModal = bootstrap.Modal.getOrCreateInstance(authModalEl);
            authModal.show();
        });
    }

    if (authModalEl) {
        authModalEl.addEventListener('shown.bs.modal', function () {
            document.getElementById('auth_username').focus();
        });
        authModalEl.addEventListener('hidden.bs.modal', function () {
            hideAuthError();
            document.getElementById('auth_username').value = '';
            document.getElementById('auth_password').value = '';
        });
    }

    if (formAuth && btnConfirm) {
        formAuth.addEventListener('submit', function (e) {
            e.preventDefault();
            hideAuthError();

            let user = document.getElementById('auth_username').value.trim();
            let pass = document.getElementById('auth_password').value;

            if (user === "" || pass === "") {
                showAuthError("Username dan Password tidak boleh kosong!");
                return;
            }

            let originalText = btnConfirm.innerHTML;
            btnConfirm.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Memverifikasi...';
            btnConfirm.disabled  = true;

            fetch("{{ route('fincom.transincome.verifyAdmin') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": "{{ csrf_token() }}"
                },
                body: JSON.stringify({
                    id: targetEditId,
                    username: user,
                    password: pass
                })
            })
            .then(async response => {
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || "Terjadi kesalahan server.");
                return data;
            })
            .then(data => {
                if (data.success) {
                    window.location.href = targetEditUrl;
                } else {
                    showAuthError(data.message);
                    document.getElementById('auth_password').value = '';
                    document.getElementById('auth_password').focus();
                }
            })
            .catch(error => {
                showAuthError(error.message);
            })
            .finally(() => {
                btnConfirm.innerHTML = originalText;
                btnConfirm.disabled  = false;
            });
        });
    }
});
</script>
@endpush