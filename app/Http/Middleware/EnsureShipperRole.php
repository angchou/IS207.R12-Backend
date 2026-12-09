<?php

namespace App\Http\Middleware;

use App\Models\Account;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShipperRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Account) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ((int) $user->role_id !== 3 && strtolower((string) $user->role?->role_name) !== 'shipper') {
            return response()->json([
                'message' => 'Forbidden. Delivery staff (Shipper) role is required.',
            ], 403);
        }

        return $next($request);
    }
}
