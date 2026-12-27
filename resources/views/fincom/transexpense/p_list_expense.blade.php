<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $page_title }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #000;
            margin: 0;
            padding: 20px;
            background-color: #f4f6f9;
        }

        /* Container Kertas A4 */
        .report-container {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #fff;
            padding: 15mm;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            border: 1px solid #ccc;
            box-sizing: border-box;
        }

        /* Wrapper Header Tengah dengan Logo di Sebelah Tulisan */
        .header-wrapper {
            border-bottom: 3px solid #000;
            margin-bottom: 20px;
            padding-bottom: 12px;
            text-align: center;
        }
        .header-content {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            text-align: left;
        }
        .header-logo {
            width: 55px;
            height: auto;
            flex-shrink: 0;
        }
        .header-text h2 {
            margin: 0;
            font-size: 20px;
            font-weight: 800;
            text-transform: uppercase;
            line-height: 1.2;
        }
        .header-text p {
            margin: 3px 0 0 0;
            font-size: 13px;
            color: #444;
            font-weight: bold;
        }

        table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .table-data { font-size: 11px; }
        .table-data thead { display: table-header-group; }
        .table-data th, .table-data td {
            border: 1px solid #333;
            padding: 6px;
            vertical-align: top;
        }
        .table-data th {
            background-color: #f0f0f0;
            text-align: center;
            font-weight: bold;
        }

        .row-subtotal td {
            font-size: 12px;
            font-weight: bold;
            background-color: #f0f0f0;
        }

        .no-wrap { white-space: nowrap; }

        .btn-action {
            padding: 6px 15px;
            cursor: pointer;
            border: none;
            border-radius: 4px;
            color: white;
            font-weight: bold;
            margin-left: 5px;
        }

        .print-footer {
            margin-top: 30px;
            font-size: 10px;
            color: #555;
            text-align: right;
            border-top: 1px dashed #ccc;
            padding-top: 6px;
        }

        @media print {
            body, html { background-color: #fff; padding: 0; margin: 0; }
            .report-container {
                box-shadow: none;
                border: none;
                margin: 0;
                width: 100%;
                padding: 0;
                min-height: auto !important;
                height: auto !important;
            }
            .no-print { display: none !important; }
            @page { size: A4 portrait; margin: 10mm; }
            .table-data th, .row-subtotal td {
                background-color: #f0f0f0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
        }
    </style>
</head>
<body>

    @php
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $formatTanggalId = function ($tgl) use ($namaBulan) {
            if ($tgl === 'all' || empty($tgl)) {
                return 'Semua Waktu';
            }
            $ts = strtotime($tgl);
            return date('d', $ts) . ' ' . $namaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
        };

        $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
        $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');
    @endphp

    <div class="no-print" style="width: 210mm; margin: 0 auto 15px auto; text-align: right;">
        <button onclick="window.print()" class="btn-action" style="background: #0d6efd;">🖨️ Cetak Laporan</button>
        <button onclick="window.close()" class="btn-action" style="background: #6c757d;">Tutup</button>
    </div>

    <div class="report-container">

        {{-- Header Yayasan di Tengah Halaman dengan Logo di Sebelah Tulisan --}}
        <div class="header-wrapper">
            <div class="header-content">
                <img src="{{ asset('images/logo.jpg') }}" alt="Logo" class="header-logo" onerror="this.style.display='none'">
                <div class="header-text">
                    <h2>Yayasan Fathul Huda Bandung</h2>
                    <p>Jl. Cikadut 252 Bandung 40194 Telp. 022-7212600</p>
                </div>
            </div>
        </div>

        <div style="text-align: center; margin-bottom: 20px;">
            <h3 style="margin: 0; text-decoration: underline; text-transform: uppercase;">{{ $page_title }}</h3>
            <p style="margin: 5px 0 0 0; font-size: 12px;">
                Periode: <strong>{{ $formatTanggalId($awal) }}</strong> s.d. <strong>{{ $formatTanggalId($akhir) }}</strong><br>
                Jenis Komponen: <strong>{{ $component_name }}</strong>
            </p>
        </div>

        {{-- TABEL PEMASUKAN --}}
        <h4 style="margin-bottom: 5px; font-size: 13px;">I. PEMASUKAN</h4>
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="11%">Tanggal</th>
                    <th width="19%">No Referensi</th>
                    <th width="19%">Dari / Kepada</th>
                    <th width="31%">Keterangan</th>
                    <th width="15%">Nominal (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php $totalIn = 0; $noIn = 1; @endphp
                @forelse($results->where('payitem_type', 'income') as $row)
                    @php
                        $nominal = $row->credit > 0 ? $row->credit : $row->debit;
                        $totalIn += $nominal;
                    @endphp
                    <tr>
                        <td align="center">{{ $noIn++ }}</td>
                        <td align="center" class="no-wrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td align="center" class="no-wrap" style="font-size: 10px;"><strong>{{ $row->ref_no }}</strong></td>
                        <td>{{ $row->parent_payto ?: ($row->payto ?: '-') }}</td>
                        <td>{{ $row->note ?: '-' }}</td>
                        <td align="right" class="no-wrap">{{ number_format($nominal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 12px; color: #666; font-style: italic;">Tidak ada data pemasukan.</td>
                    </tr>
                @endforelse

                <tr class="row-subtotal">
                    <td colspan="5" align="right">SUB TOTAL PEMASUKAN :</td>
                    <td align="right" class="no-wrap">{{ number_format($totalIn, 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>

        <br>

        {{-- TABEL PENGELUARAN --}}
        <h4 style="margin-bottom: 5px; font-size: 13px;">II. PENGELUARAN</h4>
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="11%">Tanggal</th>
                    <th width="19%">No Referensi</th>
                    <th width="19%">Dibayar Kepada</th>
                    <th width="31%">Keterangan</th>
                    <th width="15%">Nominal (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php $totalEx = 0; $noEx = 1; @endphp
                @forelse($results->where('payitem_type', 'expense') as $row)
                    @php
                        $nominal = $row->debit > 0 ? $row->debit : $row->credit;
                        $totalEx += $nominal;
                    @endphp
                    <tr>
                        <td align="center">{{ $noEx++ }}</td>
                        <td align="center" class="no-wrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td align="center" class="no-wrap" style="font-size: 10px;"><strong>{{ $row->ref_no }}</strong></td>
                        <td>{{ $row->parent_payto ?: ($row->payto ?: '-') }}</td>
                        <td>{{ $row->note ?: '-' }}</td>
                        <td align="right" class="no-wrap">{{ number_format($nominal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 12px; color: #666; font-style: italic;">Tidak ada data pengeluaran.</td>
                    </tr>
                @endforelse

                <tr class="row-subtotal">
                    <td colspan="5" align="right">SUB TOTAL PENGELUARAN :</td>
                    <td align="right" class="no-wrap">{{ number_format($totalEx, 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>

        {{-- RINGKASAN SELISIH (Hanya jika Semua Komponen) --}}
        @if($component_name === 'Semua Komponen')
            @php $selisih = $totalIn - $totalEx; @endphp
            <table class="table-data" style="margin-top: 10px;">
                <tr class="row-subtotal">
                    <td width="85%" align="right">SELISIH (PEMASUKAN - PENGELUARAN) :</td>
                    <td width="15%" align="right" class="no-wrap" style="color: {{ $selisih < 0 ? '#dc3545' : '#198754' }};">
                        Rp {{ number_format($selisih, 0, ',', '.') }}
                    </td>
                </tr>
            </table>
        @endif

        {{-- Footer Cetak --}}
        <div class="print-footer">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? session('user_name') ?? 'Kasir' }} |
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>

    </div>

</body>
</html>