<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

#[Fillable(['name', 'username', 'role', 'roles', 'is_active', 'email', 'password', 'must_change_password', 'nipy', 'status_kepegawaian', 'jk', 'ttl', 'unit', 'jabatan', 'no_wa', 'foto'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected ?Employee $cachedEmployeeProfile = null;

    protected bool $hasResolvedEmployeeProfile = false;

    /** @var Collection<int, EmployeePermit>|null */
    protected ?Collection $cachedPendingPermitApprovals = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'roles' => 'array',
        ];
    }

    /**
     * Resolve all active roles assigned to this user account (supports 1, 2, or more roles).
     *
     * @return array<int, string>
     */
    public function allRoles(): array
    {
        $resolved = [];
        $primaryRole = trim((string) ($this->role ?? ''));

        if (strtolower($primaryRole) === 'superadmin') {
            $resolved[] = 'superadmin';
        }

        $storedRoles = $this->roles;
        if (is_array($storedRoles) && $storedRoles !== []) {
            foreach ($storedRoles as $r) {
                $clean = trim((string) $r);
                if ($clean !== '' && ! in_array($clean, $resolved, true)) {
                    $resolved[] = $clean;
                }
            }
        } elseif (strtolower($primaryRole) !== 'superadmin') {
            $emp = $this->employeeProfile();
            if ($emp) {
                foreach ($emp->activeRoleNames() as $activeRole) {
                    if ($activeRole !== '' && ! in_array($activeRole, $resolved, true)) {
                        $resolved[] = $activeRole;
                    }
                }
            }
        }

        if ($primaryRole !== '' && ! in_array($primaryRole, $resolved, true)) {
            if ($resolved === []) {
                $resolved[] = $primaryRole;
            }
        }

        return $resolved;
    }

    /**
     * Determine whether the user holds a specific role (case-insensitive).
     */
    public function hasRole(string $targetRole): bool
    {
        $needle = strtolower(trim($targetRole));
        if ($needle === '') {
            return false;
        }

        foreach ($this->allRoles() as $role) {
            if (strtolower(trim($role)) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the user has a teacher (Guru) role or position.
     */
    public function isTeacher(): bool
    {
        if ($this->hasRole('superadmin')) {
            return false;
        }

        foreach ($this->allRoles() as $r) {
            $role = strtolower(trim($r));
            if ($role === 'guru'
                || str_contains($role, 'guru')
                || $role === 'wali kelas'
                || str_contains($role, 'wali kelas')) {
                return true;
            }
        }

        $jabatan = strtolower(trim((string) $this->jabatan));

        return $jabatan === 'guru'
            || str_contains($jabatan, 'guru')
            || $jabatan === 'wali kelas'
            || str_contains($jabatan, 'wali kelas');
    }

    /**
     * Get the employee profile corresponding to this user account.
     */
    public function employeeProfile(): ?Employee
    {
        if ($this->hasResolvedEmployeeProfile) {
            return $this->cachedEmployeeProfile;
        }

        $this->hasResolvedEmployeeProfile = true;

        $cacheKey = 'user_emp_profile_id_'.$this->id.'_v'.Employee::cacheVersion();
        $resolvedId = Cache::remember($cacheKey, 300, function (): int {
            if (! empty($this->nipy)) {
                $empId = Employee::where('nipy', $this->nipy)->value('id');
                if ($empId) {
                    return (int) $empId;
                }
            }

            if (! empty($this->username)) {
                $empId = Employee::where('nipy', $this->username)->value('id');
                if ($empId) {
                    return (int) $empId;
                }
            }

            if (! empty($this->email)) {
                $empId = Employee::where('email', $this->email)->value('id');
                if ($empId) {
                    return (int) $empId;
                }
            }

            $empId = Employee::where('nama', $this->name)->value('id');
            if ($empId) {
                return (int) $empId;
            }

            $nameParts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
            $keyword = $nameParts[0] ?? '';
            if (mb_strlen($keyword) >= 3) {
                $candidates = Employee::query()
                    ->select(['id', 'nama', 'gelar_depan', 'gelar_belakang'])
                    ->where('nama', 'like', '%'.$keyword.'%')
                    ->limit(25)
                    ->get();

                $matched = $candidates->first(function (Employee $e) {
                    return $e->nama_lengkap_gelar === $this->name || $e->nama === $this->name;
                });
                if ($matched) {
                    return (int) $matched->id;
                }
            }

            return 0;
        });

        if ($resolvedId > 0) {
            return $this->cachedEmployeeProfile = Employee::find($resolvedId);
        }

        return $this->cachedEmployeeProfile = null;
    }

    /**
     * Get the normalized unit names assigned to this user account.
     *
     * @return array<int, string>
     */
    public function employeeUnits(): array
    {
        $units = [];

        if (! empty($this->unit)) {
            $units[] = mb_strtolower(trim((string) $this->unit));
        }

        $employee = $this->employeeProfile();
        if ($employee) {
            $positions = $employee->relationLoaded('positions')
                ? $employee->positions
                : $employee->positions()->get();

            $activePositions = $positions->filter(fn (EmployeePosition $pos): bool => $pos->isCurrentlyActive());
            $sourcePositions = $activePositions->isNotEmpty()
                ? $activePositions
                : $positions->sortByDesc('tmt_jabatan')->take(1);

            foreach ($sourcePositions as $pos) {
                $unit = mb_strtolower(trim((string) ($pos->unit_kerja ?? '')));
                if ($unit !== '') {
                    $units[] = $unit;
                }
            }
        }

        return array_values(array_unique(array_filter($units)));
    }

    /**
     * Get default password generated from user account (tanggal lahir YYYYMMDD).
     */
    public function getDefaultPassword(?Employee $matchedEmployee = null): ?string
    {
        $emp = $matchedEmployee ?? $this->employeeProfile();
        if ($emp && $emp->tanggal_lahir) {
            return $emp->tanggal_lahir->format('Ymd');
        }

        if (! empty($this->ttl)) {
            if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $this->ttl, $matches)) {
                return $matches[1].$matches[2].$matches[3];
            }
            if (preg_match('/(\d{2})[- \/](\d{2})[- \/](\d{4})/', $this->ttl, $matches)) {
                return $matches[3].$matches[2].$matches[1];
            }
            try {
                $parsed = Carbon::parse($this->ttl);
                if ($parsed && $parsed->year > 1900 && $parsed->year < 2100) {
                    return $parsed->format('Ymd');
                }
            } catch (\Throwable) {
                // ignore
            }
        }

        return null;
    }

    /**
     * Determine whether the user has replaced their default password.
     */
    public function hasChangedDefaultPassword(?Employee $matchedEmployee = null): bool
    {
        if ($this->must_change_password) {
            return false;
        }

        $defaultPassword = $this->getDefaultPassword($matchedEmployee);
        $candidates = array_values(array_unique(array_filter([$defaultPassword, '12345678'])));

        if ($candidates === [] || empty($this->password)) {
            return true;
        }

        $cacheKey = 'user_default_pw_match_'.md5($this->id.'|'.$this->password.'|'.implode(',', $candidates));

        $matchesDefault = Cache::remember($cacheKey, now()->addDays(30), function () use ($candidates): bool {
            foreach ($candidates as $candidate) {
                if (Hash::check($candidate, (string) $this->password)) {
                    return true;
                }
            }

            return false;
        });

        return ! $matchesDefault;
    }

    /**
     * Tentukan apakah user berwenang menyetujui / memberi approval pada perizinan pegawai.
     * Aturan: Hanya Atasan Langsung sesuai hierarki diagram susunan organisasi dan Superadmin.
     */
    public function canApprovePermitFor(Employee $employee): bool
    {
        // 1. Superadmin atau Admin selalu berhak
        if ($this->hasRole('superadmin') || $this->hasRole('admin')) {
            return true;
        }

        // 2. Pegawai tidak dapat menyetujui izin atas namanya sendiri
        $myProfile = $this->employeeProfile();
        if ($myProfile && (int) $myProfile->id === (int) $employee->id) {
            return false;
        }

        // 3. Cari atasan langsung pegawai yang mengajukan izin
        $supervisorInfo = $employee->getDirectSupervisorPosition();
        $parentPosName = $supervisorInfo['parent_position_name'];
        $parentDeptName = $supervisorInfo['parent_department_name'];

        if (! $parentPosName) {
            return false;
        }

        $parentNameClean = strtolower(trim($parentPosName));
        $parentDeptClean = strtolower(trim((string) $parentDeptName));

        $userJabatan = strtolower(trim((string) $this->jabatan));
        $userUnits = $this->employeeUnits();

        $isGlobalDept = in_array($parentDeptClean, ['yayasan', 'badan pelaksana', '']);

        $roleMatch = ($userJabatan === $parentNameClean || str_contains($userJabatan, $parentNameClean));
        if (! $roleMatch) {
            foreach ($this->allRoles() as $r) {
                $rClean = strtolower(trim($r));
                if ($rClean === $parentNameClean || str_contains($rClean, $parentNameClean)) {
                    $roleMatch = true;
                    break;
                }
            }
        }

        $unitMatch = $isGlobalDept;
        if (! $unitMatch) {
            foreach ($userUnits as $u) {
                if ($u === $parentDeptClean || str_contains($u, $parentDeptClean) || str_contains($parentDeptClean, $u)) {
                    $unitMatch = true;
                    break;
                }
            }
        }

        if ($roleMatch && $unitMatch) {
            return true;
        }

        // 4. Periksa juga riwayat posisi di profil pegawai milik user jika ada
        if ($myProfile) {
            $myPositions = $myProfile->positions;
            foreach ($myPositions as $pos) {
                $posTitle = strtolower(trim((string) $pos->jabatan));
                $posUnit = strtolower(trim((string) $pos->unit_kerja));

                $pMatch = ($posTitle === $parentNameClean || str_contains($posTitle, $parentNameClean));
                $uMatch = $isGlobalDept || (
                    $posUnit === $parentDeptClean ||
                    str_contains($posUnit, $parentDeptClean) ||
                    str_contains($parentDeptClean, $posUnit)
                );

                if ($pMatch && $uMatch) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Dapatkan perizinan berstatus 'diajukan' yang memerlukan persetujuan dari user ini
     * sesuai diagram susunan organisasi / atasan langsung.
     *
     * @return Collection<int, EmployeePermit>
     */
    public function getPendingPermitApprovals()
    {
        if ($this->cachedPendingPermitApprovals !== null) {
            return $this->cachedPendingPermitApprovals;
        }

        $myProfile = $this->employeeProfile();
        $myEmployeeId = $myProfile?->id;

        $pendingPermits = EmployeePermit::where('status', 'diajukan')
            ->with([
                'employee.currentPosition',
                'employee.positions',
            ])
            ->latest('tanggal')
            ->latest('created_at')
            ->get();

        if ($pendingPermits->isEmpty()) {
            return $this->cachedPendingPermitApprovals = collect();
        }

        return $this->cachedPendingPermitApprovals = $pendingPermits->filter(function (EmployeePermit $permit) use ($myEmployeeId) {
            // Pegawai tidak menyetujui izin atas namanya sendiri
            if ($myEmployeeId && (int) $permit->employee_id === (int) $myEmployeeId) {
                return false;
            }

            $employee = $permit->employee;
            if (! $employee) {
                return false;
            }

            return $this->canApprovePermitFor($employee);
        })->values();
    }

    /**
     * Cached pending approvals count for shared Inertia/topbar rendering.
     */
    public function getCachedPendingPermitApprovalsCount(): int
    {
        $version = EmployeePermit::approvalCacheVersion();
        $cacheKey = "user_pending_approvals_count_{$this->id}_v{$version}";

        return (int) Cache::remember($cacheKey, 60, fn (): int => $this->getPendingPermitApprovals()->count());
    }
}
