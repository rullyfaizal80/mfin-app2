<?php

// PERHATIKAN NAMESPACE-NYA SEKARANG ADA \Fincom
namespace App\Http\Controllers\Fincom; 

use App\Http\Controllers\Controller; // Wajib dipanggil karena berada di sub-folder
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TransincomeController extends Controller
{
    /**
     * MENAMPILKAN DAFTAR PEMASUKAN
     */
    public function index(Request $request)
    {
        $cashiers = DB::table('sis_user')
            ->join('sis_usergroup', 'sis_user.id', '=', 'sis_usergroup.user_id')
            ->join('sis_group', 'sis_usergroup.group_id', '=', 'sis_group.id')
            ->select('sis_user.id', 'sis_user.fullname')
            ->where('sis_group.group_name', 'like', '%kasir%')
            ->groupBy('sis_user.id', 'sis_user.fullname')
            ->orderBy('sis_user.fullname', 'asc')
            ->get();

        $query = DB::table('sis_expense as e')
            ->leftJoin('sis_user as cas', 'e.mdate_by', '=', 'cas.id')
            ->select('e.*', 'cas.fullname as cashier_name')
            ->where('e.parent_id', 0)
            ->where('e.ref_no', 'like', '%INC%');

        // Filter tanggal (dipisah agar filter satu sisi tetap jalan seperti CI2)
        if ($request->filled('awal')) {
            $query->whereDate('e.tdate', '>=', $request->awal);
        }
        if ($request->filled('akhir')) {
            $query->whereDate('e.tdate', '<=', $request->akhir);
        }

        // Filter kasir
        if ($request->filled('cas_id') && $request->cas_id != '0') {
            $query->where('e.user_id', $request->cas_id);
        }

        // Pencarian berdasarkan ref_no, tdate, payto, atau note (seperti DataTables CI2)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('e.ref_no', 'like', "%{$search}%")
                  ->orWhere('e.tdate', 'like', "%{$search}%")
                  ->orWhere('e.payto', 'like', "%{$search}%")
                  ->orWhere('e.note', 'like', "%{$search}%");
            });
        }

        // Urutan identik CI2: tdate DESC, lalu id DESC untuk transaksi di tanggal yang sama
        $incomes = $query->orderBy('e.tdate', 'desc')
            ->orderBy('e.id', 'desc')
            ->paginate(10)
            ->withQueryString();

        return view('fincom.transincome.index', [
            'page_title' => 'Daftar Pemasukan Kasir',
            'incomes'    => $incomes,
            'cashiers'   => $cashiers,
            'req'        => $request,
        ]);
    }

    /**
     * FUNGSI UNTUK CETAK LAPORAN PEMASUKAN
     */
    public function p_income($cas_id, $awal, $akhir)
    {
        $query = DB::table('sis_expense as e')
            ->leftJoin('sis_user as cas', 'e.mdate_by', '=', 'cas.id')
            ->select('e.*', 'cas.fullname as cashier_name')
            ->where('e.parent_id', 0)
            ->where('e.ref_no', 'like', '%INC%');

        // Filter Tanggal
        if ($awal && $awal !== 'all') {
            $query->whereDate('e.tdate', '>=', $awal);
        }
        if ($akhir && $akhir !== 'all') {
            $query->whereDate('e.tdate', '<=', $akhir);
        }

        // Filter Kasir & ambil namanya langsung di Controller (bukan di Blade)
        $cashierName = 'Semua Kasir';
        if ($cas_id && $cas_id != '0') {
            $query->where('e.user_id', $cas_id);
            $kasir = DB::table('sis_user')->where('id', $cas_id)->first();
            if ($kasir) {
                $cashierName = $kasir->fullname;
            }
        }

        // Urutkan berdasarkan tanggal transaksi paling lama ke baru
        $incomes = $query->orderBy('e.tdate', 'asc')
            ->orderBy('e.id', 'asc')
            ->get();

        foreach ($incomes as $row) {
            $row->nominal = $row->debit > 0 ? $row->debit : $row->credit;
        }

        return view('fincom.transincome.p_income', [
            'page_title'  => 'Laporan Transaksi Pemasukan',
            'incomes'     => $incomes,
            'awal'        => $awal,
            'akhir'       => $akhir,
            'cashierName' => $cashierName,
        ]);
    }

   /**
     * HALAMAN TAMBAH PEMASUKAN
     */
    public function create()
    {
        $userId = auth()->id() ?? session('user_id') ?? session('id') ?? 1;

        // 1. Cek grup user untuk filter komponen pemasukan (seperti CI2)
        $isAdminOrFinance = DB::table('sis_usergroup as ug')
            ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
            ->where('ug.user_id', $userId)
            ->whereIn('g.group_name', ['Administrator', 'Keuangan'])
            ->exists();

        $payitemQuery = DB::table('sis_payitem')
            ->where('payitem_type', 'income')
            ->orderBy('title', 'asc');

        if (!$isAdminOrFinance) {
            $payitemQuery->where('payitem_user', 'cashier');
        }

        $payitems = $payitemQuery->get();

        // 2. Nama petugas aktif
        $activeUser  = DB::table('sis_user')->where('id', $userId)->first();
        $petugasName = $activeUser ? $activeUser->fullname : 'Petugas Tidak Diketahui';

        // 3. Preview Nomor Referensi Otomatis (INC/YYYY/Mon/DD/000001)
        $autoRef = $this->generateNextRefNo(false);

        // 4. Master Data Kelas (TA Aktif), Level (Grade), Sekolah, dan Unit
        $classes = DB::table('sis_class_list')
            ->join('sis_cyear', 'sis_cyear.id', '=', 'sis_class_list.cyear_id')
            ->where('sis_cyear.is_active', 'yes')
            ->select('sis_class_list.id', 'sis_class_list.title')
            ->orderBy('sis_class_list.title', 'asc')
            ->get();

        $grades  = DB::table('sis_cgrade')->orderBy('title', 'asc')->get();
        $schools = DB::table('sis_cschool')->orderBy('name', 'asc')->get();

        $sunits = DB::table('sis_expense')
            ->whereNotNull('sunit')
            ->where('sunit', '<>', '')
            ->distinct()
            ->orderBy('sunit', 'asc')
            ->pluck('sunit');

        return view('fincom.transincome.create', compact(
            'payitems',
            'autoRef',
            'petugasName',
            'classes',
            'grades',
            'schools',
            'sunits'
        ));
    }

    /**
     * SIMPAN TRANSAKSI PEMASUKAN BARU + JURNAL AKUNTANSI
     */
    public function store(Request $request)
    {
        $request->validate([
            'tdate'                 => 'required|date',
            'payto'                 => 'required|string|max:255',
            'items'                 => 'required|array|min:1',
            'items.*.payitem_id'    => 'required|integer|min:1',
            'items.*.amount'        => 'required',
        ], [
            'tdate.required'              => 'Tanggal transaksi wajib diisi.',
            'payto.required'              => 'Kolom Diterima Dari wajib diisi.',
            'items.required'              => 'Minimal 1 rincian pemasukan harus diisi.',
            'items.*.payitem_id.required' => 'Komponen pemasukan wajib dipilih.',
            'items.*.amount.required'     => 'Nominal pemasukan wajib diisi.',
        ]);

        $userId   = auth()->id() ?? session('user_id') ?? session('id') ?? 1;
        $tdate    = $request->input('tdate');
        $payto    = trim($request->input('payto'));
        $paytoId  = (int) $request->input('payto_id', 0);
        $note     = trim((string) $request->input('note', ''));
        $rawItems = $request->input('items', []);

        // Bersihkan & validasi baris nominal > 0
        $validItems  = [];
        $totalAmount = 0;

        foreach ($rawItems as $item) {
            $payitemId = (int) ($item['payitem_id'] ?? 0);
            $amountStr = (string) ($item['amount'] ?? '0');
            $amount    = (float) str_replace(['.', ','], ['', '.'], $amountStr);

            if ($payitemId > 0 && $amount > 0) {
                $validItems[] = [
                    'payitem_id' => $payitemId,
                    'class_id'   => (int) ($item['class_id'] ?? 0),
                    'school_id'  => (int) ($item['school_id'] ?? 0),
                    'level_id'   => (int) ($item['level_id'] ?? 0),
                    'sunit'      => trim((string) ($item['sunit'] ?? '')) !== '' ? trim($item['sunit']) : 'NU',
                    'note'       => trim((string) ($item['note'] ?? '')),
                    'amount'     => $amount,
                ];
                $totalAmount += $amount;
            }
        }

        if (empty($validItems) || $totalAmount <= 0) {
            return back()->withInput()->with('error', 'Minimal harus ada 1 item pemasukan dengan nominal lebih dari 0.');
        }

        DB::beginTransaction();
        try {
            // Generate nomor referensi dengan lockForUpdate agar anti-bentrok
            $refNo = $this->generateNextRefNo(true);
            $ucode = mt_rand(100000, 999999) . date('YmdHis');

            // 1. Insert Header Jurnal (sis_trans) - tipe CR (Cash Receipt)
            $tid = DB::table('sis_trans')->insertGetId([
                'user_id'   => $userId,
                'ttype'     => 'CR',
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'tvalue'    => $totalAmount,
                'note'      => $note,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => $userId,
                'ucode'     => $ucode,
            ]);

            // 2. Insert Header Pemasukan (sis_expense parent_id = 0)
            $headerId = DB::table('sis_expense')->insertGetId([
                'parent_id' => 0,
                'user_id'   => $userId,
                'payto_id'  => $paytoId,
                'payto'     => $payto,
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'debit'     => 0,
                'credit'    => $totalAmount,
                'note'      => $note,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => $userId,
                'tid'       => $tid,
                'sunit'     => $validItems[0]['sunit'] ?? 'NU',
                'ucode'     => $ucode, // <-- ditambahkan
            ]);

            // 3. Insert Detail Pemasukan + Jurnal Buku Besar (sis_ledger)
            foreach ($validItems as $row) {
                DB::table('sis_expense')->insert([
                    'parent_id'  => $headerId,
                    'user_id'    => $userId,
                    'payto_id'   => $paytoId,
                    'payto'      => $payto,
                    'ref_no'     => $refNo,
                    'tdate'      => $tdate,
                    'payitem_id' => $row['payitem_id'],
                    'class_id'   => $row['class_id'],
                    // 'school_id' => $row['school_id'], <-- HAPUS BARIS INI
                    'level_id'   => $row['level_id'],
                    'sunit'      => $row['sunit'],
                    'debit'      => 0,
                    'credit'     => $row['amount'],
                    'note'       => $row['note'],
                    'is_posted'  => 'yes',
                    'cdate'      => now(),
                    'mdate'      => now(),
                    'mdate_by'   => $userId,
                    'tid'        => $tid,
                    'ucode'      => $ucode,
                ]);

                $payitemMaster = DB::table('sis_payitem')->where('id', $row['payitem_id'])->first();
                if ($payitemMaster) {
                    $ledgerNote = trim($payitemMaster->title . ($row['note'] ? ' - ' . $row['note'] : ($note ? ' - ' . $note : '')));

                    // DEBIT: Kas bertambah
                    if (!empty($payitemMaster->coa_cash) && $payitemMaster->coa_cash != '0') {
                        DB::table('sis_ledger')->insert([
                            'tdate'      => $tdate,
                            'coa_code'   => $payitemMaster->coa_cash,
                            'ttype'      => 'CR',
                            'ref_no'     => $refNo,
                            'note'       => $ledgerNote,
                            'tid'        => $tid,
                            'is_posted'  => 'yes',
                            'debit'      => $row['amount'],
                            'credit'     => 0,
                            'payitem_id' => $row['payitem_id'],
                        ]);
                    }

                    // KREDIT: Pendapatan (atau Hutang/Titipan jika coa_revenue kosong)
                    $creditCoa = (!empty($payitemMaster->coa_revenue) && $payitemMaster->coa_revenue != '0')
                        ? $payitemMaster->coa_revenue
                        : ($payitemMaster->coa_payable ?? '0');

                    if (!empty($creditCoa) && $creditCoa != '0') {
                        DB::table('sis_ledger')->insert([
                            'tdate'      => $tdate,
                            'coa_code'   => $creditCoa,
                            'ttype'      => 'CR',
                            'ref_no'     => $refNo,
                            'note'       => $ledgerNote,
                            'tid'        => $tid,
                            'is_posted'  => 'yes',
                            'debit'      => 0,
                            'credit'     => $row['amount'],
                            'payitem_id' => $row['payitem_id'],
                        ]);
                    }
                }
            }

            DB::commit();

            if ($request->input('action') === 'save_print') {
                return redirect()->route('fincom.transincome.receipt', $headerId)
                    ->with('success', 'Transaksi pemasukan berhasil disimpan.');
            }

            return redirect()->route('fincom.transincome.index')
                ->with('success', 'Transaksi pemasukan berhasil disimpan dengan nomor ' . $refNo . '.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal menyimpan transaksi: ' . $e->getMessage());
        }
    }

    /**
     * AJAX AUTOCOMPLETE "DITERIMA DARI" DARI sis_user (SEPERTI ax_getsell DI CI2)
     */
    public function searchPayto(Request $request)
    {
        $query = trim((string) $request->get('q', ''));
        if ($query === '') {
            return response()->json([]);
        }

        $results = DB::table('sis_user')
            ->select('id', 'fullname')
            ->where('is_active', 'yes')
            ->where('fullname', 'LIKE', "%{$query}%")
            ->orderBy('fullname', 'asc')
            ->limit(20)
            ->get();

        return response()->json($results);
    }

    /**
     * PRIVATE HELPER: Generate Nomor Referensi Pemasukan (Anti-Bentrok)
     */
    private function generateNextRefNo(bool $lock = false): string
    {
        $query = DB::table('sis_expense')
            ->where('ref_no', 'like', 'INC/%')
            ->orderBy('id', 'desc');

        if ($lock) {
            $query->lockForUpdate();
        }

        $last = $query->first();
        $next = 1;

        if ($last && !empty($last->ref_no)) {
            $parts = explode('/', $last->ref_no);
            if (is_numeric(end($parts))) {
                $next = ((int) end($parts)) + 1;
            }
        }

        return 'INC/' . date('Y/M/d') . '/' . str_pad($next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * FUNGSI UNTUK CETAK KWITANSI (PER TRANSAKSI)
     */
    public function print_kwitansi($id)
    {
        // 1. Ambil Data Header Pemasukan & Nama Kasir
        $inc = DB::table('sis_expense as e')
            ->leftJoin('sis_user as u', 'e.user_id', '=', 'u.id')
            ->select('e.*', 'u.fullname')
            ->where('e.id', $id)
            ->first();

        if (!$inc) {
            return redirect()->back()->with('error', 'Data transaksi tidak ditemukan.');
        }

        // 2. Ambil Data Rincian Item Pemasukan
        $items = DB::table('sis_expense as e')
            ->leftJoin('sis_payitem as p', 'e.payitem_id', '=', 'p.id')
            ->select('e.*', 'p.title')
            ->where('e.parent_id', $inc->id)
            ->get();

        return view('fincom.transincome.print_kwitansi', [
            'page_title' => 'Bukti Penerimaan Kas',
            'inc'        => $inc,
            'items'      => $items
        ]);
    }

    /**
     * PROSES VALIDASI OTORISASI ADMINISTRATOR VIA AJAX (EDIT PEMASUKAN)
     */
    public function verifyAdmin(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
        ]);

        try {
            $grantedGroup = 'Administrator';
            $grantedGrade = 1; // Grade <= 1 (Administrator / Kadiv)

            $user = DB::table('sis_user as u')
                ->join('sis_usergroup as ug', 'u.id', '=', 'ug.user_id')
                ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
                ->join('sis_userlevel as ul', 'u.id', '=', 'ul.user_id')
                ->join('sis_level as l', 'ul.level_id', '=', 'l.id')
                ->select('u.id', 'u.username', 'u.password', 'u.fullname', 'g.group_name', 'l.grade')
                ->where('u.username', $request->username)
                ->where('u.is_active', 'yes')
                ->where('g.group_name', $grantedGroup)
                ->where('l.grade', '<=', $grantedGrade)
                ->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses Ditolak: Akun bukan Administrator aktif atau tidak memiliki hak akses otorisasi.'
                ], 403);
            }

            $dbPassword    = $user->password ?? '';
            $inputPassword = $request->password;
            $isBcryptMatch = strlen($dbPassword) === 60 && Hash::check($inputPassword, $dbPassword);
            $isMd5Match    = strlen($dbPassword) === 32 && md5($inputPassword) === $dbPassword;

            if ($isBcryptMatch || $isMd5Match) {
                if ($request->filled('id')) {
                    session(["unlocked_income_{$request->id}" => true]);
                }
                return response()->json([
                    'success' => true,
                    'message' => 'Otorisasi Administrator berhasil.'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Username atau Password salah.'
            ], 401);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sistem Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * FORM EDIT PEMASUKAN (Disamakan dengan create)
     */
    public function edit($id)
    {
        $header = DB::table('sis_expense')->where('id', $id)->first();
        if (!$header) {
            abort(404, 'Data pemasukan tidak ditemukan.');
        }

        $details = DB::table('sis_expense')
            ->where('parent_id', $id)
            ->orderBy('id', 'asc')
            ->get();

        $petugasName = DB::table('sis_user')
            ->where('id', $header->user_id ?? $header->mdate_by)
            ->value('fullname') ?? (auth()->user()->fullname ?? 'Petugas');

        // Filter Jenis Pemasukan: urut alfabet & batasi untuk non-Admin/Keuangan
        $userId = auth()->id() ?? session('user_id') ?? 1;
        $isPrivileged = DB::table('sis_usergroup as ug')
            ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
            ->where('ug.user_id', $userId)
            ->whereIn('g.group_name', ['Administrator', 'Keuangan'])
            ->exists();

        $payitemQuery = DB::table('sis_payitem')
            ->where('payitem_type', 'income')
            ->orderBy('title', 'asc');

        if (!$isPrivileged) {
            $payitemQuery->where('payitem_user', 'cashier');
        }
        $payitems = $payitemQuery->get();

        // Master Kelas (Tahun Ajaran Aktif)
        $classes = DB::table('sis_class_list as cl')
            ->join('sis_cyear as cy', 'cl.cyear_id', '=', 'cy.id')
            ->where('cy.is_active', 'yes')
            ->select('cl.id', 'cl.title')
            ->orderBy('cl.title', 'asc')
            ->get();

        // Master Sekolah & Level
$schools = DB::table('sis_cschool')->orderBy('name', 'asc')->get();
$levels  = DB::table('sis_cgrade')->orderBy('title', 'asc')->get();

        // Daftar Unit unik dari sis_expense
        $sunits = DB::table('sis_expense')
            ->whereNotNull('sunit')
            ->where('sunit', '!=', '')
            ->distinct()
            ->orderBy('sunit', 'asc')
            ->pluck('sunit');

        return view('fincom.transincome.edit', compact(
            'header',
            'details',
            'petugasName',
            'payitems',
            'classes',
            'schools',
            'levels',
            'sunits'
        ));
    }

    /**
     * UPDATE PEMASUKAN & REGENERATE JURNAL BUKU BESAR
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'tdate'              => 'required|date',
            'payto'              => 'required|string|max:255',
            'items'              => 'required|array|min:1',
            'items.*.payitem_id' => 'required|integer|min:1',
            'items.*.note'       => 'required|string',
            'items.*.amount'     => 'required',
        ], [
            'payto.required'              => 'Kolom Diterima Dari wajib diisi.',
            'items.required'              => 'Minimal harus ada 1 rincian pemasukan.',
            'items.*.payitem_id.required' => 'Jenis pemasukan wajib dipilih.',
            'items.*.note.required'       => 'Keterangan item wajib diisi.',
            'items.*.amount.required'     => 'Nominal wajib diisi.',
        ]);

        $header = DB::table('sis_expense')->where('id', $id)->first();
        if (!$header) {
            return redirect()->route('fincom.transincome.index')
                ->with('error', 'Data pemasukan tidak ditemukan.');
        }

        $userId     = auth()->id() ?? session('user_id') ?? 1;
        $tdate      = $request->input('tdate');
        $payto      = $request->input('payto');
        $paytoId    = (int) ($request->input('payto_id') ?? 0);
        $headerNote = $request->input('header_note') ?? '';
        $refNo      = $header->ref_no;
        $ucode      = $header->ucode ?? (mt_rand(100000, 999999) . date('YmdHis'));

        $validItems  = [];
        $totalAmount = 0;

        foreach ($request->input('items', []) as $item) {
            $payitemId = (int) ($item['payitem_id'] ?? 0);
            $rawAmount = preg_replace('/[^0-9,]/', '', (string) ($item['amount'] ?? '0'));
            $amount    = (float) str_replace(',', '.', $rawAmount);

            if ($payitemId > 0 && $amount > 0) {
                $validItems[] = [
                    'payitem_id' => $payitemId,
                    'class_id'   => (int) ($item['class_id'] ?? 0),
                    'level_id'   => (int) ($item['level_id'] ?? 0),
                    'sunit'      => trim((string) ($item['sunit'] ?? 'NU')) ?: 'NU',
                    'note'       => trim((string) ($item['note'] ?? '')),
                    'amount'     => $amount,
                ];
                $totalAmount += $amount;
            }
        }

        if (empty($validItems) || $totalAmount <= 0) {
            return back()->withInput()->with('error', 'Nominal rincian pemasukan harus lebih dari 0.');
        }

        DB::beginTransaction();
        try {
            $oldTid = (int) ($header->tid ?? 0);

            // 1. Hapus jurnal lama di sis_ledger & sis_trans
            if ($oldTid > 0) {
                DB::table('sis_ledger')->where('tid', $oldTid)->delete();
                DB::table('sis_trans')->where('id', $oldTid)->delete();
            }

            // 2. Buat ulang Header Jurnal Transaksi (sis_trans) - CR (Cash Receipt)
            $newTid = DB::table('sis_trans')->insertGetId([
                'user_id'   => $userId,
                'ttype'     => 'CR',
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'tvalue'    => $totalAmount,
                'note'      => $headerNote,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => $userId,
                'ucode'     => $ucode,
            ]);

            // 3. Update Header Pemasukan (sis_expense)
            DB::table('sis_expense')
                ->where('id', $id)
                ->update([
                    'payto_id' => $paytoId,
                    'payto'    => $payto,
                    'tdate'    => $tdate,
                    'debit'    => 0,
                    'credit'   => $totalAmount,
                    'note'     => $headerNote,
                    'mdate'    => now(),
                    'mdate_by' => $userId,
                    'tid'      => $newTid,
                ]);

            // 4. Hapus detail lama & insert ulang detail baru (TANPA kolom school_id)
            DB::table('sis_expense')->where('parent_id', $id)->delete();

            foreach ($validItems as $row) {
                DB::table('sis_expense')->insert([
                    'parent_id'  => $id,
                    'user_id'    => $userId,
                    'payto_id'   => $paytoId,
                    'payto'      => $payto,
                    'ref_no'     => $refNo,
                    'tdate'      => $tdate,
                    'payitem_id' => $row['payitem_id'],
                    'class_id'   => $row['class_id'],
                    'level_id'   => $row['level_id'],
                    'sunit'      => $row['sunit'],
                    'debit'      => 0,
                    'credit'     => $row['amount'],
                    'note'       => $row['note'],
                    'is_posted'  => 'yes',
                    'cdate'      => now(),
                    'mdate'      => now(),
                    'mdate_by'   => $userId,
                    'tid'        => $newTid,
                    'ucode'      => $ucode,
                ]);

                // Posting Jurnal Buku Besar (Kas Debit, Pendapatan Kredit)
                $payitemMaster = DB::table('sis_payitem')->where('id', $row['payitem_id'])->first();
                if ($payitemMaster) {
                    if (!empty($payitemMaster->coa_cash) && $payitemMaster->coa_cash > 0) {
                        DB::table('sis_ledger')->insert([
                            'tdate'      => $tdate,
                            'coa_code'   => $payitemMaster->coa_cash,
                            'ttype'      => 'CR',
                            'ref_no'     => $refNo,
                            'note'       => $row['note'] ?: $payitemMaster->title,
                            'tid'        => $newTid,
                            'is_posted'  => 'yes',
                            'debit'      => $row['amount'],
                            'credit'     => 0,
                            'payitem_id' => $row['payitem_id'],
                        ]);
                    }

                    $creditCoa = !empty($payitemMaster->coa_revenue) && $payitemMaster->coa_revenue > 0
                        ? $payitemMaster->coa_revenue
                        : ($payitemMaster->coa_expense ?? 0);

                    if (!empty($creditCoa) && $creditCoa > 0) {
                        DB::table('sis_ledger')->insert([
                            'tdate'      => $tdate,
                            'coa_code'   => $creditCoa,
                            'ttype'      => 'CR',
                            'ref_no'     => $refNo,
                            'note'       => $row['note'] ?: $payitemMaster->title,
                            'tid'        => $newTid,
                            'is_posted'  => 'yes',
                            'debit'      => 0,
                            'credit'     => $row['amount'],
                            'payitem_id' => $row['payitem_id'],
                        ]);
                    }
                }
            }

            DB::commit();
            session()->forget("unlocked_income_{$id}");

            return redirect()->route('fincom.transincome.index')
                ->with('success', 'Transaksi pemasukan & jurnal berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal memperbarui transaksi: ' . $e->getMessage());
        }
    }

    public function destroy($id)
{
    DB::beginTransaction();
    try {
        // Pastikan yang dihapus adalah header pemasukan (parent_id = 0 & INC)
        $header = DB::table('sis_expense')
            ->where('id', $id)
            ->where('parent_id', 0)
            ->where('ref_no', 'like', '%INC%')
            ->first();

        if (!$header) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Data pemasukan tidak ditemukan!');
        }

        $tid = (int) ($header->tid ?? 0);

        // 1. Hapus jurnal akuntansi hanya jika tid valid (> 0)
        if ($tid > 0) {
            DB::table('sis_ledger')->where('tid', $tid)->delete();
            DB::table('sis_trans')->where('id', $tid)->delete();
        }

        // 2. Hapus rincian & header berdasarkan id/parent_id (lebih aman daripada where('tid'))
        DB::table('sis_expense')->where('parent_id', $id)->delete();
        DB::table('sis_expense')->where('id', $id)->delete();

        DB::commit();
        return redirect()->route('fincom.transincome.index')
            ->with('success', 'Data pemasukan beserta jurnalnya berhasil dihapus permanen!');

    } catch (\Exception $e) {
        DB::rollBack();
        return redirect()->back()->with('error', 'Gagal menghapus data: ' . $e->getMessage());
    }
}

    /**
     * LAPORAN PER KOMPONEN (PEMASUKAN & PENGELUARAN)
     */
    public function listExpenseComponent(Request $request)
    {
        $payitems = DB::table('sis_payitem')
            ->whereIn('payitem_type', ['income', 'expense'])
            ->orderBy('payitem_type', 'asc')
            ->orderBy('title', 'asc')
            ->get();

        $payitemId = (int) $request->get('payitem_id', 0);
        $awal      = $request->get('awal', date('Y-m-01'));
        $akhir     = $request->get('akhir', date('Y-m-d'));

        // Validasi & batasi rentang maksimal 1 tahun (366 hari) SEBELUM query
        if ($awal && $akhir && $awal !== 'all' && $akhir !== 'all') {
            $dateAwal  = Carbon::parse($awal);
            $dateAkhir = Carbon::parse($akhir);

            if ($dateAwal->gt($dateAkhir)) {
                return back()->with('error', "Tanggal 'Dari' tidak boleh lebih besar dari tanggal 'Sampai'.");
            }
            if ($dateAwal->diffInDays($dateAkhir) > 366) {
                $akhir = $dateAwal->copy()->addYear()->format('Y-m-d');
                session()->flash('warning', 'Rentang waktu dibatasi otomatis maksimal 1 tahun.');
            }
        }

        $query = DB::table('sis_expense as e')
            ->join('sis_payitem as p', 'e.payitem_id', '=', 'p.id')
            ->leftJoin('sis_expense as par', 'e.parent_id', '=', 'par.id')
            ->leftJoin('sis_user as u', 'e.mdate_by', '=', 'u.id')          // Kasir di baris detail
            ->leftJoin('sis_user as u_par', 'par.mdate_by', '=', 'u_par.id')  // Kasir di baris header
            ->leftJoin('sis_user as u_own', 'e.user_id', '=', 'u_own.id')     // User ID di baris detail (fallback CI2)
            ->leftJoin('sis_user as u_par_own', 'par.user_id', '=', 'u_par_own.id') // User ID di baris header (fallback CI2)
            ->select(
                'e.*',
                'p.title as component_name',
                'p.payitem_type',
                DB::raw("COALESCE(NULLIF(u.fullname, ''), NULLIF(u_par.fullname, ''), NULLIF(u_own.fullname, ''), NULLIF(u_par_own.fullname, ''), '-') as fullname"),
                'par.payto as parent_payto'
            )
            ->where('e.parent_id', '>', 0)
            ->where('e.is_posted', 'yes');

        if ($awal && $awal !== 'all') {
            $query->where('e.tdate', '>=', $awal . ' 00:00:00');
        }
        if ($akhir && $akhir !== 'all') {
            $query->where('e.tdate', '<=', $akhir . ' 23:59:59');
        }
        if ($payitemId > 0) {
            $query->where('e.payitem_id', $payitemId);
        }

        $results = $query->orderBy('e.tdate', 'asc')
            ->orderBy('e.id', 'asc')
            ->get();

        return view('fincom.transexpense.list_expense', compact('results', 'payitems', 'payitemId', 'awal', 'akhir'));
    }

    /**
     * TAMPILAN PRINT PREVIEW PER KOMPONEN
     */
    public function pListExpenseComponent($payitem_id, $awal, $akhir)
    {
        if ($awal === 'all' || $akhir === 'all' || empty($awal) || empty($akhir)) {
            return back()->with('error', 'Silakan pilih rentang tanggal Dari dan Sampai terlebih dahulu sebelum mencetak.');
        }

        $dateAwal  = Carbon::parse($awal);
        $dateAkhir = Carbon::parse($akhir);

        if ($dateAwal->gt($dateAkhir)) {
            return back()->with('error', "Tanggal 'Dari' tidak boleh lebih besar dari tanggal 'Sampai'.");
        }
        if ($dateAwal->diffInDays($dateAkhir) > 366) {
            return back()->with('error', 'Rentang waktu cetak laporan maksimal 1 tahun (366 hari).');
        }

        $query = DB::table('sis_expense as e')
            ->join('sis_payitem as p', 'e.payitem_id', '=', 'p.id')
            ->leftJoin('sis_expense as par', 'e.parent_id', '=', 'par.id')
            ->leftJoin('sis_user as u', 'e.mdate_by', '=', 'u.id')
            ->leftJoin('sis_user as u_par', 'par.mdate_by', '=', 'u_par.id')
            ->leftJoin('sis_user as u_own', 'e.user_id', '=', 'u_own.id')
            ->leftJoin('sis_user as u_par_own', 'par.user_id', '=', 'u_par_own.id')
            ->select(
                'e.*',
                'p.title as component_name',
                'p.payitem_type',
                DB::raw("COALESCE(NULLIF(u.fullname, ''), NULLIF(u_par.fullname, ''), NULLIF(u_own.fullname, ''), NULLIF(u_par_own.fullname, ''), '-') as fullname"),
                'par.payto as parent_payto'
            )
            ->where('e.parent_id', '>', 0)
            ->where('e.is_posted', 'yes')
            ->where('e.tdate', '>=', $awal . ' 00:00:00')
            ->where('e.tdate', '<=', $akhir . ' 23:59:59');

        $component_name = 'Semua Komponen';
        if ((int) $payitem_id > 0) {
            $query->where('e.payitem_id', (int) $payitem_id);
            $pi = DB::table('sis_payitem')->where('id', (int) $payitem_id)->first();
            if ($pi) {
                $component_name = $pi->title;
            }
        }

        $results    = $query->orderBy('e.tdate', 'asc')->orderBy('e.id', 'asc')->get();
        $page_title = 'Laporan Per Komponen';

        return view('fincom.transexpense.p_list_expense', compact('results', 'awal', 'akhir', 'page_title', 'component_name'));
    }
}