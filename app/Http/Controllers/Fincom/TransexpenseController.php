<?php

namespace App\Http\Controllers\Fincom;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class TransexpenseController extends Controller
{
    /**
     * DAFTAR PENGELUARAN (INDEX)
     */
    public function index(Request $request)
    {
        // 1. Ambil data Kasir untuk filter dropdown
        $cashiers = DB::table('sis_user')
            ->join('sis_usergroup', 'sis_user.id', '=', 'sis_usergroup.user_id')
            ->join('sis_group', 'sis_usergroup.group_id', '=', 'sis_group.id')
            ->select('sis_user.id', 'sis_user.fullname')
            ->groupBy('sis_user.id', 'sis_user.fullname')
            ->orderBy('sis_user.fullname', 'asc')
            ->get();

        // 2. Query Utama Pengeluaran
        $query = DB::table('sis_expense as e')
            ->leftJoin('sis_user as u', 'e.user_id', '=', 'u.id') // Pegawai penerima
            ->leftJoin('sis_user as cas', 'e.mdate_by', '=', 'cas.id') // Kasir eksekutor
            ->select(
                'e.id', 'e.tdate', 'e.ref_no', 'e.payto', 'e.note', 
                'e.credit', 'e.debit', // Memanggil keduanya untuk antisipasi data lama
                'u.fullname as user_name',
                'cas.fullname as cashier_name'
            )
            ->where('e.parent_id', 0)
            ->where('e.ref_no', 'like', '%EXP%');

        // 3. Filter Pencarian Teks
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('e.ref_no', 'like', "%{$search}%")
                  ->orWhere('e.note', 'like', "%{$search}%")
                  ->orWhere('e.payto', 'like', "%{$search}%");
            });
        }

        // 4. Filter Tanggal Awal
        if ($request->filled('awal')) {
            $query->whereDate('e.tdate', '>=', $request->awal);
        }

        // 5. Filter Tanggal Akhir (Identik CI2: menyisipkan 23:59:59)
        if ($request->filled('akhir')) {
            $query->where('e.tdate', '<=', $request->akhir . ' 23:59:59');
        }

        // 6. Filter Kasir (Perbaikan bug CI2 lama: gunakan mdate_by bukan user_id)
        if ($request->filled('cas_id') && $request->cas_id != '0') {
            $query->where('e.mdate_by', $request->cas_id);
        }

        // 7. Render dengan Pagination Laravel
        $expenses = $query->orderBy('e.tdate', 'desc')
                          ->orderBy('e.id', 'desc')
                          ->paginate(10)
                          ->withQueryString();

        return view('fincom.transexpense.index', compact('cashiers', 'expenses'));
    }

    /**
     * HALAMAN PRINT KWITANSI (RECEIPT)
     */
    public function receipt($id)
    {
        // 1. Ambil Data Transaksi Utama (Header)
        $exp = DB::table('sis_expense as e')
            ->leftJoin('sis_user as u', 'e.mdate_by', '=', 'u.id')
            ->select('e.*', 'u.fullname')
            ->where('e.id', $id)
            ->first();

        if (!$exp) abort(404, 'Data transaksi tidak ditemukan.');

        // Ambil nama kasir aktif yang sedang login / mencetak (standar Payment)
        $activeCashier = Auth::user()->fullname
            ?? session('fullname')
            ?? session('user_name')
            ?? ($exp->fullname ?? 'Kasir');

        // 2. Ambil Data Detail Item (Rincian Transaksi)
        $items = DB::table('sis_expense as e')
            ->leftJoin('sis_payitem as p', 'e.payitem_id', '=', 'p.id')
            ->select('p.title', 'e.note', 'e.debit')
            ->where('e.parent_id', $id)
            ->get();

        return view('fincom.transexpense.receipt', [
            'page_title'    => 'TANDA TERIMA PENGELUARAN',
            'exp'           => $exp,
            'items'         => $items,
            'activeCashier' => $activeCashier,
        ]);
    }

    /**
     * HALAMAN PRINT SEMUA PENGELUARAN (LAPORAN)
     */
    public function p_expense($cas_id = '0', $awal = 'all', $akhir = 'all')
    {
        // 1. CEK VALIDASI TANGGAL
        if ($awal === 'all' || $akhir === 'all') {
            return back()->with('error', 'Silakan pilih rentang Tanggal Awal dan Akhir terlebih dahulu sebelum mencetak laporan.');
        }

        // 2. CEK BATASAN 1 TAHUN UNTUK MENCEGAH ERROR MEMORI
        $startDate = \Carbon\Carbon::parse($awal);
        $endDate   = \Carbon\Carbon::parse($akhir);

        if ($startDate->diffInDays($endDate) > 366) {
            return back()->with('error', 'Rentang waktu cetak laporan maksimal adalah 1 Tahun. Silakan persempit filter tanggal Anda.');
        }

        // 3. AMBIL NAMA KASIR (Untuk Header Laporan)
        $cashierName = 'Semua Kasir';
        if ($cas_id !== '0') {
            $kasir = DB::table('sis_user')->where('id', $cas_id)->first();
            if ($kasir) $cashierName = $kasir->fullname;
        }

        // 4. QUERY MENGGUNAKAN CURSOR (SANGAT HEMAT MEMORI)
        $query = DB::table('sis_expense as e')
            ->leftJoin('sis_user as cas', 'e.mdate_by', '=', 'cas.id')
            ->select(
                'e.tdate',
                'e.ref_no',
                'e.payto',
                'e.note',
                DB::raw('(e.debit + e.credit) as nominal'),
                'cas.fullname as cashier_name'
            )
            ->where('e.parent_id', 0)
            ->where('e.ref_no', 'like', '%EXP%')
            ->where('e.tdate', '>=', $awal)
            ->where('e.tdate', '<=', $akhir . ' 23:59:59');

        // Konsisten dengan index(): filter kasir memakai mdate_by
        if ($cas_id !== '0') {
            $query->where('e.mdate_by', $cas_id);
        }

        $expenses = $query->orderBy('e.tdate', 'asc')->cursor();

        return view('fincom.transexpense.p_expense', [
            'page_title'  => 'Laporan Pengeluaran Kasir',
            'expenses'    => $expenses,
            'awal'        => $awal,
            'akhir'       => $akhir,
            'cashierName' => $cashierName
        ]);
    }

    /**
     * TAMPILAN FORM ENTRY PENGELUARAN (Sistem Draft CI2)
     */
    public function create()
    {
        $userId = auth()->id() ?? session('user_id') ?? session('id') ?? 1;
        $now    = now()->toDateTimeString();

        $year = date('Y');
        $mon  = date('M');
        $day  = date('d');

        $draftId = DB::transaction(function () use ($userId, $now, $year, $mon, $day) {
            // 1. Ambil angka urut tertinggi dari header (parent_id = 0) dengan lock
            $maxSeq = (int) DB::table('sis_expense')
                ->where('parent_id', 0)
                ->where('ref_no', 'like', 'EXP/%')
                ->lockForUpdate()
                ->selectRaw("MAX(CAST(SUBSTRING_INDEX(ref_no, '/', -1) AS UNSIGNED)) as max_seq")
                ->value('max_seq');

            $next    = $maxSeq + 1;
            $autoRef = "EXP/$year/$mon/$day/" . str_pad($next, 6, '0', STR_PAD_LEFT);
            $ucode   = date("YmdHis") . mt_rand(10000, 99999);

            // 2. Buat Draft Header di tabel sis_expense
            return DB::table('sis_expense')->insertGetId([
                'parent_id' => 0,
                'ref_no'    => $autoRef,
                'tdate'     => date('Y-m-d'),
                'payto'     => '',
                'note'      => '',
                'debit'     => 0,
                'credit'    => 0,
                'user_id'   => $userId,
                'is_posted' => 'no',
                'cdate'     => $now,
                'mdate'     => $now,
                'mdate_by'  => $userId,
                'tid'       => 0,
                'ucode'     => $ucode,
            ]);
        });

        // 3. Tandai draft baru sudah unlocked di session & alihkan ke form Edit
        session(["unlocked_expense_{$draftId}" => true]);

        return redirect()->route('fincom.transexpense.edit', $draftId);
    }

    /**
     * MEMBATALKAN TRANSAKSI / MENGHAPUS DRAFT KOSONG
     */
    public function cancel($id)
    {
        $header = DB::table('sis_expense')->where('id', $id)->first();
        
        // Jika data ditemukan dan ini adalah DRAFT (tid == 0), maka bersihkan dari database
        if ($header && $header->tid == 0) {
            DB::table('sis_expense')->where('id', $id)->delete();
            DB::table('sis_expense')->where('parent_id', $id)->delete();
        }

        // Kunci kembali session edit setelah batal
        session()->forget("unlocked_expense_{$id}");

        // Jika transaksi sudah lama/berstatus Posted (tid > 0), biarkan saja dan langsung alihkan
        return redirect()->route('fincom.transexpense.index');
    }

    /**
     * AJAX: Pencarian Autocomplete untuk kolom Pay To (Dibayarkan Kepada)
     */
    public function searchPayto(Request $request)
    {
        $kataKunci = $request->query('q', ''); // Menangkap inputan, default kosong

        // Kita ambil dari tabel sis_user
        $query = DB::table('sis_user')
            ->select('id', 'fullname')
            ->whereNotNull('fullname')
            ->where('fullname', '!=', '');

        // Jika user mengetik sesuatu, cari berdasarkan nama lengkap
        if (!empty($kataKunci)) {
            $query->where('fullname', 'like', '%' . $kataKunci . '%');
        }

        // Batasi 10 hasil saja agar dropdown tidak kepanjangan, urutkan abjad
        $users = $query->orderBy('fullname', 'asc')->limit(10)->get();

        return response()->json($users);
    }

    /**
     * PROSES VALIDASI UNLOCK EDIT & TANGGAL VIA AJAX
     */
    public function verifyAdmin(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
        ]);

        try {
            // Cek hak akses Administrator (grade <= 1) melalui relasi 5 tabel
            $user = DB::table('sis_user as u')
                ->join('sis_usergroup as ug', 'u.id', '=', 'ug.user_id')
                ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
                ->join('sis_userlevel as ul', 'u.id', '=', 'ul.user_id')
                ->join('sis_level as l', 'ul.level_id', '=', 'l.id')
                ->where('u.username', $request->username)
                ->where('g.group_name', 'Administrator')
                ->where('l.grade', '<=', 1)
                ->select('u.id', 'u.password')
                ->first();

            if ($user) {
                $dbPassword    = $user->password ?? '';
                $inputPassword = $request->password;
                $isPasswordValid = false;

                // Prioritaskan MD5 (Legacy CI2), fallback Bcrypt (Laravel)
                if (md5($inputPassword) === $dbPassword) {
                    $isPasswordValid = true;
                } elseif (strlen($dbPassword) === 60 && Hash::check($inputPassword, $dbPassword)) {
                    $isPasswordValid = true;
                }

                if ($isPasswordValid) {
                    if ($request->filled('id')) {
                        session(["unlocked_expense_{$request->id}" => true]);
                    }
                    return response()->json(['success' => true, 'message' => 'Otorisasi berhasil.']);
                }
            }

            return response()->json(['success' => false, 'message' => 'Username atau Password Admin salah / tidak memiliki akses.']);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sistem Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * MENAMPILKAN HALAMAN EDIT PENGELUARAN
     */
    public function edit($id)
    {
        // 1. Ambil data Header Pengeluaran (parent_id = 0)
        $header = DB::table('sis_expense')
            ->where('id', $id)
            ->where('parent_id', 0)
            ->first();

        if (!$header) {
            return redirect()->route('fincom.transexpense.index')->with('error', 'Data pengeluaran tidak ditemukan.');
        }

        // 2. Proteksi server-side: transaksi yang sudah di-posting (tid > 0) wajib melalui otorisasi Admin
        if ($header->tid > 0 && !session("unlocked_expense_{$id}")) {
            return redirect()->route('fincom.transexpense.index')
                ->with('error', 'Akses edit terkunci. Silakan klik tombol Edit dan masukkan otorisasi Admin.');
        }

        // 3. Ambil data Detail Pengeluaran (parent_id = id header)
        $details = DB::table('sis_expense as e')
            ->leftJoin('sis_payitem as p', 'e.payitem_id', '=', 'p.id')
            ->select('e.*', 'p.title as payitem_name')
            ->where('e.parent_id', $header->id)
            ->get();

        // 4. Ambil nama Kasir
        $kasir       = DB::table('sis_user')->where('id', $header->mdate_by)->first();
        $petugasName = $kasir ? $kasir->fullname : 'Kasir';

        // 5. Mengambil daftar jenis pengeluaran untuk dropdown di tabel rincian (urut alfabet seperti CI2)
        $payitems = DB::table('sis_payitem')
            ->where('payitem_type', 'expense')
            ->orderBy('title', 'asc')
            ->get();

        // 6. Master Data Kelas, Level (Grade), dan Sekolah untuk Alokasi Biaya
        $classes = DB::table('sis_class_list')
            ->join('sis_cyear', 'sis_cyear.id', '=', 'sis_class_list.cyear_id')
            ->where('sis_cyear.is_active', 'yes')
            ->select('sis_class_list.id', 'sis_class_list.title')
            ->orderBy('sis_class_list.title', 'asc')
            ->get();

        $grades  = DB::table('sis_cgrade')->orderBy('title', 'asc')->get();
        $schools = DB::table('sis_cschool')->orderBy('name', 'asc')->get();

        // 7. Daftar Unit dinamis
        $sunits = DB::table('sis_expense')
            ->whereNotNull('sunit')
            ->where('sunit', '<>', '')
            ->distinct()
            ->pluck('sunit');

        return view('fincom.transexpense.edit', [
            'page_title'  => 'Edit Pengeluaran',
            'header'      => $header,
            'details'     => $details,
            'petugasName' => $petugasName,
            'payitem'     => $payitems,
            'classes'     => $classes,
            'grades'      => $grades,
            'schools'     => $schools,
            'sunits'      => $sunits,
        ]);
    }

    /**
     * MENYIMPAN PERUBAHAN TRANSAKSI PENGELUARAN
     */
    public function update(Request $request, $id)
    {
        // 1. Validasi Dasar (Dengan Pesan Error Kustom)
        $request->validate([
            'tdate'   => 'required|date',
            'user_id' => 'required', // ID Penerima Dana
            'items'   => 'required|array|min:1',
        ], [
            'items.required' => 'Gagal disimpan! Anda belum menambahkan satupun rincian pengeluaran.',
            'items.min'      => 'Gagal disimpan! Minimal harus ada 1 baris rincian pengeluaran.',
        ]);

        try {
            DB::beginTransaction();

            $cashierId = auth()->id() ?? session('user_id') ?? session('id') ?? 1;
            $now = now()->toDateTimeString();

            // 2. Ambil Header Lama (Draft / Posted)
            $headerOld = DB::table('sis_expense')->where('id', $id)->where('parent_id', 0)->first();
            if (!$headerOld) {
                return redirect()->route('fincom.transexpense.index')->with('error', 'Data tidak ditemukan.');
            }

            // 3. Hitung Total Pengeluaran
            $totalAmount = 0;
            foreach ($request->items as $item) {
                $totalAmount += (float) str_replace(['.', ','], ['', '.'], $item['amount']);
            }

            // BLOK VALIDASI TAMBAHAN: Tolak jika totalnya Rp 0
            if ($totalAmount <= 0) {
                return redirect()->back()->with('error', 'Gagal disimpan! Total nominal pengeluaran tidak boleh Rp 0.');
            }

            $transId = $headerOld->tid;
            $isDraft = ($transId == 0);

            // =======================================================
            // FASE 1: KELOLA HEADER sis_trans 
            // =======================================================
            if ($isDraft) {
                // Draft -> Posted (Insert Baru)
                $transId = DB::table('sis_trans')->insertGetId([
                    'user_id'   => $request->user_id, 
                    'ttype'     => 'CD',
                    'ref_no'    => $request->ref_no,
                    'tdate'     => $request->tdate,
                    'note'      => $request->header_note ?? '',
                    'tvalue'    => $totalAmount,
                    'is_posted' => 'yes',
                    'cdate'     => $now,
                    'mdate'     => $now,
                    'mdate_by'  => $cashierId,
                    'ucode'     => $headerOld->ucode,
                ]);
            } else {
                // Edit Data Posted -> Update & Bersihkan Detail Lama
                DB::table('sis_trans')->where('id', $transId)->update([
                    'user_id'   => $request->user_id,
                    'ref_no'    => $request->ref_no,
                    'tdate'     => $request->tdate,
                    'note'      => $request->header_note ?? '',
                    'tvalue'    => $totalAmount,
                    'mdate'     => $now,
                    'mdate_by'  => $cashierId,
                ]);
                
                // Hapus rincian & jurnal lama untuk ditimpa yang baru
                DB::table('sis_expense')->where('parent_id', $headerOld->id)->delete();
                DB::table('sis_ledger')->where('tid', $transId)->where('ttype', 'CD')->delete();
            }

            // =======================================================
            // FASE 2: UPDATE HEADER sis_expense 
            // =======================================================
            DB::table('sis_expense')->where('id', $headerOld->id)->update([
                'user_id'   => $request->user_id,
                'ref_no'    => $request->ref_no,
                'tdate'     => $request->tdate,
                'payto'     => $request->payto ?? '',
                'note'      => $request->header_note ?? '',
                'credit'    => $totalAmount, // CI2 menyimpan total pengeluaran di kolom credit
                'is_posted' => 'yes',
                'mdate'     => $now,
                'mdate_by'  => $cashierId,
                'tid'       => $transId, 
            ]);

            // =======================================================
            // FASE 3: INSERT DETAIL BARU DAN BUKU BESAR (LEDGER)
            // =======================================================
            foreach ($request->items as $item) {
                $amount = (float) str_replace(['.', ','], ['', '.'], $item['amount']);
                $levelId = isset($item['level_id']) ? (int) $item['level_id'] : 0;
                $classId = isset($item['class_id']) ? (int) $item['class_id'] : 0;
                $schoolId = isset($item['school_id']) ? (int) $item['school_id'] : 0;
                $sunit = $item['sunit'] ?? 'YAYASAN';

                $exBase = [
                    'parent_id'  => $headerOld->id,
                    'ref_no'     => $request->ref_no,
                    'tdate'      => $request->tdate,
                    'payto'      => $request->payto ?? '',
                    'payitem_id' => $item['payitem_id'],
                    'note'       => $item['note'] ?? '',
                    'credit'     => 0,
                    'user_id'    => $request->user_id, 
                    'is_posted'  => 'yes',
                    'cdate'      => $now,
                    'mdate'      => $now,
                    'mdate_by'   => $cashierId,
                    'tid'        => $transId,
                    'ucode'      => $headerOld->ucode,
                    'level_id'   => $levelId,
                ];

                // 3A. ALOKASI BIAYA PROPORSIONAL (Jika Level dipilih)
                if ($levelId > 0) {
                    $levs = DB::table('sis_class_list')
                        ->join('sis_cgrade', 'sis_cgrade.id', '=', 'sis_class_list.cgrade_id')
                        ->join('sis_cyear', 'sis_class_list.cyear_id', '=', 'sis_cyear.id')
                        ->join('sis_class_user', 'sis_class_list.id', '=', 'sis_class_user.class_list_id')
                        ->where('sis_cyear.is_active', 'yes')
                        ->where('sis_class_list.cgrade_id', $levelId);
                    
                    if ($schoolId > 0) {
                        $levs->where('sis_class_list.cschool_id', $schoolId);
                    }

                    $levs = $levs->select('sis_class_list.id', DB::raw('count(*) as jum_murid'))
                        ->groupBy('sis_class_list.id')
                        ->get();

                    $studTot = $levs->sum('jum_murid');

                    // Bagi biaya proporsional berdasarkan jumlah murid per kelas
                    foreach ($levs as $lev) {
                        $itemDebit = $amount;
                        if ($studTot > 0) {
                            $itemDebit = ($lev->jum_murid / $studTot) * $amount;
                        }
                        
                        DB::table('sis_expense')->insert(array_merge($exBase, [
                            'debit'    => $itemDebit,
                            'class_id' => $lev->id,
                            'sunit'    => $sunit,
                        ]));
                        
                        $this->insertLedger($transId, $request->tdate, $request->ref_no, $request->header_note, $item['payitem_id'], $itemDebit, $lev->id, $sunit);
                    }
                } 
                // 3B. INPUT STANDAR (Tanpa Alokasi)
                else {
                    DB::table('sis_expense')->insert(array_merge($exBase, [
                        'debit'    => $amount,
                        'class_id' => $classId,
                        'sunit'    => $sunit,
                    ]));

                    $this->insertLedger($transId, $request->tdate, $request->ref_no, $request->header_note, $item['payitem_id'], $amount, $classId, $sunit);
                }
            }

            DB::commit();

            // Kunci kembali akses edit setelah transaksi berhasil disimpan
            session()->forget("unlocked_expense_{$id}");

            return redirect()->route('fincom.transexpense.index')->with('success', 'Transaksi berhasil disimpan!');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }
    }

    /**
     * PRIVATE HELPER: Bikin Jurnal Akuntansi Double Entry
     */
    private function insertLedger($transId, $tdate, $refNo, $note, $payitemId, $amount, $classId, $sunit)
    {
        $payitem = DB::table('sis_payitem')->where('id', $payitemId)->first();
        $coaCash = $payitem->coa_cash ?? 0;
        
        $coaBiaya = 0;
        if (($payitem->coa_cost ?? 0) > 0) $coaBiaya = $payitem->coa_cost;
        else if (($payitem->coa_payable ?? 0) > 0) $coaBiaya = $payitem->coa_payable;
        else if (($payitem->coa_revenue ?? 0) > 0) $coaBiaya = $payitem->coa_revenue;

        // 1. Jurnal Uang Keluar / Aktiva Berkurang (Kredit)
        DB::table('sis_ledger')->insert([
            'tid'       => $transId,
            'tdate'     => $tdate,
            'ttype'     => 'CD',
            'ref_no'    => $refNo,
            'note'      => $note ?? 'Pengeluaran',
            'coa_code'  => $coaCash,
            'debit'     => 0,
            'credit'    => $amount,
            'is_posted' => 'yes',
            'class_id'  => $classId,
            'sunit'     => $sunit,
        ]);

        // 2. Jurnal Beban Bertambah (Debit)
        DB::table('sis_ledger')->insert([
            'tid'       => $transId,
            'tdate'     => $tdate,
            'ttype'     => 'CD',
            'ref_no'    => $refNo,
            'note'      => $note ?? 'Pengeluaran',
            'coa_code'  => $coaBiaya,
            'debit'     => $amount,
            'credit'    => 0,
            'is_posted' => 'yes',
            'class_id'  => $classId,
            'sunit'     => $sunit,
        ]);
    }

    /**
     * MENGHAPUS TRANSAKSI SECARA PERMANEN
     */
    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            // 1. Cari Header Expense
            $header = DB::table('sis_expense')->where('id', $id)->first();
            if (!$header) {
                return redirect()->route('fincom.transexpense.index')->with('error', 'Data tidak ditemukan.');
            }

            $transId = $header->tid;

            // 2. Hapus dari sis_expense (Header & SEMUA Child-nya)
            DB::table('sis_expense')->where('id', $id)->delete(); // Hapus Header
            DB::table('sis_expense')->where('parent_id', $id)->delete(); // Hapus Details

            // 3. Hapus dari sis_trans
            DB::table('sis_trans')->where('id', $transId)->delete();

            // 4. Hapus dari sis_ledger (Jurnal Akuntansi)
            DB::table('sis_ledger')->where('tid', $transId)->where('ttype', 'CD')->delete();

            DB::commit();
            session()->forget("unlocked_expense_{$id}");
            return redirect()->route('fincom.transexpense.index')->with('success', 'Transaksi berhasil dihapus permanen.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menghapus data: ' . $e->getMessage());
        }
    }

    /**
     * TAMPILAN FILTER & DATA REKAP PENERIMAAN DAN TABUNGAN
     */
    public function tuitSaving(Request $request)
    {
        $awal = $request->input('awal', date('Y-m-d'));
        $akhir = $request->input('akhir', date('Y-m-d'));
        $fpayitem = $request->input('fpayitem', '0');
        $cas_id = $request->input('cas_id', '0');
        $iscash = $request->input('iscash', 'all');
        
        $isFilter = $request->has('filter');

        $cass = DB::table('sis_user')
            ->join('sis_usergroup', 'sis_user.id', '=', 'sis_usergroup.user_id')
            ->join('sis_group', 'sis_usergroup.group_id', '=', 'sis_group.id')
            ->select('sis_user.id', 'sis_user.fullname')
            ->groupBy('sis_user.id', 'sis_user.fullname')
            ->orderBy('sis_user.fullname', 'asc')
            ->get();

        $payitems = DB::table('sis_payitem')
            ->select('id', 'title')
            ->where('payitem_user', 'student')
            ->orWhere('payitem_type', 'saving')
            ->orderBy('title', 'asc')
            ->get();

        // Inisialisasi Koleksi & Total
        $terima = collect(); $totalTerima = 0;
        $keluar = collect(); $totalKeluar = 0;
        $retur  = collect(); $totalRetur  = 0;
        
        if ($isFilter) {
            // 1. Query Data Penerimaan (Kredit, Non-Retur)
            $qTerima = DB::table('sis_receivable as r')
                ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
                ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
                ->select(
                    'r.ref_no', 'r.note', 'p.title as payitem',
                    'u.fullname', 'tr.tdate', 'r.credit as nominal'
                )
                ->where('r.credit', '>', 0)
                ->where('r.tstat', '!=', 'retur')
                ->whereDate('tr.mdate', '>=', $awal)
                ->whereDate('tr.mdate', '<=', $akhir);

            if ($fpayitem != '0') $qTerima->where('r.payitem_id', $fpayitem);
            if ($cas_id != '0') $qTerima->where('tr.mdate_by', $cas_id);
            if ($iscash != 'all') $qTerima->where('r.is_cash', $iscash);

            $totalTerima = $qTerima->sum('r.credit');
            $terima = $qTerima->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')
                              ->paginate(10, ['*'], 'terima_page')->withQueryString();

            // 2. Query Data Pengeluaran Tabungan (Debit)
            $qKeluar = DB::table('sis_receivable as r')
                ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
                ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
                ->select(
                    'r.ref_no', 'r.note', 'p.title as payitem',
                    'u.fullname', 'tr.tdate', 'r.debit as nominal'
                )
                ->where('r.debit', '>', 0)
                ->where('p.payitem_type', 'saving') 
                ->whereDate('tr.mdate', '>=', $awal)
                ->whereDate('tr.mdate', '<=', $akhir);

            if ($fpayitem != '0') $qKeluar->where('r.payitem_id', $fpayitem);
            if ($cas_id != '0') $qKeluar->where('tr.mdate_by', $cas_id);

            $totalKeluar = $qKeluar->sum('r.debit');
            $keluar = $qKeluar->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')
                              ->paginate(10, ['*'], 'keluar_page')->withQueryString();

            // 3. Query Data RETUR (Kredit, Tapi Status = Retur)
            $qRetur = DB::table('sis_receivable as r')
                ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
                ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
                ->select(
                    'r.ref_no', 'r.note', 'p.title as payitem',
                    'u.fullname', 'tr.tdate', 'r.credit as nominal'
                )
                ->where('r.credit', '>', 0)
                ->where('r.tstat', 'retur')
                ->whereDate('tr.mdate', '>=', $awal)
                ->whereDate('tr.mdate', '<=', $akhir);

            if ($fpayitem != '0') $qRetur->where('r.payitem_id', $fpayitem);
            if ($cas_id != '0') $qRetur->where('tr.mdate_by', $cas_id);
            if ($iscash != 'all') $qRetur->where('r.is_cash', $iscash);

            $totalRetur = $qRetur->sum('r.credit');
            $retur = $qRetur->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')
                            ->paginate(10, ['*'], 'retur_page')->withQueryString();
        }

        $page_title = "Rekap Penerimaan dan Tabungan";

        return view('fincom.transexpense.tuitsaving', compact(
            'awal', 'akhir', 'fpayitem', 'cas_id', 'iscash', 'cass', 'payitems', 
            'page_title', 'isFilter', 'terima', 'keluar', 'retur', 
            'totalTerima', 'totalKeluar', 'totalRetur'
        ));
    }

    /**
     * FUNGSI CETAK LAPORAN REKAP PENERIMAAN & TABUNGAN (FORMAT A4)
     */
    public function printTuitSaving(Request $request)
    {
        $awal = $request->input('awal', date('Y-m-d'));
        $akhir = $request->input('akhir', date('Y-m-d'));
        $fpayitem = $request->input('fpayitem', '0');
        $cas_id = $request->input('cas_id', '0');
        $iscash = $request->input('iscash', 'all');

        // Label untuk Header Laporan
        $kasirName = 'Semua Kasir';
        if ($cas_id != '0') {
            $kasir = DB::table('sis_user')->where('id', $cas_id)->first();
            if ($kasir) $kasirName = $kasir->fullname;
        }

        $payitemName = 'Semua Komponen';
        if ($fpayitem != '0') {
            $pitem = DB::table('sis_payitem')->where('id', $fpayitem)->first();
            if ($pitem) $payitemName = $pitem->title;
        }

        $tipeName = $iscash == 'yes' ? 'Tunai' : ($iscash == 'no' ? 'Non-Tunai' : 'Semua');

        // 1. Query Data Penerimaan (Tanpa Paginasi, ambil semua untuk dicetak)
        $qTerima = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
            ->select('r.ref_no', 'r.note', 'p.title as payitem', 'u.fullname', 'tr.tdate', 'r.credit as nominal')
            ->where('r.credit', '>', 0)
            ->where('r.tstat', '!=', 'retur')
            ->whereDate('tr.mdate', '>=', $awal)
            ->whereDate('tr.mdate', '<=', $akhir);

        if ($fpayitem != '0') $qTerima->where('r.payitem_id', $fpayitem);
        if ($cas_id != '0') $qTerima->where('tr.mdate_by', $cas_id);
        if ($iscash != 'all') $qTerima->where('r.is_cash', $iscash);

        $terima = $qTerima->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')->get();
        $totalTerima = $terima->sum('nominal');

        // 2. Query Data Pengeluaran Tabungan
        $qKeluar = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
            ->select('r.ref_no', 'r.note', 'p.title as payitem', 'u.fullname', 'tr.tdate', 'r.debit as nominal')
            ->where('r.debit', '>', 0)
            ->where('p.payitem_type', 'saving')
            ->whereDate('tr.mdate', '>=', $awal)
            ->whereDate('tr.mdate', '<=', $akhir);

        if ($fpayitem != '0') $qKeluar->where('r.payitem_id', $fpayitem);
        if ($cas_id != '0') $qKeluar->where('tr.mdate_by', $cas_id);

        $keluar = $qKeluar->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')->get();
        $totalKeluar = $keluar->sum('nominal');

        // 3. Query Data Retur
        $qRetur = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->join('sis_treceivable as tr', 'r.treceivable_id', '=', 'tr.id')
            ->select('r.ref_no', 'r.note', 'p.title as payitem', 'u.fullname', 'tr.tdate', 'r.credit as nominal')
            ->where('r.credit', '>', 0)
            ->where('r.tstat', 'retur')
            ->whereDate('tr.mdate', '>=', $awal)
            ->whereDate('tr.mdate', '<=', $akhir);

        if ($fpayitem != '0') $qRetur->where('r.payitem_id', $fpayitem);
        if ($cas_id != '0') $qRetur->where('tr.mdate_by', $cas_id);
        if ($iscash != 'all') $qRetur->where('r.is_cash', $iscash);

        $retur = $qRetur->orderBy('tr.tdate', 'asc')->orderBy('u.fullname', 'asc')->get();
        $totalRetur = $retur->sum('nominal');

        $page_title = "Laporan Transaksi Kasir";

        return view('fincom.transexpense.p_tuitsaving', compact(
            'awal', 'akhir', 'kasirName', 'payitemName', 'tipeName',
            'page_title', 'terima', 'keluar', 'retur', 
            'totalTerima', 'totalKeluar', 'totalRetur'
        ));
    }

    /**
     * AJAX: Ambil data default nominal komponen
     */
    public function axGetExpenseData($id)
    {
        $payitem = DB::table('sis_payitem')->where('id', $id)->first();
        
        if ($payitem) {
            return response()->json([
                // Format angka langsung dengan titik ribuan agar JavaScript tinggal memprosesnya
                'payvalue' => number_format($payitem->payvalue, 0, ',', '.')
            ]);
        }
        
        return response()->json(['payvalue' => 0]);
    }

}