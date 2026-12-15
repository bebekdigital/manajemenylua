<?php

namespace App\Http\Middleware;

use App\Models\RolePermission;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            return [
                ...parent::share($request),
                'auth' => [
                    'user' => null,
                    'permissions' => [
                        'can_view_employee' => false,
                        'can_view_academic' => false,
                    ],
                ],
                'pending_approvals_count' => 0,
                'webPush' => [
                    'vapidPublicKey' => '',
                    'enabled' => false,
                ],
                'flash' => [
                    'success' => fn () => $request->session()->get('success'),
                    'error' => fn () => $request->session()->get('error'),
                    'access_denied' => fn () => $request->session()->get('access_denied'),
                    'import_summary' => fn () => $request->session()->get('import_summary'),
                ],
            ];
        }

        $canViewEmployee = RolePermission::canAccess($user, 'employee_detail_history', 'view');
        $canViewAcademic = RolePermission::canAccess($user, 'academic_menu', 'view');
        $emp = $user->employeeProfile();
        if ($emp) {
            $emp->loadMissing(['positions', 'currentPosition']);
        }
        $activePositions = $emp ? $emp->activePositions() : collect([]);
        $currentPos = $activePositions->first() ?? ($emp ? ($emp->currentPosition ?? $emp->positions()->orderByDesc('tmt_jabatan')->first()) : null);
        $activeRoleNames = $emp ? $emp->activeRoleNames() : [];
        $unitKerja = $currentPos?->unit_kerja ?: ($emp?->unit_keaktifan_dapodik ?: ($user->unit ?? ''));
        $rawJk = strtoupper(trim((string) ($emp?->jk ?: ($user->jk ?: 'L'))));
        $normalizedJk = (str_starts_with($rawJk, 'P') || str_starts_with($rawJk, 'W')) ? 'P' : 'L';
        $resolvedJabatan = $activeRoleNames !== []
            ? implode(', ', $activeRoleNames)
            : ($currentPos?->jabatan ?: ($user->jabatan ?? ''));

        return [
            ...parent::share($request),
            'auth' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $emp?->nama ?: $user->name,
                    'username' => $user->username,
                    'role' => $user->role,
                    'roles' => $user->allRoles(),
                    'unit' => $unitKerja,
                    'jk' => $normalizedJk,
                    'jabatan' => $resolvedJabatan,
                    'must_change_password' => (bool) ($user->must_change_password ?? false),
                    'can_view_employee' => $canViewEmployee,
                    'can_view_academic' => $canViewAcademic,
                ],
                'permissions' => [
                    'can_view_employee' => $canViewEmployee,
                    'can_view_academic' => $canViewAcademic,
                ],
            ],
            'pending_approvals_count' => fn () => $user->getCachedPendingPermitApprovalsCount(),
            'webPush' => [
                'vapidPublicKey' => (string) config('webpush.public_key', ''),
                'enabled' => filled(config('webpush.public_key')) && filled(config('webpush.private_key')),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'access_denied' => fn () => $request->session()->get('access_denied'),
                'import_summary' => fn () => $request->session()->get('import_summary'),
            ],
        ];
    }
}
