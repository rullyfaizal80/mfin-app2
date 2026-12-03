<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Biodata Guru - {{ $teacher->fullname }}</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9; padding: 30px 0; margin: 0; color: #333; line-height: 1.3;
        }
        .sheet { 
            background: white; width: 210mm; min-height: 297mm; 
            margin: 0 auto; padding: 15mm; 
            box-shadow: 0 0 10px rgba(0,0,0,0.1); box-sizing: border-box; position: relative;
        }
        .header-container { text-align: center; margin-bottom: 25px; border-bottom: 2px solid #333; padding-bottom: 10px; }
        .header-logo { width: 65px; height: auto; display: block; margin: 0 auto; }
        .header-container h2 { margin: 5px 0 0 0; font-size: 18px; font-weight: 800; color: #000; text-transform: uppercase; line-height: 1.1; }
        .header-container p { margin: 0; font-size: 14px; color: #444; font-weight: 600; line-height: 1.1; }

        .section-title { 
            background: #eee; padding: 6px 10px; font-weight: bold; 
            margin: 20px 0 10px 0; border-left: 4px solid #555; 
            font-size: 13px; text-transform: uppercase;
        }
        .row-data { display: flex; margin-bottom: 6px; font-size: 12px; }
        .label { width: 180px; font-weight: bold; color: #555; }
        .colon { width: 15px; text-align: center; font-weight: bold; }
        .value { flex: 1; color: #000; font-weight: 600;}

        .data-table { width: 100%; border-collapse: collapse; font-size: 11px; margin-top: 5px; }
        .data-table th { background-color: #eee; color: #000; font-weight: 700; text-transform: uppercase; font-size: 10px; padding: 6px; border: 1px solid #999; text-align: center; }
        .data-table td { padding: 5px; border: 1px solid #ccc; }
        .text-center { text-align: center; }

        .no-print { text-align: right; margin-bottom: 20px; width: 210mm; margin-left: auto; margin-right: auto; }
        .btn-print { background: #0d6efd; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; font-size: 13px; font-weight: 600; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .btn-print:hover { background: #0b5ed7; }

        @media print { 
            @page { size: A4 portrait; margin: 10mm; }
            body { background: white; padding: 0; margin: 0; }
            .no-print { display: none; } 
            .sheet { box-shadow: none; margin: 0; padding: 0; width: 100%; border: none; } 
            .section-title, .data-table th { background-color: #eee !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <button onclick="window.print()" class="btn-print">🖨️ Cetak Biodata</button>
    </div>

    <div class="sheet">
        <div class="header-container">
            <img src="{{ asset('images/logo.jpg') }}" alt="Logo" class="header-logo" onerror="this.style.display='none'">
            <h2>REKAPITULASI DATA GURU</h2>
            <p>MIMHa Finance</p>
        </div>

        <div class="section-title">A. Data Pribadi</div>
        <div class="row-data"><div class="label">NIP / NIK</div><div class="colon">:</div><div class="value">{{ $teacher->nik ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Nama Lengkap</div><div class="colon">:</div><div class="value" style="text-transform: uppercase;">{{ $teacher->fullname }}</div></div>
        <div class="row-data"><div class="label">Jenis Kelamin</div><div class="colon">:</div><div class="value">{{ ($teacher->gender == 'L' || $teacher->gender == 'M') ? 'Laki-laki' : 'Perempuan' }}</div></div>
        <div class="row-data"><div class="label">Agama</div><div class="colon">:</div><div class="value">{{ $teacher->religion ?? '-' }}</div></div>
        <div class="row-data">
            <div class="label">Tempat, Tgl Lahir</div>
            <div class="colon">:</div>
            <div class="value">
                {{ $teacher->placeofbirth ?? '-' }}, 
                {{ ($teacher->dateofbirth && $teacher->dateofbirth != '0000-00-00') ? date('d M Y', strtotime($teacher->dateofbirth)) : '-' }}
            </div>
        </div>
        <div class="row-data"><div class="label">Alamat</div><div class="colon">:</div><div class="value">{{ $teacher->street ?? '-' }} {{ $teacher->city ?? '' }}</div></div>
        <div class="row-data"><div class="label">Kota / Provinsi</div><div class="colon">:</div><div class="value">{{ $teacher->city ?? '-' }} / {{ $teacher->province ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Telepon / HP</div><div class="colon">:</div><div class="value">{{ $teacher->home_phone ?? '-' }} / {{ $teacher->mobile_phone ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Email</div><div class="colon">:</div><div class="value">{{ $teacher->email ?? '-' }}</div></div>

        <div class="section-title">B. Data Lainnya & Kualifikasi</div>
        <div class="row-data"><div class="label">Golongan</div><div class="colon">:</div><div class="value">{{ $teacher->grade ?? '-' }}</div></div>
        <div class="row-data"><div class="label">SK Pemerintah</div><div class="colon">:</div><div class="value">{{ $teacher->license_no ?? '-' }}</div></div>
        <div class="row-data"><div class="label">SK Yayasan</div><div class="colon">:</div><div class="value">{{ $teacher->foundation_license_no ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Objektif Karir</div><div class="colon">:</div><div class="value">{{ $teacher->career_objective ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Pelatihan</div><div class="colon">:</div><div class="value">{{ $teacher->training ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Organisasi</div><div class="colon">:</div><div class="value">{{ $teacher->organization ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Keahlian</div><div class="colon">:</div><div class="value">{{ $teacher->skill ?? '-' }}</div></div>
        <div class="row-data"><div class="label">Referensi</div><div class="colon">:</div><div class="value">{{ $teacher->reference ?? '-' }}</div></div>

        <div class="section-title">C. Pengalaman Kerja</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="25%">Institusi</th>
                    <th width="15%">Dari</th>
                    <th width="15%">Sampai</th>
                    <th width="15%">Posisi</th>
                    <th>Tanggung Jawab</th>
                </tr>
            </thead>
            <tbody>
                @forelse($experience as $index => $row)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td>{{ $row->institution ?? '-' }}</td>
                        <td class="text-center">{{ $row->start_date ? date('d M Y', strtotime($row->start_date)) : '-' }}</td>
                        <td class="text-center">{{ $row->end_date ? date('d M Y', strtotime($row->end_date)) : '-' }}</td>
                        <td>{{ $row->position ?? '-' }}</td>
                        <td>{{ $row->responsibility ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center" style="padding: 10px; color: #777;">Belum ada data pengalaman kerja.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div style="margin-top: 50px; font-size: 10px; color: #555; text-align: right; border-top: 1px dashed #ccc; padding-top: 5px;">
            Dicetak oleh: {{ Auth::user()->fullname ?? session('fullname') ?? 'Petugas' }} | 
            Tanggal: {{ \Carbon\Carbon::now('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB
        </div>
    </div>
</body>
</html>