<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Department extends Model
{
    protected $fillable = ['name', 'unit_group', 'order'];

    /**
     * Invalidate organization caches when departments or positions change.
     */
    public static function forgetOrganizationCaches(): void
    {
        Cache::forget('departments_with_positions');
        Cache::forget('school_units_list');
        Cache::forget('available_units_list');
        Cache::forget('satuan_pendidikan_units_list');
        Cache::forget('staff_switcher_list_admin');
        Cache::forget('org_hierarchy_supervisor_map');
        RolePermission::forgetCache();

        if (Schema::hasTable('users')) {
            User::query()->pluck('id')->each(function (int $userId): void {
                Cache::forget('staff_switcher_list_'.$userId);
                Cache::forget('staff_switcher_list_'.$userId.'_'.RolePermission::SCOPE_SELF);
                Cache::forget('staff_switcher_list_'.$userId.'_'.RolePermission::SCOPE_UNIT);
            });
        }
    }

    /**
     * Ambil daftar nama Unit Kerja kelompok Satuan Pendidikan dari Tab Organisasi (Pengaturan),
     * dengan fallback aman ke SchoolUnit / daftar default bila tabel belum terisi.
     *
     * @return array<int, string>
     */
    public static function satuanPendidikanUnits(): array
    {
        return Cache::remember('satuan_pendidikan_units_list', 180, function (): array {
            if (Schema::hasTable('departments') && Schema::hasColumn('departments', 'unit_group')) {
                $deptUnits = self::query()
                    ->where('unit_group', 'Satuan Pendidikan')
                    ->orderBy('order')
                    ->orderBy('name')
                    ->pluck('name')
                    ->filter(fn (?string $name): bool => trim((string) $name) !== '')
                    ->map(fn (string $name): string => trim($name))
                    ->unique()
                    ->values()
                    ->all();

                if (! empty($deptUnits)) {
                    return $deptUnits;
                }
            }

            if (Schema::hasTable('school_units')) {
                $schoolUnits = SchoolUnit::query()
                    ->orderBy('name')
                    ->pluck('name')
                    ->filter(fn (?string $name): bool => trim((string) $name) !== '')
                    ->map(fn (string $name): string => trim($name))
                    ->unique()
                    ->values()
                    ->all();

                if (! empty($schoolUnits)) {
                    return $schoolUnits;
                }
            }

            return [
                'SDIT Ulil Albab',
                'SMP IT TQ Ulil Albab',
                'PPTQ Ulil Albab',
                'SMA IT UAGS',
            ];
        });
    }

    /**
     * Sinkronkan perubahan nama unit kerja / satuan pendidikan ke seluruh tabel terkait.
     */
    public static function syncUnitRename(
        string $oldName,
        string $newName,
        bool $syncDepartment = false,
        bool $syncSchoolUnit = true
    ): void {
        $oldTrim = trim($oldName);
        $newTrim = trim($newName);
        if ($oldTrim === '' || $newTrim === '' || $oldTrim === $newTrim) {
            return;
        }

        $oldLower = mb_strtolower($oldTrim);

        if ($syncDepartment && Schema::hasTable('departments')) {
            $targetExists = self::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($newTrim)])->exists();
            if (! $targetExists) {
                self::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [$oldLower])
                    ->update(['name' => $newTrim]);
            }
        }

        if ($syncSchoolUnit && Schema::hasTable('school_units')) {
            $oldUnit = SchoolUnit::query()->whereRaw('LOWER(TRIM(name)) = ?', [$oldLower])->first();
            $targetUnit = SchoolUnit::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($newTrim)])->first();

            if ($oldUnit && ! $targetUnit) {
                $oldUnit->update(['name' => $newTrim]);
            }
        }

        $simpleUnitColumns = [
            'students' => ['unit', 'unit_pesantren'],
            'student_academic_records' => ['unit', 'unit_pesantren'],
            'rpp_lesson_plans' => ['unit'],
            'student_competitions' => ['unit'],
            'teaching_assignments' => ['unit'],
            'employee_positions' => ['unit_kerja'],
            'users' => ['unit'],
        ];

        foreach ($simpleUnitColumns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                DB::table($table)
                    ->whereRaw("LOWER(TRIM({$column})) = ?", [$oldLower])
                    ->update([$column => $newTrim]);
            }
        }

        if (Schema::hasTable('classrooms') && Schema::hasColumn('classrooms', 'unit')) {
            $rows = DB::table('classrooms')
                ->whereRaw('LOWER(TRIM(unit)) = ?', [$oldLower])
                ->get(['id', 'name', 'academic_year_id']);

            foreach ($rows as $row) {
                $conflict = DB::table('classrooms')
                    ->where('academic_year_id', $row->academic_year_id)
                    ->where('name', $row->name)
                    ->where('unit', $newTrim)
                    ->exists();

                if (! $conflict) {
                    DB::table('classrooms')->where('id', $row->id)->update(['unit' => $newTrim]);
                }
            }
        }

        if (Schema::hasTable('subjects') && Schema::hasColumn('subjects', 'unit')) {
            $rows = DB::table('subjects')
                ->whereRaw('LOWER(TRIM(unit)) = ?', [$oldLower])
                ->get(['id', 'name']);

            foreach ($rows as $row) {
                $conflict = DB::table('subjects')
                    ->where('unit', $newTrim)
                    ->where('name', $row->name)
                    ->exists();

                if (! $conflict) {
                    DB::table('subjects')->where('id', $row->id)->update(['unit' => $newTrim]);
                }
            }
        }

        self::forgetOrganizationCaches();
    }

    /**
     * Register model event hooks to keep cached organization lists in sync.
     */
    protected static function booted(): void
    {
        static::saved(function (): void {
            static::forgetOrganizationCaches();
        });

        static::deleted(function (): void {
            static::forgetOrganizationCaches();
        });
    }

    /**
     * @return HasMany<DepartmentPosition, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(DepartmentPosition::class)->orderBy('order')->orderBy('name');
    }
}
