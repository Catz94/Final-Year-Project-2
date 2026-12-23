<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        // 验证前端输入的合法性
        $request->validate([
            'role'     => 'required|in:doctor,admin',
            'login_id' => 'required|string',
            'password' => 'required|string',
        ]);

        $role     = $request->input('role');
        $loginId  = $request->input('login_id');
        $password = $request->input('password');

        if ($role === 'doctor') {
            // 医生可使用 Doctor ID 或已登记的邮箱登录。
            $doctor = DB::table('Doctor')
                ->where(function ($query) use ($loginId): void {
                    $query->where('doctorId', $loginId)
                        ->orWhere('email', $loginId);
                })
                ->first();

            // 密码校验 (同时兼容明文比较或 Laravel 标准 Hash 密码)
            if ($doctor && $this->verifyStaffPassword(
                'doctor',
                'doctorId',
                (string) $doctor->doctorId,
                'doctorPassword',
                $password,
                $doctor->doctorPassword ?? null,
            )) {
                // 登录成功存入 Session
                session([
                    'user_type' => 'doctor',
                    'user_id'   => $doctor->doctorId,
                    'user_name' => $doctor->fullName
                ]);

                return response()->json([
                    'success'  => true,
                    'message'  => 'Doctor Login Success',
                    'redirect' => url('/doctor-dashboard')
                ]);
            }
        } elseif ($role === 'admin') {
            // 只查询 Admin 表 (支持用 adminWorkStationId 或 email 登录)
            $admin = DB::table('Admin')
                ->where('adminWorkStationId', $loginId)
                ->orWhere('email', $loginId)
                ->first();

            if ($admin && $this->verifyStaffPassword(
                'admin',
                'adminWorkStationId',
                (string) $admin->adminWorkStationId,
                'adminPassword',
                $password,
                $admin->adminPassword ?? null,
            )) {
                // 登录成功存入 Session
                session([
                    'user_type' => 'admin',
                    'user_id'   => $admin->adminWorkStationId,
                    'user_name' => $admin->adminName
                ]);

                return response()->json([
                    'success'  => true,
                    'message'  => 'Admin Login Success',
                    'redirect' => url('/admin-dashboard')
                ]);
            }
        }

        // 验证失败返回错误信息
        return response()->json([
            'success' => false,
            'message' => '账号或密码错误，请检查后再试！'
        ], 401);
    }

    private function verifyStaffPassword(
        string $table,
        string $idColumn,
        string $recordId,
        string $passwordColumn,
        string $password,
        mixed $storedPassword,
    ): bool {
        if (! is_string($storedPassword) || $storedPassword === '') {
            return false;
        }

        if (Hash::isHashed($storedPassword)) {
            try {
                return Hash::check($password, $storedPassword);
            } catch (RuntimeException) {
                return false;
            }
        }

        if (! hash_equals($storedPassword, $password)) {
            return false;
        }

        DB::table($table)->where($idColumn, $recordId)->update([
            $passwordColumn => Hash::make($password),
        ]);

        return true;
    }
}
