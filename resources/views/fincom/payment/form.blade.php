@extends('layouts.app')

@section('title', isset($payment) ? 'Edit Pembayaran' : 'Entri Pembayaran')

@section('content')
<style>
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
        z-index: 1000;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
        border-radius: 0 0 6px 6px;
    }
    .res-fnis-item {
        padding: 8px 12px;
        cursor: pointer;
        border-bottom: 1px solid var(--bs-border-color);
        color: var(--bs-body-color);
        font-size: 13px;
        white-space: nowrap;
    }
    .res-fnis-item:hover {
        background-color: var(--bs-tertiary-bg);
    }
</style>

@php
    $currentNote = old('note', $payment->note ?? '');
    $metodeOptions = ['Transfer', 'Edupay', 'QR', 'Autodebet'];
    $selectedMetode = '';
    foreach ($metodeOptions as $opt) {
        if ($currentNote === $opt || str_starts_with($currentNote, $opt . ' - ')) {
            $selectedMetode = $opt;
            break;
        }
    }
@endphp

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">{{ isset($payment) ? 'Edit Pembayaran Siswa' : 'Entri Pembayaran Baru' }}</h1>
    <a href="{{ route('fincom.payment.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Kembali ke Daftar
    </a>
</div>

<form action="{{ isset($payment) ? url('fincom/payment/update/'.$payment->id) : url('fincom/payment/store') }}" method="POST" id="form-payment" autocomplete="off">
    @csrf
    @if(isset($payment)) @method('PUT') @endif

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Gagal Menyimpan!</strong> Periksa isian berikut:
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger shadow-sm">
            <strong>System Error:</strong> {{ session('error') }}
        </div>
    @endif

    @if (session('success'))
        <div class="alert alert-success shadow-sm">
            {{ session('success') }}
        </div>
    @endif

    {{-- Wadah notifikasi validasi klien (pengganti alert browser) --}}
    <div id="client-alert-box" class="alert alert-warning alert-dismissible fade show shadow-sm d-none" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <span id="client-alert-text"></span>
        <button type="button" class="btn-close" aria-label="Tutup" onclick="$('#client-alert-box').addClass('d-none')"></button>
    </div>

    <div class="row">
        {{-- BAGIAN ATAS: INFORMASI TRANSAKSI --}}
        <div class="col-12 mb-4">
            <div class="card shadow-sm">
                <div class="card-header bg-body-tertiary fw-bold">Informasi Transaksi</div>
                <div class="card-body">
                    <div class="row">
                        {{-- Kolom Kiri: Data Siswa & Total --}}
                        <div class="col-md-6">
                            <div class="mb-3 position-relative">
                                <label class="form-label fw-bold">NIS / Nama Siswa <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text text-muted">
                                        <i class="bi bi-search"></i>
                                    </span>
                                    <input type="text" name="fnis" id="fnis" class="form-control" 
                                           value="{{ $payment->student->nis ?? '' }}" 
                                           placeholder="Ketik NIS atau Nama siswa..."
                                           autocomplete="off"
                                           {{ isset($payment) ? 'disabled' : '' }}>
                                </div>
                                <div id="student-list"></div>
                                
                                <input type="hidden" name="user_id" id="user_id" value="{{ $payment->user_id ?? '' }}">
                                <input type="hidden" name="nis" id="nis" value="{{ $payment->student->nis ?? '' }}">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold">Nama Lengkap</label>
                                <div id="student_name" class="form-control bg-body-tertiary fw-bold" style="min-height: 38px;">
                                    {{ $payment->student->fullname ?? '-' }}
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold text-primary">Total Pembayaran (Rp) <span class="text-danger">*</span></label>
                                <input type="text" name="payvalue" id="payvalue" class="form-control form-control-lg text-end fw-bold text-primary" 
                                       value="{{ number_format($payment->tvalue ?? 0, 0, ',', '.') }}" readonly>
                            </div>
                        </div>

                        {{-- Kolom Kanan: Referensi, Tanggal, Keterangan --}}
                        <div class="col-md-6">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Tanggal <span class="text-danger">*</span></label>
                                    <input type="date" name="tdate" id="tdate" class="form-control" 
                                           value="{{ $payment->tdate ?? date('Y-m-d') }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Referensi <span class="text-danger">*</span></label>
                                    <input type="text" name="ref_no" id="ref_no" class="form-control" 
                                           value="{{ $payment->ref_no ?? $refno }}" readonly>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-bold mb-0">Keterangan</label>
                                    <select id="metode_keterangan" class="form-select form-select-sm w-auto border-secondary">
                                        <option value="">-- Pilih Metode (Opsional) --</option>
                                        @foreach($metodeOptions as $opt)
                                            <option value="{{ $opt }}" {{ $selectedMetode === $opt ? 'selected' : '' }}>
                                                {{ $opt }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <textarea name="note" id="note" class="form-control" rows="3" 
                                          placeholder="Pilih metode di atas atau ketik keterangan tambahan...">{{ $currentNote }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- BAGIAN BAWAH: RINCIAN TAGIHAN & PEMBAYARAN --}}
        <div class="col-12 mb-4">
            <div class="card shadow-sm">
                <div class="card-header bg-body-tertiary fw-bold">Rincian Pembayaran</div>
                <div class="card-body p-0">
                    
                    <div id="list-payment" class="p-3 table-responsive">
                        <div class="text-center text-muted py-3">Pilih siswa terlebih dahulu untuk melihat tagihan.</div>
                    </div>

                    {{-- Form Tambah Item Manual (Insidentil / Occasionally) --}}
                    @if(!isset($payment))
                    <div class="bg-body-tertiary p-3 border-top">
                        <h6 class="fw-bold mb-3">Tambah Pembayaran Manual / Insidentil (Opsional)</h6>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small">Jenis Pembayaran</label>
                                <select name="userpayitem_id" id="userpayitem_id" class="form-select form-select-sm">
                                    <option value="0">-- Pilih --</option>
                                </select>
                                <input type="hidden" id="manual_master_payitem_id" value="0">
                                <input type="hidden" id="manual_unpaid_receiv_id" value="0">
                                <input type="hidden" id="manual_item_title" value="">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small">Nilai</label>
                                <input type="text" name="tvalue" id="tvalue" class="form-control form-control-sm text-end" value="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small">Bulan</label>
                                <select id="month" name="month" class="form-select form-select-sm" disabled>
                                    @for($i=1; $i<=12; $i++)
                                        <option value="{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}" {{ date('m') == str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>
                                            {{ date('F', mktime(0, 0, 0, $i, 10)) }}
                                        </option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small">Tahun</label>
                                <input type="text" name="year" id="year" class="form-control form-control-sm text-center" value="{{ date('Y') }}" disabled>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small">Catatan</label>
                                <input type="text" id="manual_note" class="form-control form-control-sm" placeholder="Keterangan...">
                            </div>
                            <div class="col-md-1">
                                <button type="button" id="add" class="btn btn-primary btn-sm w-100">Tambah</button>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>
            </div>

            {{-- TOMBOL AKSI DI BAWAH --}}
            <div class="text-end mt-3">
                @if(isset($payment))
                    <button type="button" id="btn-open-delete-modal" class="btn btn-danger px-4">
                        <i class="bi bi-trash me-1"></i> Hapus
                    </button>
                @endif
                <button type="button" id="btn-open-save-modal" class="btn btn-success px-4">
                    <i class="bi bi-check-circle me-1"></i> Simpan
                </button>
                <button type="button" id="btn-open-print-modal" class="btn btn-info text-white px-4">
                    <i class="bi bi-printer me-1"></i> Simpan &amp; Print
                </button>
            </div>
        </div>
    </div>
</form>

{{-- MODAL KONFIRMASI TRANSAKSI (PENGGANTI ALERT / CONFIRM BROWSER) --}}
<div class="modal fade" id="confirmActionModal" tabindex="-1" aria-labelledby="confirmActionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white" id="modal-header-bar">
                <h5 class="modal-title fw-bold" id="confirmActionModalLabel">
                    <i class="bi bi-shield-check me-2"></i>Konfirmasi Pembayaran
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3" id="modal-description">
                    Pastikan <strong>Nominal</strong> dan status <strong>Tunai / Non-Tunai</strong> sudah sesuai sebelum menyimpan transaksi:
                </p>
                <div class="bg-light rounded p-3 border small">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Siswa:</span>
                        <span class="fw-bold text-end" id="modal-student-name">-</span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Referensi:</span>
                        <span class="fw-semibold" id="modal-ref-no">-</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Keterangan:</span>
                        <span class="fw-semibold text-end" id="modal-note">-</span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark">Total Pembayaran:</span>
                        <span class="fs-5 fw-bold text-primary" id="modal-payvalue">Rp 0</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="button" id="btn-confirm-submit" class="btn btn-success px-4">
                    <i class="bi bi-check-lg me-1"></i> Ya, Simpan
                </button>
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

    var stat = "{{ isset($payment) ? 'edit' : 'new' }}";
    var isi  = $("#user_id").val();
    let searchTimer = null;
    let currentRequest = null;
    let pendingAction = "save";

    const actionModalEl = document.getElementById('confirmActionModal');
    const actionModal   = window.bootstrap ? new bootstrap.Modal(actionModalEl) : null;

    function showClientWarning(message) {
        $("#client-alert-text").text(message);
        $("#client-alert-box").removeClass("d-none");
        $("html, body").animate({ scrollTop: 0 }, 200);
    }

    function submitFormWithAction(actionType) {
        $("#form-payment").find('input[name="action"]').remove();
        $('<input>').attr({ type: 'hidden', name: 'action', value: actionType }).appendTo('#form-payment');
        $("#form-payment")[0].submit();
    }

    function openConfirmModal(actionType) {
        var userId = $("#user_id").val();
        if (!userId || parseInt(userId) <= 0) {
            showClientWarning("Silakan pilih nama siswa terlebih dahulu sebelum menyimpan pembayaran.");
            $("#fnis").focus();
            return;
        }

        $("#client-alert-box").addClass("d-none");
        pendingAction = actionType;

        var studentText = $("#student_name").text().trim() || $("#fnis").val().trim() || "-";
        var refNoText   = $("#ref_no").val().trim() || "-";
        var noteText    = $("#note").val().trim() || "-";
        var payValText  = $("#payvalue").val().trim() || "0";

        $("#modal-student-name").text(studentText);
        $("#modal-ref-no").text(refNoText);
        $("#modal-note").text(noteText);
        $("#modal-payvalue").text("Rp " + payValText);

        var headerBar  = $("#modal-header-bar");
        var modalTitle = $("#confirmActionModalLabel");
        var modalDesc  = $("#modal-description");
        var submitBtn  = $("#btn-confirm-submit");

        headerBar.removeClass("bg-primary bg-danger");
        submitBtn.removeClass("btn-success btn-info btn-danger text-white");

        if (actionType === "delete") {
            headerBar.addClass("bg-danger");
            modalTitle.html('<i class="bi bi-exclamation-octagon me-2"></i>Konfirmasi Hapus Transaksi');
            modalDesc.html('Yakin ingin <strong>menghapus seluruh data transaksi</strong> ini beserta jurnal akuntansinya? Tindakan ini tidak dapat dibatalkan.');
            submitBtn.addClass("btn-danger").html('<i class="bi bi-trash me-1"></i> Ya, Hapus');
        } else if (actionType === "save_print") {
            headerBar.addClass("bg-primary");
            modalTitle.html('<i class="bi bi-printer me-2"></i>Konfirmasi Simpan &amp; Cetak');
            modalDesc.html('Pastikan <strong>Nominal</strong> dan status <strong>Tunai / Non-Tunai</strong> sudah sesuai sebelum menyimpan dan mencetak kuitansi:');
            submitBtn.addClass("btn-info text-white").html('<i class="bi bi-printer me-1"></i> Ya, Simpan &amp; Print');
        } else {
            headerBar.addClass("bg-primary");
            modalTitle.html('<i class="bi bi-shield-check me-2"></i>Konfirmasi Pembayaran');
            modalDesc.html('Pastikan <strong>Nominal</strong> dan status <strong>Tunai / Non-Tunai</strong> sudah sesuai sebelum menyimpan transaksi:');
            submitBtn.addClass("btn-success").html('<i class="bi bi-check-lg me-1"></i> Ya, Simpan');
        }

        if (actionModal) {
            actionModal.show();
        } else {
            submitFormWithAction(pendingAction);
        }
    }

    $("#btn-open-save-modal").on("click", function() {
        openConfirmModal("save");
    });

    $("#btn-open-print-modal").on("click", function() {
        openConfirmModal("save_print");
    });

    $("#btn-open-delete-modal").on("click", function() {
        openConfirmModal("delete");
    });

    $("#btn-confirm-submit").on("click", function() {
        $(this).prop("disabled", true);
        submitFormWithAction(pendingAction);
    });

    if (isi > 0) {
        if (stat === "edit") {
            loadListPaymentEdit("{{ $payment->id ?? 0 }}");
        } else {
            loadUserPayItems(isi);
            loadListPayment(isi);
        }
    }

    // PILIHAN MENU METODE PEMBAYARAN DI KETERANGAN (Transfer, Edupay, QR, Autodebet)
    $("#metode_keterangan").on("change", function() {
        var metode = $(this).val();
        var currentNote = $("#note").val().trim();
        var knownMethods = ["Transfer", "Edupay", "QR", "Autodebet"];
        var extraNote = currentNote;

        $.each(knownMethods, function(i, m) {
            if (currentNote === m) {
                extraNote = "";
                return false;
            } else if (currentNote.indexOf(m + " - ") === 0) {
                extraNote = currentNote.substring((m + " - ").length).trim();
                return false;
            }
        });

        if (metode !== "") {
            $("#note").val(extraNote !== "" ? metode + " - " + extraNote : metode);
        } else {
            $("#note").val(extraNote);
        }
    });

    // LIVE SEARCH SISWA OTOMATIS
    $("#fnis").on("input", function() {
        var keyword = $(this).val().trim();
        $("#user_id").val("");
        clearTimeout(searchTimer);

        if (keyword.length === 0) {
            if (currentRequest) currentRequest.abort();
            $("#student-list").slideUp(150).empty();
            return;
        }

        searchTimer = setTimeout(function() {
            if (currentRequest) currentRequest.abort();
            $("#student-list").html('<div class="p-2 text-center text-muted small">Mencari...</div>').slideDown(100);

            currentRequest = $.post("{{ url('fincom/payment/ajax-getnis') }}", { nis: keyword }, function(data) {
                $("#student-list").html(data).slideDown(100);
            }).fail(function(xhr, status) {
                if (status !== 'abort') {
                    $("#student-list").html('<div class="p-2 text-center text-danger small">Gagal memuat data siswa.</div>');
                }
            });
        }, 250);
    });

    $("#fnis").on("focus", function() {
        if ($(this).val().trim().length > 0 && $("#student-list").children().length > 0 && $("#user_id").val() === "") {
            $("#student-list").slideDown(150);
        }
    });

    $("#fnis").on("keydown", function(e) {
        if (e.key === "Enter") {
            e.preventDefault();
        }
    });

    // PILIH SISWA
    $("#student-list").on("click", ".res-fnis-item", function() {
        var user_id   = $(this).attr('data-user_id');
        var user_name = $(this).attr('data-user_name');
        var nis       = $(this).attr('data-user_nis');

        $("#client-alert-box").addClass("d-none");
        $("#payvalue").val("0");
        loadUserPayItems(user_id);
        loadListPayment(user_id);

        $("#student_name").html(user_name);
        $("#user_id").val(user_id);
        $("#nis").val(nis);
        $("#fnis").val(nis + ' - ' + user_name);
        $("#student-list").slideUp(150);
    });

    function loadUserPayItems(userId) {
        $.get("{{ url('fincom/payment/ajax-getuserpayid') }}/" + userId, function(data) {
            $("#userpayitem_id").html(data);
        });
    }

    function loadListPayment(userId) {
        $("#list-payment").html('<div class="text-center text-primary py-4"><div class="spinner-border spinner-border-sm me-2" role="status"></div><strong>Memuat rincian tagihan...</strong></div>');
        $.get("{{ url('fincom/payment/ajax-list-payment') }}/" + userId, function(data) {
            $("#list-payment").html(data);
        }).fail(function(xhr) {
            $("#list-payment").html(xhr.responseText || '<div class="alert alert-danger text-center">Gagal memuat tagihan.</div>');
        });
    }

    function loadListPaymentEdit(trxId) {
        $("#list-payment").html('<div class="text-center text-primary py-4"><div class="spinner-border spinner-border-sm me-2" role="status"></div><strong>Memuat rincian tagihan...</strong></div>');
        $.get("{{ url('fincom/payment/ajax-list-payment-edit') }}/" + trxId, function(data) {
            $("#list-payment").html(data);
        });
    }

    // PILIH ITEM INSIDENTIL DI DROPDOWN MANUAL
    $("#userpayitem_id").change(function() {
        var uid = $("#user_id").val();
        var idp = $(this).val();

        if (idp > 0 && uid > 0) {
            $.get("{{ url('fincom/payment/ajax-getuserpayment') }}/" + uid + "/" + idp, function(dexp) {
                var nominal = parseFloat(dexp.debit || dexp.credit || 0);
                $("#tvalue").val(nominal.toLocaleString('id-ID'));
                $("#manual_master_payitem_id").val(dexp.master_payitem_id || 0);
                $("#manual_unpaid_receiv_id").val(dexp.id || 0);
                $("#manual_item_title").val(dexp.title || 'Pembayaran Insidentil');
                $("#manual_note").val(dexp.note || '');

                if (dexp.pay_repeat === "monthly") {
                    $("#month").removeAttr("disabled");
                } else {
                    $("#month").prop('disabled', true);
                }

                if (dexp.pay_repeat !== "once") {
                    $("#year").removeAttr("disabled");
                } else {
                    $("#year").prop('disabled', true);
                }
            });
        } else {
            $("#tvalue").val("0");
            $("#manual_master_payitem_id").val("0");
            $("#manual_unpaid_receiv_id").val("0");
        }
    });

    // TOMBOL TAMBAH ITEM MANUAL KE TABEL RINCIAN
    $("#add").click(function() {
        var uid = $("#user_id").val();
        if (!uid || uid <= 0) {
            showClientWarning("Pilih siswa terlebih dahulu sebelum menambahkan item pembayaran!");
            $("#fnis").focus();
            return;
        }

        var masterPayitemId = $("#manual_master_payitem_id").val();
        var unpaidReceivId  = $("#manual_unpaid_receiv_id").val();
        var title           = $("#manual_item_title").val();
        var nominalStr      = String($("#tvalue").val()).replace(/\./g, '');
        var nominal         = parseFloat(nominalStr) || 0;
        var note            = $("#manual_note").val();
        var tdateBill       = $("#tdate").val();

        if (!masterPayitemId || masterPayitemId <= 0 || nominal <= 0) {
            showClientWarning("Pilih jenis pembayaran manual dan pastikan nilai lebih dari Rp 0.");
            $("#userpayitem_id").focus();
            return;
        }

        $("#client-alert-box").addClass("d-none");

        if ($("#list-payment table").length === 0) {
            $("#list-payment").html(`
                <table class="table table-sm table-bordered mt-2 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Jenis Piutang</th>
                            <th width="150">Nilai Tagihan</th>
                            <th width="120">Tanggal Piutang</th>
                            <th width="80" class="text-center">Tunai</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
                <input type="hidden" name="value_row" id="value_row" value="0">
            `);
        }

        var rowIdx = parseInt($("#value_row").val() || 0);
        var formattedNominal = nominal.toLocaleString('id-ID');

        var newRow = `
            <tr class="table-info">
                <td>
                    <div class="form-check">
                        <input class="form-check-input list-box" type="checkbox" name="cheked_${rowIdx}" id="cheked_${rowIdx}" value="check" no="${rowIdx}" checked>
                        <label class="form-check-label fw-bold">${title}</label>
                    </div>
                    <input type="hidden" name="userpayitem_id_${rowIdx}" value="${masterPayitemId}">
                    <input type="hidden" name="unpaid_receiv_id_${rowIdx}" value="${unpaidReceivId}">
                </td>
                <td>
                    <input type="text" name="tvaluee_${rowIdx}" id="tvaluee_${rowIdx}" class="form-control form-control-sm text-end listvalue" value="${formattedNominal}" no="${rowIdx}">
                    <input type="hidden" id="payvalue_${rowIdx}" value="${nominal}">
                </td>
                <td class="text-center text-nowrap">${tdateBill}<input type="hidden" name="tdatee_${rowIdx}" value="${tdateBill}"></td>
                <td class="text-center"><input type="checkbox" name="is_cash_${rowIdx}" value="yes" checked></td>
                <td><input type="text" name="tnotee_${rowIdx}" class="form-control form-control-sm" value="${note}"></td>
            </tr>
        `;

        $("#list-payment table tbody").append(newRow);
        $("#value_row").val(rowIdx + 1);

        var currentTotal = parseFloat(String($("#payvalue").val()).replace(/\./g, '')) || 0;
        $("#payvalue").val((currentTotal + nominal).toLocaleString('id-ID'));

        $("#userpayitem_id").val("0");
        $("#tvalue").val("0");
        $("#manual_note").val("");
        $("#manual_master_payitem_id").val("0");
        $("#manual_unpaid_receiv_id").val("0");
    });

    // HITUNG CHECKBOX TAGIHAN
    $("#list-payment").on("click", ".list-box", function() {
        var no = $(this).attr('no');
        var payvalue = parseFloat(String($("#payvalue").val()).replace(/\./g, '')) || 0;
        var tvalue   = parseFloat(String($("#tvaluee_" + no).val()).replace(/\./g, '')) || 0;

        if ($(this).is(':checked')) {
            payvalue += tvalue;
        } else {
            payvalue -= tvalue;
        }

        $("#payvalue").val(payvalue.toLocaleString('id-ID'));
    });

    // HITUNG PERUBAHAN NOMINAL DI BARIS TAGIHAN
    $("#list-payment").on("change", ".listvalue", function() {
        var no = $(this).attr('no');
        var isChecked = $("#cheked_" + no).is(':checked');
        var payvalue  = parseFloat(String($("#payvalue").val()).replace(/\./g, '')) || 0;
        var newValue  = parseFloat(String($(this).val()).replace(/\./g, '')) || 0;
        var oldValue  = parseFloat(String($("#payvalue_" + no).val()).replace(/\./g, '')) || 0;

        if (isChecked) {
            var total = payvalue - oldValue + newValue;
            $("#payvalue").val(total.toLocaleString('id-ID'));
        }
        $("#payvalue_" + no).val(newValue);
    });

    // Tutup dropdown siswa jika klik di luar
    $(document).mouseup(function(e) {
        var container = $("#student-list");
        var input     = $("#fnis");
        if (!container.is(e.target) && container.has(e.target).length === 0 && !input.is(e.target)) {
            container.slideUp(150);
        }
    });
});
</script>
@endsection