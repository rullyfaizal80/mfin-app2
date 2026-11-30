<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    /**
     * Menampilkan daftar siswa dengan Live Search & Server-Side Pagination
     */
    public function index(Request $request)
    {
        $searchTerm = $request->query('search');
        $perPage = $request->query('perPage', 10);

        // Memetakan query persis seperti ax_get_student CI2
        $query = DB::table('sis_student')
            ->join('sis_user', 'sis_student.id', '=', 'sis_user.id')
            ->where('sis_user.is_student', 'yes')
            ->select(
                'sis_user.id',
                'sis_student.nis',
                'sis_user.fullname',
                'sis_user.dateofbirth',
                'sis_user.gender',
                'sis_user.mobile_phone',
                'sis_user.home_phone'
            );

        if ($searchTerm) {
            $query->where(function ($q) use ($searchTerm) {
                $q->where('sis_student.nis', 'like', '%' . $searchTerm . '%')
                  ->orWhere('sis_user.fullname', 'like', '%' . $searchTerm . '%');
            });
        }

        $query->orderBy('sis_user.fullname', 'asc');

        $students = $query->paginate($perPage)->withQueryString();

        if ($request->ajax()) {
            return view('admin.student._student_table', ['students' => $students]);
        }

        return view('admin.student.index', [
            'students'   => $students,
            'searchTerm' => $searchTerm,
            'perPage'    => $perPage
        ]);
    }

    /**
     * Form Tambah Siswa Baru
     */
    public function create()
    {
        $parents = DB::table('sis_user')
                    ->where('is_parent', 'yes')
                    ->orderBy('fullname', 'asc')
                    ->get(['id', 'fullname']);

        return view('admin.student.create', [
            'parents' => $parents
        ]);
    }

    /**
     * Menyimpan Data Siswa Baru (2 Tabel secara Atomic)
     */
    public function store(Request $request)
    {
        // 1. Validasi Input
        $request->validate([
            'fullname'  => 'required|string|max:255',
            'is_active' => 'required|string',
            'nis'       => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique('sis_student', 'nis'),
                Rule::unique('sis_user', 'username')
            ],
            'email'     => 'nullable|email|max:255|unique:sis_user,email',
        ], [
            'nis.alpha_dash' => 'NIS hanya boleh berisi huruf, angka, strip (-), dan underscore (_).',
            'nis.unique'     => 'NIS ini sudah terdaftar.',
            'email.unique'   => 'Email ini sudah terdaftar.',
        ]);

        // 2. Olah Nilai Radio Button (Jarak & Pergi ke Sekolah)
        $distancetoschool = $request->distancetoschool1 === 'other'
            ? ($request->distancetoschool2 ?? '')
            : ($request->distancetoschool1 ?? '');

        $gotoschool_with = $request->gotoschool_with1 === 'other'
            ? ($request->gotoschool_with2 ?? '')
            : ($request->gotoschool_with1 ?? '');

        $existingUserId = $request->input('user_id', 0);

        // 3. Eksekusi Transaksi Database
        DB::transaction(function () use ($request, $distancetoschool, $gotoschool_with, $existingUserId) {
            
            $studentId = $existingUserId;

            // Jika bukan dari user_id existing (artinya buat user baru dari nol)
            if (!$studentId || $studentId == "0") {
                $activation = rand(1000, 9999) . date('YmdHis');

                $studentId = DB::table('sis_user')->insertGetId([
                    'fullname'     => $request->fullname,
                    'nickname'     => $request->nickname ?? '',
                    'username'     => $request->nis,
                    'password'     => Hash::make($request->nis), // Password default = NIS
                    'placeofbirth' => $request->placeofbirth ?? '',
                    'dateofbirth'  => $request->dateofbirth ?: null,
                    'gender'       => $request->gender ?? 'M',
                    'street'       => $request->street ?? '',
                    'city'         => $request->city ?? '',
                    'province'     => $request->province ?? '',
                    'country'      => $request->country ?? '',
                    'postalcode'   => $request->postalcode ?? '',
                    'home_phone'   => $request->home_phone ?? '',
                    'mobile_phone' => $request->mobile_phone ?? '',
                    'email'        => $request->email ?? '',
                    'religion'     => $request->religion ?? '',
                    'is_active'    => $request->is_active,
                    'activation'   => $activation,
                    'is_student'   => 'yes',
                    'is_admin'     => 'no',
                    'is_parent'    => 'no',
                    'is_teacher'   => 'no',
                    'is_educator'  => 'no',
                    'is_company'   => 'no',
                    'created'      => now(),
                    'updated'      => now(),
                    'update_by'    => session('user_id') ?? 1,
                ]);
            } else {
                // Jika user_id sudah ada, pastikan flag is_student diupdate ke 'yes'
                DB::table('sis_user')->where('id', $studentId)->update([
                    'is_student' => 'yes',
                    'updated'    => now(),
                    'update_by'  => session('user_id') ?? 1,
                ]);
            }

            // Simpan Detail Ke Tabel sis_student
            DB::table('sis_student')->insert([
                'id'                 => $studentId,
                'nis'                => $request->nis,
                'nin'                => $request->nin ?? '',
                'parent_relation'    => $request->parent_relation ?? '',
                'mothertongue'       => $request->mothertongue ?? '',
                'birthorder'         => $request->birthorder ?? '',
                'total_sibling'      => $request->total_sibling ?? '',
                'total_stepbrother'  => $request->total_stepbrother ?? '',
                'total_fosterbrother'=> $request->total_fosterbrother ?? '',
                'live_with'          => $request->live_with ?? '',
                'distancetoschool'   => $distancetoschool,
                'gotoschool_with'    => $gotoschool_with,
                'weight'             => $request->weight ?? 0,
                'height'             => $request->height ?? 0,
                'cronic_desease'     => $request->cronic_desease ?? '',
                'severe_desease'     => $request->severe_desease ?? '',
                'father_id'          => $request->father_id ?? 0,
                'mother_id'          => $request->mother_id ?? 0,
                'parent_id'          => $request->parent_id ?? 0,
                'created'            => now(),
                'updated'            => now(),
                'update_by'          => session('user_id') ?? 1,
            ]);
        });

        return redirect()->route('student.index')
                         ->with('success', 'Data siswa baru berhasil ditambahkan.');
    }

    /**
     * Form Edit Siswa
     */
    public function edit(string $id)
    {
        $student = DB::table('sis_user')
                    ->join('sis_student', 'sis_user.id', '=', 'sis_student.id')
                    ->where('sis_user.id', $id)
                    ->select(
                        'sis_user.*', 
                        'sis_student.*',
                        'sis_user.id as id'
                    )
                    ->first();

        if (!$student) {
            return redirect()->route('student.index')->with('error', 'Data siswa tidak ditemukan.');
        }

        $parents = DB::table('sis_user')
                    ->where('is_parent', 'yes')
                    ->orderBy('fullname', 'asc')
                    ->get(['id', 'fullname']);

        // Pemisahan Pilihan Radio Button
        $distanceOptions = ['<1 km', '1-5 km', '> 5km'];
        $gotoOptions     = ['antar jemput orang tua', 'antar jemput langganan', 'sendiri'];

        $student->distancetoschool1 = in_array($student->distancetoschool, $distanceOptions) ? $student->distancetoschool : 'other';
        $student->distancetoschool2 = in_array($student->distancetoschool, $distanceOptions) ? '' : $student->distancetoschool;

        $student->gotoschool_with1 = in_array($student->gotoschool_with, $gotoOptions) ? $student->gotoschool_with : 'other';
        $student->gotoschool_with2 = in_array($student->gotoschool_with, $gotoOptions) ? '' : $student->gotoschool_with;

        return view('admin.student.edit', [
            'student' => $student,
            'parents' => $parents
        ]);
    }

    /**
     * Memperbarui Data Siswa di Database
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'fullname'  => 'required|string|max:255',
            'is_active' => 'required|string',
            'nis'       => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique('sis_student', 'nis')->ignore($id),
                Rule::unique('sis_user', 'username')->ignore($id)
            ],
            'email'     => [
                'nullable', 'email', 'max:255',
                Rule::unique('sis_user', 'email')->ignore($id)
            ],
        ], [
            'nis.alpha_dash' => 'NIS hanya boleh berisi huruf, angka, strip (-), dan underscore (_).',
            'nis.unique'     => 'NIS ini sudah terdaftar.',
            'email.unique'   => 'Email ini sudah terdaftar.',
        ]);

        $distancetoschool = $request->distancetoschool1 === 'other'
            ? ($request->distancetoschool2 ?? '')
            : ($request->distancetoschool1 ?? '');

        $gotoschool_with = $request->gotoschool_with1 === 'other'
            ? ($request->gotoschool_with2 ?? '')
            : ($request->gotoschool_with1 ?? '');

        DB::transaction(function () use ($request, $id, $distancetoschool, $gotoschool_with) {
            
            // 1. Update sis_user
            DB::table('sis_user')->where('id', $id)->update([
                'fullname'     => $request->fullname,
                'nickname'     => $request->nickname ?? '',
                'username'     => $request->nis,
                'placeofbirth' => $request->placeofbirth ?? '',
                'dateofbirth'  => $request->dateofbirth ?: null,
                'gender'       => $request->gender ?? 'M',
                'street'       => $request->street ?? '',
                'city'         => $request->city ?? '',
                'province'     => $request->province ?? '',
                'country'      => $request->country ?? '',
                'postalcode'   => $request->postalcode ?? '',
                'home_phone'   => $request->home_phone ?? '',
                'mobile_phone' => $request->mobile_phone ?? '',
                'email'        => $request->email ?? '',
                'religion'     => $request->religion ?? '',
                'is_active'    => $request->is_active,
                'updated'      => now(),
                'update_by'    => session('user_id') ?? 1,
            ]);

            // 2. Update sis_student
            DB::table('sis_student')->where('id', $id)->update([
                'nis'                => $request->nis,
                'nin'                => $request->nin ?? '',
                'father_id'          => $request->father_id ?? 0,
                'mother_id'          => $request->mother_id ?? 0,
                'parent_id'          => $request->parent_id ?? 0,
                'parent_relation'    => $request->parent_relation ?? '',
                'mothertongue'       => $request->mothertongue ?? '',
                'birthorder'         => $request->birthorder ?? '',
                'total_sibling'      => $request->total_sibling ?? '',
                'total_stepbrother'  => $request->total_stepbrother ?? '',
                'total_fosterbrother'=> $request->total_fosterbrother ?? '',
                'live_with'          => $request->live_with ?? '',
                'distancetoschool'   => $distancetoschool,
                'gotoschool_with'    => $gotoschool_with,
                'cronic_desease'     => $request->cronic_desease ?? '',
                'severe_desease'     => $request->severe_desease ?? '',
                'height'             => $request->height ?? 0,
                'weight'             => $request->weight ?? 0,
                'updated'            => now(),
                'update_by'          => session('user_id') ?? 1,
            ]);
        });

        return redirect()->route('student.index')
                         ->with('success', 'Data siswa berhasil diperbarui.');
    }

    /**
     * Menghapus Data Siswa secara Aman
     */
    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            // Hapus child (sis_student) terlebih dahulu untuk menghindari FK error 1451
            DB::table('sis_student')->where('id', $id)->delete();
            // Hapus parent (sis_user)
            DB::table('sis_user')->where('id', $id)->delete();
        });

        return redirect()->route('student.index')
                         ->with('success', 'Data siswa berhasil dihapus.');
    }
}