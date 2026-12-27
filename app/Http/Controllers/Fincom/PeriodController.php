<?php

namespace App\Http\Controllers\Fincom;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PeriodController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->get('fyear', date('Y'));

        $periods = DB::table('sis_period')
            ->whereYear('period_start', $year)
            ->orderBy('period_start', 'asc')
            ->orderBy('id', 'asc') // Selaras dengan CI2
            ->get();

        $page_title = "Daftar Periode";

        return view('fincom.period.index', compact('periods', 'year', 'page_title'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'period_start' => 'required|date',
            'period_end'   => 'required|date|after_or_equal:period_start',
            'ttype'        => 'required|in:student,teacher',
            'note'         => 'nullable|string',
        ], [
            'period_end.after_or_equal' => 'Tanggal Sampai tidak boleh lebih kecil dari Tanggal Mulai.',
        ]);

        DB::table('sis_period')->insert([
            'period_start' => $validated['period_start'],
            'period_end'   => $validated['period_end'],
            'note'         => $validated['note'] ?? '',
            'ttype'        => $validated['ttype'],
            'ucode'        => date('YmdHis') . mt_rand(10000, 99999),
            'cdate'        => now(),
            'mdate'        => now(),
            'mdate_by'     => Auth::id() ?? session('user_id') ?? 1,
        ]);

        return redirect()
            ->route('fincom.period.index', ['fyear' => date('Y', strtotime($validated['period_start']))])
            ->with('success', 'Periode baru berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'period_start' => 'required|date',
            'period_end'   => 'required|date|after_or_equal:period_start',
            'ttype'        => 'required|in:student,teacher',
            'note'         => 'nullable|string',
        ], [
            'period_end.after_or_equal' => 'Tanggal Sampai tidak boleh lebih kecil dari Tanggal Mulai.',
        ]);

        DB::table('sis_period')->where('id', $id)->update([
            'period_start' => $validated['period_start'],
            'period_end'   => $validated['period_end'],
            'note'         => $validated['note'] ?? '',
            'ttype'        => $validated['ttype'],
            'mdate'        => now(),
            'mdate_by'     => Auth::id() ?? session('user_id') ?? 1,
        ]);

        return redirect()
            ->route('fincom.period.index', ['fyear' => date('Y', strtotime($validated['period_start']))])
            ->with('success', 'Data periode berhasil diperbarui.');
    }

    public function destroy($id)
    {
        try {
            DB::table('sis_period')->where('id', $id)->delete();
            return back()->with('success', 'Data periode berhasil dihapus.');
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 1451 || $e->getCode() == '23000') {
                return back()->with('error', 'Gagal dihapus! Periode ini sudah digunakan dalam transaksi/proses lain.');
            }
            return back()->with('error', 'Terjadi kesalahan saat menghapus data.');
        }
    }
}