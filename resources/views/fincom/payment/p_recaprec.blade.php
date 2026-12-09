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

        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        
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
        
        .btn-action {
            padding: 6px 15px; cursor: pointer; border: none; border-radius: 4px; color: white; font-weight: bold; margin-left: 5px;
        }

        .info-table td { border: none; padding: 3px 0; font-size: 13px; }
        .no-wrap { white-space: nowrap; }

        /* Kotak Khusus Grand Total Piutang di Atas Tabel */
        .grand-total-box {
            border: 1.5px solid #333;
            border-left: 5px solid #dc3545;
            background-color: #f8f9fa;
            padding: 10px 14px;
            margin-bottom: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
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
            .grand-total-box, .table-data th, .row-total td { 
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
        $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
        $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');
    @endphp

    {{-- Tombol Aksi (Hanya tampil di layar, hilang saat dicetak) --}}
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

        {{-- Judul Laporan --}}
        <div style="text-align: center; margin-bottom: 18px;">
            <h3 style="margin: 0; text-decoration: underline; text-transform: uppercase;">{{ $page_title }}</h3>
        </div>

        {{-- Info Filter --}}
        <table class="info-table" style="width: 100%; margin-bottom: 15px;">
            <tr>
                <td width="15%"><strong>Tahun</strong></td>
                <td width="2%">:</td>
                <td width="53%">{{ $year }}</td>
                <td width="20%" align="right"><strong>Total Data :</strong></td>
                <td width="10%" align="right"><strong>{{ count($receivables) }}</strong></td>
            </tr>
            <tr>
                <td><strong>Komponen</strong></td>
                <td>:</td>
                <td colspan="3">{{ $payitemName }}</td>
            </tr>
        </table>

        {{-- KOTAK KHUSUS GRAND TOTAL PIUTANG DI ATAS TABEL --}}
        <div class="grand-total-box">
            <div>
                <div style="font-size: 13px; font-weight: bold; text-transform: uppercase;">Grand Total Piutang</div>
                <div style="font-size: 10px; color: #555;">Akumulasi seluruh tunggakan siswa sesuai filter terpilih</div>
            </div>
            <div style="font-size: 16px; font-weight: bold; color: #dc3545;">
                Rp {{ number_format($grandTotal, 0, ',', '.') }}
            </div>
        </div>

        {{-- TABEL DATA PIUTANG --}}
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="20%">Komponen</th>
                    <th width="12%">Tgl Tunggak</th>
                    <th width="30%">Nama Siswa</th>
                    <th width="15%">Kelas</th>
                    <th width="18%">Nilai Piutang (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($receivables as $index => $row)
                    <tr>
                        <td align="center" class="no-wrap">{{ $index + 1 }}</td>
                        <td>{{ $row->komponen ?? $row->title ?? '-' }}</td>
                        <td align="center" class="no-wrap">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td style="font-weight: 600;">{{ $row->fullname }}</td>
                        <td align="center" class="no-wrap">{{ $row->class ?? $row->kelas ?? '-' }}</td>
                        <td align="right" class="no-wrap">{{ number_format($row->payment ?? $row->sisa ?? 0, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 20px; color: #666; font-style: italic;">
                            Tidak ada data tunggakan pada tahun dan komponen ini.
                        </td>
                    </tr>
                @endforelse
                
                {{-- Baris Total Bawah Tabel --}}
                @if(count($receivables) > 0)
                    <tr class="row-total">
                        <td colspan="5" align="right" style="font-size: 12px; font-weight: bold; background-color: #f0f0f0;">TOTAL PIUTANG :</td>
                        <td align="right" class="no-wrap" style="font-size: 12px; font-weight: bold; background-color: #f0f0f0; color: #dc3545;">
                            {{ number_format($grandTotal, 0, ',', '.') }}
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>

        {{-- Footer Cetak --}}
        <div class="print-footer">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? session('user_name') ?? 'Kasir' }} | 
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>

    </div>

</body>
</html>