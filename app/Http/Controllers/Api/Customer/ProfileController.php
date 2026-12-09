<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateProfileRequest;
use App\Models\Account;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();
        $account->load([
            'role:role_id,role_name',
            'shippingInfos' => static fn ($q) => $q->orderByDesc('info_id'),
        ]);

        return response()->json([
            'data' => [
                'account_id' => $account->account_id,
                'role_id' => (int) $account->role_id,
                'username' => $account->username,
                'email' => $account->email,
                'role_name' => $account->role?->role_name ?? 'Customer',
                'point' => (int) $account->point,
                'created_at' => $account->created_at?->toISOString(),
                'shipping_infos' => $account->shippingInfos->values()->all(),
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();
        $validated = $request->validated();

        if (isset($validated['password'])) {
            if (! Hash::check($validated['current_password'], $account->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Current password is incorrect.'],
                ]);
            }

            $account->password = Hash::make($validated['password']);
        }

        if (isset($validated['username'])) {
            $account->username = trim($validated['username']);
        }

        if (isset($validated['email'])) {
            $account->email = strtolower(trim($validated['email']));
        }

        $account->save();
        $account->load('role:role_id,role_name');

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => [
                'account_id' => $account->account_id,
                'role_id' => (int) $account->role_id,
                'username' => $account->username,
                'email' => $account->email,
                'role_name' => $account->role?->role_name ?? 'Customer',
                'point' => (int) $account->point,
            ],
        ]);
    }
}
