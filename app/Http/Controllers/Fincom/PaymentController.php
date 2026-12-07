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
        $userId = $request->input('user_id'); 
        $fnis   = $request->input('fnis');    

        $query = DB::table('sis_treceivable as tr')
            ->join('sis_receivable as r', 'tr.id', '=', 'r.treceivable_id') 
            ->join('sis_user as u', 'r.user_id', '=', 'u.id') 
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
            ->where('tr.ref_no', 'like', 'PYM%')
            ->groupBy('tr.id', 'tr.tdate', 'tr.ref_no', 'u.fullname', 'cashier.fullname', 'tr.note', 'tr.tvalue')
            ->orderBy('tr.tdate', 'desc')
            ->orderBy('tr.id', 'desc');

        if ($userId) $query->where('r.user_id', $userId);
        if ($month) $query->whereMonth('tr.tdate', $month);
        if ($year) $query->whereYear('tr.tdate', $year);

        $payments = $query->paginate(20)->withQueryString();

        return view('fincom.payment.index', [
            'req'      => $request,
            'payments' => $payments,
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
        // Preview Generate Ref No untuk tampilan (akan digenerate ulang saat disave agar tidak bentrok)
        $lastRecord = DB::table('sis_treceivable')
            ->where('ref_no', 'like', 'PYM/%')
            ->orderBy('id', 'desc')
            ->first();
        
        $nextSeqNum = 1;
        if ($lastRecord && !empty($lastRecord->ref_no)) {
            $parts = explode('/', $lastRecord->ref_no);
            $lastStringNumber = end($parts); 
            if (is_numeric($lastStringNumber)) {
                $nextSeqNum = (int) $lastStringNumber + 1;
            }
        }

        $nextSeqFormatted = str_pad($nextSeqNum, 6, '0', STR_PAD_LEFT);
        $refno = "PYM/" . date('Y') . "/" . date('M') . "/" . date('d') . "/" . $nextSeqFormatted;
        
        return view('fincom.payment.form', compact('refno'));
    }

    /**
     * SIMPAN DATA PEMBAYARAN BARU & GENERATE JURNAL AKUNTANSI
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'tdate'   => 'required|date',
        ], [
            'user_id.required' => 'Nama Siswa belum dipilih!',
            'user_id.integer'  => 'Pilih nama siswa dari daftar pencarian yang muncul.',
        ]);

        $userId = $request->input('user_id');
        $tdate = $request->input('tdate');
        $payvalue = (float) str_replace('.', '', $request->input('payvalue', 0));
        $note = $request->input('note') ?? '';

        DB::beginTransaction();
        try {
            // 1. Generate Ref No Pembayaran (PYM)
            $lastRecord = DB::table('sis_treceivable')
                ->where('ref_no', 'like', 'PYM/%')
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();

            $nextSeqNum = 1;
            if ($lastRecord && !empty($lastRecord->ref_no)) {
                $parts = explode('/', $lastRecord->ref_no);
                $lastStringNumber = end($parts); 
                if (is_numeric($lastStringNumber)) {
                    $nextSeqNum = (int) $lastStringNumber + 1;
                }
            }

            $nextSeqFormatted = str_pad($nextSeqNum, 6, '0', STR_PAD_LEFT);
            $refNo = "PYM/" . date('Y') . "/" . date('M') . "/" . date('d') . "/" . $nextSeqFormatted;

            // 2. MENGGANTIKAN LIBPAYITEM: Buat Header Jurnal Transaksi di sis_trans
            $tid = DB::table('sis_trans')->insertGetId([
                'user_id'   => $userId,
                'ttype'     => 'CR', // CR = Cash Receipt (Penerimaan Kas)
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'tvalue'    => $payvalue,
                'note'      => $note,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => Auth::id() ?? 1,
                'ucode'     => mt_rand(100000, 999999) . date('YmdHis'),
            ]);

            // 3. Insert Header Pembayaran (sis_treceivable) dengan mengaitkan $tid
            $trId = DB::table('sis_treceivable')->insertGetId([
                'user_id'   => $userId,
                'ref_no'    => $refNo,
                'tdate'     => $tdate,
                'tvalue'    => $payvalue,
                'note'      => $note,
                'is_posted' => 'yes',
                'cdate'     => now(),
                'mdate'     => now(),
                'mdate_by'  => Auth::id() ?? 1,
                'ttype'     => 'tuition_payment',
                'tid'       => $tid, // TID terisi sesuai data sis_trans
                'ucode'     => mt_rand(100000, 999999) . date('YmdHis'),
            ]);

            // 4. Insert Detail Pembayaran & Jurnal Buku Besar (sis_ledger)
            $inputs = $request->all();
            foreach ($inputs as $key => $value) {
                if (str_starts_with($key, 'cheked_')) {
                    $n = str_replace('cheked_', '', $key);
                    
                    $payitemId = $inputs["userpayitem_id_$n"] ?? 0;
                    $nominal = (float) str_replace('.', '', $inputs["tvaluee_$n"] ?? 0);
                    $originalBillDate = $inputs["tdatee_$n"] ?? $tdate; 
                    
                    if ($nominal > 0) {
                        // A. Masukkan ke rincian tagihan lunas (sis_receivable)
                        DB::table('sis_receivable')->insert([
                            'treceivable_id' => $trId,
                            'user_id'        => $userId,
                            'ref_no'         => $refNo,
                            'tdate'          => $originalBillDate, 
                            'payitem_id'     => $payitemId,
                            'payfor'         => $originalBillDate, 
                            'credit'         => $nominal,
                            'note'           => $inputs["tnotee_$n"] ?? '',
                            'cdate'          => now(),
                            'mdate'          => now(),
                            'mdate_by'       => Auth::id() ?? 1,
                            'tstat'          => 'paid',
                            'is_cash'        => isset($inputs["is_cash_$n"]) ? 'yes' : 'no',
                            'tid'            => 0, // di detail biasanya tetap 0, acuan utama di treceivable
                            'debit'          => 0, 
                        ]);

                        // B. MENGGANTIKAN LIBPAYITEM: Inject Jurnal ke Buku Besar (sis_ledger)
                        $payitemMaster = DB::table('sis_payitem')->where('id', $payitemId)->first();
                        
                        if ($payitemMaster) {
                            // JURNAL DEBIT: KAS BERTAMBAH
                            if ($payitemMaster->coa_cash > 0) {
                                DB::table('sis_ledger')->insert([
                                    'tdate'      => $tdate,
                                    'coa_code'   => $payitemMaster->coa_cash,
                                    'ttype'      => 'CR',
                                    'ref_no'     => $refNo,
                                    'note'       => 'Penerimaan: ' . $payitemMaster->title . ' ' . $note,
                                    'tid'        => $tid,
                                    'is_posted'  => 'yes',
                                    'debit'      => $nominal,
                                    'credit'     => 0,
                                    'payitem_id' => $payitemId,
                                ]);
                            }

                            // JURNAL KREDIT: PIUTANG BERKURANG
                            if ($payitemMaster->coa_receivable > 0) {
                                DB::table('sis_ledger')->insert([
                                    'tdate'      => $tdate,
                                    'coa_code'   => $payitemMaster->coa_receivable,
                                    'ttype'      => 'CR',
                                    'ref_no'     => $refNo,
                                    'note'       => 'Pelunasan: ' . $payitemMaster->title . ' ' . $note,
                                    'tid'        => $tid,
                                    'is_posted'  => 'yes',
                                    'debit'      => 0,
                                    'credit'     => $nominal,
                                    'payitem_id' => $payitemId,
                                ]);
                            }
                        }
                    }
                }
            }

            DB::commit();

            if ($request->input('action') === 'save_print') {
                return redirect('fincom/payment/reportall/' . $trId);
            }
            return redirect('fincom/payment')->with('success', 'Pembayaran & Jurnal Akuntansi berhasil disimpan.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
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
        $action = $request->input('action');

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

        // 2. LOGIKA SIMPAN & SIMPAN + PRINT (Header Transaksi)
        if ($action === 'save' || $action === 'save_print') {
            $request->validate(['tdate' => 'required|date']);

            DB::beginTransaction();
            try {
                $totalCredit = DB::table('sis_receivable')
                    ->where('treceivable_id', $id)
                    ->where('tstat', 'paid') 
                    ->sum('credit');

                DB::table('sis_treceivable')
                    ->where('id', $id)
                    ->update([
                        'tdate'    => $request->input('tdate'),
                        'note'     => $request->input('note') ?? '',
                        'tvalue'   => $totalCredit, 
                        'mdate'    => now(),
                        'mdate_by' => Auth::id() ?? 1,
                    ]);

                DB::commit();
                session()->forget("unlocked_payment_{$id}"); // Kunci admin ditutup

                if ($action === 'save_print') {
                    return redirect('fincom/payment/reportall/' . $id);
                }
                
                return redirect('fincom/payment')->with('success', 'Perubahan Informasi Pembayaran berhasil disimpan.');
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Gagal menyimpan pembaruan: ' . $e->getMessage());
            }
        }

        // 3. LOGIKA TOMBOL PER BARIS (Upd, Del, Retur)
        if (str_starts_with($action, 'update_') || str_starts_with($action, 'del_') || str_starts_with($action, 'ret_')) {
            DB::beginTransaction();
            try {
                $parts = explode('_', $action);
                $cmd = $parts[0];       // Berisi: 'update', 'del', atau 'ret'
                $detailId = $parts[1];  // Berisi ID dari tabel sis_receivable

                $msg = "";

                if ($cmd === 'update') {
                    // Ambil nilai yang diketik kasir di textbox form tabel
                    $tvalueRaw = $request->input("tvalue_{$detailId}", 0);
                    $tvalue = (float) str_replace('.', '', $tvalueRaw);
                    $tnote = $request->input("tnote_{$detailId}", '');

                    DB::table('sis_receivable')
                        ->where('id', $detailId)
                        ->update([
                            'credit'   => $tvalue,
                            'note'     => $tnote,
                            'mdate'    => now(),
                            'mdate_by' => Auth::id() ?? 1
                        ]);
                    $msg = "Item tagihan berhasil diperbarui.";

                } elseif ($cmd === 'del') {
                    // Hapus fisik dari database
                    DB::table('sis_receivable')->where('id', $detailId)->delete();
                    $msg = "Item tagihan berhasil dihapus.";

                } elseif ($cmd === 'ret') {
                    // Ubah status menjadi retur (tidak dihapus fisik)
                    DB::table('sis_receivable')
                        ->where('id', $detailId)
                        ->update([
                            'tstat'    => 'retur',
                            'mdate'    => now(),
                            'mdate_by' => Auth::id() ?? 1
                        ]);
                    $msg = "Item tagihan berhasil diretur.";
                }

                // SINKRONISASI ULANG TOTAL TRANSAKSI
                // Setiap kali baris di-update/hapus/retur, hitung ulang total struknya
                $totalCredit = DB::table('sis_receivable')
                    ->where('treceivable_id', $id)
                    ->where('tstat', 'paid') 
                    ->sum('credit');

                DB::table('sis_treceivable')
                    ->where('id', $id)
                    ->update([
                        'tvalue' => $totalCredit,
                        'mdate'  => now()
                    ]);

                DB::commit();
                
                // CATATAN PENTING:
                // Kita TIDAK menghapus session("unlocked_payment_{$id}") di sini.
                // Tujuannya agar setelah tombol diklik, kasir tetap berada di halaman form edit 
                // tanpa harus login Admin lagi secara berulang-ulang.
                
                return back()->with('success', $msg);

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Gagal memproses item: ' . $e->getMessage());
            }
        }

        // Fallback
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
     * PROSES VALIDASI PASSWORD ADMIN
     */
    public function processUnlock(Request $request, $id)
    {
        $request->validate([
            'admin_username' => 'required',
            'admin_password' => 'required',
        ]);

        // Cek data admin dari tabel sis_user
        // CATATAN: Ubah kolom 'username' jika di tabel Anda namanya berbeda (misal: 'email' atau 'userid')
        $admin = DB::table('sis_user')
            ->where('username', $request->admin_username)
            ->first();

        if ($admin) {
            // [PENTING] Jika password DB lama (CI2) menggunakan MD5, gunakan: 
            // if (md5($request->admin_password) === $admin->password) {
            
            // Jika sudah menggunakan enkripsi Bcrypt Laravel (standar modern), gunakan:
            if (\Hash::check($request->admin_password, $admin->password)) { 
                
                // Beri tanda bahwa ID ini sudah di-unlock di session
                session(["unlocked_payment_{$id}" => true]);
                
                return redirect()->route('fincom.payment.edit', $id);
            }
        }

        // Jika gagal
        return back()->with('error', 'Username atau Password Admin salah!');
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

        // 1. Cari payitem_id yang statusnya masih unpaid untuk user ini (Sangat cepat karena index user_id)
        $unpaidIds = DB::table('sis_receivable')
            ->where('user_id', $idj)
            ->where('tstat', 'unpaid')
            ->pluck('payitem_id');

        // 2. Ambil data dropdown secara mandiri (khusus 'tuition', kecualikan 'saving' / TABUNGAN)
        $payitems = DB::table('sis_userpayitem as up')
            ->join('sis_payitem as p', 'up.payitem_id', '=', 'p.id')
            ->where('up.user_id', $idj)
            ->where('up.pay_repeat', 'occasionally')
            ->where('p.payitem_type', 'tuition')
            ->where('p.title', 'not like', '%tabungan%')
            ->whereIn('up.payitem_id', $unpaidIds)
            ->select('p.id as payitem_id', 'p.title', 'p.note')
            ->get();

        $html = '<option value="0" id="pilih">-- Pilih Jenis Pembayaran --</option>';
        foreach ($payitems as $item) {
            $html .= '<option value="'.$item->payitem_id.'">'.$item->title.' - '.$item->note.'</option>';
        }

        return $html;
    }

    public function ajaxGetUserPayment($uid, $id)
    {
        $row = DB::table('sis_receivable as a')
            ->join('sis_userpayitem as b', 'a.payitem_id', '=', 'b.id')
            ->where('a.user_id', $uid)
            ->where('b.id', $id)
            ->where('b.user_id', $uid)
            ->whereRaw("a.treceivable_id IN (SELECT id FROM sis_treceivable WHERE ttype = 'tuition')")
            ->select('a.*', 'b.pay_repeat')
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
                    // Tampilan jika statusnya RETUR (di-disable / tidak bisa diedit)
                    $html .= "<td><input type='text' class='form-control form-control-sm text-end' value='{$creditFormat}' disabled></td>";
                    $html .= "<td class='text-center' style='white-space: nowrap;'>{$tgl}</td>";
                    $html .= "<td><input type='text' class='form-control form-control-sm' value='{$l->note}' disabled></td>";
                    $html .= "<td class='text-center fw-bold text-danger' style='font-size: 12px;'>-- RETUR --</td>";
                } else {
                    // Tampilan normal (bisa diedit)
                    $html .= "<td>
                                <input type='text' name='tvalue_{$l->id}' class='form-control form-control-sm text-end' value='{$creditFormat}'>
                              </td>";
                    $html .= "<td class='text-center' style='white-space: nowrap;'>
                                {$tgl}<input type='hidden' name='date_{$l->id}' value='{$l->tdate}'>
                              </td>";
                    $html .= "<td>
                                <input type='text' name='tnote_{$l->id}' class='form-control form-control-sm' value='{$l->note}'>
                              </td>";
                    
                    // Kolom Tombol Aksi (Upd, Del, Retur)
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

        // [REVISI] Query blmLunas / tunggakan sudah dihapus dari sini

        // Jangan lupa variabel $blmLunas juga dihapus dari compact()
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

        // 2. Query Agregasi Bulanan (Tanpa USE INDEX paksa)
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

        // 3. Transformasi ke format Array 12 Bulan (Sama seperti logika array $lrcv di CI2)
        $lrcv = [];
        foreach ($rcvs as $rcv) {
            // Jika ID payitem belum ada di array, buat default 12 bulan berisi angka 0
            if (!isset($lrcv[$rcv->payitem_id])) {
                $lrcv[$rcv->payitem_id] = [
                    'title' => $rcv->title,
                    'mons'  => array_fill(1, 12, 0) 
                ];
            }
            // Isi bulan yang sesuai dengan nominal pembayarannya
            $lrcv[$rcv->payitem_id]['mons'][(int)$rcv->mon] += $rcv->payment;
        }

        $page_title = "Rekap Pembayaran Siswa Tahunan";

        return view('fincom.payment.recapyear', compact('student', 'year', 'lrcv', 'page_title'));
    }

    /**
     * TAMPILAN FILTER & DATA REKAP PEMBAYARAN PER KOMPONEN
     */
    public function recapItem(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', '0');
        
        // Cek apakah user sudah mengklik tombol filter
        $isFilter = $request->input('filter'); 

        // 1. Ambil daftar komponen untuk dropdown
        $payitems = DB::table('sis_payitem')
            ->select('id', 'title')
            ->where('payitem_user', 'student')
            ->orderBy('id', 'asc')
            ->get();

        $reports = collect(); // Default kosong
        $grandTotal = 0;

        // 2. Hanya jalankan Query jika tombol "Tampilkan" sudah diklik
        if ($isFilter) {
            $query = DB::table('sis_receivable as r')
                ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
                ->leftJoin('sis_v_classuser as vc', 'vc.user_id', '=', 'u.id')
                ->select(
                    'r.id', 'r.ref_no', 'r.note', 'p.title as payitem', 
                    'u.fullname', 'r.tdate', 'r.credit as payment', 'vc.class_title'
                )
                ->where('r.credit', '>', 0)
                ->where('r.tstat', '!=', 'retur')
                // [PENCEGAHAN LOAN] Hanya ambil data yang referensinya pembayaran (PYM)
                ->where('r.ref_no', 'like', 'PYM%') 
                ->whereMonth('r.tdate', $month)
                ->whereYear('r.tdate', $year);

            // Filter komponen jika tidak "Semua"
            if ($fpayitem != '0') {
                $query->where('p.id', $fpayitem);
            }

            // Hitung Grand Total sebelum data dipotong oleh pagination
            $grandTotal = $query->sum('r.credit');

            // Gunakan pagination (misal 50 baris per halaman) dan bawa parameter pencarian di URL
            $reports = $query->orderBy('vc.class_title', 'asc')
                             ->orderBy('u.fullname', 'asc')
                             ->paginate(10)->withQueryString();
        }

        $page_title = "Rekap Pembayaran per Komponen";

        return view('fincom.payment.recapitem', compact(
            'month', 'year', 'fpayitem', 'payitems', 'page_title', 'reports', 'grandTotal', 'isFilter'
        ));
    }

    /**
     * CETAK LAPORAN REKAP PEMBAYARAN PER KOMPONEN (SEMUA DATA TANPA PAGINATION)
     */
    public function printRecapItem(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', '0');

        $query = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
            ->leftJoin('sis_v_classuser as vc', 'vc.user_id', '=', 'u.id')
            ->select(
                'r.id', 'r.ref_no', 'r.note', 'p.title as payitem', 
                'u.fullname', 'r.tdate', 'r.credit as payment', 'vc.class_title'
            )
            ->where('r.credit', '>', 0)
            ->where('r.tstat', '!=', 'retur')
            ->where('r.ref_no', 'like', 'PYM%') // Hanya yang berawalan PYM (Payment)
            ->whereMonth('r.tdate', $month)
            ->whereYear('r.tdate', $year);

        if ($fpayitem != '0') {
            $query->where('p.id', $fpayitem);
        }

        // Ambil SEMUA data (tanpa limit/paginate)
        $reports = $query->orderBy('vc.class_title', 'asc')
                         ->orderBy('u.fullname', 'asc')
                         ->get();

        $grandTotal = $reports->sum('payment');
        $page_title = "Rekap Pembayaran per Komponen";

        // Mengarahkan ke file print_recapitem.blade.php yang baru saja dibuat
        return view('fincom.payment.print_recapitem', compact(
            'month', 'year', 'fpayitem', 'page_title', 'reports', 'grandTotal'
        ));
    }

    /**
     * TAMPILAN FILTER LAPORAN PEMBAYARAN PER SISWA
     */
    public function report(Request $request)
    {
        $year = $request->input('year', date('Y'));
        $fnis = $request->input('fnis');
        $userId = $request->input('user_id');

        // [PERBAIKAN] Jika kotak teks NIS/Nama dikosongkan, paksa user_id menjadi null 
        // agar sistem mengabaikan filter spesifik dan menampilkan SEMUA siswa.
        if (empty($fnis)) {
            $userId = null;
        }

        // Query mengambil data siswa yang punya transaksi pembayaran di tahun tersebut
        $query = DB::table('sis_treceivable as tr')
            ->join('sis_user as u', 'tr.user_id', '=', 'u.id')
            ->select('tr.user_id', 'u.fullname', DB::raw('SUM(tr.tvalue) as total'))
            ->where('tr.ttype', 'like', '%tuition%')
            ->where('tr.is_posted', 'yes')
            ->whereYear('tr.tdate', $year)
            ->groupBy('tr.user_id', 'u.fullname');

        // Jika ada pencarian nama siswa spesifik (dan teks fnis tidak kosong)
        if ($userId) {
            $query->where('tr.user_id', $userId);
        }

        $students = $query->orderBy('u.fullname', 'asc')->paginate(20)->withQueryString();
        $page_title = "Rekap Pembayaran Per Siswa";

        return view('fincom.payment.report', compact('year', 'userId', 'fnis', 'students', 'page_title'));
    }

    /**
     * DAFTAR PEMBAYARAN RINCI SISWA PER TAHUN
     */
    public function listYear($userId, $year = null)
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

        // 2. Query Rincian Pembayaran
        // Setara dengan query CI2 yang mengabaikan 'retur' dan mencari 'tuition'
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
     * TAMPILAN FILTER & DATA REKAP PIUTANG PER KOMPONEN (DIOPTIMASI)
     */
    public function recapRec(Request $request)
    {
        $year = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', 'all');
        $isFilter = $request->has('filter');

        $payitems = DB::table('sis_payitem')
            ->select('id', 'title')
            ->where('payitem_user', 'student')
            ->orderBy('id', 'asc')
            ->get();

        $receivables = collect();
        $grandTotal = 0;

        if ($isFilter) {
            // OPTIMASI 1: Konversi Tahun ke Rentang Tanggal agar Index MySQL bekerja
            $startDate = $year . '-01-01';
            $endDate = $year . '-12-31';

            $query = DB::table('sis_receivable as r')
                ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
                ->leftJoin('sis_v_classuser as cu', 'cu.user_id', '=', 'r.user_id')
                ->select(
                    'u.fullname',
                    'p.title as komponen',
                    'r.user_id',
                    'r.payitem_id',
                    DB::raw('MAX(cu.class_title) as class'),
                    DB::raw('MAX(r.ref_no) as ref_no'),
                    DB::raw('MAX(r.note) as note'),
                    DB::raw('MAX(r.tdate) as tdate'),
                    DB::raw('SUM(r.debit) - SUM(r.credit) as payment')
                )
                // Menggunakan komparasi tanggal normal, bukan whereYear
                ->whereDate('r.tdate', '>=', $startDate)
                ->whereDate('r.tdate', '<=', $endDate);

            if ($fpayitem !== 'all') {
                $query->where('r.payitem_id', $fpayitem);
            }

            $query->groupBy('r.payitem_id', 'r.user_id', 'u.fullname', 'p.title')
                  ->havingRaw('SUM(r.debit) - SUM(r.credit) > 0');

            // OPTIMASI 2: Hitung Grand Total menggunakan Subquery DB (Jauh lebih hemat RAM)
            $queryForTotal = clone $query;
            $grandTotal = DB::query()->fromSub($queryForTotal, 'sub')->sum('payment');

            $receivables = $query->orderBy('u.fullname', 'asc')->paginate(20)->withQueryString();
        }

        $page_title = "Rekap Piutang Per Komponen";

        return view('fincom.payment.recaprec', compact(
            'year', 'fpayitem', 'payitems', 'page_title', 'receivables', 'grandTotal', 'isFilter'
        ));
    }

    /**
     * FUNGSI CETAK LAPORAN REKAP PIUTANG (FORMAT A4) (DIOPTIMASI)
     */
    public function printRecapRec(Request $request)
    {
        $year = $request->input('year', date('Y'));
        $fpayitem = $request->input('fpayitem', 'all');

        $startDate = $year . '-01-01';
        $endDate = $year . '-12-31';

        $query = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'u.id', '=', 'r.user_id')
            ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
            ->leftJoin('sis_v_classuser as cu', 'cu.user_id', '=', 'r.user_id')
            ->select(
                'u.fullname',
                'p.title as komponen',
                'r.user_id',
                'r.payitem_id',
                DB::raw('MAX(cu.class_title) as class'),
                DB::raw('MAX(r.ref_no) as ref_no'),
                DB::raw('MAX(r.note) as note'),
                DB::raw('MAX(r.tdate) as tdate'),
                DB::raw('SUM(r.debit) - SUM(r.credit) as payment')
            )
            ->whereDate('r.tdate', '>=', $startDate)
            ->whereDate('r.tdate', '<=', $endDate);

        if ($fpayitem !== 'all') {
            $query->where('r.payitem_id', $fpayitem);
        }

        $query->groupBy('r.payitem_id', 'r.user_id', 'u.fullname', 'p.title')
              ->havingRaw('SUM(r.debit) - SUM(r.credit) > 0')
              ->orderBy('u.fullname', 'asc');

        $receivables = $query->get();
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
     * MODUL JEMPUTAN
     */
    public function jemputan(Request $request)
    {
        // Menggantikan my_get_option() CI2 dengan Query Builder ke sis_option
        $classId = DB::table('sis_option')->where('option_name', 'jemputan_class_id')->value('option_value');
        $payitemId = DB::table('sis_option')->where('option_name', 'jemputan_payitem_id')->value('option_value');

        if (!$classId || !$payitemId) {
            return back()->with('error', 'Set jemputan_class_id dan jemputan_payitem_id di tabel sis_option terlebih dahulu.');
        }

        if ($request->isMethod('post')) {
            DB::beginTransaction();
            try {
                // Aksi: Simpan Default
                if ($request->has('save')) {
                    // Menerima request berbentuk array: def[id_classuser] = nominal
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) str_replace('.', '', $val);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['jemp_def' => $nominal]);
                    }
                    $msg = 'Default Jemputan berhasil disimpan.';
                }
                // Aksi: Kalkulasi Aktual
                elseif ($request->has('calc')) {
                    $percent = (float) $request->input('percent', 100);
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) str_replace('.', '', $val);
                        $act = $nominal * ($percent / 100);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['jemp_act' => $act]);
                    }
                    $msg = 'Nilai Aktual Jemputan berhasil dihitung.';
                }
                // Aksi: Sinkronisasi ke Tagihan Siswa
                elseif ($request->has('sync')) {
                    $acts = $request->input('act', []);
                    $users = $request->input('user', []);
                    foreach ($acts as $cuId => $val) {
                        if (isset($users[$cuId])) {
                            $nominal = (float) str_replace('.', '', $val);
                            DB::table('sis_userpayitem')
                                ->where('user_id', $users[$cuId])
                                ->where('payitem_id', $payitemId)
                                ->update(['payvalue' => $nominal]);
                        }
                    }
                    $msg = 'Sinkronisasi Jemputan ke Komponen Tagihan berhasil.';
                }

                DB::commit();
                return redirect()->route('fincom.payment.jemputan')->with('success', $msg);

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
            }
        }

        // Tampilkan Data untuk View
        $jemps = DB::table('sis_class_user as cu')
            ->join('sis_user as u', 'cu.user_id', '=', 'u.id')
            ->leftJoin('sis_v_classuser as vc', 'u.id', '=', 'vc.user_id')
            ->select('u.fullname', 'cu.user_id', 'cu.jemp_def', 'cu.jemp_act', 'cu.updated', 'cu.id as classuser_id', 'vc.class_title')
            ->where('cu.class_list_id', $classId)
            ->orderBy('vc.class_title', 'asc')
            ->orderBy('u.fullname', 'asc')
            ->get();

        return view('fincom.payment.jemputan', compact('jemps'));
    }

    /**
     * MODUL KATERING
     */
    public function catering(Request $request)
    {
        $classId = DB::table('sis_option')->where('option_name', 'catering_class_id')->value('option_value');
        $payitemId = DB::table('sis_option')->where('option_name', 'catering_payitem_id')->value('option_value');

        if (!$classId || !$payitemId) {
            return back()->with('error', 'Set catering_class_id dan catering_payitem_id di tabel sis_option terlebih dahulu.');
        }

        if ($request->isMethod('post')) {
            DB::beginTransaction();
            try {
                if ($request->has('save')) {
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) str_replace('.', '', $val);
                        DB::table('sis_class_user')->where('id', $cuId)->update(['cat_def' => $nominal]);
                    }
                    $msg = 'Default Katering (Harian) berhasil disimpan.';
                }
                elseif ($request->has('calc')) {
                    // Mengambil input 'days' (pengali/jumlah hari), default 20 jika kosong
                    $days = (float) $request->input('days', 20);
                    foreach ($request->input('def', []) as $cuId => $val) {
                        $nominal = (float) str_replace('.', '', $val);
                        // Kalkulasi Aktual: Nominal Harian * Jumlah Hari
                        $act = $nominal * $days;
                        DB::table('sis_class_user')->where('id', $cuId)->update(['cat_act' => $act]);
                    }
                    $msg = 'Nilai Aktual Katering berhasil dihitung.';
                }
                elseif ($request->has('sync')) {
                    $acts = $request->input('act', []);
                    $users = $request->input('user', []);
                    foreach ($acts as $cuId => $val) {
                        if (isset($users[$cuId])) {
                            $nominal = (float) str_replace('.', '', $val);
                            DB::table('sis_userpayitem')
                                ->where('user_id', $users[$cuId])
                                ->where('payitem_id', $payitemId)
                                ->update(['payvalue' => $nominal]);
                        }
                    }
                    $msg = 'Sinkronisasi Katering ke Komponen Tagihan berhasil.';
                }

                DB::commit();
                return redirect()->route('fincom.payment.catering')->with('success', $msg);

            } catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
            }
        }

        $caterings = DB::table('sis_class_user as cu')
            ->join('sis_user as u', 'cu.user_id', '=', 'u.id')
            ->leftJoin('sis_v_classuser as vc', 'u.id', '=', 'vc.user_id')
            ->select('u.fullname', 'cu.user_id', 'cu.cat_def', 'cu.cat_act', 'cu.updated', 'cu.id as classuser_id', 'vc.class_title')
            ->where('cu.class_list_id', $classId)
            ->orderBy('vc.class_title', 'asc')
            ->orderBy('u.fullname', 'asc')
            ->get();

        return view('fincom.payment.catering', compact('caterings'));
    }

} // <-- Ini adalah kurung kurawal penutup class PaymentController
