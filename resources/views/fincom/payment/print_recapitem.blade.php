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

        table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .table-data th, .table-data td { 
            border: 1px solid #333; 
            padding: 6px; 
            vertical-align: top; 
        }
        .table-data th { background-color: #f0f0f0; text-align: center; font-weight: bold; }
        
        .btn-action {
            padding: 6px 15px; cursor: pointer; border: none; border-radius: 4px; color: white; font-weight: bold; margin-left: 5px;
        }

        .info-table td { border: none; padding: 3px 0; font-size: 13px; }

        @media print {
            body { background-color: #fff; padding: 0; }
            .report-container { box-shadow: none; border: none; margin: 0; width: 100%; padding: 0; }
            .no-print { display: none; }
            @page { size: A4 portrait; margin: 10mm; }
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
        $labelBulan = ($month == 'all' || empty($month))
            ? 'Semua Bulan'
            : ($namaBulan[(int) $month] ?? '');
    @endphp

    {{-- Tombol Aksi (Tidak ikut tercetak) --}}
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
        <div style="text-align: center; margin-bottom: 20px;">
            <h3 style="margin: 0; text-decoration: underline; text-transform: uppercase;">{{ $page_title }}</h3>
        </div>

        {{-- Info Periode & Filter --}}
        <table class="info-table" style="width: 60%; margin-bottom: 20px;">
            <tr>
                <td width="25%"><strong>Periode Bulan</strong></td>
                <td width="5%">:</td>
                <td width="70%">{{ $labelBulan }} {{ $year }}</td>
            </tr>
            <tr>
                <td><strong>Komponen</strong></td>
                <td>:</td>
                <td>
                    @if($fpayitem == '0')
                        - Semua Komponen -
                    @else
                        {{ $reports->first()->payitem ?? 'Data Tidak Ditemukan' }}
                    @endif
                </td>
            </tr>
        </table>

        {{-- Tabel Data --}}
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Tanggal</th>
                    <th width="18%">Referensi</th>
                    <th width="25%">Nama Siswa</th>
                    <th width="10%">Kelas</th>
                    <th width="15%">Komponen</th>
                    <th width="15%">Nilai (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php 
                    $no = 1;
                    $tot = 0;
                @endphp
                
                @forelse($reports as $row)
                    <tr>
                        <td align="center">{{ $no++ }}</td>
                        <td align="center">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td>{{ $row->ref_no }}</td>
                        <td>{{ $row->fullname }}</td>
                        <td align="center">{{ $row->class_title ?? '-' }}</td>
                        <td>{{ $row->payitem }}</td>
                        <td align="right">{{ number_format($row->payment, 0, ',', '.') }}</td>
                    </tr>      
                    @php $tot += $row->payment; @endphp
                @empty
                    <tr>
                        <td colspan="7" align="center" style="padding: 20px;">Tidak ada data pembayaran untuk periode & komponen ini.</td>
                    </tr>
                @endforelse
                
                {{-- Total Keseluruhan --}}
                <tr>
                    <td colspan="6" align="right" style="font-size: 14px; font-weight: bold; background-color: #f0f0f0;">TOTAL PEMBAYARAN :</td>
                    <td align="right" style="font-size: 14px; font-weight: bold; background-color: #f0f0f0; color: #198754;">
                        {{ number_format($grandTotal ?? $tot, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>

        @php
            $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
            $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');
        @endphp

        {{-- Footer Info Pencetak --}}
        <div style="margin-top: 50px; font-size: 10px; color: #555; text-align: right; border-top: 1px dashed #ccc; padding-top: 5px;">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? 'Petugas' }} | 
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>

    </div>

</body>
</html>