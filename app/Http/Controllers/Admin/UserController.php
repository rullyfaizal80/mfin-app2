<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $searchTerm = $request->query('search');
        $perPage = $request->query('perPage', 10);

        $query = DB::table('sis_user')
            ->select(
                'sis_user.id', 
                'sis_user.fullname', 
                'sis_user.username', 
                'sis_user.is_active',
                'sis_user.email',
                'sis_user.mobile_phone',
                DB::raw('GROUP_CONCAT(DISTINCT sis_group.group_name ORDER BY sis_group.group_name SEPARATOR ", ") as groups') 
            )
            ->leftJoin('sis_usergroup', 'sis_user.id', '=', 'sis_usergroup.user_id')
            ->leftJoin('sis_group', 'sis_usergroup.group_id', '=', 'sis_group.id')
            ->groupBy(
                'sis_user.id', 
                'sis_user.fullname', 
                'sis_user.username', 
                'sis_user.is_active',
                'sis_user.email',
                'sis_user.mobile_phone'
            );

        if ($searchTerm) {
            $query->where(function ($q) use ($searchTerm) {
                $q->where('sis_user.fullname', 'like', '%' . $searchTerm . '%')
                  ->orWhere('sis_user.username', 'like', '%' . $searchTerm . '%')
                  ->orWhere('sis_user.email', 'like', '%' . $searchTerm . '%');
            });
        }

        $query->orderBy('sis_user.fullname', 'asc');
        
        $users = $query->paginate($perPage)->withQueryString();

        if ($request->ajax()) {
            return view('admin.user._user_table', ['users' => $users]);
        }

        return view('admin.user.index', [
            'users' => $users,
            'searchTerm' => $searchTerm,
            'perPage' => $perPage
        ]);
    }

    public function create()
    {
        $groups = DB::table('sis_group')->orderBy('ordering', 'asc')->get();
        $levels = DB::table('sis_level')->orderBy('grade', 'asc')->get();

        return view('admin.user.create', [
            'groups' => $groups,
            'levels' => $levels
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'fullname'  => 'required|string|max:45',
            'username'  => 'required|string|max:45|unique:sis_user,username|alpha_dash', 
            'password'  => 'required|string|min:6|confirmed',
            'email'     => 'nullable|email|max:45|unique:sis_user,email',
            'group_ids' => 'required|array|min:1', 
            'level_ids' => 'required|array|min:1', 
        ], [
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, strip (-), dan underscore (_).'
        ]);

        $userData = $request->except(['_token', 'password', 'password_confirmation', 'group_ids', 'level_ids']);
        
        // Sesuaikan Hashing: Gunakan Hash::make() untuk Laravel modern, atau md5() jika wajib sinkron dengan login CI2 lama
        $userData['password'] = Hash::make($request->password);
        
        // Field penyesuaian CI2
        $userData['activation'] = rand(1000, 9999) . date('YmdHis');
        $userData['is_student'] = $request->input('is_student', 'no');
        $userData['is_parent']  = $request->input('is_parent', 'no');
        $userData['is_teacher'] = $request->input('is_teacher', 'no');
        $userData['is_educator']= $request->input('is_educator', 'no');
        $userData['is_admin']   = $request->input('is_admin', 'no');
        $userData['is_company'] = 'no';
        $userData['update_by']  = session('user_id');
        $userData['created']    = now();
        $userData['updated']    = now();

        DB::transaction(function () use ($userData, $request) {
            $newUserId = DB::table('sis_user')->insertGetId($userData);

            $userGroupData = [];
            foreach ($request->group_ids as $groupId) {
                $userGroupData[] = [
                    'user_id' => $newUserId,
                    'group_id' => $groupId
                ];
            }
            DB::table('sis_usergroup')->insert($userGroupData);

            $userLevelData = [];
            foreach ($request->level_ids as $levelId) {
                $userLevelData[] = [
                    'user_id' => $newUserId,
                    'level_id' => $levelId
                ];
            }
            DB::table('sis_userlevel')->insert($userLevelData);
        });

        return redirect()->route('admin.user.index')
                         ->with('success', 'User berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $user = DB::table('sis_user')->find($id);
        if (!$user) {
            return redirect()->route('admin.user.index')->with('error', 'User tidak ditemukan!');
        }

        $groups = DB::table('sis_group')->orderBy('ordering', 'asc')->get();
        $levels = DB::table('sis_level')->orderBy('grade', 'asc')->get();

        $selectedGroups = DB::table('sis_usergroup')->where('user_id', $id)->pluck('group_id')->toArray();
        $selectedLevels = DB::table('sis_userlevel')->where('user_id', $id)->pluck('level_id')->toArray();

        return view('admin.user.edit', [
            'user' => $user,
            'groups' => $groups,
            'levels' => $levels,
            'selectedGroups' => $selectedGroups,
            'selectedLevels' => $selectedLevels
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'fullname'  => 'required|string|max:45',
            'username'  => [
                'required', 'string', 'max:45', 'alpha_dash',
                Rule::unique('sis_user')->ignore($id),
            ],
            'email'     => [
                'nullable', 'email', 'max:45',
                Rule::unique('sis_user')->ignore($id)
            ],
            'password'  => 'nullable|string|min:6|confirmed',
            'group_ids' => 'required|array|min:1',
            'level_ids' => 'required|array|min:1',
        ], [
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, strip (-), dan underscore (_).'
        ]);

        $userData = $request->except(['_token', '_method', 'password', 'password_confirmation', 'group_ids', 'level_ids']);
        
        $userData['is_student'] = $request->input('is_student', 'no');
        $userData['is_parent']  = $request->input('is_parent', 'no');
        $userData['is_teacher'] = $request->input('is_teacher', 'no');
        $userData['is_educator']= $request->input('is_educator', 'no');
        $userData['is_admin']   = $request->input('is_admin', 'no');
        $userData['update_by']  = session('user_id');
        $userData['updated']    = now();

        if ($request->filled('password')) {
            $userData['password'] = Hash::make($request->password);
        }

        DB::transaction(function () use ($userData, $request, $id) {
            DB::table('sis_user')->where('id', $id)->update($userData);

            DB::table('sis_usergroup')->where('user_id', $id)->delete();
            DB::table('sis_userlevel')->where('user_id', $id)->delete();

            $userGroupData = [];
            foreach ($request->group_ids as $groupId) {
                $userGroupData[] = ['user_id' => $id, 'group_id' => $groupId];
            }
            DB::table('sis_usergroup')->insert($userGroupData);

            $userLevelData = [];
            foreach ($request->level_ids as $levelId) {
                $userLevelData[] = ['user_id' => $id, 'level_id' => $levelId];
            }
            DB::table('sis_userlevel')->insert($userLevelData);
        });

        return redirect()->route('admin.user.index')
                         ->with('success', 'User berhasil diperbarui.');
    }

    public function destroy($id)
    {
        if ($id == session('user_id')) {
            return redirect()->route('admin.user.index')
                             ->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        DB::transaction(function () use ($id) {
            DB::table('sis_usergroup')->where('user_id', $id)->delete();
            DB::table('sis_userlevel')->where('user_id', $id)->delete();
            DB::table('sis_user')->where('id', $id)->delete();
        });

        return redirect()->route('admin.user.index')
                         ->with('success', 'User berhasil dihapus.');
    }
}