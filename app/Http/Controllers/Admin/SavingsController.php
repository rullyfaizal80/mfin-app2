<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SavingsController extends Controller
{
    /**
     * HALAMAN UTAMA: Daftar Nasabah & Total Saldo (Zero-Join Search + AJAX)
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $search  = trim((string) $request->query('search', ''));
            $ffrom   = $request->query('ffrom');
            $fto     = $request->query('fto');
            $perPage = 10;

            // 1. Ambil ID payitem khusus 'saving'
            $savingPayitemIds = DB::table('sis_payitem')
                ->where('payitem_type', 'saving')
                ->pluck('id')
                ->all();

            if (empty($savingPayitemIds)) {
                $savings = new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
                return view('admin.savings._table', compact('savings'));
            }

            // 2. Query langsung di sis_receivable TANPA JOIN apapun
            $query = DB::table('sis_receivable as r')
                ->whereIn('r.payitem_id', $savingPayitemIds)
                ->select(
                    'r.user_id',
                    DB::raw('MAX(r.tdate) as last_transaction'),
                    DB::raw('MAX(r.id) as last_id')
                )
                ->groupBy('r.user_id');

            if (!empty($ffrom)) {
                $query->where('r.tdate', '>=', $ffrom);
            }
            if (!empty($fto)) {
                $query->where('r.tdate', '<=', $fto);
            }

            // Cari ID nasabah di tabel master secara terpisah agar tidak membebani sis_receivable
            if ($search !== '') {
                $matchedUserIds = DB::table('sis_user')
                    ->where('fullname', 'like', '%' . $search . '%')
                    ->pluck('id')
                    ->all();

                $matchedStudentIds = DB::table('sis_student')
                    ->where('nis', 'like', '%' . $search . '%')
                    ->pluck('id')
                    ->all();

                $matchedTeacherIds = DB::table('sis_teacher')
                    ->where('nik', 'like', '%' . $search . '%')
                    ->pluck('iduser')
                    ->all();

                $allMatchedIds = array_values(array_unique(array_merge(
                    $matchedUserIds,
                    $matchedStudentIds,
                    $matchedTeacherIds
                )));

                if (empty($allMatchedIds)) {
                    $savings = new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
                    return view('admin.savings._table', compact('savings'));
                }

                $query->whereIn('r.user_id', $allMatchedIds);
            }

            $query->orderBy('last_id', 'desc');
            $savings = $query->paginate($perPage)->withQueryString();

            // 3. Ambil Identitas & Total Saldo HANYA untuk 10 nasabah di halaman ini
            $userIds     = $savings->pluck('user_id')->all();
            $usersMap    = collect();
            $balancesMap = collect();

            if (!empty($userIds)) {
                $usersMap = DB::table('sis_user as u')
                    ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
                    ->leftJoin('sis_teacher as t', 'u.id', '=', 't.iduser')
                    ->whereIn('u.id', $userIds)
                    ->select('u.id', 'u.fullname', 's.nis', 't.nik')
                    ->get()
                    ->keyBy('id');

                $balancesMap = DB::table('sis_receivable')
                    ->whereIn('user_id', $userIds)
                    ->whereIn('payitem_id', $savingPayitemIds)
                    ->select('user_id', DB::raw('SUM(COALESCE(credit, 0) - COALESCE(debit, 0)) as saldo'))
                    ->groupBy('user_id')
                    ->pluck('saldo', 'user_id');
            }

            $savings->getCollection()->transform(function ($item) use ($usersMap, $balancesMap) {
                $user = $usersMap->get($item->user_id);
                $item->fullname        = $user->fullname ?? 'Unknown';
                $item->identity_number = $user->nis ?? ($user->nik ?? '-');
                $item->total_saldo     = $balancesMap->get($item->user_id, 0);
                return $item;
            });

            return view('admin.savings._table', compact('savings'));
        }

        return view('admin.savings.index');
    }

    private function generateRefNo(string $type, bool $lock = false): string
    {
        $prefix   = ($type === 'credit') ? 'SVG' : 'WTD';
        $datePart = date('Y/M/d');

        // Ambil angka terbesar di segmen terakhir setelah '/' dari sis_treceivable
        $qTreceiv = DB::table('sis_treceivable')
            ->where('ref_no', 'like', $prefix . '/%');

        if ($lock) {
            $qTreceiv->lockForUpdate();
        }

        $maxTreceiv = (int) $qTreceiv
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(ref_no, '/', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq');

        // Cek juga di sis_receivable untuk mengantisipasi data lama
        $maxReceiv = (int) DB::table('sis_receivable')
            ->where('ref_no', 'like', $prefix . '/%')
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(ref_no, '/', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq');

        $newNumber = max($maxTreceiv, $maxReceiv) + 1;

        return $prefix . '/' . $datePart . '/' . str_pad($newNumber, 6, '0', STR_PAD_LEFT);
    }

    private function showForm($type, $pageTitle)
    {
        $payitems = DB::table('sis_payitem')
            ->where('payitem_type', 'saving')
            ->select('id', 'title', 'payitem_code')
            ->orderBy('title', 'asc')
            ->get();

        $ref_no = $this->generateRefNo($type);

        return view('admin.savings.create', [
            'payitems'   => $payitems,
            'ref_no'     => $ref_no,
            'type'       => $type,
            'page_title' => $pageTitle
        ]);
    }

    /**
     * SIMPAN TRANSAKSI SETOR / TARIK TABUNGAN
     */
    public function store(Request $request)
    {
        // Bersihkan format titik ribuan jika dikirim dalam format lokal (misal: 50.000)
        $cleanValue = (float) preg_replace('/[^0-9]/', '', (string) $request->input('tvalue', 0));
        $request->merge(['tvalue' => $cleanValue]);

        $request->validate([
            'user_id'    => 'required|integer|min:1',
            'payitem_id' => 'required|integer|min:1',
            'tdate'      => 'required|date',
            'tvalue'     => 'required|numeric|min:1',
            'ref_no'     => 'required|string',
            'type'       => 'required|in:credit,debit'
        ]);

        // Cek batas maksimal penarikan per grade (Logika CI2)
        if ($request->type === 'debit') {
            $u_grade = session('login_grade', 'default');
            $exp_max = config('savings.expense_max.' . $u_grade, 999999999);

            if ($request->tvalue > $exp_max) {
                return back()
                    ->with('error', 'Nilai Total terlalu besar, maksimal adalah Rp' . number_format($exp_max, 0, ',', '.'))
                    ->withInput();
            }
        }

        try {
            DB::transaction(function () use ($request) {
                $adminId  = auth()->id() ?? session('user_id') ?? session('login_user_id', 1);
                $datetime = now();

                // Validasi kecukupan saldo saat penarikan
                if ($request->type === 'debit') {
                    $currentBalance = (float) DB::table('sis_receivable as r')
                        ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
                        ->where('r.user_id', $request->user_id)
                        ->where('p.payitem_type', 'saving')
                        ->lockForUpdate()
                        ->sum(DB::raw('COALESCE(r.credit, 0) - COALESCE(r.debit, 0)'));

                    if ($request->tvalue > $currentBalance) {
                        throw new \Exception(
                            'Saldo tabungan tidak mencukupi. Saldo tersedia: Rp' . number_format($currentBalance, 0, ',', '.')
                        );
                    }
                }

                // Pastikan ref_no tidak bentrok jika input bersamaan
                $refNo = $request->ref_no;
                $existsRef = DB::table('sis_treceivable')->where('ref_no', $refNo)->exists();
                if ($existsRef) {
                    $refNo = $this->generateRefNo($request->type, true);
                }

                // 1. Insert Header (sis_treceivable)
                $treceivableId = DB::table('sis_treceivable')->insertGetId([
                    'user_id'   => $request->user_id,
                    'ref_no'    => $refNo,
                    'tdate'     => $request->tdate,
                    'tvalue'    => $request->tvalue,
                    'note'      => $request->note ?? '',
                    'ttype'     => 'saving',
                    'is_posted' => 'yes',
                    'cdate'     => $datetime,
                    'mdate'     => $datetime,
                    'mdate_by'  => $adminId,
                    'tid'       => 0,
                    'ucode'     => mt_rand(100000, 999999) . date('YmdHis')
                ]);

                // 2. Insert Jurnal Transaksi (sis_trans)
                $ttypeTrans = ($request->type === 'credit') ? 'CR' : 'CD';
                $tid = DB::table('sis_trans')->insertGetId([
                    'user_id'   => $request->user_id,
                    'ttype'     => $ttypeTrans,
                    'ref_no'    => $refNo,
                    'tdate'     => $request->tdate,
                    'tvalue'    => $request->tvalue,
                    'note'      => $request->note ?? '',
                    'is_posted' => 'yes',
                    'cdate'     => $datetime,
                    'mdate'     => $datetime,
                    'mdate_by'  => $adminId
                ]);

                // 3. Insert Detail Mutasi Tabungan (sis_receivable)
                DB::table('sis_receivable')->insert([
                    'treceivable_id' => $treceivableId,
                    'user_id'        => $request->user_id,
                    'ref_no'         => $refNo,
                    'tdate'          => $request->tdate,
                    'payitem_id'     => $request->payitem_id,
                    'note'           => $request->note ?? '',
                    'credit'         => ($request->type === 'credit') ? $request->tvalue : 0,
                    'debit'          => ($request->type === 'debit') ? $request->tvalue : 0,
                    'cdate'          => $datetime,
                    'mdate'          => $datetime,
                    'mdate_by'       => $adminId,
                    'tstat'          => 'paid',
                    'tid'            => $tid
                ]);

                // 4. Update TID di Header
                DB::table('sis_treceivable')->where('id', $treceivableId)->update(['tid' => $tid]);

                // 5. Posting Buku Besar (sis_ledger) secara seimbang
                $payitem = DB::table('sis_payitem')->where('id', $request->payitem_id)->first();
                if ($payitem && !empty($payitem->coa_cash) && $payitem->coa_cash != '0' && !empty($payitem->coa_payable) && $payitem->coa_payable != '0') {
                    // Jurnal Kas
                    DB::table('sis_ledger')->insert([
                        'tdate'      => $request->tdate,
                        'coa_code'   => $payitem->coa_cash,
                        'ttype'      => $ttypeTrans,
                        'ref_no'     => $refNo,
                        'note'       => $request->note ?? '',
                        'tid'        => $tid,
                        'is_posted'  => 'yes',
                        'debit'      => ($request->type === 'credit') ? $request->tvalue : 0,
                        'credit'     => ($request->type === 'debit') ? $request->tvalue : 0,
                        'payitem_id' => $request->payitem_id,
                    ]);

                    // Jurnal Hutang / Titipan Tabungan
                    DB::table('sis_ledger')->insert([
                        'tdate'      => $request->tdate,
                        'coa_code'   => $payitem->coa_payable,
                        'ttype'      => $ttypeTrans,
                        'ref_no'     => $refNo,
                        'note'       => $request->note ?? '',
                        'tid'        => $tid,
                        'is_posted'  => 'yes',
                        'debit'      => ($request->type === 'debit') ? $request->tvalue : 0,
                        'credit'     => ($request->type === 'credit') ? $request->tvalue : 0,
                        'payitem_id' => $request->payitem_id,
                    ]);
                }
            });

            return redirect()->route('savings.show', $request->user_id)->with('success', 'Transaksi tabungan berhasil disimpan.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menyimpan: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * AJAX Pencarian Nasabah (Siswa + Kelas Reguler Terakhir & Guru)
     */
    public function ajaxSearchUser(Request $request)
    {
        $term = trim($request->query('term', ''));
        if ($term === '') return response()->json([]);

        $latestRegulerClassSub = DB::table('sis_class_user as cu_sub')
            ->join('sis_class_list as cl_sub', 'cu_sub.class_list_id', '=', 'cl_sub.id')
            ->join('sis_ctype as ct_sub', 'cl_sub.ctype_id', '=', 'ct_sub.id')
            ->where('ct_sub.title', 'REGULER')
            ->select('cu_sub.user_id', DB::raw('MAX(cu_sub.id) as latest_cu_id'))
            ->groupBy('cu_sub.user_id');

        $users = DB::table('sis_user as u')
            ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
            ->leftJoin('sis_teacher as t', 'u.id', '=', 't.iduser')
            ->leftJoinSub($latestRegulerClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu', 'lcu.latest_cu_id', '=', 'cu.id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->where('u.is_active', 'yes')
            ->where(function ($q) use ($term) {
                $q->where('u.fullname', 'like', '%' . $term . '%')
                  ->orWhere('s.nis', 'like', '%' . $term . '%')
                  ->orWhere('t.nik', 'like', '%' . $term . '%');
            })
            ->select(
                'u.id',
                'u.fullname',
                's.nis',
                't.nik',
                'cl.title as class_name',
                DB::raw("CASE 
                    WHEN u.is_teacher = 'yes' THEN 'teacher' 
                    WHEN u.is_student = 'yes' THEN 'student' 
                    WHEN t.id IS NOT NULL THEN 'teacher'
                    WHEN s.id IS NOT NULL THEN 'student' 
                    ELSE 'general' END as user_type")
            )
            ->orderBy('u.fullname', 'asc')
            ->limit(10)
            ->get();

        return view('admin.savings._user_search_list', ['users' => $users]);
    }

    /**
     * HALAMAN RINCIAN: Detail Transaksi Per Siswa (Dengan Pagination)
     */
    public function show(Request $request, $user_id)
    {
        $user = DB::table('sis_user')->where('id', $user_id)->first();
        if (!$user) return redirect()->route('savings.index')->with('error', 'Data tidak ditemukan.');

        $ffrom = $request->query('ffrom'); 
        $fto   = $request->query('fto');

        $query = DB::table('sis_receivable as r')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->where('r.user_id', $user_id)
            ->where('p.payitem_type', 'saving')
            ->select('r.*');

        if ($ffrom && $fto) {
            $query->whereDate('r.tdate', '>=', $ffrom)
                  ->whereDate('r.tdate', '<=', $fto);
        }

        $transactions = $query->orderBy('r.tdate', 'desc')
                              ->orderBy('r.id', 'desc')
                              ->paginate(20)
                              ->withQueryString();

        $summary = DB::table('sis_receivable as r')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->where('r.user_id', $user_id)
            ->where('p.payitem_type', 'saving')
            ->select(DB::raw('SUM(credit) - SUM(debit) as saldo_akhir_total'))
            ->first();

        return view('admin.savings.show', [
            'user'         => $user,
            'transactions' => $transactions,
            'ffrom'        => $ffrom,
            'fto'          => $fto,
            'saldo_total'  => $summary->saldo_akhir_total ?? 0
        ]);
    }

    public function createDeposit()
    {
        $this->checkApprovalSaving();
        return $this->showForm('credit', 'Setoran Tabungan');
    }

    public function createWithdrawal()
    {
        return $this->showForm('debit', 'Penarikan Tabungan');
    }

    /**
     * HAPUS TRANSAKSI TABUNGAN (OTORISASI ADMINISTRATOR & KADIV - SAMA DENGAN PAYMENT)
     */
    public function destroy(Request $request, $idtr)
    {
        // 1. Validasi Input Username & Password dari Modal
        $request->validate([
            'admin_username' => 'required|string',
            'admin_password' => 'required|string'
        ]);

        // 2. Cek Otorisasi: Grup Administrator & Level Kadiv (grade <= 1)
        $admin = DB::table('sis_user as u')
            ->join('sis_usergroup as ug', 'u.id', '=', 'ug.user_id')
            ->join('sis_group as g', 'ug.group_id', '=', 'g.id')
            ->join('sis_userlevel as ul', 'u.id', '=', 'ul.user_id')
            ->join('sis_level as l', 'ul.level_id', '=', 'l.id')
            ->select('u.id', 'u.username', 'u.password', 'u.fullname')
            ->where('u.username', $request->admin_username)
            ->where('u.is_active', 'yes')
            ->where('g.group_name', 'Administrator')
            ->where('l.grade', '<=', 1)
            ->first();

        // 3. Logika Ganda Validasi Password (Bcrypt 60 char & MD5 32 char)
        $isPasswordValid = false;
        if ($admin) {
            $inputPassword = $request->admin_password;
            $dbPassword    = $admin->password;

            $isBcryptMatch = strlen($dbPassword) === 60 && Hash::check($inputPassword, $dbPassword);
            $isMd5Match    = strlen($dbPassword) === 32 && md5($inputPassword) === $dbPassword;

            if ($isBcryptMatch || $isMd5Match) {
                $isPasswordValid = true;
            }
        }

        if (!$isPasswordValid) {
            return back()->with('error', 'Username/Password salah atau akun bukan Administrator (Kadiv)!');
        }

        // 4. Eksekusi Hapus Transaksi & Jurnal Akuntansi
        $treceivable = DB::table('sis_treceivable')->where('id', $idtr)->first();
        if (!$treceivable) {
            return back()->with('error', 'Data transaksi tidak ditemukan.');
        }

        try {
            DB::transaction(function () use ($treceivable, $idtr) {
                $tid = $treceivable->tid;

                // Hapus berdasar relasi TID ke pembukuan
                if ($tid > 0) {
                    DB::table('sis_ledger')->where('tid', $tid)->delete();
                    DB::table('sis_trans')->where('id', $tid)->delete();
                }

                // Hapus data transaksi anak dan induk
                DB::table('sis_receivable')->where('treceivable_id', $idtr)->delete();
                DB::table('sis_treceivable')->where('id', $idtr)->delete();
            });

            return back()->with('success', 'Transaksi tabungan & jurnal akuntansi berhasil dihapus.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus: ' . $e->getMessage());
        }
    }

    /**
     * CETAK BUKU TABUNGAN (RECAP USER) - FIX PRIORITAS KELAS REGULER & PERIODE
     */
    public function printRecap(Request $request, $user_id)
    {
        $ffrom = $request->query('ffrom');
        $fto   = $request->query('fto');

        $user = DB::table('sis_user')->where('id', $user_id)->first();
        if (!$user) return redirect()->back()->with('error', 'User tidak ditemukan');

        $identity = [];
        $identity['fullname'] = $user->fullname;

        if ($user->is_student == 'yes') {
            $studentInfo = DB::table('sis_student')->where('id', $user->id)->first();
            $nis = $studentInfo->nis ?? '-';

            $lastClass = DB::table('sis_class_user as cu')
                ->join('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
                ->leftJoin('sis_ctype as ct', 'cl.ctype_id', '=', 'ct.id')
                ->where('cu.user_id', $user_id)
                ->orderByRaw("CASE WHEN ct.title = 'REGULER' THEN 1 ELSE 2 END ASC")
                ->orderBy('cu.join_start', 'desc')
                ->select('cl.title as class_name', 'ct.title as type_name')
                ->first();

            $className = $lastClass->class_name ?? '-';
            $identity['other'] = sprintf("Kelas: %s / NIS: %s", $className, $nis);
        } else {
            $teacherData = DB::table('sis_teacher')->where('iduser', $user_id)->first();
            $nik = $teacherData->nik ?? '-';
            $identity['other'] = sprintf("NIK: %s", $nik);
        }

        // Hitung Saldo Pindahan hanya jika filter tanggal awal ($ffrom) diisi
        $saldoPindahan = 0;
        if (!empty($ffrom)) {
            $saldoPindahan = DB::table('sis_receivable as r')
                ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
                ->where('r.user_id', $user_id)
                ->where('p.payitem_type', 'saving')
                ->whereDate('r.tdate', '<', $ffrom)
                ->sum(DB::raw('COALESCE(r.credit, 0) - COALESCE(r.debit, 0)'));
        }

        // Ambil Daftar Transaksi sesuai filter tanggal (jika ada)
        $transQuery = DB::table('sis_receivable as r')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->where('r.user_id', $user_id)
            ->where('p.payitem_type', 'saving')
            ->select('r.*');

        if (!empty($ffrom)) {
            $transQuery->whereDate('r.tdate', '>=', $ffrom);
        }
        if (!empty($fto)) {
            $transQuery->whereDate('r.tdate', '<=', $fto);
        }

        $transactions = $transQuery->orderBy('r.tdate', 'asc')
            ->orderBy('r.id', 'asc')
            ->get();

        return view('admin.savings.print', [
            'identity'       => $identity,
            'transactions'   => $transactions,
            'saldo_pindahan' => $saldoPindahan,
            'ffrom'          => $ffrom,
            'fto'            => $fto
        ]);
    }

    private function checkApprovalSaving()
    {
        return true;
    }

    public function globalReport(Request $request)
    {
        $ffrom = $request->query('ffrom') ?? '1970-01-01';
        $fto   = $request->query('fto') ?? date('Y-m-d');

        $savings = DB::table('sis_receivable as r')
            ->join('sis_user as u', 'r.user_id', '=', 'u.id')
            ->join('sis_payitem as p', 'r.payitem_id', '=', 'p.id')
            ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
            ->leftJoin('sis_teacher as t', 'u.id', '=', 't.iduser')
            ->where('p.payitem_type', 'saving')
            ->whereDate('r.tdate', '>=', $ffrom)
            ->whereDate('r.tdate', '<=', $fto)
            ->select(
                'u.fullname', 'r.tdate', 'r.note', 'r.credit', 'r.debit', 'r.ref_no', 
                't.nik', 's.nis'
            )
            ->orderBy('r.id', 'asc')
            ->get();

        return view('admin.savings.p_trans', [
            'savings' => $savings,
            'ffrom'   => $ffrom,
            'fto'     => $fto
        ]);
    }
}