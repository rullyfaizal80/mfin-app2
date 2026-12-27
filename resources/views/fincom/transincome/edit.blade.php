@extends('layouts.app')

@section('title', 'Edit Pemasukan | MIMHa Finance')

@section('content')
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom border-success border-opacity-25">
    <h1 class="h3 text-success fw-bold">
        <i class="bi bi-pencil-square me-1"></i> Edit Pemasukan Kas
    </h1>
    <div class="d-flex gap-2">
        <a href="{{ route('fincom.transincome.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        {{-- TOMBOL HAPUS TRANSAKSI --}}
        <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal">
            <i class="bi bi-trash-fill"></i> Hapus Transaksi
        </button>
    </div>
</div>

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show py-2 small shadow-sm d-flex align-items-center" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
        <div><strong>Error!</strong> {{ session('error') }}</div>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show py-2 small shadow-sm" role="alert">
        <strong>Gagal Memperbarui!</strong> Periksa kembali input berikut:
        <ul class="mb-0 mt-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

<form action="{{ route('fincom.transincome.update', $header->id) }}"
      method="POST"
      id="form-edit-income"
      autocomplete="off"
      data-verify-url="{{ route('fincom.transincome.verifyAdmin') }}"
      data-search-url="{{ route('fincom.transincome.searchPayto') }}"
      data-csrf-token="{{ csrf_token() }}">
    @csrf
    @method('PUT')

    {{-- BAGIAN HEADER --}}
    <div class="card border-start border-4 border-success shadow-sm mb-4">
        <div class="card-header bg-body-tertiary fw-bold text-success">
            <i class="bi bi-receipt me-1"></i> Data Utama Transaksi (Edit)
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
                        <input type="date"
                               class="form-control bg-body-tertiary"
                               name="tdate"
                               id="tdate"
                               value="{{ old('tdate', date('Y-m-d', strtotime($header->tdate))) }}"
                               readonly
                               required>
                        <button class="btn btn-outline-warning"
                                type="button"
                                data-bs-toggle="modal"
                                data-bs-target="#modalUnlockDate"
                                id="btn-unlock-date"
                                title="Buka Kunci Tanggal (Otorisasi Admin)">
                            <i class="bi bi-lock-fill" id="lock-icon"></i>
                        </button>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold small">No Referensi</label>
                    <input type="text" class="form-control bg-body-tertiary text-success fw-bold" value="{{ $header->ref_no }}" readonly>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3 position-relative">
                    <label for="payto" class="form-label fw-bold small">Diterima Dari <span class="text-danger">*</span></label>
                    <input type="text"
                           class="form-control border-success border-opacity-50"
                           name="payto"
                           id="payto"
                           value="{{ old('payto', $header->payto) }}"
                           autocomplete="off"
                           placeholder="Ketik nama penyetor / user..."
                           required>
                    <input type="hidden" name="payto_id" id="payto_id" value="{{ old('payto_id', $header->payto_id ?? 0) }}">
                    <ul class="list-group position-absolute w-100 shadow-sm"
                        id="payto-suggestions"
                        style="display: none; z-index: 1050; max-height: 250px; overflow-y: auto; top: 100%;"></ul>
                </div>

                <div class="col-md-8 mb-3">
                    <label class="form-label fw-bold small">Keterangan Umum</label>
                    <textarea name="header_note"
                              class="form-control border-success border-opacity-50"
                              rows="2"
                              placeholder="Catatan tambahan transaksi...">{{ old('header_note', $header->note) }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- BAGIAN DETAIL ITEM (Layout Disamakan dengan create.blade.php) --}}
    <div class="card border-success border-opacity-25 shadow-sm mb-4">
        <div class="card-header bg-body-tertiary fw-bold text-success">
            <i class="bi bi-list-ul me-1"></i> Rincian Pemasukan &amp; Alokasi Pendapatan
        </div>
        <div class="card-body p-0">
            <div id="row-warning-msg" class="alert alert-warning py-2 px-3 m-3 mb-0 small d-none alert-dismissible fade show" role="alert">
                <span id="row-warning-text"></span>
                <button type="button" class="btn-close py-2" id="btn-close-row-warning" aria-label="Tutup"></button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered mb-0 small" id="detailTable" data-row-index="{{ count($details) }}">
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
                        @foreach($details as $index => $item)
                        <tr class="item-row">
                            <td>
                                <select name="items[{{ $index }}][payitem_id]" class="form-select form-select-sm payitem-select" required>
                                    <option value="">-- Pilih Komponen --</option>
                                    @foreach($payitems as $pi)
                                        <option value="{{ $pi->id }}" {{ old("items.$index.payitem_id", $item->payitem_id) == $pi->id ? 'selected' : '' }}>
                                            {{ $pi->title }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="text"
                                       name="items[{{ $index }}][note]"
                                       class="form-control form-control-sm item-note"
                                       value="{{ old("items.$index.note", $item->note) }}"
                                       placeholder="Catatan baris..."
                                       required>
                            </td>
                            <td>
                                <input type="text"
                                       name="items[{{ $index }}][amount]"
                                       class="form-control form-control-sm amount-input text-end"
                                       value="{{ number_format($item->credit > 0 ? $item->credit : $item->debit, 0, ',', '.') }}"
                                       required>
                            </td>
                            <td>
                                <div class="mb-1">
                                    <select name="items[{{ $index }}][school_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Sekolah--</option>
                                        @foreach($schools as $sch)
                                            <option value="{{ $sch->id }}" {{ old("items.$index.school_id", $item->school_id ?? 0) == $sch->id ? 'selected' : '' }}>
                                                {{ $sch->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-1">
                                    <select name="items[{{ $index }}][level_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Level--</option>
                                        @foreach($levels as $lv)
                                            <option value="{{ $lv->id }}" {{ old("items.$index.level_id", $item->level_id ?? 0) == $lv->id ? 'selected' : '' }}>
                                                {{ $lv->title }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <select name="items[{{ $index }}][class_id]" class="form-select form-select-sm">
                                        <option value="0">--Semua Kelas--</option>
                                        @foreach($classes as $cl)
                                            <option value="{{ $cl->id }}" {{ old("items.$index.class_id", $item->class_id ?? 0) == $cl->id ? 'selected' : '' }}>
                                                {{ $cl->title }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </td>
                            <td>
                                @php $currentSunit = old("items.$index.sunit", $item->sunit ?? 'NU'); @endphp
                                <select name="items[{{ $index }}][sunit]" class="form-select form-select-sm sunit-select">
                                    <option value="NU" {{ $currentSunit === 'NU' ? 'selected' : '' }}>NU</option>
                                    @foreach($sunits as $su)
                                        @if($su !== 'NU')
                                            <option value="{{ $su }}" {{ $currentSunit === $su ? 'selected' : '' }}>{{ $su }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </td>
                            <td class="text-center align-middle">
                                <button type="button" class="btn btn-sm btn-outline-danger btn-remove" title="Hapus baris">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-body-tertiary fw-bold">
                            <td colspan="2" class="text-end align-middle">TOTAL PEMASUKAN</td>
                            <td>
                                <input type="text"
                                       id="totalAmount"
                                       class="form-control form-control-sm text-end fw-bold text-success bg-body-tertiary"
                                       value="{{ number_format($header->credit, 0, ',', '.') }}"
                                       readonly>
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

    <div class="d-flex justify-content-between mb-5">
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-success px-4 shadow-sm">
                <i class="bi bi-check-circle me-1"></i> Perbarui Transaksi
            </button>
            <a href="{{ route('fincom.transincome.index') }}" class="btn btn-secondary px-4">Batal</a>
        </div>
    </div>
</form>

{{-- MODAL HAPUS TRANSAKSI --}}
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-2">
                <h5 class="modal-title fs-6 fw-bold">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center py-4">
                <p class="mb-1 fw-semibold">Apakah Anda yakin ingin menghapus data ini secara permanen?</p>
                <p class="text-danger fw-bold mb-0">No Referensi: {{ $header->ref_no }}</p>
                <p class="text-muted small mt-2 mb-0">Peringatan: Seluruh jurnal keuangan yang terhubung dengan transaksi ini akan ikut terhapus.</p>
            </div>
            <div class="modal-footer justify-content-center bg-body-tertiary p-2">
                <button type="button" class="btn btn-light btn-sm px-4" data-bs-dismiss="modal">Batal</button>
                <form action="{{ route('fincom.transincome.destroy', $header->id) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm px-4 fw-semibold">Ya, Hapus Data!</button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- MODAL UNLOCK TANGGAL --}}
<div class="modal fade" id="modalUnlockDate" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold">
                    <i class="bi bi-shield-lock text-success me-1"></i> Otorisasi Admin
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Masukkan kredensial Administrator untuk mengubah tanggal transaksi.</p>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form         = document.getElementById('form-edit-income');
    const detailTable  = document.getElementById('detailTable');
    const tbody        = detailTable.querySelector('tbody');
    const verifyUrl    = form.dataset.verifyUrl;
    const searchUrl    = form.dataset.searchUrl;
    const csrfToken    = form.dataset.csrfToken;
    const rowWarnBox   = document.getElementById('row-warning-msg');
    const rowWarnText  = document.getElementById('row-warning-text');

    let rowIdx = parseInt(detailTable.dataset.rowIndex, 10) || 0;

    function showRowWarning(msg) {
        if (!rowWarnBox || !rowWarnText) return;
        rowWarnText.textContent = msg;
        rowWarnBox.classList.remove('d-none');
    }

    function hideRowWarning() {
        if (!rowWarnBox) return;
        rowWarnBox.classList.add('d-none');
    }

    const btnCloseWarn = document.getElementById('btn-close-row-warning');
    if (btnCloseWarn) {
        btnCloseWarn.addEventListener('click', hideRowWarning);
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

        rupiah = split[1] !== undefined ? rupiah + ',' + split[1] : rupiah;
        input.value = rupiah;
    }

    function calculateTotal() {
        let total = 0;
        tbody.querySelectorAll('.amount-input').forEach(function (input) {
            let val = input.value.replace(/\./g, '').replace(',', '.');
            if (val) total += parseFloat(val) || 0;
        });
        document.getElementById('totalAmount').value = new Intl.NumberFormat('id-ID').format(total);
    }

    // Event delegation: format rupiah saat mengetik
    tbody.addEventListener('keyup', function (e) {
        if (e.target.classList.contains('amount-input')) {
            formatRupiah(e.target);
            calculateTotal();
        }
    });

    // Event delegation: hapus baris
    tbody.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-remove');
        if (!btn) return;
        const rows = tbody.querySelectorAll('tr.item-row');
        if (rows.length > 1) {
            btn.closest('tr').remove();
            hideRowWarning();
            calculateTotal();
        } else {
            showRowWarning('Transaksi tidak boleh kosong! Minimal harus ada 1 baris rincian pemasukan.');
        }
    });

    // Tambah baris baru dengan cloneNode (tanpa <template> dan tanpa sintaks Blade di JS)
    document.getElementById('addRow').addEventListener('click', function () {
        const firstRow = tbody.querySelector('tr.item-row');
        if (!firstRow) return;

        hideRowWarning();
        const newRow = firstRow.cloneNode(true);

        newRow.querySelectorAll('select, input').forEach(function (el) {
            if (el.name) {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + rowIdx + ']');
            }
            if (el.tagName === 'SELECT') {
                if (el.classList.contains('sunit-select')) {
                    el.value = 'NU';
                } else {
                    el.selectedIndex = 0;
                }
            } else if (el.classList.contains('amount-input')) {
                el.value = '0';
            } else {
                el.value = '';
            }
        });

        tbody.appendChild(newRow);
        rowIdx++;
    });

    // --- OTORISASI ADMIN BUKA KUNCI TANGGAL ---
    const modalUnlockEl    = document.getElementById('modalUnlockDate');
    const btnConfirm       = document.getElementById('btnConfirmUnlock');
    const inputDate        = document.getElementById('tdate');
    const btnUnlockTrigger = document.getElementById('btn-unlock-date');
    const lockIcon         = document.getElementById('lock-icon');
    const unlockErrorMsg   = document.getElementById('unlock-error-msg');

    function showUnlockError(msg) {
        if (!unlockErrorMsg) return;
        unlockErrorMsg.textContent = msg;
        unlockErrorMsg.classList.remove('d-none');
    }

    function hideUnlockError() {
        if (!unlockErrorMsg) return;
        unlockErrorMsg.textContent = '';
        unlockErrorMsg.classList.add('d-none');
    }

    if (modalUnlockEl) {
        modalUnlockEl.addEventListener('show.bs.modal', function () {
            hideUnlockError();
            document.getElementById('admin_username').value = '';
            document.getElementById('admin_password').value = '';
        });
    }

    if (btnConfirm) {
        btnConfirm.addEventListener('click', function () {
            const user = document.getElementById('admin_username').value.trim();
            const pass = document.getElementById('admin_password').value;

            hideUnlockError();

            if (user === '' || pass === '') {
                showUnlockError('Username dan Password tidak boleh kosong!');
                return;
            }

            const originalText = btnConfirm.innerHTML;
            btnConfirm.innerHTML = 'Memverifikasi...';
            btnConfirm.disabled = true;

            fetch(verifyUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ username: user, password: pass })
            })
            .then(async function (response) {
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.message || 'Terjadi kesalahan server');
                }
                return data;
            })
            .then(function (data) {
                if (data.success) {
                    inputDate.removeAttribute('readonly');
                    inputDate.classList.remove('bg-body-tertiary');

                    bootstrap.Modal.getOrCreateInstance(modalUnlockEl).hide();

                    btnUnlockTrigger.classList.remove('btn-outline-warning');
                    btnUnlockTrigger.classList.add('btn-outline-success');
                    if (lockIcon) {
                        lockIcon.classList.remove('bi-lock-fill');
                        lockIcon.classList.add('bi-unlock-fill');
                    }
                } else {
                    showUnlockError(data.message || 'Username atau Password Admin salah.');
                }
            })
            .catch(function (error) {
                showUnlockError(error.message || 'Gagal menghubungi server.');
            })
            .finally(function () {
                btnConfirm.innerHTML = originalText;
                btnConfirm.disabled = false;
                document.getElementById('admin_password').value = '';
            });
        });
    }

    // --- AUTOCOMPLETE DITERIMA DARI (PAY TO) + PAYTO_ID ---
    const paytoInput    = document.getElementById('payto');
    const paytoIdInput  = document.getElementById('payto_id');
    const suggestionBox = document.getElementById('payto-suggestions');

    if (paytoInput && suggestionBox) {
        const fetchSuggestions = function (query) {
            if (query.trim().length === 0) {
                suggestionBox.style.display = 'none';
                return;
            }
            fetch(searchUrl + '?q=' + encodeURIComponent(query))
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    suggestionBox.innerHTML = '';
                    if (Array.isArray(data) && data.length > 0) {
                        data.forEach(function (item) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1 small';
                            li.style.cursor = 'pointer';
                            li.textContent = item.fullname;
                            li.addEventListener('click', function () {
                                paytoInput.value = item.fullname;
                                if (paytoIdInput) paytoIdInput.value = item.id || 0;
                                suggestionBox.style.display = 'none';
                            });
                            suggestionBox.appendChild(li);
                        });
                        suggestionBox.style.display = 'block';
                    } else {
                        suggestionBox.style.display = 'none';
                    }
                })
                .catch(function () {
                    suggestionBox.style.display = 'none';
                });
        };

        paytoInput.addEventListener('focus', function () { fetchSuggestions(this.value); });
        paytoInput.addEventListener('input', function () {
            if (paytoIdInput) paytoIdInput.value = 0;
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