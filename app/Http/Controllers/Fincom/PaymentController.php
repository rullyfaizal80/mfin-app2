<?php

namespace App\Http\Controllers\Fincom;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $month  = $request->input('month', date('m'));
        $year   = $request->input('year', date('Y'));
        $fnis   = $request->input('fnis');
        $userId = empty($fnis) ? null : $request->input('user_id');

        if ($request->ajax()) {
            $query = DB::table('sis_treceivable as tr')
                ->join('sis_user as u', 'tr.user_id', '=', 'u.id')
                ->leftJoin('sis_user as cashier', 'tr.mdate_by', '=', 'cashier.id')
                ->select(
                    'tr.id as item_id',
                    'tr.tdate',
                    'tr.ref_no',
                    'u.fullname as student_name',
                    'cashier.fullname as cashier_name',
                    'tr.note',
                    'tr.tvalue as credit'
                )
                ->where('tr.ttype', 'tuition_payment')
                ->orderBy('tr.tdate', 'desc')
                ->orderBy('tr.id', 'desc');

            if ($userId) $query->where('tr.user_id', $userId);
            if ($month)  $query->whereMonth('tr.tdate', $month);
            if ($year)   $query->whereYear('tr.tdate', $year);

            $payments = $query->paginate(20)->withQueryString();

            return view('fincom.payment._table', compact('payments'));
        }

        return view('fincom.payment.index', [
            'req'      => $request,
            'curMonth' => $month,
            'curYear'  => $year,
            'fnis'     => $fnis,
            'user_id'  => $userId
        ]);
    }

    /**
     * TAMPILAN FORM ENTRI BARU
     */
    public function create()
    {
        $refno = $this->generateNextRefNo();
        return view('fincom.payment.form', compact('refno'));
    }

    /**
     * SIMPAN DATA PEMBAYARAN BARU & GENERATE JURNAL AKUNTANSI
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|min:1',
            'tdate'   => 'required|date',
        ], [
            'user_id.required' => 'Nama Siswa belum dipilih!',
            'user_id.integer'  => 'Pilih nama siswa dari daftar pencarian yang muncul.',
            'user_id.min'      => 'Pilih nama siswa dari daftar pencarian yang muncul.',
        ]);

        $userId    = (int) $request->input('user_id');
        $tdate     = $request->input('tdate');
        $note      = $request->input('note') ?? '';
        $cashierId = $this->getActiveCashierId();

        DB::beginTransaction();
        try {
            // 1. Generate Ref No Pembayaran (PYM) secara aman
            $refNo = $this->generateNextRefNo(true);

            // 2. Insert Header Pembayaran (sis_treceivable)
            $trId = DB::table('sis_treceivable')->insertGetId([
                'user_id'   => $userId,
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'tvalue'    => 0,
                'note'      => $note,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => $cashierId,
                'ttype'     => 'tuition_payment',
                'tid'       => 0,
                'ucode'     => mt_rand(100000, 999999) . date('YmdHis'),
            ]);

            // 3. Insert Detail Pembayaran dari Checkbox Tagihan & Tambahan Manual
            $inputs = $request->all();
            foreach ($inputs as $key => $value) {
                if (str_starts_with($key, 'cheked_')) {
                    $n = str_replace('cheked_', '', $key);
                    
                    $payitemId        = (int) ($inputs["userpayitem_id_$n"] ?? 0);
                    $nominal          = (float) str_replace('.', '', $inputs["tvaluee_$n"] ?? 0);
                    $originalBillDate = $inputs["tdatee_$n"] ?? $tdate; 
                    $itemNote         = $inputs["tnotee_$n"] ?? '';
                    $isCash           = isset($inputs["is_cash_$n"]) ? 'yes' : 'no';
                    
                    if ($payitemId > 0 && $nominal > 0) {
                        DB::table('sis_receivable')->insert([
                            'treceivable_id' => $trId,
                            'user_id'        => $userId,
                            'ref_no'         => $refNo,
                            'tdate'          => $originalBillDate, 
                            'payitem_id'     => $payitemId,
                            'payfor'         => $originalBillDate, 
                            'credit'         => $nominal,
                            'note'           => $itemNote,
                            'cdate'          => now(),
                            'mdate'          => now(),
                            'mdate_by'       => $cashierId,
                            'tstat'          => 'paid',
                            'is_cash'        => $isCash,
                            'tid'            => 0,
                            'debit'          => 0, 
                        ]);

                        // Jika berasal dari tagihan insidentil (occasionally) yang unpaid, tandai paid
                        $unpaidReceivId = (int) ($inputs["unpaid_receiv_id_$n"] ?? 0);
                        if ($unpaidReceivId > 0) {
                            DB::table('sis_receivable')
                                ->where('id', $unpaidReceivId)
                                ->update([
                                    'tstat'    => 'paid',
                                    'mdate'    => now(),
                                    'mdate_by' => $cashierId,
                                ]);
                        }
                    }
                }
            }

            // 4. Hitung total & generate jurnal akuntansi di sis_trans + sis_ledger
            $this->regenerateLedger($trId, $cashierId);

            DB::commit();

            $redirect = redirect()->route('fincom.payment.index')
                ->with('success', 'Pembayaran & Jurnal Akuntansi berhasil disimpan.');

            if ($request->input('action') === 'save_print') {
                $redirect->with('print_receipt_url', route('fincom.payment.reportall', $trId));
            }

            return $redirect;

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * TAMPILAN FORM EDIT (DENGAN PROTEKSI ADMIN)
     */
    public function edit($id)
    {
        // CEK LOCK: Jika session unlock untuk ID ini belum ada, arahkan ke halaman Unlock
        if (!session("unlocked_payment_{$id}")) {
            return redirect()->route('fincom.payment.unlock', $id);
        }

        $payment = DB::table('sis_treceivable')->where('id', $id)->first();
        if (!$payment) abort(404);

        // Ambil data siswa
        $payment->student = DB::table('sis_user as u')
            ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
            ->select('u.fullname', 's.nis')
            ->where('u.id', $payment->user_id)
            ->first();

        return view('fincom.payment.form', compact('payment'));
    }

    /**
     * PROSES UPDATE ATAU DELETE
     */
    public function update(Request $request, $id)
    {
        $action    = $request->input('action');
        $cashierId = $this->getActiveCashierId();

        // 1. LOGIKA HAPUS KESELURUHAN TRANSAKSI
        if ($action === 'delete') {
            DB::beginTransaction();
            try {
                // Cari data header pembayaran untuk mengambil tid (Transaction ID Akuntansi)
                $paymentHeader = DB::table('sis_treceivable')->where('id', $id)->first();
                
                if ($paymentHeader && $paymentHeader->tid > 0) {
                    // Hapus data dari Buku Besar dan Header Transaksi Akuntansi
                    DB::table('sis_ledger')->where('tid', $paymentHeader->tid)->delete();
                    DB::table('sis_trans')->where('id', $paymentHeader->tid)->delete();
                }

                // Hapus data fisik Modul Pembayaran Kasir
                DB::table('sis_receivable')->where('treceivable_id', $id)->delete();
                DB::table('sis_treceivable')->where('id', $id)->delete();
                
                DB::commit();
                session()->forget("unlocked_payment_{$id}"); 
                return redirect('fincom/payment')->with('success', 'Data Transaksi & Jurnal Akuntansi berhasil dihapus sepenuhnya.');
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Gagal menghapus data: ' . $e->getMessage());
            }
        }

        // 2. LOGIKA SIMPAN & SIMPAN + PRINT (Header Transaksi + Sinkronisasi Jurnal)
        if ($action === 'save' || $action === 'save_print') {
            $request->validate(['tdate' => 'required|date']);

            DB::beginTransaction();
            try {
                DB::table('sis_treceivable')
                    ->where('id', $id)
                    ->update([
                        'tdate'    => $request->input('tdate'),
                        'note'     => $request->input('note') ?? '',
                        'mdate'    => now(),
                        'mdate_by' => $cashierId,
                    ]);

                // Regenerate ulang jurnal sis_trans & sis_ledger agar selalu sinkron
                $this->regenerateLedger((int) $id, $cashierId);

                DB::commit();
                session()->forget("unlocked_payment_{$id}"); // Kunci admin ditutup

                $redirect = redirect()->route('fincom.payment.index')
                    ->with('success', 'Perubahan Informasi Pembayaran & Jurnal berhasil disimpan.');

                if ($action === 'save_print') {
                    $redirect->with('print_receipt_url', route('fincom.payment.reportall', $id));
                }

                return $redirect;

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Gagal menyimpan pembaruan: ' . $e->getMessage());
            }
        }

        // 3. LOGIKA TOMBOL PER BARIS (Upd, Del, Retur) + SINKRONISASI JURNAL
        if (str_starts_with($action, 'update_') || str_starts_with($action, 'del_') || str_starts_with($action, 'ret_')) {
            DB::beginTransaction();
            try {
                $parts    = explode('_', $action);
                $cmd      = $parts[0];       // Berisi: 'update', 'del', atau 'ret'
                $detailId = (int) $parts[1]; // Berisi ID dari tabel sis_receivable

                $msg = "";

                if ($cmd === 'update') {
                    $tvalueRaw = $request->input("tvalue_{$detailId}", 0);
                    $tvalue    = (float) str_replace('.', '', $tvalueRaw);
                    $tnote     = $request->input("tnote_{$detailId}", '');

                    DB::table('sis_receivable')
                        ->where('id', $detailId)
                        ->update([
                            'credit'   => $tvalue,
                            'note'     => $tnote,
                            'mdate'    => now(),
                            'mdate_by' => $cashierId
                        ]);
                    $msg = "Item tagihan & jurnal berhasil diperbarui.";

                } elseif ($cmd === 'del') {
                    DB::table('sis_receivable')->where('id', $detailId)->delete();
                    $msg = "Item tagihan & jurnal berhasil dihapus.";

                } elseif ($cmd === 'ret') {
                    DB::table('sis_receivable')
                        ->where('id', $detailId)
                        ->update([
                            'tstat'    => 'retur',
                            'mdate'    => now(),
                            'mdate_by' => $cashierId
                        ]);
                    $msg = "Item tagihan berhasil diretur dan jurnal telah disesuaikan.";
                }

                // Regenerate ulang total & jurnal buku besar
                $this->regenerateLedger((int) $id, $cashierId);

                DB::commit();
                return back()->with('success', $msg);

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Gagal memproses item: ' . $e->getMessage());
            }
        }

        return back();
    }

    /**
     * TAMPILKAN FORM UNLOCK ADMIN
     */
    public function unlock($id)
    {
        $page_title = "Buka Kunci Edit Pembayaran";
        return view('fincom.payment.unlock', compact('id', 'page_title'));
    }

    /**
     * PROSES VALIDASI PASSWORD ADMIN (Grup: Administrator, Level: Kadiv / grade <= 1)
     */
    public function processUnlock(Request $request, $id)
    {
        $request->validate([
            'admin_username' => 'required',
            'admin_password' => 'required',
        ]);

        $admin = DB::table('sis_user as u')
            ->join('sis_usergroup as ug', 'u.id', '=', 'ug.user_id')
            ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
            ->join('sis_userlevel as ul', 'u.id', '=', 'ul.user_id')
            ->join('sis_level as l', 'ul.level_id', '=', 'l.id')
            ->select('u.id', 'u.username', 'u.password', 'u.fullname')
            ->where('u.username', $request->admin_username)
            ->where('g.group_name', 'Administrator')
            ->where('l.grade', '<=', 1)
            ->first();

        if ($admin) {
            $isBcryptMatch = strlen($admin->password) === 60 && \Hash::check($request->admin_password, $admin->password);
            $isMd5Match    = strlen($admin->password) === 32 && md5($request->admin_password) === $admin->password;

            if ($isBcryptMatch || $isMd5Match) {
                session(["unlocked_payment_{$id}" => true]);
                return redirect()->route('fincom.payment.edit', $id);
            }
        }

        return back()->with('error', 'Username/Password salah atau akun bukan Administrator (Kadiv)!');
    }

    /* =========================================================================
       PRIVATE HELPERS (KASIR AKTIF, REF NO, & REGENERATE JURNAL)
       ========================================================================= */

    /**
     * Ambil ID Kasir/User yang Sedang Login (Bukan Hardcode ID 1 / Admin)
     */
    private function getActiveCashierId(): int
    {
        $cashierId = Auth::id()
            ?? session('user_id')
            ?? session('id')
            ?? session('uid');

        if ($cashierId) {
            return (int) $cashierId;
        }

        $sessionName = session('fullname') ?? session('user_name');
        if (!empty($sessionName)) {
            $user = DB::table('sis_user')->where('fullname', $sessionName)->first();
            if ($user) {
                return (int) $user->id;
            }
        }

        return 1;
    }

    /**
     * Generate Nomor Referensi PYM Aman
     */
    private function generateNextRefNo(bool $lock = false): string
    {
        $query = DB::table('sis_treceivable')
            ->where('ref_no', 'like', 'PYM/%')
            ->orderBy('id', 'desc');

        if ($lock) {
            $query->lockForUpdate();
        }

        $lastRecord = $query->first();
        $nextSeqNum = 1;

        if ($lastRecord && !empty($lastRecord->ref_no)) {
            $parts = explode('/', $lastRecord->ref_no);
            $lastStringNumber = end($parts); 
            if (is_numeric($lastStringNumber)) {
                $nextSeqNum = (int) $lastStringNumber + 1;
            }
        }

        $nextSeqFormatted = str_pad($nextSeqNum, 6, '0', STR_PAD_LEFT);
        return "PYM/" . date('Y') . "/" . date('M') . "/" . date('d') . "/" . $nextSeqFormatted;
    }

    /**
     * Regenerate Jurnal sis_trans & sis_ledger agar selalu seimbang saat Simpan / Edit / Retur
     */
    private function regenerateLedger(int $trId, int $cashierId): void
    {
        $header = DB::table('sis_treceivable')->where('id', $trId)->first();
        if (!$header) return;

        // 1. Hapus jurnal lama jika sudah pernah diposting
        if ($header->tid > 0) {
            DB::table('sis_ledger')->where('tid', $header->tid)->delete();
            DB::table('sis_trans')->where('id', $header->tid)->delete();
        }

        // 2. Ambil seluruh item pembayaran aktif (bukan retur)
        $paidItems = DB::table('sis_receivable')
            ->where('treceivable_id', $trId)
            ->where('tstat', '!=', 'retur')
            ->get();

        $totalPaid = (float) $paidItems->sum('credit');

        if ($totalPaid <= 0 || $paidItems->isEmpty()) {
            DB::table('sis_treceivable')->where('id', $trId)->update([
                'tvalue'   => 0,
                'tid'      => 0,
                'mdate'    => now(),
                'mdate_by' => $cashierId,
            ]);
            return;
        }

        // 3. Buat Header Jurnal Transaksi (sis_trans)
        $newTid = DB::table('sis_trans')->insertGetId([
            'user_id'   => $header->user_id,
            'ttype'     => 'CR', // CR = Cash Receipt (Penerimaan Kas)
            'ref_no'    => $header->ref_no,
            'tdate'     => $header->tdate,
            'tvalue'    => $totalPaid,
            'note'      => $header->note ?? '',
            'is_posted' => 'yes',
            'cdate'     => now(),
            'mdate'     => now(),
            'mdate_by'  => $cashierId,
            'ucode'     => mt_rand(100000, 999999) . date('YmdHis'),
        ]);

        // 4. Posting Jurnal Debit & Kredit ke Buku Besar (sis_ledger) per Komponen
        foreach ($paidItems as $item) {
            $nominal = (float) $item->credit;
            if ($nominal <= 0) continue;

            $payitemMaster = DB::table('sis_payitem')->where('id', $item->payitem_id)->first();
            if (!$payitemMaster) continue;

            // JURNAL DEBIT: KAS BERTAMBAH
            if (!empty($payitemMaster->coa_cash) && $payitemMaster->coa_cash > 0) {
                DB::table('sis_ledger')->insert([
                    'tdate'      => $header->tdate,
                    'coa_code'   => $payitemMaster->coa_cash,
                    'ttype'      => 'CR',
                    'ref_no'     => $header->ref_no,
                    'note'       => trim('Penerimaan: ' . $payitemMaster->title . ' ' . ($header->note ?? '')),
                    'tid'        => $newTid,
                    'is_posted'  => 'yes',
                    'debit'      => $nominal,
                    'credit'     => 0,
                    'payitem_id' => $item->payitem_id,
                ]);
            }

            // JURNAL KREDIT: PIUTANG BERKURANG (atau Pendapatan jika tidak melalui piutang)
            $creditCoa = (!empty($payitemMaster->coa_receivable) && $payitemMaster->coa_receivable > 0)
                ? $payitemMaster->coa_receivable
                : ($payitemMaster->coa_revenue ?? 0);

            if (!empty($creditCoa) && $creditCoa > 0) {
                DB::table('sis_ledger')->insert([
                    'tdate'      => $header->tdate,
                    'coa_code'   => $creditCoa,
                    'ttype'      => 'CR',
                    'ref_no'     => $header->ref_no,
                    'note'       => trim('Pelunasan: ' . $payitemMaster->title . ' ' . ($header->note ?? '')),
                    'tid'        => $newTid,
                    'is_posted'  => 'yes',
                    'debit'      => 0,
                    'credit'     => $nominal,
                    'payitem_id' => $item->payitem_id,
                ]);
            }
        }

        // 5. Update Header Pembayaran (sis_treceivable) dengan total & TID baru
        DB::table('sis_treceivable')->where('id', $trId)->update([
            'tvalue'   => $totalPaid,
            'tid'      => $newTid,
            'mdate'    => now(),
            'mdate_by' => $cashierId,
        ]);
    }

    /* =========================================================================
       FUNGSI AJAX
       ========================================================================= */

    public function ajaxGetNis(Request $request)
    {
        $nis = trim($request->input('nis', ''));
        if ($nis === '') {
            return '<strong style="padding:8px 12px; display:block;" class="text-muted">Ketik NIS atau Nama siswa...</strong>';
        }

        // Subquery 1 kelas REGULER terakhir per siswa (mengabaikan kelas Jemputan/Katering)
        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        $users = DB::table('sis_user as u')
            ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu', 'lcu.latest_cu_id', '=', 'cu.id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->select(
                'u.id as user_id',
                'u.fullname',
                's.nis',
                'cl.title as class_title'
            )
            ->where(function ($q) {
                $q->where('u.is_student', 'yes')
                  ->orWhereNotNull('s.id');
            })
            ->where(function ($q) use ($nis) {
                $q->where('s.nis', 'like', "%{$nis}%")
                  ->orWhere('u.fullname', 'like', "%{$nis}%");
            })
            ->orderBy('u.fullname', 'asc')
            ->limit(30)
            ->get();

        if ($users->isEmpty()) {
            return '<strong style="padding:8px 12px; display:block;" class="text-muted">No Data</strong>';
        }

        $html = '';
        foreach ($users as $user) {
            $kelas  = $user->class_title ?: '-';
            $nisStr = $user->nis ?: '-';
            $html .= '<div class="res-fnis-item" data-user_id="'.$user->user_id.'" data-user_name="'.e($user->fullname).'" data-user_nis="'.e($nisStr).'">';
            $html .= sprintf("%s - %s - %s", e($user->fullname), e($kelas), e($nisStr));
            $html .= '</div>';
        }

        return $html;
    }

    public function ajaxGetUserPayId($idj)
    {
        if ($idj <= 0) return '';

        $payitems = DB::table('sis_receivable as a')
            ->join('sis_treceivable as b', 'a.treceivable_id', '=', 'b.id')
            ->join('sis_userpayitem as c', 'a.payitem_id', '=', 'c.id')
            ->join('sis_payitem as d', 'c.payitem_id', '=', 'd.id')
            ->where('a.user_id', $idj)
            ->where('b.ttype', 'tuition')
            ->where('a.tstat', 'unpaid')
            ->where('c.pay_repeat', 'occasionally')
            ->where('d.payitem_type', 'tuition')
            ->where('d.title', 'not like', '%tabungan%')
            ->select('c.id as userpayitem_id', 'd.title', 'a.note')
            ->get();

        $html = '<option value="0" id="pilih">-- Pilih Jenis Pembayaran --</option>';
        foreach ($payitems as $item) {
            $noteSuffix = $item->note ? ' - ' . e($item->note) : '';
            $html .= '<option value="'.$item->userpayitem_id.'">'.e($item->title).$noteSuffix.'</option>';
        }

        return $html;
    }

    public function ajaxGetUserPayment($uid, $id)
    {
        $row = DB::table('sis_receivable as a')
            ->join('sis_userpayitem as b', 'a.payitem_id', '=', 'b.id')
            ->join('sis_payitem as p', 'b.payitem_id', '=', 'p.id')
            ->join('sis_treceivable as tr', 'a.treceivable_id', '=', 'tr.id')
            ->where('a.user_id', $uid)
            ->where('b.id', $id)
            ->where('b.user_id', $uid)
            ->where('tr.ttype', 'tuition')
            ->where('p.payitem_type', 'tuition')
            ->select('a.*', 'b.pay_repeat', 'b.payitem_id as master_payitem_id', 'p.title')
            ->first();

        return response()->json($row ?: []);
    }

    public function ajaxListPayment($iduser)
    {
        // 1. Load setting tagihan siswa ke memori (Menghindari Full Table Scan akibat tidak ada index)
        $userPayItems = DB::table('sis_userpayitem')
            ->where('user_id', $iduser)
            ->get()
            ->keyBy('payitem_id');

        // 2. Ambil referensi master nama tagihan (khusus 'tuition', kecualikan 'saving' / TABUNGAN)
        $payItemsMaster = DB::table('sis_payitem')
            ->where('payitem_type', 'tuition')
            ->get()
            ->keyBy('id');

        // 3. Query Agregasi Murni (Hanya query ke 1 tabel yang punya Index)
        $receivables = DB::table('sis_receivable')
            ->select('payitem_id', 'tdate', DB::raw('MAX(note) as anote'), DB::raw('(SUM(debit) - SUM(credit)) as tot'))
            ->where('user_id', $iduser)
            ->where('tstat', '!=', 'retur') 
            ->groupBy('payitem_id', 'tdate')
            ->having('tot', '>', 0)
            ->orderBy('tdate', 'asc')
            ->get();

        $html = '<table class="table table-sm table-bordered mt-2 align-middle">';
        $html .= '<thead class="table-light"><tr>
                    <th>Jenis Piutang</th>
                    <th width="150">Nilai Tagihan</th>
                    <th width="120" style="white-space: nowrap;">Tanggal Piutang</th>
                    <th width="80" class="text-center" style="white-space: nowrap;">Tunai</th>
                    <th>Note</th>
                  </tr></thead><tbody>';

        $a = 0;
        foreach ($receivables as $l) {
            // Filter 1: Abaikan jika bukan tagihan sekolah (misal: TABUNGAN / payitem_type = 'saving')
            $payItem = $payItemsMaster->get($l->payitem_id);
            if (!$payItem || stripos($payItem->title, 'tabungan') !== false) {
                continue;
            }

            // Filter 2: Abaikan jika pay_repeat = occasionally
            $up = $userPayItems->get($l->payitem_id);
            if ($up && $up->pay_repeat == 'occasionally') {
                continue; 
            }

            $title = $payItem->title;
            $tgl = date('d M Y', strtotime($l->tdate));
            
            $html .= "<tr>";
            $html .= "<td>
                        <div class='form-check'>
                            <input class='form-check-input list-box' type='checkbox' name='cheked_{$a}' id='cheked_{$a}' value='check' no='{$a}'>
                            <label class='form-check-label'>{$title}</label>
                        </div>
                        <input type='hidden' name='userpayitem_id_{$a}' value='{$l->payitem_id}'>
                      </td>";
            $html .= "<td>
                        <input type='text' name='tvaluee_{$a}' id='tvaluee_{$a}' class='form-control form-control-sm text-end listvalue' value='".number_format($l->tot, 0, ',', '.')."' no='{$a}'>
                        <input type='hidden' id='payvalue_{$a}' value='{$l->tot}'>
                      </td>";
            $html .= "<td class='text-center' style='white-space: nowrap;'>{$tgl}<input type='hidden' name='tdatee_{$a}' value='{$l->tdate}'></td>";
            $html .= "<td class='text-center'><input type='checkbox' name='is_cash_{$a}' value='yes' checked></td>";
            $html .= "<td><input type='text' name='tnotee_{$a}' class='form-control form-control-sm' value='{$l->anote}'></td>";
            $html .= "</tr>";
            $a++;
        }
        
        $html .= '</tbody></table>';
        $html .= "<input type='hidden' name='value_row' id='value_row' value='{$a}'>";

        if ($a == 0) return "<div class='alert alert-success text-center'>Tidak ada tagihan (Lunas)</div>";

        return $html;
    }

    public function ajaxListPaymentEdit($trxId)
    {
        // 1. Ambil rincian tagihan dari database
        $list = DB::table('sis_receivable as a')
            ->join('sis_userpayitem as b', function($join) {
                $join->on('a.user_id', '=', 'b.user_id')
                     ->on('a.payitem_id', '=', 'b.payitem_id');
            })
            ->join('sis_payitem as c', 'b.payitem_id', '=', 'c.id')
            ->select('a.*', 'b.pay_repeat', 'c.title')
            ->where('a.treceivable_id', $trxId)
            ->get();

        // 2. Bangun Header Tabel
        $html = '<table class="table table-sm table-bordered mt-2 align-middle">';
        $html .= '<thead class="table-light"><tr>
                    <th>Jenis Piutang</th>
                    <th width="150">Nilai</th>
                    <th width="120" style="white-space: nowrap;">Tanggal Piutang</th>
                    <th>Note</th>
                    <th width="160" class="text-center">Aksi</th>
                  </tr></thead><tbody>';

        // 3. Bangun Isi Tabel (Looping Data)
        if ($list->isEmpty()) {
            $html .= '<tr><td colspan="5" class="text-center text-muted py-3">Tidak ada rincian tagihan.</td></tr>';
        } else {
            foreach ($list as $l) {
                $isRetur = ($l->tstat === 'retur');
                $bgClass = $isRetur ? 'bg-light text-muted' : '';
                $tgl = date('d M Y', strtotime($l->tdate));
                $creditFormat = number_format($l->credit, 0, ',', '.');
                
                $html .= "<tr class='{$bgClass}'>";
                
                // Kolom Jenis Piutang
                $html .= "<td>{$l->title}<input type='hidden' name='payitem_id_{$l->id}' value='{$l->payitem_id}'></td>";
                
                if ($isRetur) {
                    $html .= "<td><input type='text' class='form-control form-control-sm text-end' value='{$creditFormat}' disabled></td>";
                    $html .= "<td class='text-center' style='white-space: nowrap;'>{$tgl}</td>";
                    $html .= "<td><input type='text' class='form-control form-control-sm' value='{$l->note}' disabled></td>";
                    $html .= "<td class='text-center fw-bold text-danger' style='font-size: 12px;'>-- RETUR --</td>";
                } else {
                    $html .= "<td>
                                <input type='text' name='tvalue_{$l->id}' class='form-control form-control-sm text-end' value='{$creditFormat}'>
                              </td>";
                    $html .= "<td class='text-center' style='white-space: nowrap;'>
                                {$tgl}<input type='hidden' name='date_{$l->id}' value='{$l->tdate}'>
                              </td>";
                    $html .= "<td>
                                <input type='text' name='tnote_{$l->id}' class='form-control form-control-sm' value='{$l->note}'>
                              </td>";
                    $html .= "<td class='text-center'>
                                <div class='btn-group btn-group-sm'>
                                    <button type='submit' name='action' value='update_{$l->id}' class='btn btn-outline-primary' title='Update'>Upd</button>
                                    <button type='submit' name='action' value='del_{$l->id}' class='btn btn-outline-danger' title='Delete' onclick=\"return confirm('Hapus item ini?')\">Del</button>
                                    <button type='submit' name='action' value='ret_{$l->id}' class='btn btn-outline-warning' title='Retur' onclick=\"return confirm('Retur item ini?')\">Retur</button>
                                </div>
                              </td>";
                }
                
                $html .= "</tr>";
            }
        }
        
        $html .= '</tbody></table>';

        return $html;
    }

    /**
     * CETAK BUKTI PEMBAYARAN (STRUK)
     */
    public function reportall($id)
    {
        // 1. Ambil Data Header Transaksi
        $payment = DB::table('sis_treceivable as tr')
            ->join('sis_user as u', 'tr.user_id', '=', 'u.id')
            ->leftJoin('sis_user as c', 'tr.mdate_by', '=', 'c.id')
            ->leftJoin('sis_v_classuser as vc', 'tr.user_id', '=', 'vc.user_id')
            ->select('tr.*', 'u.fullname', 'vc.class_title as kelas', 'c.fullname as cashier')
            ->where('tr.id', $id)
            ->first();

        if (!$payment) abort(404, 'Data Pembayaran tidak ditemukan.');

        // 2. Ambil Item yang Dibayar (tstat = 'paid')
        $items = DB::table('sis_receivable as a')
            ->join('sis_payitem as p', 'a.payitem_id', '=', 'p.id')
            ->leftJoin('sis_userpayitem as up', function($join) {
                $join->on('a.payitem_id', '=', 'up.payitem_id')
                     ->on('a.user_id', '=', 'up.user_id');
            })
            ->select('a.*', 'p.title', 'up.pay_repeat')
            ->where('a.treceivable_id', $id)
            ->where('a.tstat', 'paid')
            ->get();

        // 3. Ambil Item Retur (jika ada)
        $returs = DB::table('sis_receivable as a')
            ->join('sis_payitem as p', 'a.payitem_id', '=', 'p.id')
            ->leftJoin('sis_userpayitem as up', function($join) {
                $join->on('a.payitem_id', '=', 'up.payitem_id')
                     ->on('a.user_id', '=', 'up.user_id');
            })
            ->select('a.*', 'p.title', 'up.pay_repeat')
            ->where('a.treceivable_id', $id)
            ->where('a.tstat', 'retur')
            ->get();

        return view('fincom.payment.reportall', compact('payment', 'items', 'returs'));
    }

    /**
     * LAPORAN REKAP PEMBAYARAN TAHUNAN (12 BULAN)
     */
    public function recapYear($userId, $year = null)
    {
        if (!$year) $year = date('Y');

        // 1. Ambil Data Siswa beserta Kelas & Grupnya
        $student = DB::table('sis_user as u')
            ->leftJoin('sis_class_user as cu', 'u.id', '=', 'cu.user_id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->leftJoin('sis_cgroup as cg', 'cl.cgroup_id', '=', 'cg.id')
            ->leftJoin('sis_csubject as cs', 'cl.csubject_id', '=', 'cs.id')
            ->select('u.fullname', 'cl.title as kelas', 'cg.title as tgroup', 'cs.title as tsubject')
            ->where('u.id', $userId)
            ->first();

        if (!$student) abort(404, 'Data Siswa tidak ditemukan.');

        // 2. Query Agregasi Bulanan
        $rcvs = DB::table('sis_receivable')
            ->join('sis_payitem as p', 'p.id', '=', 'sis_receivable.payitem_id')
            ->select(
                'p.id as payitem_id',
                'p.title',
                DB::raw('MONTH(sis_receivable.tdate) as mon'),
                DB::raw('SUM(sis_receivable.credit) as payment')
            )
            ->where('sis_receivable.user_id', $userId)
            ->where('sis_receivable.credit', '>', 0)
            ->where('p.payitem_type', 'tuition')
            ->whereYear('sis_receivable.tdate', $year)
            ->where('sis_receivable.tstat', '!=', 'retur')
            ->groupBy('p.id', 'p.title', DB::raw('MONTH(sis_receivable.tdate)'))
            ->orderBy('sis_receivable.tdate', 'asc')
            ->get();

        // 3. Transformasi ke format Array 12 Bulan
        $lrcv = [];
        foreach ($rcvs as $rcv) {
            if (!isset($lrcv[$rcv->payitem_id])) {
                $lrcv[$rcv->payitem_id] = [
                    'title' => $rcv->title,
                    'mons'  => array_fill(1, 12, 0) 
                ];
            }
            $lrcv[$rcv->payitem_id]['mons'][(int)$rcv->mon] += $rcv->payment;
        }

        $page_title = "Rekap Pembayaran Siswa Tahunan";

        return view('fincom.payment.recapyear', compact('student', 'year', 'lrcv', 'page_title'));
    }

    /**
     * TAMPILAN FILTER & DATA REKAP PEMBAYARAN PER KOMPONEN (FAST AJAX + INDEXED QUERY)
     */
    public function recapItem(Request $request)
    {
        $month    = $request->input('month', date('m'));
        $year = $request->input('year');
if (empty($year) || $year === 'all') {
    $year = date('Y');
}
        $fpayitem = $request->input('fpayitem', '0');

        if ($request->ajax()) {
            $query = $this->buildRecapItemQuery($month, $year, $fpayitem);

            // Hitung grand total tanpa join tabel kelas agar sangat cepat
            $totalQuery = DB::table('sis_receivable as r')
                ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
                ->where('r.credit', '>', 0)
                ->where('r.tstat', '!=', 'retur')
                ->where('p.payitem_user', 'student');

            $this->applyDateRangeFilter($totalQuery, 'r.tdate', $month, $year);
            if ($fpayitem != '0' && $fpayitem !== '') {
                $totalQuery->where('r.payitem_id', $fpayitem);
            }
            $grandTotal = $totalQuery->sum('r.credit');

            $reports = $query->orderBy('cl.title', 'asc')
                             ->orderBy('u.fullname', 'asc')
                             ->paginate(20)
                             ->withQueryString();

            return view('fincom.payment._recapitem_table', compact('reports', 'grandTotal'));
        }

        $payitems = DB::table('sis_payitem')
            ->select('id', 'title')
            ->where('payitem_user', 'student')
            ->orderBy('id', 'asc')
            ->get();

        $page_title = "Rekap Pembayaran per Komponen";

        return view('fincom.payment.recapitem', compact(
            'month', 'year', 'fpayitem', 'payitems', 'page_title'
        ));
    }

    /**
     * PRIVATE HELPER: Query Cepat Rekap Per Komponen (Kompatibel Data Historis CI2 & Laravel)
     */
    private function buildRecapItemQuery($month, $year, $fpayitem)
    {
        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        $query = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu', 'lcu.latest_cu_id', '=', 'cu.id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->select(
                'r.id',
                'r.ref_no',
                'r.note',
                'p.title as payitem',
                'u.fullname',
                'r.tdate',
                'r.credit as payment',
                'cl.title as class_title'
            )
            ->where('r.credit', '>', 0)
            ->where('r.tstat', '!=', 'retur')
            ->where('p.payitem_user', 'student');

        $this->applyDateRangeFilter($query, 'r.tdate', $month, $year);

        if ($fpayitem != '0' && $fpayitem !== '') {
            $query->where('r.payitem_id', $fpayitem);
        }

        return $query;
    }

    /**
     * CETAK LAPORAN REKAP PEMBAYARAN PER KOMPONEN (SEMUA DATA TANPA PAGINATION)
     */
    public function printRecapItem(Request $request)
    {
        $month    = $request->input('month', date('m'));
        $year = $request->input('year');
if (empty($year) || $year === 'all') {
    $year = date('Y');
}
        $fpayitem = $request->input('fpayitem', '0');

        $reports = $this->buildRecapItemQuery($month, $year, $fpayitem)
            ->orderBy('cl.title', 'asc')
            ->orderBy('u.fullname', 'asc')
            ->get();

        $grandTotal = $reports->sum('payment');
        $page_title = "Rekap Pembayaran per Komponen";

        return view('fincom.payment.print_recapitem', compact(
            'month', 'year', 'fpayitem', 'page_title', 'reports', 'grandTotal'
        ));
    }

    /**
     * PRIVATE HELPER: Filter Rentang Tanggal Ramah Index MySQL
     */
    private function applyDateRangeFilter($query, string $column, $month, $year): void
    {
        if (!empty($year) && !empty($month)) {
            $start = sprintf('%04d-%02d-01', (int) $year, (int) $month);
            $end   = date('Y-m-t', strtotime($start));
            $query->whereBetween($column, [$start, $end]);
        } elseif (!empty($year)) {
            $query->whereBetween($column, [sprintf('%04d-01-01', (int) $year), sprintf('%04d-12-31', (int) $year)]);
        } elseif (!empty($month)) {
            $query->whereMonth($column, $month);
        }
    }

    /**
     * TAMPILAN FILTER LAPORAN PEMBAYARAN PER SISWA (AUTO FILTER + AJAX)
     */
    public function report(Request $request)
    {
        $year   = $request->input('year', date('Y'));
        $fnis   = $request->input('fnis');
        $userId = empty($fnis) ? null : $request->input('user_id');

        if ($request->ajax()) {
            $query = DB::table('sis_treceivable as tr')
                ->join('sis_user as u', 'tr.user_id', '=', 'u.id')
                ->select('tr.user_id', 'u.fullname', DB::raw('SUM(tr.tvalue) as total'))
                ->where('tr.ttype', 'like', '%tuition%')
                ->where('tr.is_posted', 'yes')
                ->whereYear('tr.tdate', $year)
                ->groupBy('tr.user_id', 'u.fullname');

            if ($userId) {
                $query->where('tr.user_id', $userId);
            }

            $students = $query->orderBy('u.fullname', 'asc')
                ->paginate(20)
                ->withQueryString();

            return view('fincom.payment._report_table', compact('students', 'year'));
        }

        $page_title = "Rekap Pembayaran Per Siswa";

        return view('fincom.payment.report', compact('year', 'userId', 'fnis', 'page_title'));
    }

    /**
     * DAFTAR PEMBAYARAN RINCI SISWA PER TAHUN
     */
    public function listYear($userId, $year = null)
    {
        if (!$year) $year = date('Y');

        $student = DB::table('sis_user as u')
            ->leftJoin('sis_class_user as cu', 'u.id', '=', 'cu.user_id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->leftJoin('sis_cgroup as cg', 'cl.cgroup_id', '=', 'cg.id')
            ->leftJoin('sis_csubject as cs', 'cl.csubject_id', '=', 'cs.id')
            ->select('u.fullname', 'cl.title as kelas', 'cg.title as tgroup', 'cs.title as tsubject')
            ->where('u.id', $userId)
            ->first();

        if (!$student) abort(404, 'Data Siswa tidak ditemukan.');

        $rcvs = DB::table('sis_receivable as r')
            ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
            ->select(
                'p.title',
                'r.tdate',
                'r.ref_no',
                'r.credit as payment'
            )
            ->where('r.user_id', $userId)
            ->where('r.credit', '>', 0)
            ->where('p.payitem_type', 'tuition')
            ->whereYear('r.tdate', $year)
            ->where('r.tstat', '!=', 'retur')
            ->orderBy('r.tdate', 'asc')
            ->get();

        $page_title = "Rekap Pembayaran Siswa Tahunan";

        return view('fincom.payment.listyear', compact('student', 'year', 'rcvs', 'page_title'));
    }

    /**
     * TAMPILAN FILTER & DATA REKAP PIUTANG PER KOMPONEN (SUPER CEPAT + AJAX)
     */
    public function recapRec(Request $request)
    {
        $year     = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', 'all');
        $isFilter = $request->has('filter') || $request->ajax();

        if ($request->ajax()) {
            $baseQuery = $this->buildRecapRecQuery($year, $fpayitem);

            // Hitung Grand Total langsung dari subquery agregasi tanpa join nama siswa & kelas
            $grandTotal = DB::query()
                ->fromSub($this->buildRecapRecAggregateSub($year, $fpayitem), 'agg')
                ->sum('payment');

            $receivables = $baseQuery
                ->orderBy('u.fullname', 'asc')
                ->orderBy('p.id', 'asc')
                ->paginate(20)
                ->withQueryString();

            return view('fincom.payment._recaprec_table', compact('receivables', 'grandTotal'));
        }

        $payitems = DB::table('sis_payitem')
            ->select('id', 'title')
            ->where('payitem_user', 'student')
            ->orderBy('id', 'asc')
            ->get();

        $receivables = collect();
        $grandTotal  = 0;
        $page_title  = "Rekap Piutang Per Komponen";

        return view('fincom.payment.recaprec', compact(
            'year', 'fpayitem', 'payitems', 'page_title', 'receivables', 'grandTotal', 'isFilter'
        ));
    }

    /**
     * FUNGSI CETAK LAPORAN REKAP PIUTANG (FORMAT A4) (DIOPTIMASI)
     */
    public function printRecapRec(Request $request)
    {
        $year     = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', 'all');

        $receivables = $this->buildRecapRecQuery($year, $fpayitem)
            ->orderBy('u.fullname', 'asc')
            ->orderBy('p.id', 'asc')
            ->get();

        $grandTotal = $receivables->sum('payment');

        $payitemName = "Semua Komponen";
        if ($fpayitem !== 'all') {
            $pitem = DB::table('sis_payitem')->where('id', $fpayitem)->first();
            if ($pitem) $payitemName = $pitem->title;
        }

        $page_title = "Rekap Piutang Per Komponen";

        return view('fincom.payment.p_recaprec', compact(
            'year', 'payitemName', 'page_title', 'receivables', 'grandTotal'
        ));
    }

    /**
     * PRIVATE HELPER 1: Subquery Agregasi Murni di sis_receivable (Ramah Index & Tanpa Duplikasi Join)
     */
    private function buildRecapRecAggregateSub($year, $fpayitem)
    {
        $startDate = sprintf('%04d-01-01', (int) $year);
        $endDate   = sprintf('%04d-12-31', (int) $year);

        $agg = DB::table('sis_receivable as r')
            ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
            ->select(
                'r.user_id',
                'r.payitem_id',
                DB::raw('MAX(r.ref_no) as ref_no'),
                DB::raw('MAX(r.note) as note'),
                DB::raw('MAX(r.tdate) as tdate'),
                DB::raw('(COALESCE(SUM(r.debit), 0) - COALESCE(SUM(r.credit), 0)) as payment')
            )
            ->whereBetween('r.tdate', [$startDate, $endDate])
            ->where('p.payitem_user', 'student')
            ->where(function ($q) {
                $q->whereNull('r.tstat')
                  ->orWhere('r.tstat', '!=', 'retur');
            });

        if ($fpayitem !== 'all' && $fpayitem !== '' && $fpayitem != '0') {
            $agg->where('r.payitem_id', $fpayitem);
        }

        return $agg->groupBy('r.payitem_id', 'r.user_id')
                   ->havingRaw('(COALESCE(SUM(r.debit), 0) - COALESCE(SUM(r.credit), 0)) > 0');
    }

    /**
     * PRIVATE HELPER 2: Gabungkan Hasil Agregasi dengan Nama Siswa, Komponen, & Kelas Reguler Terakhir
     */
    private function buildRecapRecQuery($year, $fpayitem)
    {
        $aggSub = $this->buildRecapRecAggregateSub($year, $fpayitem);

        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        return DB::query()
            ->fromSub($aggSub, 'rec')
            ->join('sis_user as u', 'u.id', '=', 'rec.user_id')
            ->join('sis_payitem as p', 'p.id', '=', 'rec.payitem_id')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('rec.user_id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu', 'lcu.latest_cu_id', '=', 'cu.id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->select(
                'u.fullname',
                'p.title as komponen',
                'rec.user_id',
                'rec.payitem_id',
                'cl.title as class',
                'rec.ref_no',
                'rec.note',
                'rec.tdate',
                'rec.payment'
            );
    }

   /**
     * MODUL JEMPUTAN
     */
    public function jemputan(Request $request)
    {
        $classId   = DB::table('sis_option')->where('option_name', 'jemputan_class_id')->value('option_value');
        $payitemId = DB::table('sis_option')->where('option_name', 'jemputan_payitem_id')->value('option_value');

        if (!$classId || !$payitemId) {
            return back()->with('error', 'Set jemputan_class_id dan jemputan_payitem_id di tabel sis_option terlebih dahulu.');
        }

        if ($request->isMethod('post')) {
            DB::beginTransaction();
            try {
                if ($request->has('save')) {
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['jemp_def' => $nominal]);
                    }
                    $msg = 'Default Jemputan berhasil disimpan.';
                } elseif ($request->has('calc')) {
                    $percent = (float) $request->input('percent', 100);
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                        $act = round($nominal * ($percent / 100));
                        DB::table('sis_class_user')->where('id', $cuId)->update(['jemp_act' => $act]);
                    }
                    $msg = 'Nilai Aktual Jemputan berhasil dihitung.';
                } elseif ($request->has('sync')) {
                    $acts  = $request->input('act', []);
                    $users = $request->input('user', []);
                    foreach ($acts as $cuId => $val) {
                        if (isset($users[$cuId])) {
                            $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                            DB::table('sis_userpayitem')
                                ->where('user_id', $users[$cuId])
                                ->where('payitem_id', $payitemId)
                                ->update(['payvalue' => $nominal]);
                        }
                    }
                    $msg = 'Sinkronisasi Jemputan ke Komponen Tagihan berhasil.';
                }

                DB::commit();
                return redirect()->route('fincom.payment.jemputan')->with('success', $msg ?? 'Proses berhasil.');

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
            }
        }

        // Ambil 1 kelas REGULER terakhir per siswa (anti duplikat & tidak tertimpa kelas JEMPUTAN)
        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        $jemps = DB::table('sis_class_user as cu')
            ->join('sis_user as u', 'cu.user_id', '=', 'u.id')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu_reg', 'lcu.latest_cu_id', '=', 'cu_reg.id')
            ->leftJoin('sis_class_list as cl_reg', 'cu_reg.class_list_id', '=', 'cl_reg.id')
            ->select(
                'u.fullname',
                'cu.user_id',
                'cu.jemp_def',
                'cu.jemp_act',
                'cu.updated',
                'cu.id as classuser_id',
                'cl_reg.title as class_title'
            )
            ->where('cu.class_list_id', $classId)
            ->orderBy('cl_reg.title', 'asc')
            ->orderBy('u.fullname', 'asc')
            ->get();

        return view('fincom.payment.jemputan', compact('jemps'));
    }

    /**
     * MODUL KATERING
     */
    public function catering(Request $request)
    {
        $classId   = DB::table('sis_option')->where('option_name', 'catering_class_id')->value('option_value');
        $payitemId = DB::table('sis_option')->where('option_name', 'catering_payitem_id')->value('option_value');

        if (!$classId || !$payitemId) {
            return back()->with('error', 'Set catering_class_id dan catering_payitem_id di tabel sis_option terlebih dahulu.');
        }

        if ($request->isMethod('post')) {
            DB::beginTransaction();
            try {
                if ($request->has('save')) {
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['cat_def' => $nominal]);
                    }
                    $msg = 'Default Katering (Harian) berhasil disimpan.';
                } elseif ($request->has('calc')) {
                    $days = (float) $request->input('days', 20);
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                        $act = round($nominal * $days);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['cat_act' => $act]);
                    }
                    $msg = 'Nilai Aktual Katering berhasil dihitung.';
                } elseif ($request->has('sync')) {
                    $acts  = $request->input('act', []);
                    $users = $request->input('user', []);
                    foreach ($acts as $cuId => $val) {
                        if (isset($users[$cuId])) {
                            $nominal = (float) preg_replace('/[^0-9]/', '', $val);
                            DB::table('sis_userpayitem')
                                ->where('user_id', $users[$cuId])
                                ->where('payitem_id', $payitemId)
                                ->update(['payvalue' => $nominal]);
                        }
                    }
                    $msg = 'Sinkronisasi Katering ke Komponen Tagihan berhasil.';
                }

                DB::commit();
                return redirect()->route('fincom.payment.catering')->with('success', $msg ?? 'Proses berhasil.');

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
            }
        }

        // Ambil 1 kelas REGULER terakhir per siswa (anti duplikat & tidak tertimpa kelas CATERING)
        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        $caterings = DB::table('sis_class_user as cu')
            ->join('sis_user as u', 'cu.user_id', '=', 'u.id')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu_reg', 'lcu.latest_cu_id', '=', 'cu_reg.id')
            ->leftJoin('sis_class_list as cl_reg', 'cu_reg.class_list_id', '=', 'cl_reg.id')
            ->select(
                'u.fullname',
                'cu.user_id',
                'cu.cat_def',
                'cu.cat_act',
                'cu.updated',
                'cu.id as classuser_id',
                'cl_reg.title as class_title'
            )
            ->where('cu.class_list_id', $classId)
            ->orderBy('cl_reg.title', 'asc')
            ->orderBy('u.fullname', 'asc')
            ->get();

        return view('fincom.payment.catering', compact('caterings'));
    }

}