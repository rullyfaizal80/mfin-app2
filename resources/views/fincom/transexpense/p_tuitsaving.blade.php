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
        .section-title { font-size: 14px; font-weight: bold; margin-bottom: 8px; text-transform: uppercase; }

        /* Kotak Grand Total */
        .grand-total-box {
            border: 1.5px solid #333;
            border-left: 5px solid #198754;
            background-color: #f8f9fa;
            padding: 10px 14px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        @media print {
            body, html { background-color: #fff; padding: 0; margin: 0; }
            .report-container { box-shadow: none; border: none; margin: 0; width: 100%; padding: 0; min-height: auto; }
            .no-print { display: none !important; }
            @page { size: A4 portrait; margin: 10mm; }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            .grand-total-box, .table-data th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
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
            $ts = strtotime($tgl);
            return date('d', $ts) . ' ' . $namaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
        };
        $waktuCetak = \Carbon\Carbon::now('Asia/Jakarta');
        $tanggalCetakId = $waktuCetak->format('d') . ' ' . $namaBulan[(int) $waktuCetak->format('n')] . ' ' . $waktuCetak->format('Y, H:i');

        // Normalisasi label Jenis Pembayaran & Tipe agar sesuai filter
        $labelJenisPembayaran = ($payitemName === 'Semua Komponen') ? 'Semua Jenis Pembayaran' : $payitemName;
        if ($tipeName === 'Semua') {
            $labelTipe = 'Tunai & Non Tunai';
        } elseif ($tipeName === 'Non-Tunai') {
            $labelTipe = 'Non Tunai';
        } else {
            $labelTipe = $tipeName;
        }

        // Hitung Grand Total (Saldo Bersih)
        $grandTotal = ($totalTerima ?? 0) - ($totalKeluar ?? 0) - ($totalRetur ?? 0);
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

        {{-- Info Filter (Jenis Pembayaran & Tipe Dipisah) --}}
        <table class="info-table" style="width: 80%; margin-bottom: 18px;">
            <tr>
                <td width="25%"><strong>Periode</strong></td>
                <td width="3%">:</td>
                <td width="72%">{{ $formatTglId($awal) }} s/d {{ $formatTglId($akhir) }}</td>
            </tr>
            <tr>
                <td><strong>Kasir</strong></td>
                <td>:</td>
                <td>{{ $kasirName }}</td>
            </tr>
            <tr>
                <td><strong>Jenis Pembayaran</strong></td>
                <td>:</td>
                <td>{{ $labelJenisPembayaran }}</td>
            </tr>
            <tr>
                <td><strong>Tipe</strong></td>
                <td>:</td>
                <td>{{ $labelTipe }}</td>
            </tr>
        </table>

        {{-- KOTAK KHUSUS GRAND TOTAL DI ATAS TABEL PENERIMAAN --}}
        <div class="grand-total-box">
            <div>
                <div style="font-size: 13px; font-weight: bold; text-transform: uppercase;">Grand Total (Saldo Bersih)</div>
                <div style="font-size: 10px; color: #555;">Penerimaan &minus; Pengeluaran &minus; Retur</div>
            </div>
            <div style="font-size: 16px; font-weight: bold; color: {{ $grandTotal >= 0 ? '#198754' : '#dc3545' }};">
                Rp {{ number_format($grandTotal, 0, ',', '.') }}
            </div>
        </div>

        {{-- TABEL A: PENERIMAAN (SELALU TAMPIL MESKI DATA KOSONG) --}}
        <div class="section-title">A. Penerimaan</div>
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Tanggal</th>
                    <th width="19%">Referensi</th>
                    <th width="27%">Nama Siswa</th>
                    <th width="19%">Komponen</th>
                    <th width="18%">Nilai (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php $no = 1; @endphp
                @forelse($terima as $row)
                    <tr>
                        <td align="center">{{ $no++ }}</td>
                        <td align="center">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td>{{ $row->ref_no }}</td>
                        <td>{{ $row->fullname }}</td>
                        <td>{{ $row->payitem }}</td>
                        <td align="right">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 12px; color: #666; font-style: italic;">
                            Tidak ada data penerimaan pada periode ini.
                        </td>
                    </tr>
                @endforelse
                <tr>
                    <td colspan="5" align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">TOTAL PENERIMAAN :</td>
                    <td align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">
                        {{ number_format($totalTerima, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- TABEL B: PENARIKAN TABUNGAN (SELALU TAMPIL MESKI DATA KOSONG) --}}
        <div class="section-title">B. Pengeluaran</div>
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Tanggal</th>
                    <th width="19%">Referensi</th>
                    <th width="27%">Nama Siswa</th>
                    <th width="19%">Komponen</th>
                    <th width="18%">Nilai (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php $no = 1; @endphp
                @forelse($keluar as $row)
                    <tr>
                        <td align="center">{{ $no++ }}</td>
                        <td align="center">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td>{{ $row->ref_no }}</td>
                        <td>{{ $row->fullname }}</td>
                        <td>{{ $row->payitem }}</td>
                        <td align="right">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 12px; color: #666; font-style: italic;">
                            Tidak ada data pengeluaran / penarikan tabungan pada periode ini.
                        </td>
                    </tr>
                @endforelse
                <tr>
                    <td colspan="5" align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">TOTAL PENARIKAN :</td>
                    <td align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">
                        {{ number_format($totalKeluar, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- TABEL C: RETUR TRANSAKSI (SELALU TAMPIL MESKI DATA KOSONG) --}}
        <div class="section-title">C. Retur</div>
        <table class="table-data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Tanggal</th>
                    <th width="19%">Referensi</th>
                    <th width="27%">Nama Siswa</th>
                    <th width="19%">Komponen</th>
                    <th width="18%">Nilai (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @php $no = 1; @endphp
                @forelse($retur as $row)
                    <tr>
                        <td align="center">{{ $no++ }}</td>
                        <td align="center">{{ date('d/m/Y', strtotime($row->tdate)) }}</td>
                        <td>{{ $row->ref_no }}</td>
                        <td>{{ $row->fullname }}</td>
                        <td>{{ $row->payitem }}</td>
                        <td align="right">{{ number_format($row->nominal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" align="center" style="padding: 12px; color: #666; font-style: italic;">
                            Tidak ada data retur transaksi pada periode ini.
                        </td>
                    </tr>
                @endforelse
                <tr>
                    <td colspan="5" align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">TOTAL RETUR :</td>
                    <td align="right" style="font-size: 13px; font-weight: bold; background-color: #f0f0f0;">
                        {{ number_format($totalRetur, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- Footer Info Pencetak --}}
        <div style="margin-top: 40px; font-size: 10px; color: #555; text-align: right; border-top: 1px dashed #ccc; padding-top: 5px;">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? 'Petugas' }} | 
            Tanggal: {{ $tanggalCetakId }} WIB
        </div>

    </div>

</body>
</html>