@extends('layouts.app')

@section('title', $page_title . ' | MFIN')

@push('styles')
    <style>
        #user-search-results {
            display: none;
            position: absolute;
            top: 100%;
            left: 12px;
            min-width: 450px;
            max-width: calc(100% - 24px);
            max-height: 240px;
            overflow-y: auto;
            background-color: var(--bs-body-bg);
            color: var(--bs-body-color);
            border: 1px solid var(--bs-border-color);
            border-top: none;
            border-radius: 0 0 6px 6px;
            box-shadow: 0 6px 14px rgba(0, 0, 0, 0.2);
            z-index: 1050;
        }
        .user-item {
            cursor: pointer;
            padding: 9px 12px;
            background-color: var(--bs-body-bg);
            color: var(--bs-body-color);
            border-bottom: 1px solid var(--bs-border-color);
            white-space: nowrap;
        }
        .user-item:last-child {
            border-bottom: none;
        }
        .user-item:hover {
            background-color: var(--bs-tertiary-bg);
            color: var(--bs-emphasis-color);
        }
        .user-item:hover .user-fullname {
            color: var(--bs-primary);
        }
    </style>
@endpush

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">{{ $page_title }}</h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <a href="{{ route('savings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow-sm" style="max-width: 800px;">
        <div class="card-header @if($type == 'credit') bg-success @else bg-danger @endif text-white fw-bold">
            Form {{ $page_title }}
        </div>
        <div class="card-body">
            <form action="{{ route('savings.store') }}" method="POST" autocomplete="off">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">

                {{-- 1. Cari Nasabah (Dropdown Mengambang Adaptif Dark/Light Mode) --}}
                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label fw-bold">Cari Nasabah</label>
                    <div class="col-sm-9 position-relative">
                        <div class="input-group" id="search_input_group">
                            <span class="input-group-text bg-body-tertiary text-body-secondary" style="cursor: default;">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" id="user_search" class="form-control" placeholder="Ketik Nama / NIS / NIK..." autocomplete="off">
                        </div>
                        <div id="user-search-results"></div>

                        {{-- Hasil Terpilih --}}
                        <div id="selected_user_display" class="p-2 bg-body-tertiary border rounded d-none">
                            <strong class="text-success" id="selected_name"></strong>
                            <span class="badge bg-secondary ms-2" id="selected_type"></span>
                            <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0 ms-2 float-end fw-semibold" id="btn_clear_user">[Ganti]</button>
                        </div>

                        {{-- INPUT HIDDEN (Menjaga state user saat terjadi error validasi) --}}
                        <input type="hidden" name="user_id" id="user_id_hidden" value="{{ old('user_id') }}" required>
                        <input type="hidden" name="user_name_temp" id="user_name_temp" value="{{ old('user_name_temp') }}">
                        <input type="hidden" name="user_type_temp" id="user_type_temp" value="{{ old('user_type_temp') }}">
                    </div>
                </div>

                {{-- 2. Jenis Tabungan --}}
                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">Jenis</label>
                    <div class="col-sm-9">
                        <select name="payitem_id"
                                id="payitem_select"
                                class="form-select"
                                required
                                disabled
                                data-old="{{ old('payitem_id') }}"
                                data-payitems='@json($payitems)'>
                            <option value="">-- Pilih Nasabah Terlebih Dahulu --</option>
                        </select>
                    </div>
                </div>

                {{-- 3. Tanggal & Nominal dengan Pemisah Ribuan Otomatis --}}
                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">Tanggal</label>
                    <div class="col-sm-9">
                        <input type="date" name="tdate" class="form-control" value="{{ old('tdate', date('Y-m-d')) }}" required>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label fw-bold">Nilai</label>
                    <div class="col-sm-9">
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-body-tertiary fw-bold">Rp</span>
                            <input type="text"
                                   name="tvalue"
                                   id="tvalue_input"
                                   inputmode="numeric"
                                   class="form-control fw-bold text-end"
                                   placeholder="0"
                                   value="{{ old('tvalue') ? number_format((float) preg_replace('/[^0-9]/', '', old('tvalue')), 0, ',', '.') : '' }}"
                                   required>
                        </div>
                    </div>
                </div>

                {{-- 4. Referensi --}}
                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">Referensi</label>
                    <div class="col-sm-9">
                        <input type="text" name="ref_no" class="form-control bg-body-tertiary" value="{{ old('ref_no', $ref_no) }}" readonly>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">Catatan</label>
                    <div class="col-sm-9">
                        <textarea name="note" class="form-control" rows="2" placeholder="Keterangan tambahan...">{{ old('note') }}</textarea>
                    </div>
                </div>

                <div class="row mt-4">
                    <div class="col-sm-9 offset-sm-3">
                        <button type="submit" class="btn @if($type == 'credit') btn-success @else btn-danger @endif">
                            <i class="bi bi-save"></i> Simpan Transaksi
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            const payitemSelect = $('#payitem_select');
            const allPayitems   = payitemSelect.data('payitems') || [];
            const searchGroup   = $('#search_input_group');
            const inputSearch   = $('#user_search');
            const resultsBox    = $('#user-search-results');
            const hiddenId      = $('#user_id_hidden');
            const hiddenName    = $('#user_name_temp');
            const hiddenType    = $('#user_type_temp');
            const displayBox    = $('#selected_user_display');
            const displayName   = $('#selected_name');
            const displayType   = $('#selected_type');
            const btnClear      = $('#btn_clear_user');
            const inputNominal  = $('#tvalue_input');

            // ==========================================
            // FORMAT PEMISAH RIBUAN OTOMATIS (TITIK)
            // ==========================================
            function formatRibuan(angka) {
                let numberString = String(angka).replace(/[^0-9]/g, '');
                if (numberString === '') return '';
                // Hilangkan nol di depan (misal: 05000 -> 5000)
                numberString = numberString.replace(/^0+/, '') || '0';
                return numberString.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }

            inputNominal.on('input', function() {
                let rawVal    = $(this).val();
                let formatted = formatRibuan(rawVal);
                $(this).val(formatted);
            });

            // Format ulang jika browser mengisi otomatis (autofill/back)
            if (inputNominal.val()) {
                inputNominal.val(formatRibuan(inputNominal.val()));
            }

            // ==========================================
            // FUNGSI UTAMA: MENGISI DROPDOWN BERDASARKAN TIPE NASABAH
            // ==========================================
            function populateDropdown(userType, selectedValue = null) {
                payitemSelect.prop('disabled', false);
                payitemSelect.empty();

                let found = false;
                allPayitems.forEach(function(item) {
                    let title = item.title.toUpperCase();
                    let shouldAdd = false;

                    if (userType === 'teacher') {
                        if (title.includes('GURU')) shouldAdd = true;
                    } else {
                        if (title.includes('TABUNGAN') && !title.includes('GURU')) shouldAdd = true;
                    }

                    if (shouldAdd) {
                        let option = new Option(item.title, item.id);
                        payitemSelect.append(option);
                        found = true;
                    }
                });

                if (!found) {
                    payitemSelect.append(new Option("-- Tidak ada jenis tabungan yang sesuai --", ""));
                }

                if (selectedValue) {
                    payitemSelect.val(selectedValue);
                }
            }

            // ==========================================
            // LOGIKA RESTORE STATE (JIKA ADA ERROR VALIDASI)
            // ==========================================
            if (hiddenId.val()) {
                let oldNameVal    = hiddenName.val();
                let oldTypeVal    = hiddenType.val();
                let oldPayitemVal = payitemSelect.data('old');

                displayName.text(oldNameVal);
                displayType.text(oldTypeVal ? oldTypeVal.toUpperCase() : '');
                searchGroup.hide();
                displayBox.removeClass('d-none');

                populateDropdown(oldTypeVal, oldPayitemVal);
            }

            // ==========================================
            // LOGIKA PENCARIAN NASABAH (LIVE SEARCH MENGAMBANG)
            // ==========================================
            let currentRequest = null;

            function searchUser(term) {
                if (term.length < 2) {
                    resultsBox.hide();
                    return;
                }

                if (currentRequest) {
                    currentRequest.abort();
                }

                resultsBox.html('<div class="p-2 text-center text-body-secondary small">Mencari...</div>').show();

                currentRequest = $.ajax({
                    url: "{{ route('savings.ajax_user') }}",
                    data: { term: term },
                    success: function(html) {
                        resultsBox.html(html).show();
                    }
                });
            }

            let timeout;
            inputSearch.on('input', function() {
                clearTimeout(timeout);
                let val = $(this).val().trim();
                timeout = setTimeout(() => searchUser(val), 300);
            });

            inputSearch.on('focus', function() {
                if ($(this).val().trim().length >= 2 && resultsBox.children().length > 0 && !hiddenId.val()) {
                    resultsBox.show();
                }
            });

            // Klik User Hasil Pencarian
            $(document).on('click', '.user-item', function() {
                let id   = $(this).data('id');
                let name = $(this).data('name');
                let type = $(this).data('type');

                hiddenId.val(id);
                hiddenName.val(name);
                hiddenType.val(type);

                displayName.text(name);
                displayType.text(type.toUpperCase());
                searchGroup.hide();
                resultsBox.hide();
                displayBox.removeClass('d-none');

                populateDropdown(type);
            });

            // Tombol Ganti User
            btnClear.click(function() {
                hiddenId.val('');
                hiddenName.val('');
                hiddenType.val('');

                displayBox.addClass('d-none');
                searchGroup.show();
                inputSearch.val('').focus();

                payitemSelect.empty();
                payitemSelect.append(new Option("-- Pilih Nasabah Terlebih Dahulu --", ""));
                payitemSelect.prop('disabled', true);
            });

            // Tutup dropdown saat klik di luar area
            $(document).on('click', function(e) {
                if (!$(e.target).closest('#search_input_group, #user-search-results').length) {
                    resultsBox.hide();
                }
            });
        });
    </script>
@endpush