<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportStudentController extends Controller
{
    /**
     * HALAMAN UTAMA (INDEX) & ENDPOINT AJAX TABEL
     */
    public function index(Request $request)
    {
        // Jika request berasal dari AJAX, langsung kembalikan partial tabel
        if ($request->ajax()) {
            $perPage = $request->input('per_page', 10);
            $students = $this->buildQuery($request)
                ->orderBy('u.fullname', 'asc')
                ->paginate($perPage)
                ->withQueryString();

            return view('school.reportstudent._table', [
                'students' => $students
            ]);
        }

        // Initial load: hanya ambil data master dropdown agar halaman cepat terbuka
        $schools = DB::table('sis_cschool')->orderBy('name', 'asc')->get();

        return view('school.reportstudent.index', [
            'schools' => $schools,
            'req'     => $request
        ]);
    }

    /**
     * HALAMAN CETAK (PRINT)
     */
    public function print(Request $request)
    {
        $students = $this->buildQuery($request)
            ->orderBy('u.fullname', 'asc')
            ->get();

        $filterTitle = "Semua Sekolah";
        if ($request->filled('school_id') && $request->school_id != '0') {
            $school = DB::table('sis_cschool')->where('id', $request->school_id)->first();
            if ($school) {
                $filterTitle = $school->name;
            }
        }

        return view('school.reportstudent.print', [
            'students'    => $students,
            'filterTitle' => $filterTitle,
            'req'         => $request
        ]);
    }

    /**
     * PRIVATE: Helper Query Builder (Anti Duplikat Siswa)
     */
    private function buildQuery(Request $request)
    {
        // Subquery untuk mengambil 1 ID riwayat kelas terakhir per siswa agar tidak ganda
        $latestClassSub = DB::table('sis_class_user')
            ->select('user_id', DB::raw('MAX(id) as latest_cu_id'))
            ->groupBy('user_id');

        $query = DB::table('sis_student as s')
            ->join('sis_user as u', 's.id', '=', 'u.id')
            ->leftJoinSub($latestClassSub, 'lcu', function ($join) {
                $join->on('u.id', '=', 'lcu.user_id');
            })
            ->leftJoin('sis_class_user as cu', 'lcu.latest_cu_id', '=', 'cu.id')
            ->leftJoin('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->leftJoin('sis_cschool as sch', 'cl.cschool_id', '=', 'sch.id')
            ->leftJoin('sis_user as father', 's.father_id', '=', 'father.id')
            ->leftJoin('sis_user as mother', 's.mother_id', '=', 'mother.id')
            ->select(
                'u.id as user_id',
                's.nis',
                'u.fullname',
                'u.dateofbirth',
                'u.street',
                'u.city',
                DB::raw("CONCAT_WS(', ', NULLIF(u.street, ''), NULLIF(u.city, '')) as full_address"),
                'cl.title as class_name',
                'sch.name as school_name',
                'sch.id as school_id',
                'father.fullname as father_name',
                'mother.fullname as mother_name'
            )
            ->where('u.is_student', 'yes');

        // Filter Sekolah
        if ($request->filled('school_id') && $request->school_id != '0') {
            $query->where('cl.cschool_id', $request->school_id);
        }

        // Filter NIS / NISN
        if ($request->filled('snis')) {
            $nis = $request->snis;
            $query->where(function ($q) use ($nis) {
                $q->where('s.nis', 'like', '%' . $nis . '%')
                  ->orWhere('s.nin', 'like', '%' . $nis . '%');
            });
        }

        // Filter Nama Siswa
        if ($request->filled('snama')) {
            $query->where('u.fullname', 'like', '%' . $request->snama . '%');
        }

        // Filter Nama Orang Tua
        if ($request->filled('sortu')) {
            $keyword = $request->sortu;
            $query->where(function ($q) use ($keyword) {
                $q->where('father.fullname', 'like', '%' . $keyword . '%')
                  ->orWhere('mother.fullname', 'like', '%' . $keyword . '%');
            });
        }

        // Filter Alamat (Dibungkus closure agar orWhere tidak merusak filter lain)
        if ($request->filled('salamat')) {
            $alamat = $request->salamat;
            $query->where(function ($q) use ($alamat) {
                $q->where('u.street', 'like', '%' . $alamat . '%')
                  ->orWhere('u.city', 'like', '%' . $alamat . '%');
            });
        }

        return $query;
    }
}