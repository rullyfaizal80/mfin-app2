<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportTeacherController extends Controller
{
    /**
     * HALAMAN UTAMA (INDEX)
     */
    public function index(Request $request)
    {
        // 1. QUERY UTAMA GURU
        $query = DB::table('sis_teacher as t')
            ->join('sis_user as u', 't.id', '=', 'u.id')
            ->select(
                'u.id',
                't.nik', 
                'u.fullname',
                'u.placeofbirth',
                'u.dateofbirth',
                'u.home_phone',
                'u.mobile_phone',
                'u.email',
                'u.is_active'
            )
            ->where('u.is_teacher', 'yes');

        // 2. FILTER LOGIC
        if ($request->filled('snik')) {
            $query->where('t.nik', 'like', '%' . $request->snik . '%');
        }

        if ($request->filled('snama')) {
            $query->where('u.fullname', 'like', '%' . $request->snama . '%');
        }

        // Filter Masa Kerja (Tahun) - Presisi persis CI2
        if ($request->filled('smasa')) {
            $masaTahun = (int) $request->smasa;
            
            $subQuery = DB::table('sis_work_experience')
                ->select(
                    'teacher_id', 
                    DB::raw('ROUND(DATEDIFF(MAX(IFNULL(end_date, NOW())), MIN(start_date))/360) as masa_kerja')
                )
                ->groupBy('teacher_id');

            $query->joinSub($subQuery, 'we', function ($join) {
                $join->on('t.id', '=', 'we.teacher_id');
            })->where('we.masa_kerja', $masaTahun);
        }

        // 3. EKSEKUSI PAGINASI
        $perPage = (int) $request->input('per_page', 10);
        $teachers = $query->orderBy('u.fullname', 'asc')
                          ->paginate($perPage)
                          ->withQueryString();

        return view('reports.rep_teacher.index', [
            'teachers' => $teachers,
            'req' => $request
        ]);
    }

    /**
     * HALAMAN DETAIL (REPORT BIODATA GURU)
     */
    public function detail($id)
    {
        // 1. Data Pribadi & Detail Tambahan Guru (Lengkap)
        $teacher = DB::table('sis_user as u')
            ->join('sis_teacher as t', 'u.id', '=', 't.id')
            ->where('u.id', $id)
            ->select(
                'u.*', 
                't.nik', 
                't.grade',
                't.license_no',
                't.foundation_license_no',
                't.career_objective',
                't.training',
                't.organization',
                't.skill',
                't.reference',
                't.note'
            )
            ->first();

        if (!$teacher) abort(404);

        // 2. Data Pengalaman Kerja (Riwayat Pekerjaan)
        $experience = DB::table('sis_work_experience')
            ->where('teacher_id', $id)
            ->orderBy('start_date', 'desc')
            ->get();

        return view('reports.rep_teacher.detail', [
            'teacher' => $teacher,
            'experience' => $experience
        ]);
    }
}