<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $page_title }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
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
            padding: 12mm;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            border: 1px solid #ccc;
            box-sizing: border-box;
        }

        /* Wrapper Header Tengah dengan Logo di Sebelah Tulisan (Seragam dengan Pengeluaran & Payment) */
        .header-wrapper {
            border-bottom: 3px solid #000;
            margin-bottom: 18px;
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

        /* Tabel Data - Fixed Layout agar tidak keluar dari kertas A4 */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .table-data {
            table-layout: fixed;
            width: 100%;
            font-size: 10px;
        }
        .table-data th, .table-data td {
            border: 1px solid #333;
            padding: 5px 4px;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
            word-break: break-word;
        }
        .table-data th {
            background-color: #f0f0f0;
            text-align: center;
            font-weight: bold;
        }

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
            padding-top: 5px;
        }

        @media print {
            body, html {
                background-color: #fff;
                padding: 0;
                margin: 0;
            }
            .report-container {
                box-shadow: none;
                border: none;
                margin: 0;
                width: 100%;
                min-height: auto !important;
                height: auto !important;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            @page {
                size: A4 portrait;
                margin: 10mm;
            }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            .table-data th {
                background-color: #f0f0f0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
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
        $formatTglId = function ($tgl) use ($namaBulan) {
            if (empty($tgl) || $tgl === 'all') return '-';
            $ts = strtotime($tgl);
            return date('d', $ts) . ' ' . $namaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
        };
        $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
        $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');

        $hasAwal = !empty($awal) && $awal !== 'all';
        $hasAkhir = !empty($akhir) && $akhir !== 'all';
        if ($hasAwal && $hasAkhir) {
            $periodeText = $formatTglId($awal) . ' s.d. ' . $formatTglId($akhir);
        } elseif ($hasAwal) {
            $periodeText = 'Mulai ' . $formatTglId($awal);
        } elseif ($hasAkhir) {
            $periodeText = 's.d. ' . $formatTglId($akhir);
        } else {
            $periodeText = 'Semua Periode';
        }
    @endphp

    <div class="no-print" style="width: 210mm; margin: 0 auto 15px auto; text-align: right;">
        <button onclick="window.print()" class="btn-action" style="background: #0d6efd;">🖨️ Cetak</button>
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

        {{-- Judul & Info Filter --}}
        <div style="text-align: center; margin-bottom: 15px;">
            <h3 style="margin: 0; text-decoration: underline; text-transform: uppercase;">{{ $page_title }}</h3>
            <p style="margin: 5px 0 0 0; font-size: 11px;">
                Waktu Transaksi: <strong>{{ $periodeText }}</strong><br>
                Filter Kasir: <strong>{{ $cashierName ?: 'Semua Kasir' }}</strong>
            </p>
        </div>

        {{-- Tabel Data Pemasukan (Kolom Kasir & Pas di Kertas A4) --}}
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="13%">Tanggal</th>
                    <th width="18%">Referensi</th>
                    <th width="12%">Kasir</th>
                    <th width="15%">Diterima Dari</th>
                    <th width="23%">Keterangan</th>
                    <th width="14%">Nilai (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $grandTotal = 0;
                    $no = 1;
                @endphp

                @forelse($incomes as $row)
                    @php
                        $nilai = (float) ($row->nominal ?? ($row->debit > 0 ? $row->debit : $row->credit) ?? 0);
                        $grandTotal += $nilai;
                    @endphp
                    <tr>
                        <td align="center">{{ $no++ }}</td>
                        <td align="center">{{ $formatTglId($row->tdate) }}</td>
                        <td align="left" style="font-size: 9px;"><strong>{{ $row->ref_no }}</strong></td>
                        <td align="left">{{ $row->cashier_name ?? $row->fullname ?? '-' }}</td>
                        <td align="left">{{ $row->payto ?: '-' }}</td>
                        <td align="left">{{ $row->note ?: '-' }}</td>
                        <td align="right">{{ number_format($nilai, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" align="center" style="padding: 20px;">Tidak ada data transaksi pemasukan pada periode ini.</td>
                    </tr>
                @endforelse

                <tr>
                    <td colspan="6" align="right" style="font-size: 11px; font-weight: bold; background-color: #f0f0f0;">TOTAL :</td>
                    <td align="right" style="font-size: 11px; font-weight: bold; background-color: #f0f0f0;">
                        {{ number_format($grandTotal, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- Footer Info Pencetak (Seragam dengan Pengeluaran & Payment) --}}
        <div class="print-footer">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? session('user_name') ?? 'Petugas' }} |
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>

    </div>

</body>
</html>