<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Employee extends Model
{
    use HasFactory;

    public const CACHE_VERSION_KEY = 'employees_data_cache_version';

    protected static function booted(): void
    {
        static::saved(fn () => self::bumpCacheVersion());
        static::deleted(fn () => self::bumpCacheVersion());
    }

    public static function cacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 1);
    }

    public static function bumpCacheVersion(): void
    {
        Cache::put(self::CACHE_VERSION_KEY, self::cacheVersion() + 1, now()->addDay());
        Cache::forget('dashboard_employee_stats');
    }

    protected $fillable = [
        'nipy',
        'nama',
        'gelar_depan',
        'gelar_belakang',
        'jk',
        'tempat_lahir',
        'tanggal_lahir',
        'nik',
        'tmt_pengangkatan',
        'tst_pengangkatan',
        'keaktifan_dapodik',
        'unit_keaktifan_dapodik',
        'status_keaktifan',
        'keterangan_tidak_aktif',
        'no_wa',
        'email',
        'jalan_domisili',
        'rt_rw_domisili',
        'dusun_domisili',
        'desa_domisili',
        'kecamatan_domisili',
        'kab_domisili',
        'provinsi_domisili',
        'jalan_tinggal',
        'rt_rw_tinggal',
        'dusun_tinggal',
        'desa_tinggal',
        'kecamatan_tinggal',
        'kabupaten_tinggal',
        'provinsi_tinggal',
        'status_rumah',
        'kepemilikan_bpjs',
        'penanggung_bpjs',
        'skill',
        'status_pernikahan',
        'nama_suami_istri',
        'ttl_suami_istri',
        'pekerjaan_suami_istri',
        'tanggal_menikah',
        'jumlah_anak',
        'nama_ibu',
        'nama_ayah',
        'alamat_orangtua',
        'kontak_darurat',
        'hubungan_kontak_darurat',
        'foto',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tanggal_menikah' => 'date',
            'tmt_pengangkatan' => 'date',
            'tst_pengangkatan' => 'date',
            'jumlah_anak' => 'integer',
        ];
    }

    /**
     * Get dynamic Masa Kerja calculated from tst_pengangkatan (or today) - tmt_pengangkatan.
     */
    public function getMasaKerjaAttribute(): ?string
    {
        if (! $this->tmt_pengangkatan) {
            return null;
        }

        $endDate = $this->tst_pengangkatan ? Carbon::parse($this->tst_pengangkatan) : now();
        $startDate = Carbon::parse($this->tmt_pengangkatan);

        if ($startDate->gt($endDate)) {
            return '0 Tahun';
        }

        $diff = $startDate->diff($endDate);
        $parts = [];
        if ($diff->y > 0) {
            $parts[] = "{$diff->y} Tahun";
        }
        if ($diff->m > 0) {
            $parts[] = "{$diff->m} Bulan";
        }

        return empty($parts) ? 'Kurang dari 1 bulan' : implode(' ', $parts);
    }

    /**
     * Get TTL formatted string.
     */
    public function getTtlAttribute(): string
    {
        if (! $this->tempat_lahir && ! $this->tanggal_lahir) {
            return '-';
        }

        $tanggal = $this->tanggal_lahir
            ? $this->tanggal_lahir->translatedFormat('d F Y')
            : '';

        return trim("{$this->tempat_lahir}, {$tanggal}", ', ');
    }

    /**
     * Get full name formatted with gelar depan and gelar belakang.
     */
    public function getNamaLengkapGelarAttribute(): string
    {
        $depan = $this->gelar_depan ? trim($this->gelar_depan).' ' : '';
        $belakang = $this->gelar_belakang ? ', '.trim($this->gelar_belakang) : '';

        return trim($depan.$this->nama.$belakang);
    }

    public function educationHistories(): HasMany
    {
        return $this->hasMany(EmployeeEducationHistory::class);
    }

    public function trainingHistories(): HasMany
    {
        return $this->hasMany(EmployeeTrainingHistory::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(EmployeeRecord::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(EmployeePosition::class);
    }

    public function homeroomClassrooms(): HasMany
    {
        return $this->hasMany(Classroom::class, 'homeroom_teacher_id');
    }

    public function currentRecord(): HasOne
    {
        return $this->hasOne(EmployeeRecord::class)->latestOfMany('tmt_kenaikan_jenjang');
    }

    public function currentPosition(): HasOne
    {
        return $this->hasOne(EmployeePosition::class)->latestOfMany('tmt_jabatan');
    }

    /**
     * Resolve all active assignment positions (empty TST / still serving first; falls back to latest if none are open).
     *
     * @return Collection<int, EmployeePosition>
     */
    public function activePositions(): Collection
    {
        $positions = $this->relationLoaded('positions')
            ? $this->positions
            : $this->positions()->get();

        $active = $positions
            ->filter(fn (EmployeePosition $pos): bool => $pos->isCurrentlyActive())
            ->sortByDesc('tmt_jabatan')
            ->values();

        if ($active->isNotEmpty()) {
            return $active;
        }

        return $positions
            ->sortByDesc('tmt_jabatan')
            ->take(1)
            ->values();
    }

    /**
     * Extract all distinct active role names from active assignment positions.
     *
     * @return array<int, string>
     */
    public function activeRoleNames(): array
    {
        $names = [];
        foreach ($this->activePositions() as $pos) {
            $jabatan = trim((string) ($pos->jabatan ?? ''));
            if ($jabatan !== '' && ! in_array($jabatan, $names, true)) {
                $names[] = $jabatan;
            }
        }

        return $names;
    }

    /**
     * Resolve the primary active assignment position (empty TST / still serving first).
     */
    public function activePosition(): ?EmployeePosition
    {
        return $this->activePositions()->first();
    }

    /**
     * Capture identifying values before mutating an employee so linked user lookups remain intact.
     *
     * @return array{nipy: ?string, email: ?string, nama: ?string, nama_lengkap_gelar: string}
     */
    public function snapshotUserLinkIdentity(): array
    {
        return [
            'nipy' => $this->nipy,
            'email' => $this->email,
            'nama' => $this->nama,
            'nama_lengkap_gelar' => $this->nama_lengkap_gelar,
        ];
    }

    /**
     * Synchronize linked user accounts with the employee's current identity and active position.
     *
     * @param  array{nipy?: ?string, email?: ?string, nama?: ?string, nama_lengkap_gelar?: ?string}  $previousIdentity
     */
    public function syncLinkedUsers(array $previousIdentity = [], bool $syncIdentity = true): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $nipyCandidates = array_values(array_unique(array_filter([
            trim((string) ($this->nipy ?? '')),
            trim((string) ($previousIdentity['nipy'] ?? '')),
        ], fn (string $value): bool => $value !== '')));

        $emailCandidates = array_values(array_unique(array_filter([
            mb_strtolower(trim((string) ($this->email ?? ''))),
            mb_strtolower(trim((string) ($previousIdentity['email'] ?? ''))),
        ], fn (string $value): bool => $value !== '')));

        $nameCandidates = array_values(array_unique(array_filter([
            mb_strtolower(trim((string) ($this->nama ?? ''))),
            mb_strtolower(trim((string) ($this->nama_lengkap_gelar ?? ''))),
            mb_strtolower(trim((string) ($previousIdentity['nama'] ?? ''))),
            mb_strtolower(trim((string) ($previousIdentity['nama_lengkap_gelar'] ?? ''))),
        ], fn (string $value): bool => $value !== '')));

        if ($nipyCandidates === [] && $emailCandidates === [] && $nameCandidates === []) {
            return;
        }

        $linkedUsers = User::query()
            ->where(function ($query) use ($nipyCandidates, $emailCandidates, $nameCandidates): void {
                if ($nipyCandidates !== []) {
                    $query->orWhereIn('nipy', $nipyCandidates)
                        ->orWhereIn('username', $nipyCandidates);
                }
                foreach ($emailCandidates as $email) {
                    $query->orWhereRaw('LOWER(TRIM(email)) = ?', [$email]);
                }
                foreach ($nameCandidates as $name) {
                    $query->orWhereRaw('LOWER(TRIM(name)) = ?', [$name]);
                }
            })
            ->get();

        $this->unsetRelation('positions');
        $activePos = $this->activePosition();
        $activeRoles = $this->activeRoleNames();
        $hasRolesColumn = Schema::hasColumn('users', 'roles');
        $cleanEmail = trim((string) ($this->email ?? ''));

        foreach ($linkedUsers as $linkedUser) {
            $updates = [
                'jabatan' => $activeRoles !== [] ? implode(', ', $activeRoles) : $activePos?->jabatan,
                'unit' => $activePos?->unit_kerja,
            ];

            if ($syncIdentity) {
                if (! empty(trim((string) $this->nama))) {
                    $updates['name'] = trim((string) $this->nama);
                }
                $updates['nipy'] = $this->nipy;
                $updates['jk'] = $this->jk;
                $updates['no_wa'] = $this->no_wa;

                if ($this->ttl !== '') {
                    $updates['ttl'] = $this->ttl;
                }
                if (! empty($this->foto)) {
                    $updates['foto'] = $this->foto;
                }
                if ($cleanEmail !== '') {
                    $emailTaken = User::query()
                        ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($cleanEmail)])
                        ->where('id', '!=', $linkedUser->id)
                        ->exists();

                    if (! $emailTaken) {
                        $updates['email'] = $cleanEmail;
                    }
                }
            }

            if ($linkedUser->role !== 'superadmin' && $activeRoles !== []) {
                $updates['role'] = $activeRoles[0];
                if ($hasRolesColumn) {
                    $updates['roles'] = $activeRoles;
                }
            } elseif ($linkedUser->role === 'superadmin' && $hasRolesColumn) {
                $existingRoles = is_array($linkedUser->roles) ? $linkedUser->roles : [];
                $updates['roles'] = array_values(array_unique(array_merge(['superadmin'], $existingRoles)));
            }

            $linkedUser->update($updates);
        }
    }

    /**
     * Synchronize linked non-superadmin user accounts with all active assignment positions.
     */
    public function syncLinkedUserPosition(): void
    {
        $this->unsetRelation('positions');
        $this->syncLinkedUsers([], false);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function permits(): HasMany
    {
        return $this->hasMany(EmployeePermit::class);
    }

    /**
     * Cache organization hierarchy lookup tables for fast supervisor resolution.
     *
     * @return array{departments: array<int, array{id: int, name: string}>, positions: array<int, array{id: int, department_id: int, parent_id: ?int, name: string}>}
     */
    private static function getOrganizationHierarchyMap(): array
    {
        return Cache::remember('org_hierarchy_supervisor_map', 300, function (): array {
            if (! Schema::hasTable('departments') || ! Schema::hasTable('department_positions')) {
                return ['departments' => [], 'positions' => []];
            }

            $departments = Department::query()
                ->get(['id', 'name'])
                ->mapWithKeys(fn (Department $dept): array => [
                    (int) $dept->id => [
                        'id' => (int) $dept->id,
                        'name' => (string) $dept->name,
                    ],
                ])
                ->all();

            $positions = DepartmentPosition::query()
                ->get(['id', 'department_id', 'parent_id', 'name'])
                ->mapWithKeys(fn (DepartmentPosition $pos): array => [
                    (int) $pos->id => [
                        'id' => (int) $pos->id,
                        'department_id' => (int) $pos->department_id,
                        'parent_id' => $pos->parent_id ? (int) $pos->parent_id : null,
                        'name' => (string) $pos->name,
                    ],
                ])
                ->all();

            return [
                'departments' => $departments,
                'positions' => $positions,
            ];
        });
    }

    /**
     * Dapatkan informasi parent jabatan (atasan langsung) dari pegawai ini berdasarkan
     * hierarki diagram susunan organisasi (DepartmentPosition).
     *
     * @return array{
     *     position_name: ?string,
     *     unit_name: ?string,
     *     parent_position: ?DepartmentPosition,
     *     parent_position_name: ?string,
     *     parent_department_name: ?string
     * }
     */
    public function getDirectSupervisorPosition(): array
    {
        $currentPos = $this->relationLoaded('currentPosition') && $this->currentPosition
            ? $this->currentPosition
            : ($this->relationLoaded('positions')
                ? $this->positions->sortByDesc('tmt_jabatan')->first()
                : $this->positions()->orderByDesc('tmt_jabatan')->first());
        $posName = trim((string) ($currentPos?->jabatan ?? ''));
        $unitName = trim((string) ($currentPos?->unit_kerja ?? ''));

        if (empty($posName)) {
            return [
                'position_name' => null,
                'unit_name' => $unitName ?: null,
                'parent_position' => null,
                'parent_position_name' => null,
                'parent_department_name' => null,
            ];
        }

        $hierarchy = self::getOrganizationHierarchyMap();
        $departments = $hierarchy['departments'];
        $positions = $hierarchy['positions'];

        $deptPosData = null;
        if (! empty($unitName)) {
            $matchedDept = null;
            foreach ($departments as $dept) {
                if (strcasecmp($dept['name'], $unitName) === 0) {
                    $matchedDept = $dept;
                    break;
                }
            }
            if (! $matchedDept) {
                foreach ($departments as $dept) {
                    if (stripos($dept['name'], $unitName) !== false) {
                        $matchedDept = $dept;
                        break;
                    }
                }
            }

            if ($matchedDept) {
                foreach ($positions as $pos) {
                    if ($pos['department_id'] === $matchedDept['id'] && strcasecmp($pos['name'], $posName) === 0) {
                        $deptPosData = $pos;
                        break;
                    }
                }
                if (! $deptPosData) {
                    foreach ($positions as $pos) {
                        if ($pos['department_id'] === $matchedDept['id'] && stripos($pos['name'], $posName) !== false) {
                            $deptPosData = $pos;
                            break;
                        }
                    }
                }
            }
        }

        if (! $deptPosData) {
            foreach ($positions as $pos) {
                if (strcasecmp($pos['name'], $posName) === 0) {
                    $deptPosData = $pos;
                    break;
                }
            }
        }

        $parentData = ($deptPosData && $deptPosData['parent_id'])
            ? ($positions[$deptPosData['parent_id']] ?? null)
            : null;
        $parentDeptData = $parentData
            ? ($departments[$parentData['department_id']] ?? null)
            : null;

        return [
            'position_name' => $posName,
            'unit_name' => $unitName ?: null,
            'parent_position' => null,
            'parent_position_name' => $parentData['name'] ?? null,
            'parent_department_name' => $parentDeptData['name'] ?? null,
        ];
    }
}
