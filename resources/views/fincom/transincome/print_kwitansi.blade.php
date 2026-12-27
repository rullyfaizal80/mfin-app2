<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $page_title }} - {{ $inc->ref_no }}</title>
    <style>
        /* Background untuk layar komputer */
        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #000;
            margin: 0;
            padding: 20px 0;
            background-color: #f4f6f9;
        }

        /* --- WADAH KERTAS A6 --- */
        .a6-container {
            width: 105mm;
            min-height: 148mm;
            margin: 0 auto;
            background: #fff;
            padding: 8mm;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            border: 1px solid #ccc;
            box-sizing: border-box;
        }

        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }

        .btn-action {
            padding: 6px 15px; cursor: pointer; border: none; border-radius: 4px; color: white; font-weight: bold; margin-left: 5px;
        }

        /* Setting khusus saat di-print ke printer sungguhan */
        @media print {
            body { background-color: #fff; padding: 0; }
            .a6-container {
                box-shadow: none; border: none; margin: 0; width: 100%; min-height: auto;
            }
            .no-print { display: none; }
            @page { size: A6 portrait; margin: 5mm; }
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

        $kasirAktif = $activeCashier
            ?? Auth::user()->fullname
            ?? session('fullname')
            ?? session('user_name')
            ?? ($inc->fullname ?? 'Kasir');
    @endphp

    <div class="no-print" style="width: 105mm; margin: 0 auto 15px auto; text-align: right;">
        <button onclick="window.print()" class="btn-action" style="background: #0d6efd;">🖨️ Cetak</button>
        <button onclick="window.close()" class="btn-action" style="background: #6c757d;">Tutup</button>
    </div>

    <div class="a6-container">

        <!-- HEADER YAYASAN (Seragam dengan Pengeluaran & Payment) -->
        <table border="0" cellspacing="0" cellpadding="0" style="border-bottom: 2px solid #333; margin-bottom: 12px; padding-bottom: 10px;">
            <tr>
                <td width="50" align="left" valign="middle">
                    <img src="{{ asset('images/logo.jpg') }}" alt="Logo" style="width: 40px; height: auto;" onerror="this.style.display='none'">
                </td>
                <td align="center" valign="middle">
                    <h2 style="margin: 0; font-size: 13px; font-weight: bold; text-transform: uppercase;">Yayasan Fathul Huda Bandung</h2>
                    <p style="margin: 2px 0 0 0; font-size: 10px;">Jl. Cikadut 252 Bandung 40194 Telp. 022-7212600</p>
                </td>
            </tr>
        </table>

        <!-- JUDUL & WAKTU CETAK -->
        <div style="text-align: center; font-weight: bold; margin-bottom: 12px; font-size: 12px;">
            {{ strtoupper($page_title) }}<br>
            <span style="font-size: 10px; font-weight: normal;">{{ $tanggalCetakId }} WIB</span>
        </div>

        <!-- INFO TRANSAKSI -->
        <table cellspacing="0" cellpadding="2" style="margin-bottom: 12px; font-size: 11px;">
            <tr>
                <td width="75" align="left"><strong>No Ref</strong></td>
                <td align="left">: {{ $inc->ref_no }}</td>
            </tr>
            <tr>
                <td align="left"><strong>Tgl Trans</strong></td>
                <td align="left">: {{ $formatTglId($inc->tdate) }}</td>
            </tr>
            <tr>
                <td align="left"><strong>Kasir</strong></td>
                <td align="left">: {{ $kasirAktif }}</td>
            </tr>
            <tr>
                <td align="left"><strong>Diterima Dari</strong></td>
                <td align="left">: <strong>{{ $inc->payto ?: '-' }}</strong></td>
            </tr>
            <tr>
                <td align="left"><strong>Keterangan</strong></td>
                <td align="left">: {{ $inc->note ?: '-' }}</td>
            </tr>
        </table>

        <!-- TABEL RINCIAN ITEM -->
        <table border="0" cellspacing="0" cellpadding="2" style="font-size: 10px;">
            <thead>
                <tr>
                    <th width="10%" align="center" style="border-bottom:#333 1px dashed; padding-bottom: 5px;">No</th>
                    <th width="35%" align="left" style="border-bottom:#333 1px dashed; padding-bottom: 5px;">Jenis</th>
                    <th width="25%" align="left" style="border-bottom:#333 1px dashed; padding-bottom: 5px;">Keterangan</th>
                    <th width="30%" align="right" style="border-bottom:#333 1px dashed; padding-bottom: 5px;">Nilai</th>
                </tr>
            </thead>
            <tbody>
                @php $tot = 0; @endphp

                @forelse($items as $index => $item)
                    @php
                        $nominal = $item->credit > 0 ? $item->credit : $item->debit;
                    @endphp
                    <tr>
                        <td align="center" style="padding-top: 5px;">{{ $index + 1 }}</td>
                        <td align="left" style="padding-top: 5px;">{{ $item->title ?? '-' }}</td>
                        <td align="left" style="padding-top: 5px;">{{ $item->note }}</td>
                        <td align="right" style="padding-top: 5px;">{{ number_format($nominal, 0, ',', '.') }}</td>
                    </tr>
                    @php $tot += $nominal; @endphp
                @empty
                    <tr>
                        <td colspan="4" align="center" style="padding: 10px;">Tidak ada rincian item.</td>
                    </tr>
                @endforelse

                <tr>
                    <td colspan="3" align="right" style="border-top:#333 1px solid; padding-top: 8px;"><strong>TOTAL :</strong></td>
                    <td align="right" style="border-top:#333 1px solid; padding-top: 8px;">
                        <strong>{{ number_format($tot, 0, ',', '.') }}</strong>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- TANDA TANGAN (Seragam dengan Pengeluaran & Payment: Lawan Transaksi di Kiri, Kasir di Kanan) -->
        <table border="0" cellspacing="0" cellpadding="2" style="margin-top: 25px; text-align: center; font-size: 11px;">
            <tr>
                <td width="50%">Penyetor</td>
                <td width="50%">Kasir</td>
            </tr>
            <tr>
                <td style="height: 50px;">&nbsp;</td>
                <td>&nbsp;</td>
            </tr>
            <tr>
                <td>( ......................... )</td>
                <td>( <strong>{{ $kasirAktif }}</strong> )</td>
            </tr>
        </table>

    </div>
</body>
</html>