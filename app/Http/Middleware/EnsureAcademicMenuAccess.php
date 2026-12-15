<?php

namespace App\Http\Middleware;

use App\Models\RolePermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAcademicMenuAccess
{
    /**
     * Redirect direct unauthorized visits to Beranda with an access-denied popup flash.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && RolePermission::canAccess($user, 'academic_menu', 'view')) {
            return $next($request);
        }

        $message = 'Anda tidak memiliki hak akses untuk membuka Menu Akademik. Silakan hubungi Superadmin apabila memerlukan akses.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $message,
            ], 403);
        }

        return redirect()
            ->route('dashboard')
            ->with('access_denied', $message);
    }
}
