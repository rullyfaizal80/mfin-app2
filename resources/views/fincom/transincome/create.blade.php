@extends('layouts.app')

@section('title', 'Tambah Pemasukan | MIMHa Finance')

@section('content')
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom border-success border-opacity-25">
    <h1 class="h3 text-success fw-bold">
        <i class="bi bi-arrow-down-left-circle me-1"></i> Transaksi Pemasukan
    </h1>
    <a href="{{ route('fincom.transincome.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Kembali ke Daftar
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show py-2 small shadow-sm" role="alert">
        <strong>Gagal Menyimpan!</strong> Periksa kembali input berikut:
        <ul class="mb-0 mt-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show py-2 small shadow-sm d-flex align-items-center" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
        <div><strong>Error:</strong> {{ session('error') }}</div>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show py-2 small shadow-sm d-flex align-items-center" role="alert">
        <i class="bi bi-check-circle-fill me-2 fs-6"></i>
        <div><strong>Berhasil!</strong> {{ session('success') }}</div>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

<form action="{{ route('fincom.transincome.store') }}" method="POST" id="form-income" autocomplete="off">
    @csrf

    {{-- BAGIAN HEADER TRANSAKSI --}}
    <div class="card border-start border-4 border-success shadow-sm mb-4">
        <div class="card-header bg-body-tertiary fw-bold text-success">
            <i class="bi bi-receipt me-1"></i> Data Utama Transaksi
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold small">Petugas / Kasir</label>
                    <input type="text" class="form-control bg-body-tertiary" value="{{ $petugasName }}" readonly>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="tdate" class="form-label fw-bold small">Tanggal Transaksi <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" class="form-control bg-body-tertiary" name="tdate" id="tdate"
                               value="{{ old('tdate', date('Y-m-d')) }}" readonly required>
                        <button class="btn btn-outline-warning" type="button" data-bs-toggle="modal"
                                data-bs-target="#modalUnlockDate" id="btn-unlock-date" title="Buka Kunci Tanggal (Otorisasi Admin)">
                            <i class="bi bi-lock-fill" id="lock-icon"></i>
                        </button>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold small">No Referensi</label>
                    <input type="text" name="ref_no" class="form-control bg-body-tertiary fw-semibold text-success"
                           value="{{ old('ref_no', $autoRef) }}" readonly>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3 position-relative">
                    <label for="payto" class="form-label fw-bold small">Diterima Dari (Pay To) <span class="text-danger">*</span></label>
                    <input type="hidden" name="payto_id" id="payto_id" value="{{ old('payto_id', 0) }}">
                    <input type="text" class="form-control border-success border-opacity-50" name="payto" id="payto"
                           value="{{ old('payto') }}" autocomplete="off" placeholder="Ketik nama penyetor / user..." required>

                    <ul class="list-group position-absolute w-100 shadow-sm" id="payto-suggestions"
                        style="display: none; z-index: 1050; max-height: 250px; overflow-y: auto; top: 100%;"></ul>
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold small">Keterangan Umum (Note)</label>
                    <textarea name="note" class="form-control border-success border-opacity-50" rows="2"
                              placeholder="Catatan tambahan transaksi...">{{ old('note') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- BAGIAN DETAIL ITEM --}}
    <div class="card border-success border-opacity-25 shadow-sm mb-4">
        <div class="card-header bg-body-tertiary fw-bold text-success">
            <i class="bi bi-list-ul me-1"></i> Rincian Pemasukan &amp; Alokasi Pendapatan
        </div>
        <div class="card-body p-0">
            <div id="row-warning-msg" class="alert alert-warning py-2 px-3 m-3 mb-0 small d-none alert-dismissible fade show" role="alert">
                <span id="row-warning-text"></span>
                <button type="button" class="btn-close py-2" onclick="hideRowWarning()" aria-label="Tutup"></button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered mb-0 small" id="detailTable">
                    <thead class="bg-success text-white text-center">
                        <tr>
                            <th width="20%" class="bg-success text-white">Nama Komponen</th>
                            <th width="20%" class="bg-success text-white">Keterangan Item</th>
                            <th width="15%" class="bg-success text-white">Nominal (Rp)</th>
                            <th width="20%" class="bg-success text-white">Alokasi Kelas &amp; Level</th>
                            <th width="15%" class="bg-success text-white">Unit</th>
                            <th width="10%" class="bg-success text-white">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="item-row">
                            <td>
                                <select name="items[0][payitem_id]" class="form-select form-select-sm payitem-select" required>
                                    <option value="">-- Pilih Komponen --</option>
                                    @foreach($payitems as $pi)
                                        <option value="{{ $pi->id }}">{{ $pi->title }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="text" name="items[0][note]" class="form-control form-control-sm item-note" placeholder="Catatan baris...">
                            </td>
                            <td>
                                <input type="text" name="items[0][amount]"
                                       class="form-control form-control-sm amount-input text-end"
                                       value="0" required onkeyup="formatRupiah(this); calculateTotal()">
                            </td>
                            <td>
                                <div class="mb-1">
                                    <select name="items[0][school_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Sekolah--</option>
                                        @foreach($schools as $sch)
                                            <option value="{{ $sch->id }}">{{ $sch->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-1">
                                    <select name="items[0][level_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Level--</option>
                                        @foreach($grades as $gd)
                                            <option value="{{ $gd->id }}">{{ $gd->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <select name="items[0][class_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Kelas--</option>
                                        @foreach($classes as $cs)
                                            <option value="{{ $cs->id }}">{{ $cs->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </td>
                            <td>
                                <select name="items[0][sunit]" class="form-select form-select-sm">
                                    <option value="NU" selected>NU</option>
                                    @foreach($sunits as $su)
                                        @if($su !== 'NU')
                                            <option value="{{ $su }}">{{ $su }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </td>
                            <td class="text-center align-middle">
                                <button type="button" class="btn btn-sm btn-outline-danger btn-remove" onclick="removeRow(this)" title="Hapus baris">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-body-tertiary fw-bold">
                            <td colspan="2" class="text-end align-middle">TOTAL PEMASUKAN</td>
                            <td>
                                <input type="text" id="totalAmount"
                                       class="form-control form-control-sm text-end fw-bold text-success bg-body-tertiary"
                                       value="0" readonly>
                            </td>
                            <td colspan="3" class="text-end">
                                <button type="button" id="addRow" class="btn btn-sm btn-outline-success">
                                    <i class="bi bi-plus-lg"></i> Tambah Baris
                                </button>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    {{-- TOMBOL AKSI BAWAH --}}
    <div class="d-flex justify-content-between mb-5">
        <div class="d-flex gap-2">
            <button type="submit" name="action" value="save" class="btn btn-success px-4 shadow-sm">
                <i class="bi bi-check-circle me-1"></i> Simpan
            </button>
            <a href="{{ route('fincom.transincome.index') }}" class="btn btn-secondary px-4">Batal</a>
        </div>
    </div>
</form>

{{-- Modal Otorisasi Admin Buka Kunci Tanggal --}}
<div class="modal fade" id="modalUnlockDate" tabindex="-1" aria-labelledby="modalUnlockDateLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold" id="modalUnlockDateLabel">
                    <i class="bi bi-shield-lock text-success me-1"></i> Otorisasi Admin
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Masukkan kredensial untuk mengubah tanggal transaksi.</p>
                <div id="unlock-error-msg" class="alert alert-danger py-1 px-2 small d-none mb-2" role="alert"></div>
                <div class="mb-3">
                    <label class="form-label small fw-bold mb-1">Username</label>
                    <input type="text" id="admin_username" class="form-control form-control-sm" autocomplete="off" placeholder="Username Admin">
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-bold mb-1">Password</label>
                    <input type="password" id="admin_password" class="form-control form-control-sm" placeholder="••••••••">
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary p-2">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-success btn-sm px-3" id="btnConfirmUnlock">
                    <i class="bi bi-unlock me-1"></i> Verifikasi
                </button>
            </div>
        </div>
    </div>
</div>

{{-- SCRIPT --}}
<script>
    let rowIdx = 1;

    function showRowWarning(message) {
        const box = document.getElementById('row-warning-msg');
        const text = document.getElementById('row-warning-text');
        if (!box || !text) return;
        text.textContent = message;
        box.classList.remove('d-none');
    }

    function hideRowWarning() {
        const box = document.getElementById('row-warning-msg');
        if (!box) return;
        box.classList.add('d-none');
    }

    // Tambah Baris Baru
    document.getElementById('addRow').addEventListener('click', function () {
        hideRowWarning();
        let tbody = document.querySelector('#detailTable tbody');
        let tr = document.createElement('tr');
        tr.className = 'item-row';

        tr.innerHTML = `
            <td>
                <select name="items[${rowIdx}][payitem_id]" class="form-select form-select-sm payitem-select" required>
                    <option value="">-- Pilih Komponen --</option>
                    @foreach($payitems as $pi)
                        <option value="{{ $pi->id }}">{{ $pi->title }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <input type="text" name="items[${rowIdx}][note]" class="form-control form-control-sm item-note" placeholder="Catatan baris...">
            </td>
            <td>
                <input type="text" name="items[${rowIdx}][amount]" class="form-control form-control-sm amount-input text-end" value="0" required onkeyup="formatRupiah(this); calculateTotal()">
            </td>
            <td>
                <div class="mb-1">
                    <select name="items[${rowIdx}][school_id]" class="form-select form-select-sm">
                        <option value="0">--Semua Sekolah--</option>
                        @foreach($schools as $sch)
                            <option value="{{ $sch->id }}">{{ $sch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-1">
                    <select name="items[${rowIdx}][level_id]" class="form-select form-select-sm">
                        <option value="0">--Semua Level--</option>
                        @foreach($grades as $gd)
                            <option value="{{ $gd->id }}">{{ $gd->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <select name="items[${rowIdx}][class_id]" class="form-select form-select-sm">
                        <option value="0">--Semua Kelas--</option>
                        @foreach($classes as $cs)
                            <option value="{{ $cs->id }}">{{ $cs->title }}</option>
                        @endforeach
                    </select>
                </div>
            </td>
            <td>
                <select name="items[${rowIdx}][sunit]" class="form-select form-select-sm">
                    <option value="NU" selected>NU</option>
                    @foreach($sunits as $su)
                        @if($su !== 'NU')
                            <option value="{{ $su }}">{{ $su }}</option>
                        @endif
                    @endforeach
                </select>
            </td>
            <td class="text-center align-middle">
                <button type="button" class="btn btn-sm btn-outline-danger btn-remove" onclick="removeRow(this)" title="Hapus baris">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        rowIdx++;
    });

    function removeRow(btn) {
        let rowCount = document.querySelectorAll('#detailTable tbody .item-row').length;
        if (rowCount > 1) {
            btn.closest('tr').remove();
            hideRowWarning();
            calculateTotal();
        } else {
            showRowWarning('Transaksi tidak boleh kosong! Minimal harus ada 1 baris rincian pemasukan.');
        }
    }

    function formatRupiah(input) {
        let value = input.value.replace(/[^,\d]/g, '').toString();
        let split = value.split(',');
        let sisa = split[0].length % 3;
        let rupiah = split[0].substr(0, sisa);
        let ribuan = split[0].substr(sisa).match(/\d{3}/gi);
        if (ribuan) {
            let separator = sisa ? '.' : '';
            rupiah += separator + ribuan.join('.');
        }
        rupiah = split[1] != undefined ? rupiah + ',' + split[1] : rupiah;
        input.value = rupiah;
    }

    function calculateTotal() {
        let inputs = document.querySelectorAll('.amount-input');
        let total = 0;
        inputs.forEach(function (input) {
            let val = input.value.replace(/\./g, '').replace(/,/g, '.');
            if (val) total += parseFloat(val) || 0;
        });
        document.getElementById('totalAmount').value = new Intl.NumberFormat('id-ID').format(total);
    }

    document.addEventListener('DOMContentLoaded', function () {
        calculateTotal();

        // --- 1. OTORISASI ADMIN BUKA KUNCI TANGGAL ---
        const modalUnlockEl    = document.getElementById('modalUnlockDate');
        const btnConfirm       = document.getElementById('btnConfirmUnlock');
        const inputDate        = document.getElementById('tdate');
        const btnUnlockTrigger = document.getElementById('btn-unlock-date');
        const lockIcon         = document.getElementById('lock-icon');
        const unlockErrorMsg   = document.getElementById('unlock-error-msg');

        const showUnlockError = function (message) {
            if (!unlockErrorMsg) return;
            unlockErrorMsg.textContent = message;
            unlockErrorMsg.classList.remove('d-none');
        };

        const hideUnlockError = function () {
            if (!unlockErrorMsg) return;
            unlockErrorMsg.textContent = '';
            unlockErrorMsg.classList.add('d-none');
        };

        if (modalUnlockEl) {
            modalUnlockEl.addEventListener('show.bs.modal', function () {
                hideUnlockError();
                document.getElementById('admin_username').value = '';
                document.getElementById('admin_password').value = '';
            });
        }

        if (btnConfirm) {
            btnConfirm.addEventListener('click', function () {
                let user = document.getElementById('admin_username').value.trim();
                let pass = document.getElementById('admin_password').value;

                hideUnlockError();

                if (user === "" || pass === "") {
                    showUnlockError("Username dan Password tidak boleh kosong!");
                    return;
                }

                let originalText = btnConfirm.innerHTML;
                btnConfirm.innerHTML = "Memverifikasi...";
                btnConfirm.disabled = true;

                fetch("{{ route('fincom.transincome.verifyAdmin') }}", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "Accept": "application/json",
                        "X-CSRF-TOKEN": "{{ csrf_token() }}"
                    },
                    body: JSON.stringify({ username: user, password: pass })
                })
                .then(async response => {
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || "Terjadi kesalahan server");
                    return data;
                })
                .then(data => {
                    if (data.success) {
                        inputDate.removeAttribute('readonly');
                        inputDate.classList.remove('bg-body-tertiary');

                        var modal = bootstrap.Modal.getOrCreateInstance(modalUnlockEl);
                        modal.hide();

                        btnUnlockTrigger.classList.remove('btn-outline-warning');
                        btnUnlockTrigger.classList.add('btn-outline-success');
                        if (lockIcon) {
                            lockIcon.classList.remove('bi-lock-fill');
                            lockIcon.classList.add('bi-unlock-fill');
                        }

                        document.getElementById('admin_username').value = "";
                        document.getElementById('admin_password').value = "";
                    } else {
                        showUnlockError(data.message || "Username atau Password Admin salah.");
                        document.getElementById('admin_password').value = "";
                    }
                })
                .catch(error => {
                    showUnlockError(error.message || "Gagal menghubungi server.");
                })
                .finally(() => {
                    btnConfirm.innerHTML = originalText;
                    btnConfirm.disabled = false;
                });
            });
        }

        // --- 2. Autocomplete Diterima Dari (Menyimpan ID ke hidden payto_id) ---
        const paytoInput    = document.getElementById('payto');
        const paytoIdInput  = document.getElementById('payto_id');
        const suggestionBox = document.getElementById('payto-suggestions');

        if (paytoInput && suggestionBox) {
            const fetchSuggestions = function (query) {
                if (query.trim().length === 0) {
                    suggestionBox.style.display = 'none';
                    return;
                }
                fetch(`{{ route('fincom.transincome.searchPayto') }}?q=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        suggestionBox.innerHTML = '';
                        if (Array.isArray(data) && data.length > 0) {
                            data.forEach(item => {
                                const li = document.createElement('li');
                                li.className = 'list-group-item list-group-item-action py-1 small';
                                li.style.cursor = 'pointer';
                                li.textContent = item.fullname;
                                li.addEventListener('click', function () {
                                    paytoInput.value = item.fullname;
                                    paytoIdInput.value = item.id;
                                    suggestionBox.style.display = 'none';
                                });
                                suggestionBox.appendChild(li);
                            });
                            suggestionBox.style.display = 'block';
                        } else {
                            suggestionBox.style.display = 'none';
                        }
                    })
                    .catch(() => {
                        suggestionBox.style.display = 'none';
                    });
            };

            paytoInput.addEventListener('focus', function () { fetchSuggestions(this.value); });
            paytoInput.addEventListener('input', function () {
                paytoIdInput.value = 0;
                fetchSuggestions(this.value);
            });
            document.addEventListener('click', function (e) {
                if (e.target !== paytoInput && !suggestionBox.contains(e.target)) {
                    suggestionBox.style.display = 'none';
                }
            });
        }
    });
</script>
@endsection