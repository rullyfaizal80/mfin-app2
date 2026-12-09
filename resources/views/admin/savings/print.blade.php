<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Tabungan - {{ $identity['fullname'] }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #000;
            margin: 0;
            padding: 20px;
            background-color: #f4f6f9;
            line-height: 1.3;
        }

        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #fff;
            padding: 15mm;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            border: 1px solid #ccc;
            box-sizing: border-box;
        }

        /* HEADER YAYASAN (SAMA DENGAN PRINT PAYMENT) */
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

        /* INFO NASABAH */
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 12px; }
        .info-table td { padding: 3px 0; vertical-align: top; border: none; }
        .label { width: 120px; font-weight: bold; }
        .colon { width: 15px; text-align: center; }

        /* TABEL DATA */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            margin-top: 5px;
        }
        .data-table th {
            background-color: #f0f0f0;
            color: #000;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10px;
            padding: 7px 5px;
            border: 1px solid #333;
            vertical-align: middle;
            white-space: nowrap;
        }
        .data-table td {
            padding: 6px 5px;
            border: 1px solid #333;
            vertical-align: top;
        }

        /* BARIS KHUSUS */
        .saldo-row td {
            background-color: #e9ecef;
            font-weight: bold;
            border: 1px solid #333;
            padding: 6px 5px;
        }
        .footer-total td {
            background-color: #f0f0f0;
            border: 1px solid #333;
            font-weight: bold;
            padding: 7px 5px;
            font-size: 11px;
        }

        /* UTILS */
        .nowrap { white-space: nowrap; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-bold { font-weight: bold; }
        .text-green { color: #198754 !important; }
        .text-red { color: #dc3545 !important; }
        .text-gray { color: #999 !important; }

        /* TOMBOL AKSI */
        .no-print {
            width: 210mm;
            margin: 0 auto 15px auto;
            text-align: right;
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

        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background-color: #fff; padding: 0; }
            .no-print { display: none; }
            .sheet { box-shadow: none; border: none; margin: 0; width: 100%; padding: 0; }
            .data-table th, .saldo-row td, .footer-total td {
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
        $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
        $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');

        // Format label periode secara dinamis
        if (!empty($ffrom) && !empty($fto)) {
            $periodeLabel = date('d M Y', strtotime($ffrom)) . ' s/d ' . date('d M Y', strtotime($fto));
        } elseif (!empty($ffrom)) {
            $periodeLabel = 'Mulai ' . date('d M Y', strtotime($ffrom));
        } elseif (!empty($fto)) {
            $periodeLabel = 's/d ' . date('d M Y', strtotime($fto));
        } else {
            $periodeLabel = 'Semua Transaksi';
        }
    @endphp

    {{-- Tombol Aksi (Tidak ikut tercetak) --}}
    <div class="no-print">
        <button onclick="window.print()" class="btn-action" style="background: #0d6efd;">🖨️ Cetak Laporan</button>
        <button onclick="window.close()" class="btn-action" style="background: #6c757d;">Tutup</button>
    </div>

    <div class="sheet">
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

        {{-- Judul Laporan --}}
        <div style="text-align: center; margin-bottom: 20px;">
            <h3 style="margin: 0; text-decoration: underline; text-transform: uppercase;">LAPORAN MUTASI TABUNGAN</h3>
        </div>

        {{-- Info Nasabah & Periode --}}
        <table class="info-table">
            <tr>
                <td class="label">Nama Nasabah</td>
                <td class="colon">:</td>
                <td><strong>{{ $identity['fullname'] }}</strong></td>
                
                <td style="text-align: right; font-weight: bold;">Periode :</td>
                <td style="width: 28%; text-align: right;">
                    {{ $periodeLabel }}
                </td>
            </tr>
            <tr>
                <td class="label">Keterangan</td>
                <td class="colon">:</td>
                <td colspan="3">{{ $identity['other'] ?: '-' }}</td>
            </tr>
        </table>

        {{-- Tabel Mutasi --}}
        <table class="data-table">
            <thead>
                @php $current_balance = $saldo_pindahan; @endphp
                <tr class="saldo-row">
                    <td colspan="6" class="text-right">SALDO AWAL (PINDAHAN) :</td>
                    <td class="text-right nowrap">{{ number_format($current_balance, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <th width="4%" class="text-center">No</th>
                    <th width="20%" class="text-center">No Referensi</th>
                    <th width="11%" class="text-center">Tanggal</th>
                    <th>Keterangan</th>
                    <th width="12%" class="text-center">Setor (Rp)</th>
                    <th width="12%" class="text-center">Tarik (Rp)</th>
                    <th width="13%" class="text-center">Saldo (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php 
                    $total_setor = 0;
                    $total_tarik = 0;
                @endphp

                @forelse($transactions as $index => $row)
                    @php
                        $current_balance += ($row->credit - $row->debit);
                        $total_setor += $row->credit;
                        $total_tarik += $row->debit;
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="nowrap" style="font-size: 10px;">{{ $row->ref_no }}</td>
                        <td class="text-center nowrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td>{{ $row->note ?: '-' }}</td>
                        <td class="text-right nowrap {{ $row->credit > 0 ? 'text-green text-bold' : 'text-gray' }}">
                            {{ $row->credit > 0 ? number_format($row->credit, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-right nowrap {{ $row->debit > 0 ? 'text-red text-bold' : 'text-gray' }}">
                            {{ $row->debit > 0 ? number_format($row->debit, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-right text-bold nowrap">
                            {{ number_format($current_balance, 0, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center" style="padding: 20px;">
                            Tidak ada transaksi tabungan pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="footer-total">
                    <td colspan="4" class="text-right">TOTAL MUTASI :</td>
                    <td class="text-right text-green nowrap">{{ number_format($total_setor, 0, ',', '.') }}</td>
                    <td class="text-right text-red nowrap">{{ number_format($total_tarik, 0, ',', '.') }}</td>
                    <td class="text-right text-bold nowrap" style="background-color: #e2e6ea !important;">{{ number_format($current_balance, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>

        {{-- Footer Info Pencetak --}}
        <div style="margin-top: 50px; font-size: 10px; color: #555; text-align: right; border-top: 1px dashed #ccc; padding-top: 5px;">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? session('user_name') ?? 'Petugas' }} | 
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>
    </div>

</body>
</html>