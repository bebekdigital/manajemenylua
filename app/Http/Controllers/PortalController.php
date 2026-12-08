<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\DepartmentPosition;
use App\Models\Employee;
use App\Models\OrganizationLevel;
use App\Models\RolePermission;
use App\Models\SchoolLevel;
use App\Models\SchoolProgram;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    /**
     * Display the Portal Management (Pengaturan) page.
     */
    public function index(): Response
    {
        $academicYears = AcademicYear::withCount(['studentRecords', 'classrooms'])
            ->orderByDesc('name')
            ->orderByRaw("CASE WHEN semester = 'Genap' THEN 1 ELSE 2 END")
            ->get()
            ->map(fn (AcademicYear $year) => [
                'id' => $year->id,
                'name' => $year->name,
                'semester' => $year->semester,
                'start_date' => $year->start_date?->format('Y-m-d'),
                'end_date' => $year->end_date?->format('Y-m-d'),
                'is_active' => (bool) $year->is_active,
                'students_count' => (int) ($year->student_records_count ?? 0),
                'classrooms_count' => (int) ($year->classrooms_count ?? 0),
            ]);

        $employeeModels = Schema::hasTable('employees')
            ? Employee::with(['currentPosition', 'positions'])->orderBy('nama')->get()
            : collect([]);

        $empByNipy = $employeeModels->whereNotNull('nipy')->filter(fn ($e) => trim((string) $e->nipy) !== '')->keyBy(fn ($e) => trim((string) $e->nipy));
        $empByEmail = $employeeModels->whereNotNull('email')->filter(fn ($e) => trim((string) $e->email) !== '')->keyBy(fn ($e) => strtolower(trim((string) $e->email)));
        $empByName = $employeeModels->whereNotNull('nama')->keyBy(fn ($e) => strtolower(trim((string) $e->nama)));
        $empByGelar = $employeeModels->whereNotNull('nama_lengkap_gelar')->keyBy(fn ($e) => strtolower(trim((string) $e->nama_lengkap_gelar)));

        $users = User::orderBy('name')->get()->map(function ($user) use ($empByNipy, $empByEmail, $empByName, $empByGelar) {
            $matchedEmp = null;
            if (! empty($user->nipy)) {
                $matchedEmp = $empByNipy[trim((string) $user->nipy)] ?? null;
            }
            if (! $matchedEmp && ! empty($user->email)) {
                $matchedEmp = $empByEmail[strtolower(trim((string) $user->email))] ?? null;
            }
            if (! $matchedEmp && ! empty($user->name)) {
                $nameClean = strtolower(trim((string) $user->name));
                $matchedEmp = $empByName[$nameClean] ?? $empByGelar[$nameClean] ?? null;
            }
            if (! $matchedEmp && ! empty($user->username)) {
                $matchedEmp = $empByNipy[trim((string) $user->username)] ?? null;
            }

            $passDefault = $user->getDefaultPassword($matchedEmp);
            $activeRoleNames = $matchedEmp ? $matchedEmp->activeRoleNames() : [];
            $storedRoles = is_array($user->roles) ? array_values(array_filter(array_map(fn ($r) => trim((string) $r), $user->roles))) : [];

            if ($user->role === 'superadmin') {
                $resolvedRoles = array_values(array_unique(array_merge(['superadmin'], $storedRoles)));
                $resolvedRole = 'superadmin';
            } elseif ($storedRoles !== []) {
                $resolvedRoles = $storedRoles;
                $resolvedRole = $resolvedRoles[0];
            } elseif ($activeRoleNames !== []) {
                $resolvedRoles = $activeRoleNames;
                $resolvedRole = $resolvedRoles[0];
            } else {
                $resolvedRoles = $user->role ? [$user->role] : [];
                $resolvedRole = $user->role;
            }

            $resolvedName = trim((string) ($matchedEmp?->nama ?: $user->name));

            return [
                'id' => $user->id,
                'name' => $resolvedName,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $resolvedRole,
                'roles' => $resolvedRoles,
                'employee_active_roles' => $activeRoleNames,
                'is_active' => (bool) ($user->is_active ?? true),
                'pass_default' => $passDefault,
                'must_change_password' => (bool) $user->must_change_password,
                'has_changed_password' => $user->hasChangedDefaultPassword($matchedEmp),
                'created_at' => $user->created_at?->toIso8601String(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $schoolLevels = SchoolLevel::with(['units.classes'])->orderBy('order')->get();

        if (Schema::hasTable('school_unit_program') && Schema::hasTable('school_programs')) {
            $hasLevelCol = Schema::hasColumn('school_unit_program', 'school_level_id');

            $query = DB::table('school_unit_program')
                ->join('school_programs', 'school_programs.id', '=', 'school_unit_program.school_program_id')
                ->select(
                    'school_programs.id',
                    'school_programs.name',
                    'school_unit_program.school_unit_id'
                );

            if ($hasLevelCol) {
                $query->addSelect('school_unit_program.school_level_id');
            }

            $allPrograms = $query->orderBy('school_programs.name')->get();

            foreach ($schoolLevels as $level) {
                foreach ($level->units as $unit) {
                    if ($hasLevelCol) {
                        $unitProgs = $allPrograms
                            ->where('school_unit_id', $unit->id)
                            ->where('school_level_id', $level->id)
                            ->map(fn ($p) => [
                                'id' => $p->id,
                                'name' => $p->name,
                            ])
                            ->values();
                    } else {
                        $unitProgs = $allPrograms
                            ->where('school_unit_id', $unit->id)
                            ->map(fn ($p) => [
                                'id' => $p->id,
                                'name' => $p->name,
                            ])
                            ->values();
                    }

                    $unit->setRelation('programs', $unitProgs);
                }
            }
        }

        $existingPrograms = Schema::hasTable('school_programs')
            ? SchoolProgram::query()
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->distinct()
                ->orderBy('name')
                ->pluck('name')
                ->values()
            : collect([]);

        $departments = Schema::hasTable('departments')
            ? Department::with('positions')->orderBy('order')->orderBy('name')->get()
            : collect([]);

        if (Schema::hasTable('department_positions')) {
            Cache::remember('portal_dept_pos_level3_fix_v1', 3600, function (): bool {
                // Pastikan pimpinan unit (Kepala Sekolah, Mudir) yang langsung di bawah yayasan/bidang setara di Level 3 (Manajemen Unit)
                DepartmentPosition::where(function ($query) {
                    $query->where('name', 'like', '%Kepala Sekolah%')
                        ->orWhere('name', 'like', '%Mudir%')
                        ->orWhere('name', 'like', '%Kepala Madrasah%')
                        ->orWhere('name', 'like', '%Kepala Unit%');
                })
                    ->where('level', '!=', 3)
                    ->update(['level' => 3]);

                return true;
            });
        }

        $organizationPositions = Schema::hasTable('department_positions')
            ? DepartmentPosition::with(['department', 'parent'])
                ->withCount('children')
                ->orderBy('level')
                ->orderBy('order')
                ->orderBy('name')
                ->get()
                ->map(fn (DepartmentPosition $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'level' => $p->level ?? 3,
                    'order' => $p->order ?? 0,
                    'department_id' => $p->department_id,
                    'department_name' => $p->department?->name,
                    'parent_id' => $p->parent_id,
                    'parent_name' => $p->parent?->name,
                    'children_count' => $p->children_count,
                ])
            : collect([]);

        $organizationLevels = Schema::hasTable('organization_levels')
            ? OrganizationLevel::orderBy('level')->get()
            : collect([]);

        $distinctPositions = Schema::hasTable('department_positions')
            ? DepartmentPosition::distinct()->pluck('name')->filter()->values()->toArray()
            : [];
        sort($distinctPositions);
        $availableRoles = array_values(array_unique(array_merge(['superadmin'], $distinctPositions)));
        $primaryRoles = ['superadmin', 'Kepala Bidang SDM', 'Guru'];

        $employees = $employeeModels->map(function (Employee $emp) use ($users) {
            $activePos = $emp->activePosition();
            $activeRoleNames = $emp->activeRoleNames();
            $hasAccount = $users->contains(function ($u) use ($emp) {
                return ($emp->nipy && ! empty($u['username']) && $u['username'] === $emp->nipy)
                    || strcasecmp($u['name'], $emp->nama) === 0
                    || ($emp->nama_lengkap_gelar && strcasecmp($u['name'], $emp->nama_lengkap_gelar) === 0);
            });

            return [
                'id' => $emp->id,
                'nama' => $emp->nama,
                'nama_lengkap_gelar' => $emp->nama,
                'nipy' => $emp->nipy,
                'tanggal_lahir' => $emp->tanggal_lahir?->format('Y-m-d'),
                'tanggal_lahir_formatted' => $emp->tanggal_lahir?->translatedFormat('d F Y') ?? '-',
                'default_password' => $emp->tanggal_lahir ? $emp->tanggal_lahir->format('Ymd') : '12345678',
                'jabatan' => $activeRoleNames !== [] ? implode(', ', $activeRoleNames) : ($activePos?->jabatan ?: 'Guru'),
                'roles' => $activeRoleNames !== [] ? $activeRoleNames : ['Guru'],
                'unit_kerja' => $activePos?->unit_kerja ?: '-',
                'has_account' => $hasAccount,
            ];
        });

        $defaultFeatures = RolePermission::defaultFeatures();
        $permissionsData = [];

        foreach ($availableRoles as $r) {
            $permissionsData[$r] = Schema::hasTable('role_permissions')
                ? RolePermission::getPermissionsMatrix($r)
                : array_map(function ($feat) use ($r) {
                    $isSuper = ($r === 'superadmin');

                    return [
                        'group' => $feat['group'],
                        'name' => $feat['name'],
                        'category' => $feat['category'],
                        'description' => $feat['description'],
                        'supported_actions' => $feat['supported_actions'],
                        'data_scope' => $feat['group'] === 'employee_detail_history'
                            ? ($isSuper ? RolePermission::SCOPE_ALL : RolePermission::getDefaultDataScopeForRole($r))
                            : RolePermission::SCOPE_ALL,
                        'can_view' => $isSuper,
                        'can_create' => $isSuper,
                        'can_update' => $isSuper,
                        'can_delete' => $isSuper,
                        'can_export' => $isSuper,
                        'can_import' => $isSuper,
                    ];
                }, $defaultFeatures);
        }

        $currentUser = auth()->user();
        $isSuperadmin = ($currentUser?->hasRole('superadmin') ?? false);

        $permissions = [
            'academic' => [
                'can_view' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_academic', 'view'),
                'can_create' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_academic', 'create'),
                'can_update' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_academic', 'update'),
                'can_delete' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_academic', 'delete'),
            ],
            'organization' => [
                'can_view' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_organization', 'view'),
                'can_create' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_organization', 'create'),
                'can_update' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_organization', 'update'),
                'can_delete' => $isSuperadmin || RolePermission::canAccess($currentUser, 'setting_organization', 'delete'),
            ],
        ];

        return Inertia::render('Portal', [
            'academicYears' => $academicYears,
            'users' => $users,
            'schoolLevels' => $schoolLevels,
            'existingPrograms' => $existingPrograms,
            'departments' => $departments,
            'allSchoolPositions' => [],
            'organizationPositions' => $organizationPositions,
            'organizationLevels' => $organizationLevels,
            'availableRoles' => $availableRoles,
            'schoolRoles' => [],
            'deptRoles' => [],
            'employees' => $employees,
            'permissionsData' => $permissionsData,
            'defaultFeatures' => $defaultFeatures,
            'primaryRoles' => $primaryRoles,
            'permissions' => $permissions,
        ]);
    }
}
