@extends('layouts.app')

@section('title', 'Laporan Per Komponen | MIMHa Finance')

@section('content')
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h3">Laporan Per Komponen</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <button type="button" class="btn btn-sm btn-outline-primary me-2" onclick="printPreview()">
            <i class="bi bi-printer"></i> Cetak Laporan
        </button>
    </div>
</div>

{{-- NOTIFIKASI ERROR / WARNING / SUCCESS --}}
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show shadow-sm no-print" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('warning'))
    <div class="alert alert-warning alert-dismissible fade show shadow-sm no-print" role="alert">
        <i class="bi bi-exclamation-circle-fill me-2"></i>{{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show shadow-sm no-print" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

{{-- FORM FILTER --}}
<div class="card shadow-sm mb-4 no-print">
    <div class="card-body">
        <form action="{{ route('fincom.transexpense.list_expense') }}" method="GET" class="row g-3" id="filterForm">
            <div class="col-md-4">
                <label class="form-label fw-bold">Jenis Komponen</label>
                <select name="payitem_id" id="payitem_id" class="form-select select2">
                    <option value="0">-- Semua Komponen --</option>
                    @foreach($payitems as $pi)
                        <option value="{{ $pi->id }}" {{ (int) $payitemId === (int) $pi->id ? 'selected' : '' }}>
                            {{ $pi->payitem_type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}: {{ $pi->title }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Dari Tanggal</label>
                <input type="date" name="awal" id="awal" class="form-control" value="{{ $awal !== 'all' ? $awal : '' }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Sampai Tanggal</label>
                <input type="date" name="akhir" id="akhir" class="form-control" value="{{ $akhir !== 'all' ? $akhir : '' }}" required>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-filter"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

{{-- TABEL LAPORAN --}}
<div class="card shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover mb-0 align-middle" style="table-layout: fixed; width: 100%; min-width: 980px;">
                <thead class="table-dark text-center align-middle">
    <tr>
        <th style="width: 12%;">Komponen</th>
        <th style="width: 9%;">Tanggal</th>
        <th style="width: 18%;">Referensi</th>
        <th style="width: 10%;">Dari</th>
        <th style="width: 12%;">Kepada</th>
        <th style="width: 29%;">Keterangan</th>
        <th style="width: 10%;">Nilai</th>
    </tr>
</thead>

                {{-- SEKSI I: PEMASUKAN --}}
                <tbody class="table-light">
                    <tr>
                        <td colspan="7" class="fw-bold bg-success text-white">I. PEMASUKAN</td>
                    </tr>
                </tbody>
                <tbody>
                    @php $totalIncome = 0; $hasIncome = false; @endphp
                    @foreach($results as $row)
                        @if($row->payitem_type === 'income')
                            @php
                                $hasIncome = true;
                                $nominal = $row->credit > 0 ? $row->credit : $row->debit;
                                $totalIncome += $nominal;
                            @endphp
                            <tr>
                                <td class="cell-wrap"><small>{{ $row->component_name }}</small></td>
                                <td class="text-center text-nowrap"><small>{{ date('d/m/Y', strtotime($row->tdate)) }}</small></td>
                                <td class="text-center fw-bold text-nowrap"><small>{{ $row->ref_no }}</small></td>
                                <td class="cell-wrap"><small>{{ $row->fullname }}</small></td>
                                <td class="cell-wrap"><small>{{ $row->parent_payto ? $row->parent_payto : ($row->payto ? $row->payto : '-') }}</small></td>
                                <td class="cell-wrap">
                                    <small>{{ $row->note ?: '-' }}</small>
                                </td>
                                <td class="text-end fw-bold text-nowrap"><small>{{ number_format($nominal, 0, ',', '.') }}</small></td>
                            </tr>
                        @endif
                    @endforeach
                    @if(!$hasIncome)
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3 fst-italic">Tidak ada data pemasukan pada periode ini.</td>
                        </tr>
                    @endif
                    <tr class="fw-bold table-success">
                        <td colspan="6" class="text-end">Sub Total Pemasukan :</td>
                        <td class="text-end text-nowrap">Rp {{ number_format($totalIncome, 0, ',', '.') }}</td>
                    </tr>
                </tbody>

                {{-- SEKSI II: PENGELUARAN --}}
                <tbody class="table-light">
                    <tr>
                        <td colspan="7" class="fw-bold bg-danger text-white">II. PENGELUARAN</td>
                    </tr>
                </tbody>
                <tbody>
                    @php $totalExpense = 0; $hasExpense = false; @endphp
                    @foreach($results as $row)
                        @if($row->payitem_type === 'expense')
                            @php
                                $hasExpense = true;
                                $nominal = $row->debit > 0 ? $row->debit : $row->credit;
                                $totalExpense += $nominal;
                            @endphp
                            <tr>
                                <td class="cell-wrap"><small>{{ $row->component_name }}</small></td>
                                <td class="text-center text-nowrap"><small>{{ date('d/m/Y', strtotime($row->tdate)) }}</small></td>
                                <td class="text-center fw-bold text-nowrap"><small>{{ $row->ref_no }}</small></td>
                                <td class="cell-wrap"><small>{{ $row->fullname }}</small></td>
                                <td class="cell-wrap"><small>{{ $row->parent_payto ? $row->parent_payto : ($row->payto ? $row->payto : '-') }}</small></td>
                                <td class="cell-wrap">
                                    <small>{{ $row->note ?: '-' }}</small>
                                </td>
                                <td class="text-end fw-bold text-nowrap"><small>{{ number_format($nominal, 0, ',', '.') }}</small></td>
                            </tr>
                        @endif
                    @endforeach
                    @if(!$hasExpense)
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3 fst-italic">Tidak ada data pengeluaran pada periode ini.</td>
                        </tr>
                    @endif
                    <tr class="fw-bold table-danger">
                        <td colspan="6" class="text-end">Sub Total Pengeluaran :</td>
                        <td class="text-end text-nowrap">Rp {{ number_format($totalExpense, 0, ',', '.') }}</td>
                    </tr>
                </tbody>

                {{-- RINGKASAN SELISIH --}}
                @if((int) $payitemId === 0)
                    @php $selisih = $totalIncome - $totalExpense; @endphp
                    <tfoot>
                        <tr class="fw-bold table-secondary">
                            <td colspan="6" class="text-end">Selisih (Pemasukan - Pengeluaran) :</td>
                            <td class="text-end text-nowrap {{ $selisih < 0 ? 'text-danger' : 'text-success' }}">
                                Rp {{ number_format($selisih, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

<style>
    .cell-wrap {
        white-space: normal;
        word-break: break-word;
        overflow-wrap: anywhere;
        line-height: 1.3;
    }

    @media print {
        .no-print, .navbar, .sidebar, .btn-toolbar { display: none !important; }
        .card { border: none !important; box-shadow: none !important; }
        .table-responsive { overflow: visible !important; }
        body { background: white; padding: 0; margin: 0; }
        .table-dark { color: black !important; background: #eee !important; }
        .bg-success, .bg-danger { -webkit-print-color-adjust: exact; print-color-adjust: exact; color: white !important; }
    }
</style>

<script>
function validateDateRange(awalInput, akhirInput) {
    if (!awalInput || !akhirInput) {
        alert("Silakan pilih rentang tanggal 'Dari' dan 'Sampai' terlebih dahulu.");
        return false;
    }

    const dAwal = new Date(awalInput);
    const dAkhir = new Date(akhirInput);

    if (dAkhir < dAwal) {
        alert("Peringatan: Tanggal 'Sampai' tidak boleh lebih kecil dari tanggal 'Dari'.");
        return false;
    }

    const diffTime = Math.abs(dAkhir - dAwal);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays > 366) {
        alert("Peringatan: Rentang waktu maksimal adalah 1 Tahun (366 hari).\n\nSilakan perkecil rentang tanggal untuk mencegah aplikasi menjadi berat atau error.");
        return false;
    }

    return true;
}

// Validasi Filter Maksimal 1 Tahun
document.getElementById('filterForm').addEventListener('submit', function(e) {
    const awalInput = document.getElementById('awal').value;
    const akhirInput = document.getElementById('akhir').value;

    if (!validateDateRange(awalInput, akhirInput)) {
        e.preventDefault();
    }
});

// Validasi & Buka Print Preview di Tab Baru
function printPreview() {
    const payitemSelect = document.getElementById('payitem_id');
    const awalInput = document.getElementById('awal').value;
    const akhirInput = document.getElementById('akhir').value;

    if (!validateDateRange(awalInput, akhirInput)) {
        return;
    }

    const payitem_id = payitemSelect ? payitemSelect.value : '0';
    const url = "{{ route('fincom.transexpense.p_list_expense', [':id', ':awal', ':akhir']) }}"
        .replace(':id', payitem_id)
        .replace(':awal', awalInput)
        .replace(':akhir', akhirInput);

    window.open(url, '_blank');
}
</script>
@endsection