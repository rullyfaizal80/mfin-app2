<?php

namespace App\Http\Controllers\Fincom;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BatchController extends Controller
{
    private function getActiveUserId(): int
    {
        return (int) (Auth::id() ?? session('user_id') ?? session('id') ?? 1);
    }

    /**
     * Generate nomor referensi aman dengan lockForUpdate()
     */
    private function generateRefNo(string $prefix, string $table, string $ttype): string
    {
        $maxSeq = DB::table($table)
            ->where('ttype', $ttype)
            ->where('ref_no', 'like', $prefix . '/%')
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(ref_no, '/', -1) AS UNSIGNED)) as max_seq")
            ->lockForUpdate()
            ->value('max_seq');

        $next = ((int) $maxSeq) + 1;
        return $prefix . '/' . date('Y/M/d') . '/' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    private function generatePayrollRefNo(): string
    {
        $maxSeq = DB::table('sis_tsalary')
            ->where('ref_no', 'like', 'PAY/%')
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(ref_no, '/', -1) AS UNSIGNED)) as max_seq")
            ->lockForUpdate()
            ->value('max_seq');

        $next = ((int) $maxSeq) + 1;
        return 'PAY/' . date('Y/M/d') . '/' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * MENU DAFTAR PROSES PER PERIODE
     */
    public function lproc($period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period) {
            return redirect()->route('fincom.period.index')->with('error', 'Data periode tidak ditemukan.');
        }

        $page_title = 'Daftar Proses Periode';
        $ttype = $period->ttype;

        return view('fincom.batch.lproc', compact('period_id', 'ttype', 'page_title', 'period'));
    }

    public function procTuition($period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'student') {
            return redirect()->route('fincom.period.index')->with('error', 'Periode tidak valid untuk proses SPP.');
        }

        $page_title = 'Proses Tagihan SPP Bulanan';

        $baseQuery = function () use ($period) {
            return DB::table('sis_user')
                ->where('is_student', 'yes')
                ->where('is_active', 'yes')
                ->whereExists(function ($query) use ($period) {
                    $query->select(DB::raw(1))
                        ->from('sis_userpayitem as up')
                        ->join('sis_payitem as p', 'p.id', '=', 'up.payitem_id')
                        ->whereColumn('up.user_id', 'sis_user.id')
                        ->where('p.payitem_type', 'tuition')
                        ->where('up.pay_start', '<=', $period->period_start)
                        ->where('up.pay_end', '>=', $period->period_end);
                });
        };

        $total_siswa = $baseQuery()->count();

        // HANYA cek dari sis_logprocess (tanpa mengecualikan sis_treceivable)
        $sudah_proses = $baseQuery()
            ->whereIn('id', function ($sub) use ($period_id) {
                $sub->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->whereIn('proc_type', ['SPP', 'batch_proc_tuition']);
            })
            ->count();

        $belum_proses = max(0, $total_siswa - $sudah_proses);

        return view('fincom.batch.proc_tuition', compact(
            'period_id', 'period', 'page_title',
            'total_siswa', 'sudah_proses', 'belum_proses'
        ));
    }

    public function resetTuitionLog($period_id)
    {
        DB::table('sis_logprocess')
            ->where('period_id', $period_id)
            ->whereIn('proc_type', ['SPP', 'batch_proc_tuition'])
            ->delete();

        return back()->with('success', 'Log proses berhasil direset. Klik MULAI PROSES untuk men-generate komponen baru (tagihan lama tidak akan dobel).');
    }

    public function processChunk(Request $request, $period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'student') {
            return response()->json(['status' => 'error', 'message' => 'Periode tidak valid.']);
        }

        $chunkSize = 50;
        $processedCount = 0;
        $failedCount = 0;
        $errorMessages = [];
        $userIdLogin = $this->getActiveUserId();

        $students = DB::table('sis_user')
            ->where('is_student', 'yes')
            ->where('is_active', 'yes')
            ->whereExists(function ($query) use ($period) {
                $query->select(DB::raw(1))
                    ->from('sis_userpayitem as up')
                    ->join('sis_payitem as p', 'p.id', '=', 'up.payitem_id')
                    ->whereColumn('up.user_id', 'sis_user.id')
                    ->where('p.payitem_type', 'tuition')
                    ->where('up.pay_start', '<=', $period->period_start)
                    ->where('up.pay_end', '>=', $period->period_end);
            })
            ->whereNotIn('id', function ($query) use ($period_id) {
                $query->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->whereIn('proc_type', ['SPP', 'batch_proc_tuition']);
            })
            
            ->orderBy('fullname', 'asc')
            ->limit($chunkSize)
            ->get();

        if ($students->isEmpty()) {
            return response()->json(['status' => 'finished']);
        }

        $pdate = $period->period_start;

        foreach ($students as $student) {
            try {
                DB::beginTransaction();

                $user_id = $student->id;
                $now = now();

                $upitems = DB::table('sis_userpayitem as up')
                    ->join('sis_payitem as p', 'p.id', '=', 'up.payitem_id')
                    ->where('p.payitem_type', 'tuition')
                    ->where('up.user_id', $user_id)
                    ->where('up.pay_start', '<=', $period->period_start)
                    ->where('up.pay_end', '>=', $period->period_end)
                    ->select(
                        'up.user_id', 'up.payitem_id', 'up.payvalue', 'up.pay_repeat',
                        'up.pay_start', 'up.pay_end', 'p.payitem_code', 'p.title',
                        'p.coa_receivable', 'p.coa_revenue', 'p.coa_payable', 'p.coa_cash'
                    )
                    ->orderBy('p.ordering', 'asc')
                    ->get();

                // Saring terlebih dahulu item yang benar-benar belum ada & bernilai > 0 (cegah header Rp 0)
                $itemsToInsert = [];
                $tot_val = 0;

                foreach ($upitems as $upitem) {
                    if ((float) $upitem->payvalue <= 0) {
                        continue;
                    }

                    $tuition_date = date('Y-m-d');
                    if ($upitem->pay_repeat === 'yearly') {
                        $tuition_date = $upitem->pay_start;
                    } elseif ($upitem->pay_repeat === 'monthly') {
                        $tuition_date = $pdate;
                    }

                    $queryRcv = DB::table('sis_receivable')
                        ->where('payitem_id', $upitem->payitem_id)
                        ->where('user_id', $user_id);

                    if (in_array($upitem->pay_repeat, ['yearly', 'monthly'], true)) {
                        $queryRcv->where('tdate', $tuition_date);
                    }

                    if (!$queryRcv->exists()) {
                        $itemsToInsert[] = [
                            'meta'         => $upitem,
                            'tuition_date' => $tuition_date,
                        ];
                        $tot_val += (float) $upitem->payvalue;
                    }
                }

                if (!empty($itemsToInsert) && $tot_val > 0) {
                    $ucode = date('YmdHis') . mt_rand(10000, 99999);
                    $refNo = $this->generateRefNo('INV', 'sis_treceivable', 'tuition');
                    $noteHeader = sprintf('Tagihan periode: %s s/d %s', $period->period_start, $period->period_end);

                    // 1. Insert Header Jurnal Transaksi (sis_trans)
                    $tid = DB::table('sis_trans')->insertGetId([
                        'user_id'   => $user_id,
                        'ttype'     => 'SJ',
                        'ref_no'    => $refNo,
                        'tdate'     => $pdate,
                        'tvalue'    => $tot_val,
                        'note'      => $noteHeader,
                        'is_posted' => 'yes',
                        'cdate'     => $now,
                        'mdate'     => $now,
                        'mdate_by'  => $userIdLogin,
                        'ucode'     => $ucode,
                    ]);

                    // 2. Insert Header Piutang (sis_treceivable)
                    $treceivable_id = DB::table('sis_treceivable')->insertGetId([
                        'user_id'   => $user_id,
                        'ref_no'    => $refNo,
                        'tdate'     => $pdate,
                        'tvalue'    => $tot_val,
                        'note'      => $noteHeader,
                        'is_posted' => 'yes',
                        'cdate'     => $now,
                        'mdate'     => $now,
                        'mdate_by'  => $userIdLogin,
                        'tid'       => $tid,
                        'ttype'     => 'tuition',
                        'ucode'     => $ucode,
                    ]);

                    // 3. Insert Detail Piutang (sis_receivable) & Buku Besar (sis_ledger)
                    foreach ($itemsToInsert as $entry) {
                        $upitem = $entry['meta'];
                        $tuition_date = $entry['tuition_date'];
                        $nominal = (float) $upitem->payvalue;

                        DB::table('sis_receivable')->insert([
                            'treceivable_id' => $treceivable_id,
                            'user_id'        => $user_id,
                            'ref_no'         => $refNo,
                            'tdate'          => $tuition_date,
                            'payitem_id'     => $upitem->payitem_id,
                            'debit'          => $nominal,
                            'credit'         => 0,
                            'note'           => $upitem->title,
                            'tstat'          => 'unpaid',
                            'cdate'          => $now,
                            'mdate'          => $now,
                            'mdate_by'       => $userIdLogin,
                            'tid'            => $tid,
                        ]);

                        $debitCoa = (int) ($upitem->coa_receivable ?? 0);
                        $creditCoa = ((int) ($upitem->coa_revenue ?? 0) > 0)
                            ? (int) $upitem->coa_revenue
                            : (int) ($upitem->coa_payable ?? 0);

                        if ($debitCoa > 0 && $creditCoa > 0) {
                            DB::table('sis_ledger')->insert([
                                [
                                    'tid'        => $tid,
                                    'tdate'      => $pdate,
                                    'ttype'      => 'SJ',
                                    'ref_no'     => $refNo,
                                    'note'       => $upitem->title,
                                    'coa_code'   => $debitCoa,
                                    'debit'      => $nominal,
                                    'credit'     => 0,
                                    'is_posted'  => 'yes',
                                    'payitem_id' => $upitem->payitem_id,
                                ],
                                [
                                    'tid'        => $tid,
                                    'tdate'      => $pdate,
                                    'ttype'      => 'SJ',
                                    'ref_no'     => $refNo,
                                    'note'       => $upitem->title,
                                    'coa_code'   => $creditCoa,
                                    'debit'      => 0,
                                    'credit'     => $nominal,
                                    'is_posted'  => 'yes',
                                    'payitem_id' => $upitem->payitem_id,
                                ],
                            ]);
                        }
                    }
                }

                // 4. Catat Log Proses (standar proc_type CI2)
                DB::table('sis_logprocess')->insert([
                    'period_id' => $period_id,
                    'user_id'   => $user_id,
                    'cdate'     => $now,
                    'note'      => !empty($itemsToInsert) ? 'Sukses generate SPP' : 'Sudah ada / tidak ada item baru',
                    'proc_type' => 'batch_proc_tuition',
                ]);

                DB::commit();
                $processedCount++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $failedCount++;
                $errorMessages[] = $student->fullname . ': ' . $e->getMessage();
                Log::error('Batch SPP gagal untuk user_id ' . $student->id, ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'status'          => 'processing',
            'processed_count' => $processedCount,
            'failed_count'    => $failedCount,
            'errors'          => $errorMessages,
        ]);
    }

    /* =========================================================================
       BAGIAN 2: BATCH GAJI GURU - DRAFT
       ========================================================================= */

    public function procSalaryDraft($period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'teacher') {
            return redirect()->route('fincom.period.index')->with('error', 'Periode tidak valid untuk proses Gaji Guru.');
        }

        $page_title = 'Proses Draft Gaji Guru';

        $total_guru = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->count();

        $sudah_proses = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->whereIn('id', function ($sub) use ($period_id) {
                $sub->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->where('proc_type', 'batch_proc_salary_draft');
            })
            ->count();

        $has_final = DB::table('sis_salary')
            ->where('period_id', $period_id)
            ->where('salary_stat', 'final')
            ->exists();

        $belum_proses = max(0, $total_guru - $sudah_proses);

        return view('fincom.batch.proc_salary_draft', compact(
            'period_id', 'period', 'page_title',
            'total_guru', 'sudah_proses', 'belum_proses', 'has_final'
        ));
    }

    public function resetSalaryDraft($period_id)
    {
        $hasFinal = DB::table('sis_salary')
            ->where('period_id', $period_id)
            ->where('salary_stat', 'final')
            ->exists();

        if ($hasFinal) {
            return back()->with('error', 'Reset ditolak! Pada periode ini sudah ada gaji yang berstatus FINAL.');
        }

        DB::beginTransaction();
        try {
            DB::table('sis_salary')->where('period_id', $period_id)->delete();
            DB::table('sis_tsalary')->where('period_id', $period_id)->delete();
            DB::table('sis_logprocess')
                ->where('period_id', $period_id)
                ->whereIn('proc_type', ['batch_proc_salary_draft', 'batch_proc_salary_final'])
                ->delete();

            DB::commit();
            return back()->with('success', 'Seluruh draft gaji pada periode ini berhasil direset.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal reset draft: ' . $e->getMessage());
        }
    }

    public function processSalaryDraftChunk(Request $request, $period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'teacher') {
            return response()->json(['status' => 'error', 'message' => 'Periode tidak valid.']);
        }

        $chunkSize = 30;
        $processedCount = 0;
        $failedCount = 0;
        $errorMessages = [];
        $warnings = [];
        $userIdLogin = $this->getActiveUserId();

        $teachers = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->whereNotIn('id', function ($sub) use ($period_id) {
                $sub->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->where('proc_type', 'batch_proc_salary_draft');
            })
            ->orderBy('fullname', 'asc')
            ->limit($chunkSize)
            ->get();

        if ($teachers->isEmpty()) {
            return response()->json(['status' => 'finished']);
        }

        $periodAwal = $period->period_start;
        $periodAkhir = $period->period_end;
        $pdate = date('Y-m-d');

        foreach ($teachers as $teacher) {
            try {
                DB::beginTransaction();

                $user_id = $teacher->id;
                $now = now();

                $upitems = DB::table('sis_userpayitem as up')
                    ->join('sis_payitem as p', 'p.id', '=', 'up.payitem_id')
                    ->whereIn('p.payitem_type', ['salary', 'deposit', 'natura'])
                    ->where('up.user_id', $user_id)
                    ->select(
                        'up.user_id', 'up.payitem_id', 'up.payvalue', 'up.pay_repeat',
                        'up.pay_start', 'up.pay_end', 'p.payitem_code', 'p.title'
                    )
                    ->orderBy('p.ordering', 'asc')
                    ->get();

                if ($upitems->count() > 0) {
                    $ucode = date('YmdHis') . mt_rand(10000, 99999);
                    $tsalaryId = DB::table('sis_tsalary')->insertGetId([
                        'user_id'   => $user_id,
                        'period_id' => $period_id,
                        'ref_no'    => '',
                        'tdate'     => $pdate,
                        'note'      => sprintf('Gaji Periode %s/%s', date('d-M-Y', strtotime($periodAwal)), date('d-M-Y', strtotime($periodAkhir))),
                        'is_posted' => 'no',
                        'cdate'     => $now,
                        'mdate'     => $now,
                        'mdate_by'  => $userIdLogin,
                        'tid'       => 0,
                        'ucode'     => $ucode,
                    ]);

                    $ordering = 1;

                    // 1. Komponen Gaji, Deposit, Natura
                    foreach ($upitems as $upitem) {
                        $existsQuery = DB::table('sis_salary')
                            ->where('payitem_id', $upitem->payitem_id)
                            ->where('user_id', $user_id);

                        $tuitionDate = $pdate;
                        if ($upitem->pay_repeat === 'yearly') {
                            $existsQuery->whereYear('pdate', date('Y', strtotime($periodAkhir)));
                        } elseif ($upitem->pay_repeat === 'monthly') {
                            $existsQuery->where('period_id', $period_id);
                            $tuitionDate = $periodAwal;
                        }

                        if (!$existsQuery->exists()) {
                            DB::table('sis_salary')->insert([
                                'tsalary_id'  => $tsalaryId,
                                'pdate'       => $tuitionDate,
                                'user_id'     => $upitem->user_id,
                                'payitem_id'  => $upitem->payitem_id,
                                'payvalue'    => $upitem->payvalue,
                                'note'        => $upitem->title,
                                'salary_stat' => 'draft',
                                'period_id'   => $period_id,
                                'cdate'       => $now,
                                'mdate'       => $now,
                                'mdate_by'    => $userIdLogin,
                                'ordering'    => $ordering++,
                            ]);
                        }
                    }

                    // 2. Potongan Pinjaman (Loan)
                    $loans = DB::table('sis_receivable as r')
                        ->join('sis_userpayitem as up', function ($join) {
                            $join->on('up.payitem_id', '=', 'r.payitem_id')
                                ->on('up.user_id', '=', 'r.user_id');
                        })
                        ->whereIn('r.treceivable_id', function ($sub) {
                            $sub->select('id')->from('sis_treceivable')->where('ttype', 'loan');
                        })
                        ->where('r.user_id', $user_id)
                        ->where('r.tstat', 'unpaid')
                        ->whereBetween('r.tdate', [$periodAwal, $periodAkhir])
                        ->where('up.is_payroll', 'yes')
                        ->select('r.*')
                        ->get();

                    foreach ($loans as $loan) {
                        if ((float) $loan->credit > 0) {
                            DB::table('sis_salary')->insert([
                                'tsalary_id'  => $tsalaryId,
                                'pdate'       => $loan->tdate,
                                'user_id'     => $loan->user_id,
                                'payitem_id'  => $loan->payitem_id,
                                'payvalue'    => $loan->credit,
                                'note'        => $loan->note,
                                'salary_stat' => 'draft',
                                'period_id'   => $period_id,
                                'cdate'       => $now,
                                'mdate'       => $now,
                                'mdate_by'    => $userIdLogin,
                                'ordering'    => $ordering++,
                            ]);
                        }
                    }

                    // 3. Potongan Hutang / Tanggungan Siswa (paid_by)
                    $paidfors = DB::table('sis_receivable as r')
                        ->join('sis_payitem as p', 'p.id', '=', 'r.payitem_id')
                        ->leftJoin('sis_userpayitem as up', function ($join) {
                            $join->on('up.payitem_id', '=', 'r.payitem_id')
                                ->on('up.user_id', '=', 'r.user_id');
                        })
                        ->join('sis_user as u', 'u.id', '=', 'r.user_id')
                        ->whereIn('r.user_id', function ($sub) use ($user_id) {
                            $sub->select('id')->from('sis_user')->where('paid_by', $user_id);
                        })
                        ->where('p.payitem_type', 'tuition')
                        ->select(
                            'r.user_id', 'r.payitem_id', 'r.tdate',
                            'p.title', 'up.id as supi', 'u.fullname',
                            DB::raw('(SUM(r.debit) - SUM(r.credit)) as piu')
                        )
                        ->groupBy('r.user_id', 'r.payitem_id', 'r.tdate', 'p.title', 'up.id', 'u.fullname')
                        ->having('piu', '>', 0)
                        ->get();

                    foreach ($paidfors as $paid) {
                        $noteTgn = sprintf('(TGN %s %s): %s %s', $paid->title, $paid->tdate, $paid->fullname, $paid->piu);
                        if (empty($paid->supi)) {
                            $warnings[] = $teacher->fullname . ' - ' . $noteTgn . ' (setting userpayitem tanggungan belum ada)';
                            continue;
                        }

                        DB::table('sis_salary')->insert([
                            'tsalary_id'  => $tsalaryId,
                            'pdate'       => $paid->tdate,
                            'user_id'     => $user_id,
                            'payitem_id'  => $paid->payitem_id,
                            'payvalue'    => $paid->piu,
                            'note'        => $noteTgn,
                            'salary_stat' => 'draft',
                            'period_id'   => $period_id,
                            'cdate'       => $now,
                            'mdate'       => $now,
                            'mdate_by'    => $userIdLogin,
                            'ordering'    => $ordering++,
                            'paid_for'    => $paid->user_id,
                        ]);
                    }
                }

                DB::table('sis_logprocess')->insert([
                    'period_id' => $period_id,
                    'user_id'   => $user_id,
                    'cdate'     => $now,
                    'note'      => '',
                    'proc_type' => 'batch_proc_salary_draft',
                ]);

                DB::commit();
                $processedCount++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $failedCount++;
                $errorMessages[] = $teacher->fullname . ': ' . $e->getMessage();
                Log::error('Batch Draft Gaji gagal untuk user_id ' . $teacher->id, ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'status'          => 'processing',
            'processed_count' => $processedCount,
            'failed_count'    => $failedCount,
            'warnings'        => $warnings,
            'errors'          => $errorMessages,
        ]);
    }

    /* =========================================================================
       BAGIAN 3: BATCH GAJI GURU - FINALISASI
       ========================================================================= */

    public function procSalaryFinal($period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'teacher') {
            return redirect()->route('fincom.period.index')->with('error', 'Periode tidak valid untuk finalisasi Gaji Guru.');
        }

        $page_title = 'Proses Finalisasi Gaji Guru';

        $total_guru = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->count();

        $sudah_proses = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->whereIn('id', function ($sub) use ($period_id) {
                $sub->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->where('proc_type', 'batch_proc_salary_final');
            })
            ->count();

        $belum_proses = max(0, $total_guru - $sudah_proses);

        return view('fincom.batch.proc_salary_final', compact(
            'period_id', 'period', 'page_title',
            'total_guru', 'sudah_proses', 'belum_proses'
        ));
    }

    public function processSalaryFinalChunk(Request $request, $period_id)
    {
        $period = DB::table('sis_period')->where('id', $period_id)->first();
        if (!$period || $period->ttype !== 'teacher') {
            return response()->json(['status' => 'error', 'message' => 'Periode tidak valid.']);
        }

        $chunkSize = 30;
        $processedCount = 0;
        $failedCount = 0;
        $errorMessages = [];
        $userIdLogin = $this->getActiveUserId();

        $teachers = DB::table('sis_user')
            ->where('is_teacher', 'yes')
            ->where('is_active', 'yes')
            ->whereNotIn('id', function ($sub) use ($period_id) {
                $sub->select('user_id')->from('sis_logprocess')
                    ->where('period_id', $period_id)
                    ->where('proc_type', 'batch_proc_salary_final');
            })
            ->orderBy('fullname', 'asc')
            ->limit($chunkSize)
            ->get();

        if ($teachers->isEmpty()) {
            return response()->json(['status' => 'finished']);
        }

        foreach ($teachers as $teacher) {
            try {
                DB::beginTransaction();

                $user_id = $teacher->id;
                $now = now();

                $salaries = DB::table('sis_tsalary as ts')
                    ->join('sis_salary as s', 's.tsalary_id', '=', 'ts.id')
                    ->where('ts.user_id', $user_id)
                    ->where('ts.period_id', $period_id)
                    ->where('s.salary_stat', 'draft')
                    ->select('ts.*', DB::raw('MAX(s.pdate) as max_pdate'), DB::raw('SUM(s.payvalue) as total'))
                    ->groupBy('ts.id')
                    ->get();

                foreach ($salaries as $salary) {
                    $refNo = $this->generatePayrollRefNo();
                    $ucode = date('YmdHis') . mt_rand(10000, 99999);
                    $tdate = $salary->tdate ?: $salary->max_pdate;

                    $tid = DB::table('sis_trans')->insertGetId([
                        'user_id'   => $salary->user_id,
                        'ttype'     => 'CDCR',
                        'ref_no'    => $refNo,
                        'tdate'     => $tdate,
                        'tvalue'    => (float) $salary->total,
                        'note'      => $salary->note ?? '',
                        'is_posted' => 'yes',
                        'cdate'     => $salary->cdate ?? $now,
                        'mdate'     => $now,
                        'mdate_by'  => $userIdLogin,
                        'ucode'     => $ucode,
                    ]);

                    $draftItems = DB::table('sis_salary')
                        ->where('tsalary_id', $salary->id)
                        ->where('salary_stat', 'draft')
                        ->get();

                    foreach ($draftItems as $rcv) {
                        $pitem = DB::table('sis_payitem')->where('id', $rcv->payitem_id)->first();
                        $nominal = (float) $rcv->payvalue;

                        if ($pitem && $pitem->payitem_user === 'student') {
                            // Pelunasan tagihan siswa tanggungan
                            DB::table('sis_receivable')
                                ->where('user_id', $rcv->paid_for)
                                ->where('tdate', $rcv->pdate)
                                ->where('payitem_id', $rcv->payitem_id)
                                ->where('debit', $nominal)
                                ->where('tstat', 'unpaid')
                                ->update(['tstat' => 'paid', 'mdate' => $now, 'mdate_by' => $userIdLogin]);

                            DB::table('sis_receivable')->insert([
                                'treceivable_id' => 0,
                                'user_id'        => $rcv->paid_for,
                                'ref_no'         => $refNo,
                                'tdate'          => $rcv->pdate,
                                'payitem_id'     => $rcv->payitem_id,
                                'payfor'         => $rcv->pdate,
                                'debit'          => 0,
                                'credit'         => $nominal,
                                'cdate'          => $now,
                                'mdate'          => $now,
                                'mdate_by'       => $userIdLogin,
                                'tstat'          => 'paid',
                                'tid'            => $tid,
                                'note'           => $rcv->pdate . ' ' . $pitem->title,
                            ]);

                            if ($nominal > 0 && (int) ($pitem->coa_cash ?? 0) > 0 && (int) ($pitem->coa_receivable ?? 0) > 0) {
                                DB::table('sis_ledger')->insert([
                                    [
                                        'tid' => $tid, 'tdate' => $tdate, 'ttype' => 'CDCR', 'ref_no' => $refNo,
                                        'note' => $rcv->note ?: $pitem->title, 'coa_code' => $pitem->coa_cash,
                                        'debit' => $nominal, 'credit' => 0, 'is_posted' => 'yes', 'payitem_id' => $rcv->payitem_id,
                                    ],
                                    [
                                        'tid' => $tid, 'tdate' => $tdate, 'ttype' => 'CDCR', 'ref_no' => $refNo,
                                        'note' => $rcv->note ?: $pitem->title, 'coa_code' => $pitem->coa_receivable,
                                        'debit' => 0, 'credit' => $nominal, 'is_posted' => 'yes', 'payitem_id' => $rcv->payitem_id,
                                    ],
                                ]);
                            }
                        } else {
                            // Komponen gaji / potongan pinjaman guru
                            DB::table('sis_receivable')
                                ->where('user_id', $rcv->user_id)
                                ->where('tdate', $rcv->pdate)
                                ->where('payitem_id', $rcv->payitem_id)
                                ->where('credit', $nominal)
                                ->where('tstat', 'unpaid')
                                ->update(['tstat' => 'paid', 'mdate' => $now, 'mdate_by' => $userIdLogin]);

                            if ($pitem && $nominal > 0) {
                                $coaCash = (int) (($rcv->coa_cash ?? 0) > 0 ? $rcv->coa_cash : ($pitem->coa_cash ?? 0));
                                $coaCounter = ((int) ($pitem->coa_cost ?? 0) > 0)
                                    ? (int) $pitem->coa_cost
                                    : (((int) ($pitem->coa_payable ?? 0) > 0)
                                        ? (int) $pitem->coa_payable
                                        : (int) ($pitem->coa_receivable ?? 0));

                                if ($coaCash > 0 && $coaCounter > 0) {
                                    DB::table('sis_ledger')->insert([
                                        [
                                            'tid' => $tid, 'tdate' => $tdate, 'ttype' => 'CDCR', 'ref_no' => $refNo,
                                            'note' => $rcv->note ?: $pitem->title, 'coa_code' => $coaCounter,
                                            'debit' => $nominal, 'credit' => 0, 'is_posted' => 'yes', 'payitem_id' => $rcv->payitem_id,
                                        ],
                                        [
                                            'tid' => $tid, 'tdate' => $tdate, 'ttype' => 'CDCR', 'ref_no' => $refNo,
                                            'note' => $rcv->note ?: $pitem->title, 'coa_code' => $coaCash,
                                            'debit' => 0, 'credit' => $nominal, 'is_posted' => 'yes', 'payitem_id' => $rcv->payitem_id,
                                        ],
                                    ]);
                                }
                            }
                        }

                        DB::table('sis_salary')->where('id', $rcv->id)->update([
                            'salary_stat' => 'final',
                            'mdate'       => $now,
                            'mdate_by'    => $userIdLogin,
                        ]);
                    }

                    DB::table('sis_tsalary')->where('id', $salary->id)->update([
                        'ref_no'    => $refNo,
                        'tid'       => $tid,
                        'is_posted' => 'yes',
                        'mdate'     => $now,
                        'mdate_by'  => $userIdLogin,
                    ]);
                }

                DB::table('sis_logprocess')->insert([
                    'period_id' => $period_id,
                    'user_id'   => $user_id,
                    'cdate'     => $now,
                    'note'      => '',
                    'proc_type' => 'batch_proc_salary_final',
                ]);

                DB::commit();
                $processedCount++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $failedCount++;
                $errorMessages[] = $teacher->fullname . ': ' . $e->getMessage();
                Log::error('Batch Final Gaji gagal untuk user_id ' . $teacher->id, ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'status'          => 'processing',
            'processed_count' => $processedCount,
            'failed_count'    => $failedCount,
            'errors'          => $errorMessages,
        ]);
    }
}