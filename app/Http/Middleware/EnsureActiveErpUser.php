<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveErpUser
{
    /**
     * Pastikan user yang terautentikasi masih aktif dan tidak dalam status Nonaktif / Resign / PHK.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && method_exists($user, 'canAccessErp') && ! $user->canAccessErp()) {
            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            return response()->json([
                'message' => 'Akses ditolak. Akun Anda tidak aktif atau sudah tidak memiliki akses ERP.',
            ], 403);
        }

        return $next($request);
    }
}
