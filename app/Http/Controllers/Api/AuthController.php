<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string',
            'password' => 'required|string',
        ]);

        $account = Account::with('role')->where('email', $request->email)->first();

        if (!$account || !Hash::check($request->password, $account->password)) {
            return response()->json([
                'message' => 'Email or password incorrect.'
            ], 401);
        }

        $token = $account->createToken('auth_token')->plainTextToken;

        // Trả về tối giản cho Frontend
        return response()->json([
            'message' => 'Login Successfully!',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'account_id' => $account->account_id,
                'email' => $account->email,
                'username' => $account->username,
                'role_name' => $account->role->role_name,
            ]
        ], 200);
    }

    public function register(Request $request)
    {
        // 1. Validate dữ liệu đầu vào
        $request->validate([
            'email' => 'required|string',
            'username' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'email.required' => 'Email is required.',
            'email.unique'   => 'This email is already taken.',
            'username.required' => 'Username is required.',
            'password.required' => 'Password is required.',
            'password.min'      => 'Password must be at least 6 characters.',
            'password.confirmed'  => 'Password confirmation does not match.',
        ]);

        // 2. Tạo tài khoản mới với mặc định role_id = 1 (Customer)
        $account = Account::create([
            'role_id'  => 1, // 1: Customer
            'email' => $request->email,
            'username' => $request->username,
            'password' => Hash::make($request->password),
        ]);

        // 3. Tạo Token xác thực ngay sau khi đăng ký thành công
        $token = $account->createToken('auth_token')->plainTextToken;

        // 4. Trả về JSON cho Frontend
        return response()->json([
            'message'      => 'Register Successfully!',
            'access_token' => $token,
            'token_type'   => 'Bearer',
            'user'         => [
                'account_id' => $account->account_id,
                'email' => $account->email,
                'username'   => $account->username,
                'role_name'  => 'Customer',
            ]
        ], 201);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout Successfully!'
        ]);
    }
}