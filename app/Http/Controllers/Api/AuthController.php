<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Cart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $account = Account::with('role')->where('email', $request->email)->first();

        if (! $account || ! Hash::check($request->password, $account->password)) {
            return response()->json([
                'message' => 'Email or password incorrect.',
            ], 401);
        }

        $token = $account->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login Successfully!',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'account_id' => $account->account_id,
                'email' => $account->email,
                'username' => $account->username,
                'role_name' => $account->role->role_name,
                'point' => (int) $account->point,
            ],
        ], 200);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:accounts,email'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email is already taken.',
            'username.required' => 'Username is required.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 6 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        $account = Account::create([
            'role_id' => 1,
            'email' => $validated['email'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'point' => 0,
        ]);

        Cart::firstOrCreate(['account_id' => $account->account_id]);

        $token = $account->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Register Successfully!',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'account_id' => $account->account_id,
                'email' => $account->email,
                'username' => $account->username,
                'role_name' => 'Customer',
                'point' => 0,
            ],
        ], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout Successfully!',
        ]);
    }
}
