<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SchoolReportController extends Controller
{
    /**
     * HALAMAN UTAMA (INDEX) - DIBUKA INSTAN < 0.1 DETIK
     */
    public function index(Request $request)
    {
        // 1. AMBIL LIST KELAS UNTUK DROPDOWN (QUERY RINGAN)
        $classList = DB::table('sis_class_list as cl')
            ->join('sis_csubject as s', 'cl.csubject_id', '=', 's.id')
            ->join('sis_cyear as cy', 'cl.cyear_id', '=', 'cy.id') 
            ->select('cl.id', 'cl.title', 's.title as subject', 'cy.title as year_title')
            ->orderBy('cy.date_start', 'desc')
            ->orderBy('cl.title', 'asc')
            ->get();

        // 2. Default Checkbox State
        if (!$request->has('filter_btn') && !$request->has('page') && !$request->has('search')) {
            $request->merge([
                'nis' => 'on', 'fullname_sis' => 'on', 'old' => 'on',      
                'adress' => 'on', 'no_hp' => null, 'fullname_par' => null 
            ]);
        }

        // JIKA PERMINTAAN DARI AJAX FETCH (Memuat Tabel Data)
        if ($request->ajax()) {
            $query = DB::table('sis_user as u')
                ->join('sis_student as s', 'u.id', '=', 's.id') 
                ->leftJoin('sis_class_user as cu', 'u.id', '=', 'cu.user_id') 
                ->leftJoin('sis_user as father', 's.father_id', '=', 'father.id')
                ->leftJoin('sis_user as mother', 's.mother_id', '=', 'mother.id')
                ->select(
                    'u.id as user_id', 
                    'u.fullname', 
                    'u.placeofbirth', 
                    'u.dateofbirth',
                    'u.mobile_phone', 
                    'u.home_phone', 
                    'u.gender',
                    'u.street',
                    'u.city',
                    's.nis',
                    'father.fullname as father_name',
                    'mother.fullname as mother_name'
                )
                ->where('u.is_student', 'yes'); 

            // Filter Kelas
            $classId = $request->fclass_list;
            if ($request->filled('fclass_list') && $classId != '0' && $classId != 'all') {
                $query->where('cu.class_list_id', $classId);
            }

            // Filter Search Keyword
            if ($request->filled('search')) {
                $keyword = $request->search;
                $query->where(function($q) use ($keyword) {
                    $q->where('u.fullname', 'like', "%{$keyword}%")
                      ->orWhere('s.nis', 'like', "%{$keyword}%");
                });
            }

            $perPage = (int) $request->input('per_page', 10); 
            if (!in_array($perPage, [10, 25, 50, 100])) {
                $perPage = 10;
            }

            $students = $query->groupBy([
                    'u.id', 'u.fullname', 'u.placeofbirth', 'u.dateofbirth',
                    'u.mobile_phone', 'u.home_phone', 'u.gender', 'u.street',
                    'u.city', 's.nis', 'father.fullname', 'mother.fullname'
                ])
                ->orderBy('u.fullname', 'asc')
                ->paginate($perPage)
                ->withQueryString();

            foreach ($students as $st) {
                $st->full_address = trim(($st->street ? $st->street . ', ' : '') . ($st->city ?? ''));
            }

            // Return partial view khusus tabel saja
            return view('school.report._student_table', [
                'students' => $students,
                'req' => $request
            ]);
        }

        // JIKA BUKAN AJAX (PERTAMA KALI MENU DIKLIK) -> RETURN VIEW UTAMA TANPA QUERY TUNGGU
        return view('school.report.index', [
            'classList' => $classList,
            'req' => $request
        ]);
    }

    /**
     * HALAMAN CETAK (PRINT)
     */
    public function print(Request $request)
    {
        $classId = $request->fclass_list;

        // 1. Header Laporan
        $classTitle = "SEMUA DATA SISWA AKTIF"; 
        $subjectTitle = "Tahun Ajaran: " . date('Y');

        if ($classId && $classId != '0' && $classId != 'all') {
            $classInfo = DB::table('sis_class_list as cl')
                ->join('sis_csubject as s', 'cl.csubject_id', '=', 's.id')
                ->join('sis_cyear as cy', 'cl.cyear_id', '=', 'cy.id') 
                ->where('cl.id', $classId)
                ->select('cl.title', 's.title as subject', 'cy.title as year_title')
                ->first();
            
            if ($classInfo) {
                $classTitle = "KELAS: " . strtoupper($classInfo->title);
                $subjectTitle = strtoupper($classInfo->subject) . " (" . $classInfo->year_title . ")";
            }
        }

        // 2. Definisi Kolom Cetak Dinamis
        $columns = [];
        $columns['NO'] = 'no'; 

        if ($request->has('nis'))           $columns['NIS'] = 'nis';
        if ($request->has('fullname_sis'))  $columns['NAMA SISWA'] = 'fullname';
        
        if ($request->has('old')) {
            $columns['L/P'] = 'gender';
            $columns['TGL LAHIR'] = 'dob'; 
        }

        if ($request->has('adress'))        $columns['ALAMAT'] = 'full_address';
        if ($request->has('no_hp'))         $columns['NO HP'] = 'mobile_phone';
        if ($request->has('fullname_par'))  $columns['ORANG TUA'] = 'parents'; 

        // 3. Query Data Siswa (Fixed GroupBy)
        $query = DB::table('sis_user as u')
            ->join('sis_student as s', 'u.id', '=', 's.id')
            ->leftJoin('sis_class_user as cu', 'u.id', '=', 'cu.user_id')
            ->leftJoin('sis_user as father', 's.father_id', '=', 'father.id')
            ->leftJoin('sis_user as mother', 's.mother_id', '=', 'mother.id')
            ->select(
                'u.id as user_id',
                'u.fullname', 'u.dateofbirth', 'u.gender', 'u.mobile_phone', 'u.street', 'u.city',
                's.nis',
                'father.fullname as father_name',
                'mother.fullname as mother_name'
            )
            ->where('u.is_student', 'yes');

        if ($classId && $classId != '0' && $classId != 'all') {
            $query->where('cu.class_list_id', $classId);
        }

        $students = $query->groupBy([
                'u.id',
                'u.fullname', 'u.dateofbirth', 'u.gender', 'u.mobile_phone', 'u.street', 'u.city',
                's.nis',
                'father.fullname',
                'mother.fullname'
            ])
            ->orderBy('u.fullname', 'asc')
            ->get();

        // 4. Formatting Data di PHP
        $data = [];
        $no = 1;
        foreach ($students as $row) {
            $item = new \stdClass();
            $item->no = $no++;
            $item->nis = $row->nis;
            $item->fullname = strtoupper($row->fullname);
            
            $item->gender = ($row->gender == 'L' || $row->gender == 'M') ? 'L' : 'P';
            $item->dob = $row->dateofbirth ? date('d M Y', strtotime($row->dateofbirth)) : '-';
            
            $item->full_address = trim(($row->street ? $row->street . ', ' : '') . ($row->city ?? '-'));
            $item->mobile_phone = $row->mobile_phone ?: '-';

            $ayah = $row->father_name ?? '-';
            $ibu  = $row->mother_name ?? '-';
            $item->parents = "Ayah: $ayah\nIbu: $ibu"; 
            
            $data[] = $item;
        }

        return view('school.report.print', [
            'classTitle' => $classTitle,
            'subjectTitle' => $subjectTitle,
            'students' => $data,
            'columns' => $columns
        ]);
    }

    /**
     * HALAMAN DETAIL BIODATA
     */
    public function detail($user_id)
    {
        $student = DB::table('sis_user as u')
            ->leftJoin('sis_student as s', 'u.id', '=', 's.id')
            ->leftJoin('sis_user as father', 's.father_id', '=', 'father.id')
            ->leftJoin('sis_user as mother', 's.mother_id', '=', 'mother.id')
            ->leftJoin('sis_user as guardian', 's.parent_id', '=', 'guardian.id')
            ->where('u.id', $user_id)
            ->select(
                'u.*',
                's.nis', 's.nin', 's.height', 's.weight', 's.cronic_desease',
                's.parent_relation', 's.live_with', 's.birthorder', 's.total_sibling',
                's.distancetoschool', 's.gotoschool_with',
                'father.fullname as father_name', 'father.mobile_phone as father_phone',
                'mother.fullname as mother_name', 'mother.mobile_phone as mother_phone',
                'guardian.fullname as guardian_name'
            )
            ->first();

        if (!$student) abort(404);

        $historyKelas = DB::table('sis_class_user as cu')
            ->join('sis_class_list as cl', 'cu.class_list_id', '=', 'cl.id')
            ->join('sis_csubject as s', 'cl.csubject_id', '=', 's.id')
            ->join('sis_cyear as cy', 'cl.cyear_id', '=', 'cy.id')
            ->where('cu.user_id', $user_id)
            ->orderBy('cy.date_start', 'desc')
            ->select(
                'cl.title as class_name',
                's.title as subject',
                'cy.title as year',
                'cu.is_active'
            )
            ->get();

        $activeClass = $historyKelas->where('is_active', 'yes')->first();
        $className = $activeClass ? $activeClass->class_name : '-';

        return view('school.report.detail', [
            'student' => $student,
            'className' => $className,
            'historyKelas' => $historyKelas
        ]);
    }
}