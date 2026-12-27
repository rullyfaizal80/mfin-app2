@extends('layouts.app')

@section('title', $page_title . ' | MIMHa Finance')

@section('content')
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">{{ $page_title }}</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <button type="button" class="btn btn-sm btn-primary" id="btnAddPeriod">
            <i class="bi bi-plus-circle"></i> Tambah Periode Baru
        </button>
    </div>
</div>

{{-- ALERT PESAN --}}
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

{{-- FILTER TAHUN --}}
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form action="{{ route('fincom.period.index') }}" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-bold" for="fyear">Filter Tahun</label>
                <input type="number" name="fyear" id="fyear" class="form-control text-center" value="{{ $year }}" min="2000" max="2100">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-secondary w-100">
                    <i class="bi bi-filter"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

{{-- TABEL DATA --}}
<div class="card shadow-sm">
    <div class="card-body">
        <table class="table table-bordered table-hover w-100 datatable">
            <thead class="table-dark text-center align-middle">
                <tr>
                    <th width="5%">No</th>
                    <th width="15%">Mulai</th>
                    <th width="15%">Sampai</th>
                    <th width="10%">Untuk</th>
                    <th>Keterangan</th>
                    <th width="20%">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($periods as $index => $row)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-center">{{ date('d M Y', strtotime($row->period_start)) }}</td>
                    <td class="text-center">{{ date('d M Y', strtotime($row->period_end)) }}</td>
                    <td class="text-center">
                        @if($row->ttype == 'student')
                            <span class="badge bg-info text-dark">Siswa</span>
                        @else
                            <span class="badge bg-success">Guru</span>
                        @endif
                    </td>
                    <td>{{ $row->note }}</td>
                    <td class="text-center">
                        <div class="btn-group" role="group">
                            {{-- Daftar Proses --}}
                            <a href="{{ url('fincom/batch/lproc/' . $row->id) }}" class="btn btn-sm btn-outline-primary" title="Daftar Proses">
                                <i class="bi bi-card-checklist"></i> Proses
                            </a>

                            {{-- Tombol Edit (Data dikirim lewat atribut data-*) --}}
                            <button type="button"
                                class="btn btn-sm btn-outline-warning btn-edit-period"
                                data-id="{{ $row->id }}"
                                data-start="{{ $row->period_start }}"
                                data-end="{{ $row->period_end }}"
                                data-type="{{ $row->ttype }}"
                                data-note="{{ $row->note }}">
                                <i class="bi bi-pencil"></i> Edit
                            </button>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- MODAL CREATE & EDIT PERIODE --}}
<div class="modal fade"
    id="periodModal"
    tabindex="-1"
    aria-labelledby="periodModalLabel"
    aria-hidden="true"
    data-store-url="{{ route('fincom.period.store') }}"
    data-update-url="{{ route('fincom.period.update', '__ID__') }}"
    data-delete-url="{{ route('fincom.period.destroy', '__ID__') }}"
    data-default-start="{{ date('Y-m-01') }}"
    data-default-end="{{ date('Y-m-t') }}">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="periodForm" method="POST" action="">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div class="modal-header bg-primary text-white" id="modalHeader">
                    <h5 class="modal-title" id="periodModalLabel">Tambah Periode Baru</h5>
                    <button type="button" class="btn-close btn-close-white" id="btnCloseModal" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold" for="period_start">Tanggal Mulai</label>
                            <input type="date" name="period_start" id="period_start" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold" for="period_end">Tanggal Sampai</label>
                            <input type="date" name="period_end" id="period_end" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold" for="ttype">Tipe / Untuk</label>
                            <select name="ttype" id="ttype" class="form-select" required>
                                <option value="student">Siswa</option>
                                <option value="teacher">Guru</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold" for="note">Keterangan (Opsional)</label>
                            <textarea name="note" id="note" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer d-flex justify-content-between">
                    <div>
                        <button type="button" class="btn btn-danger d-none" id="btnDelete">Hapus Periode</button>
                    </div>
                    <div>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="btnSubmit">Simpan Periode</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- FORM HIDDEN UNTUK DELETE --}}
<form id="deleteForm" method="POST" action="">
    @csrf
    @method('DELETE')
</form>

@push('scripts')
<script>
    $(document).ready(function() {
        const $modal = $('#periodModal');
        const storeUrl = $modal.data('store-url');
        const updateUrlTemplate = $modal.data('update-url');
        const deleteUrlTemplate = $modal.data('delete-url');
        const defaultStart = $modal.data('default-start');
        const defaultEnd = $modal.data('default-end');

        $('.datatable').DataTable({
            language: {
                search: 'Cari Keterangan:',
                emptyTable: 'Tidak ada data periode di tahun ini'
            }
        });

        // Buka Modal Tambah
        $('#btnAddPeriod').on('click', function() {
            $('#periodForm').attr('action', storeUrl);
            $('#formMethod').val('POST');
            $('#periodModalLabel').text('Tambah Periode Baru');
            $('#modalHeader').removeClass('bg-warning text-dark').addClass('bg-primary text-white');
            $('#btnCloseModal').addClass('btn-close-white');
            $('#btnSubmit').text('Simpan Periode');
            $('#btnDelete').addClass('d-none');

            $('#period_start').val(defaultStart);
            $('#period_end').val(defaultEnd);
            $('#ttype').val('student');
            $('#note').val('');

            $modal.modal('show');
        });

        // Buka Modal Edit (delegated agar tetap jalan saat paginasi DataTables)
        $(document).on('click', '.btn-edit-period', function() {
            const $btn = $(this);
            const id = String($btn.data('id'));
            const start = $btn.data('start') || '';
            const end = $btn.data('end') || '';
            const type = $btn.data('type') || 'student';
            const note = $btn.data('note') || '';

            $('#periodForm').attr('action', updateUrlTemplate.replace('__ID__', id));
            $('#formMethod').val('PUT');
            $('#periodModalLabel').text('Edit Periode');
            $('#modalHeader').removeClass('bg-primary text-white').addClass('bg-warning text-dark');
            $('#btnCloseModal').removeClass('btn-close-white');
            $('#btnSubmit').text('Update Periode');

            $('#btnDelete').removeClass('d-none');
            $('#deleteForm').attr('action', deleteUrlTemplate.replace('__ID__', id));

            $('#period_start').val(start);
            $('#period_end').val(end);
            $('#ttype').val(type);
            $('#note').val(note);

            $modal.modal('show');
        });

        // Eksekusi Hapus Data
        $('#btnDelete').on('click', function() {
            if (confirm('Yakin ingin menghapus periode ini? Tindakan ini tidak dapat dibatalkan.')) {
                $('#deleteForm').submit();
            }
        });
    });
</script>
@endpush
@endsection