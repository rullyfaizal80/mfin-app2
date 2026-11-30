<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ParentController extends Controller
{
    public function index(Request $request)
    {
        $searchTerm = $request->query('search');
        $perPage = $request->query('perPage', 10);

        $query = DB::table('sis_user')
            ->join('sis_parents', 'sis_user.id', '=', 'sis_parents.id')
            ->where('sis_user.is_parent', 'yes')
            ->select(
                'sis_user.id',
                'sis_user.fullname',
                'sis_user.gender',
                'sis_user.mobile_phone',
                'sis_user.home_phone',
                'sis_parents.company_phone'
            );

        if ($searchTerm) {
            $query->where('sis_user.fullname', 'like', '%' . $searchTerm . '%');
        }

        $query->orderBy('sis_user.fullname', 'asc');

        $parents = $query->paginate($perPage)->withQueryString();

        if ($request->ajax()) {
            return view('admin.parent._parent_table', ['parents' => $parents]);
        }

        return view('admin.parent.index', [
            'parents'    => $parents,
            'searchTerm' => $searchTerm,
            'perPage'    => $perPage
        ]);
    }

    public function create()
    {
        return view('admin.parent.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'fullname'  => 'required|string|max:45',
            'is_active' => 'required|string',
            'email'     => 'nullable|email|max:45|unique:sis_user,email',
        ], [
            'email.unique' => 'Email ini sudah terdaftar.',
        ]);

        $existingUserId = $request->input('user_id', 0);

        DB::transaction(function () use ($request, $existingUserId) {
            $parentId = $existingUserId;

            if (!$parentId || $parentId == "0") {
                $activation = rand(1000, 9999) . date('YmdHis');
                $defaultUsername = $request->email ?: ('parent_' . rand(100, 999) . time());

                $parentId = DB::table('sis_user')->insertGetId([
                    'fullname'     => $request->fullname,
                    'nickname'     => $request->nickname ?? '',
                    'username'     => $defaultUsername,
                    'password'     => Hash::make('123456'), // Set password bawaan aman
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
                    'is_active'    => $request->is_active ?? 'yes',
                    'is_teacher'   => $request->is_teacher ?? 'no',
                    'activation'   => $activation,
                    'is_parent'    => 'yes',
                    'is_student'   => 'no',
                    'is_admin'     => 'no',
                    'is_educator'  => 'no',
                    'is_company'   => 'no',
                    'created'      => now(),
                    'updated'      => now(),
                    'update_by'    => session('user_id') ?? 1,
                ]);
            } else {
                DB::table('sis_user')->where('id', $parentId)->update([
                    'is_parent' => 'yes',
                    'updated'   => now(),
                    'update_by' => session('user_id') ?? 1,
                ]);
            }

            DB::table('sis_parents')->insert([
                'id'            => $parentId,
                'education'     => $request->education ?? '',
                'profession'    => $request->profession ?? '',
                'company'       => $request->company ?? '',
                'company_phone' => $request->company_phone ?? '',
                'position'      => $request->position ?? '',
                'salary'        => $request->salary ?? '',
                'created'       => now(),
                'updated'       => now(),
                'update_by'     => session('user_id') ?? 1,
            ]);
        });

        return redirect()->route('parent.index')
                         ->with('success', 'Data orang tua baru berhasil ditambahkan.');
    }

    public function destroy($id)
    {
        if ($id == session('user_id')) {
            return redirect()->route('parent.index')
                             ->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        DB::transaction(function () use ($id) {
            DB::table('sis_parents')->where('id', $id)->delete();
            DB::table('sis_user')->where('id', $id)->delete();
        });

        return redirect()->route('parent.index')
                         ->with('success', 'Data orang tua berhasil dihapus.');
    }

    public function edit(string $id)
    {
        $parent = DB::table('sis_user')
                    ->leftJoin('sis_parents', 'sis_user.id', '=', 'sis_parents.id')
                    ->where('sis_user.id', $id)
                    ->select('sis_user.*', 'sis_parents.*', 'sis_user.id as user_id')
                    ->first();

        if (!$parent) {
            return redirect()->route('parent.index')->with('error', 'Data orang tua tidak ditemukan.');
        }

        return view('admin.parent.edit', [
            'parent' => $parent
        ]);
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'fullname'  => 'required|string|max:45',
            'is_active' => 'required|string',
            'email'     => [
                'nullable', 'email', 'max:45',
                Rule::unique('sis_user', 'email')->ignore($id)
            ],
        ]);

        DB::transaction(function () use ($request, $id) {
            DB::table('sis_user')->where('id', $id)->update([
                'fullname'     => $request->fullname,
                'nickname'     => $request->nickname ?? '',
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
                'is_active'    => $request->is_active ?? 'yes',
                'is_teacher'   => $request->is_teacher ?? 'no',
                'updated'      => now(),
                'update_by'    => session('user_id') ?? 1,
            ]);

            DB::table('sis_parents')->updateOrInsert(
                ['id' => $id],
                [
                    'education'     => $request->education ?? '',
                    'profession'    => $request->profession ?? '',
                    'company'       => $request->company ?? '',
                    'company_phone' => $request->company_phone ?? '',
                    'position'      => $request->position ?? '',
                    'salary'        => $request->salary ?? '',
                    'updated'       => now(),
                    'update_by'     => session('user_id') ?? 1,
                ]
            );
        });

        return redirect()->route('parent.index')
                         ->with('success', 'Data orang tua berhasil diperbarui.');
    }
}