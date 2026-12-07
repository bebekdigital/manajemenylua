<?php

use App\Models\Department;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $renames = [
            'SMP IT Tahfidzul Quran Ulil Albab Karanganyar' => 'SMP IT TQ Ulil Albab',
            'SMA IT Ulil Albab Global School' => 'SMA IT UAGS',
        ];

        DB::transaction(function () use ($renames): void {
            foreach ($renames as $oldName => $newName) {
                Department::syncUnitRename($oldName, $newName, syncDepartment: true, syncSchoolUnit: true);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $reverts = [
            'SMP IT TQ Ulil Albab' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'SMA IT UAGS' => 'SMA IT Ulil Albab Global School',
        ];

        DB::transaction(function () use ($reverts): void {
            foreach ($reverts as $oldName => $newName) {
                Department::syncUnitRename($oldName, $newName, syncDepartment: true, syncSchoolUnit: true);
            }
        });
    }
};
