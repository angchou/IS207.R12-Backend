<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Cart;
use App\Services\Mail\CustomerMailService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const RESET_TOKEN_TTL_MINUTES = 60;

    private const RESET_THROTTLE_SECONDS = 60;

    public function __construct(private readonly CustomerMailService $mailService) {}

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
                'role_id' => (int) $account->role_id,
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
                'role_id' => 1,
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

    /**
     * Send a global-standard password reset web link to the customer's email.
     * Uses anti-enumeration responses so attackers cannot probe registered emails.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = strtolower(trim($validated['email']));
        $account = Account::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($account !== null) {
            $existing = DB::table('password_reset_tokens')
                ->where('email', $account->email)
                ->first();

            $isThrottled = $existing !== null
                && $existing->created_at !== null
                && CarbonImmutable::parse((string) $existing->created_at)
                    ->addSeconds(self::RESET_THROTTLE_SECONDS)
                    ->isFuture();

            if (! $isThrottled) {
                $plainToken = Str::random(64);

                DB::table('password_reset_tokens')->updateOrInsert(
                    ['email' => $account->email],
                    [
                        'token' => Hash::make($plainToken),
                        'created_at' => now(),
                    ]
                );

                $query = http_build_query([
                    'token' => $plainToken,
                    'email' => $account->email,
                ]);
                $resetUrl = $this->mailService->frontendUrl('/auth/reset-password').'?'.$query;

                $this->mailService->sendPasswordResetLink(
                    $account->email,
                    $account->username,
                    $resetUrl,
                    self::RESET_TOKEN_TTL_MINUTES
                );
            }
        }

        return response()->json([
            'message' => 'If an account matches that email address, we have sent a password reset link. Please check your inbox.',
        ]);
    }

    /**
     * Verify the reset token from the web link and update the account's password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:255', 'confirmed'],
        ], [
            'email.required' => 'Email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'token.required' => 'Reset token is missing or invalid.',
            'password.required' => 'Please enter a new password.',
            'password.min' => 'New password must be at least 6 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        $email = strtolower(trim($validated['email']));
        $account = Account::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired. Please request a new one.'],
            ]);
        }

        $record = DB::table('password_reset_tokens')
            ->where('email', $account->email)
            ->first();

        $isExpired = $record === null
            || $record->created_at === null
            || CarbonImmutable::parse((string) $record->created_at)
                ->addMinutes(self::RESET_TOKEN_TTL_MINUTES)
                ->isPast();

        if ($isExpired || ! Hash::check($validated['token'], (string) $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired. Please request a new one.'],
            ]);
        }

        DB::transaction(static function () use ($account, $validated): void {
            $account->forceFill([
                'password' => Hash::make($validated['password']),
            ])->save();

            DB::table('password_reset_tokens')
                ->where('email', $account->email)
                ->delete();

            // Revoke previously issued API tokens for security after password reset.
            $account->tokens()->delete();
        });

        return response()->json([
            'message' => 'Your password has been reset successfully. You can now sign in with your new password.',
        ]);
    }
}
