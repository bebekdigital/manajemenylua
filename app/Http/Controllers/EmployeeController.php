<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EmployeeRecord;
use App\Models\RolePermission;
use App\Models\SchoolUnit;
use App\Services\EmployeeImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeeController extends Controller
{
    /**
     * Display the employee directory page.
     */
    public function index(Request $request): Response
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'view')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk melihat direktori pegawai.');
        }

        $canCreate = RolePermission::canAccess($user, 'employee_directory', 'create');
        $canUpdate = RolePermission::canAccess($user, 'employee_directory', 'update');
        $canExport = RolePermission::canAccess($user, 'employee_directory', 'export');
        $canImport = RolePermission::canAccess($user, 'employee_directory', 'import');

        $dataScope = RolePermission::getEmployeeDataScope($user);
        $isSelfScope = $dataScope === RolePermission::SCOPE_SELF;
        $myEmployee = $dataScope !== RolePermission::SCOPE_ALL ? $user?->employeeProfile() : null;
        $userUnits = $dataScope === RolePermission::SCOPE_UNIT ? ($user?->employeeUnits() ?? []) : [];

        $selectedYearId = $request->query('academic_year_id') ?? session('selected_academic_year_id');
        $selectedYear = $selectedYearId
            ? AcademicYear::find($selectedYearId)
            : (AcademicYear::current() ?? AcademicYear::first());

        $employeesResolver = function () use ($user, $dataScope, $myEmployee, $userUnits): array {
            $loadRelations = [
                'positions:id,employee_id,unit_kerja,jabatan,tmt_jabatan,tst_jabatan',
                'records:id,employee_id,jenjang_kepegawaian,tmt_kenaikan_jenjang',
            ];
            $selectColumns = [
                'id',
                'nipy',
                'nama',
                'gelar_depan',
                'gelar_belakang',
                'jk',
                'tempat_lahir',
                'tanggal_lahir',
                'no_wa',
                'status_keaktifan',
                'foto',
            ];

            if ($dataScope === RolePermission::SCOPE_ALL) {
                $cacheKey = 'staff_directory_slim_v'.Employee::cacheVersion();

                return Cache::remember($cacheKey, 180, function () use ($loadRelations, $selectColumns): array {
                    return Employee::with($loadRelations)
                        ->select($selectColumns)
                        ->orderBy('nama')
                        ->get()
                        ->map(fn (Employee $employee): array => $this->mapEmployeeForDirectoryList($employee))
                        ->values()
                        ->all();
                });
            }

            $employeeCollection = Employee::with($loadRelations)
                ->select($selectColumns)
                ->orderBy('nama')
                ->get();

            if ($user) {
                $employeeCollection = $employeeCollection
                    ->filter(fn (Employee $emp): bool => RolePermission::canAccessEmployee($user, $emp, $dataScope, $myEmployee, $userUnits))
                    ->values();
            }

            return $employeeCollection
                ->map(fn (Employee $employee): array => $this->mapEmployeeForDirectoryList($employee))
                ->values()
                ->all();
        };

        return Inertia::render('Staff', [
            'employees' => $employeesResolver(),
            'isTeacher' => $isSelfScope,
            'dataScope' => $dataScope,
            'permissions' => [
                'can_create' => $canCreate,
                'can_update' => $canUpdate,
                'can_export' => $canExport,
                'can_import' => $canImport,
            ],
            'teacherEmployee' => $myEmployee ? [
                'id' => $myEmployee->id,
                'nama' => $myEmployee->nama,
            ] : null,
            'selectedAcademicYear' => $selectedYear ? [
                'id' => $selectedYear->id,
                'name' => $selectedYear->name,
                'semester' => $selectedYear->semester,
            ] : null,
        ]);
    }

    /**
     * Map an Employee model to a slim directory list payload.
     *
     * @return array<string, mixed>
     */
    private function mapEmployeeForDirectoryList(Employee $employee): array
    {
        $activePositions = $employee->activePositions();
        $latestPosition = $activePositions->first();
        $activeRoleNames = $employee->activeRoleNames();
        $latestRecord = $employee->records->sortByDesc('tmt_kenaikan_jenjang')->first();

        return [
            'id' => $employee->id,
            'nipy' => $employee->nipy,
            'nama' => $employee->nama_lengkap_gelar ?: $employee->nama,
            'jk' => $employee->jk,
            'foto' => $this->resolvePhotoUrl($employee->foto),
            'ttl' => $employee->ttl,
            'no_wa' => $employee->no_wa,
            'status_keaktifan' => $employee->status_keaktifan ?? 'Aktif',
            'unit_kerja' => $latestPosition?->unit_kerja,
            'jabatan' => $activeRoleNames !== [] ? implode(', ', $activeRoleNames) : ($latestPosition?->jabatan),
            'jenjang_kepegawaian' => $latestRecord?->jenjang_kepegawaian,
        ];
    }

    /**
     * Display the employee detail page.
     */
    public function show(string $id, Request $request): Response
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_detail_history', 'view')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk melihat detail profil pegawai.');
        }

        $dataScope = RolePermission::getEmployeeDataScope($user);
        if ($user && $dataScope !== RolePermission::SCOPE_ALL) {
            $targetEmployee = Employee::with('positions')->findOrFail($id);
            $isSupervisor = $user->canApprovePermitFor($targetEmployee);
            if (! $isSupervisor && ! RolePermission::canAccessEmployee($user, $targetEmployee, $dataScope)) {
                abort(403, 'Akses ditolak: Role Anda tidak memiliki cakupan akses untuk melihat data profil pegawai ini.');
            }
        }

        $selectedYearId = $request->query('academic_year_id') ?? session('selected_academic_year_id');
        $selectedYear = $selectedYearId
            ? AcademicYear::find($selectedYearId)
            : (AcademicYear::current() ?? AcademicYear::first());

        $employee = Employee::with([
            'educationHistories',
            'trainingHistories',
            'records',
            'positions',
            'documents',
            'permits.updater',
        ])->findOrFail($id);

        $latestPosition = $employee->positions->sortByDesc('tmt_jabatan')->first();
        $latestRecord = $employee->records->sortByDesc('tmt_kenaikan_jenjang')->first();

        $employeeData = [
            'id' => $employee->id,
            'nipy' => $employee->nipy,
            'nama' => $employee->nama,
            'gelar_depan' => $employee->gelar_depan,
            'gelar_belakang' => $employee->gelar_belakang,
            'nama_lengkap_gelar' => $employee->nama,
            'foto' => $this->resolvePhotoUrl($employee->foto),
            'jk' => $employee->jk,
            'ttl' => $employee->ttl,
            'tempat_lahir' => $employee->tempat_lahir,
            'tanggal_lahir' => $employee->tanggal_lahir?->format('Y-m-d'),
            'nik' => $employee->nik,
            'no_wa' => $employee->no_wa,
            'email' => $employee->email,

            // Alamat Domisili
            'jalan_domisili' => $employee->jalan_domisili,
            'rt_rw_domisili' => $employee->rt_rw_domisili,
            'dusun_domisili' => $employee->dusun_domisili,
            'desa_domisili' => $employee->desa_domisili,
            'kecamatan_domisili' => $employee->kecamatan_domisili,
            'kab_domisili' => $employee->kab_domisili,
            'provinsi_domisili' => $employee->provinsi_domisili,

            // Alamat Tinggal
            'jalan_tinggal' => $employee->jalan_tinggal,
            'rt_rw_tinggal' => $employee->rt_rw_tinggal,
            'dusun_tinggal' => $employee->dusun_tinggal,
            'desa_tinggal' => $employee->desa_tinggal,
            'kecamatan_tinggal' => $employee->kecamatan_tinggal,
            'kabupaten_tinggal' => $employee->kabupaten_tinggal,
            'provinsi_tinggal' => $employee->provinsi_tinggal,
            'status_rumah' => $employee->status_rumah,
            'kepemilikan_bpjs' => $employee->kepemilikan_bpjs,
            'penanggung_bpjs' => $employee->penanggung_bpjs,

            // Profil & Keluarga
            'skill' => $employee->skill,
            'status_pernikahan' => $employee->status_pernikahan,
            'nama_suami_istri' => $employee->nama_suami_istri,
            'ttl_suami_istri' => $employee->ttl_suami_istri,
            'pekerjaan_suami_istri' => $employee->pekerjaan_suami_istri,
            'tanggal_menikah' => $employee->tanggal_menikah?->format('Y-m-d'),
            'formatted_tanggal_menikah' => $employee->tanggal_menikah?->translatedFormat('d F Y'),
            'jumlah_anak' => $employee->jumlah_anak,
            'nama_ibu' => $employee->nama_ibu,
            'nama_ayah' => $employee->nama_ayah,
            'alamat_orangtua' => $employee->alamat_orangtua,
            'kontak_darurat' => $employee->kontak_darurat,
            'hubungan_kontak_darurat' => $employee->hubungan_kontak_darurat,

            // Data Statis Kepegawaian (TMT Pengangkatan, TST Pengangkatan, Masa Kerja, Dapodik, Keaktifan)
            'tmt_pengangkatan' => $employee->tmt_pengangkatan?->format('Y-m-d'),
            'formatted_tmt_pengangkatan' => $employee->tmt_pengangkatan?->translatedFormat('d F Y'),
            'tst_pengangkatan' => $employee->tst_pengangkatan?->format('Y-m-d'),
            'formatted_tst_pengangkatan' => $employee->tst_pengangkatan?->translatedFormat('d F Y'),
            'masa_kerja' => $employee->masa_kerja,
            'keaktifan_dapodik' => $employee->keaktifan_dapodik,
            'unit_keaktifan_dapodik' => $employee->unit_keaktifan_dapodik,
            'status_keaktifan' => $employee->status_keaktifan ?? 'Aktif',
            'keterangan_tidak_aktif' => $employee->keterangan_tidak_aktif,

            // Kepegawaian & Penugasan aktif
            'unit_kerja' => $latestPosition?->unit_kerja,
            'jabatan' => $latestPosition?->jabatan,
            'jenis_kepegawaian' => $latestPosition?->jenis_kepegawaian,
            'tmt_jabatan' => $latestPosition?->tmt_jabatan?->format('Y-m-d'),
            'formatted_tmt_jabatan' => $latestPosition?->tmt_jabatan?->translatedFormat('d F Y'),
            'tst_jabatan' => $latestPosition?->tst_jabatan?->format('Y-m-d'),
            'formatted_tst_jabatan' => $latestPosition?->tst_jabatan?->translatedFormat('d F Y'),

            'jenjang_kepegawaian' => $latestRecord?->jenjang_kepegawaian,
            'tmt_kenaikan_jenjang' => $latestRecord?->tmt_kenaikan_jenjang?->format('Y-m-d'),
            'formatted_tmt_kenaikan_jenjang' => $latestRecord?->tmt_kenaikan_jenjang?->translatedFormat('d F Y'),
            'tst_kenaikan_jenjang' => $latestRecord?->tst_kenaikan_jenjang?->format('Y-m-d'),
            'formatted_tst_kenaikan_jenjang' => $latestRecord?->tst_kenaikan_jenjang?->translatedFormat('d F Y'),
            'tst_jenjang' => $latestRecord?->tst_kenaikan_jenjang?->format('Y-m-d'),
            'formatted_tst_jenjang' => $latestRecord?->tst_kenaikan_jenjang?->translatedFormat('d F Y'),

            // Dokumen Pokok & Khusus (ambil dokumen terbaru berdasarkan updated_at)
            'dokumen_ktp' => $employee->documents->sortByDesc('updated_at')->firstWhere('category', 'ktp'),
            'dokumen_kk' => $employee->documents->sortByDesc('updated_at')->firstWhere('category', 'kk'),
            'dokumen_sk_pengangkatan' => $employee->documents->sortByDesc('updated_at')->firstWhere('category', 'sk_pengangkatan'),

            // Sheet 3: Riwayat Kepegawaian (Jenjang) dengan dokumen SK Jenjang terkait
            'riwayat_kepegawaian' => $employee->records->map(fn ($r) => [
                'id' => $r->id,
                'jenjang_kepegawaian' => $r->jenjang_kepegawaian,
                'no_sk' => $r->no_sk,
                'tmt_kenaikan_jenjang' => $r->tmt_kenaikan_jenjang?->format('Y-m-d'),
                'formatted_tmt_kenaikan_jenjang' => $r->tmt_kenaikan_jenjang?->translatedFormat('d F Y'),
                'tst_kenaikan_jenjang' => $r->tst_kenaikan_jenjang?->format('Y-m-d'),
                'formatted_tst_kenaikan_jenjang' => $r->tst_kenaikan_jenjang?->translatedFormat('d F Y'),
                'tst_jenjang' => $r->tst_kenaikan_jenjang?->format('Y-m-d'),
                'formatted_tst_jenjang' => $r->tst_kenaikan_jenjang?->translatedFormat('d F Y'),
                'document' => $employee->documents->sortByDesc('updated_at')->first(fn ($d) => $d->record_type === 'record' && $d->record_id == $r->id),
            ])->sortByDesc('tmt_kenaikan_jenjang')->values()->toArray(),

            // Sheet 4: Riwayat Jabatan (Penugasan) dengan dokumen SK Penugasan terkait
            'riwayat_jabatan' => $employee->positions->map(fn ($p) => [
                'id' => $p->id,
                'unit_kerja' => $p->unit_kerja,
                'jabatan' => $p->jabatan,
                'jenis_kepegawaian' => $p->jenis_kepegawaian,
                'no_sk' => $p->no_sk,
                'tmt_jabatan' => $p->tmt_jabatan?->format('Y-m-d'),
                'formatted_tmt_jabatan' => $p->tmt_jabatan?->translatedFormat('d F Y'),
                'tst_jabatan' => $p->tst_jabatan?->format('Y-m-d'),
                'formatted_tst_jabatan' => $p->tst_jabatan?->translatedFormat('d F Y'),
                'document' => $employee->documents->sortByDesc('updated_at')->first(fn ($d) => $d->record_type === 'position' && $d->record_id == $p->id),
            ])->sortByDesc('tmt_jabatan')->values()->toArray(),

            // Riwayat Pendidikan dengan dokumen Ijazah terkait
            'riwayat_pendidikan' => $employee->educationHistories->map(fn ($e) => [
                'id' => $e->id,
                'jenjang_pendidikan' => $e->jenjang_pendidikan,
                'jurusan' => $e->jurusan,
                'instansi_pendidikan' => $e->instansi_pendidikan,
                'tahun_lulus' => $e->tahun_lulus,
                'pembiayaan' => $e->pembiayaan,
                'document' => $employee->documents->sortByDesc('updated_at')->first(fn ($d) => $d->record_type === 'education' && $d->record_id == $e->id),
            ])->toArray(),

            // Riwayat Pelatihan dan Pendidikan Nonformal dengan dokumen Sertifikat terkait
            'riwayat_pelatihan' => $employee->trainingHistories->map(fn ($t) => [
                'id' => $t->id,
                'bidang' => $t->bidang,
                'keahlian' => $t->keahlian,
                'instansi_penyelenggara' => $t->instansi_penyelenggara,
                'tahun' => $t->tahun,
                'pembiayaan' => $t->pembiayaan,
                'document' => $employee->documents->sortByDesc('updated_at')->first(fn ($d) => $d->record_type === 'training' && $d->record_id == $t->id),
            ])->toArray(),

            // Dokumen Ijazah tambahan / bebas (misal S2 atau sertifikat lain tanpa record_id khusus)
            'dokumen_ijazah_tambahan' => $employee->documents->filter(fn ($d) => $d->category === 'ijazah' && empty($d->record_id))->sortByDesc('updated_at')->values()->toArray(),

            // Seluruh dokumen
            'all_documents' => $employee->documents->sortByDesc('updated_at')->values()->toArray(),

            // Riwayat & Data Perizinan Pegawai
            'perizinan' => $employee->permits->sortByDesc('tanggal')->values()->map(fn ($p) => [
                'id' => $p->id,
                'tanggal' => $p->tanggal?->format('Y-m-d'),
                'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
                'formatted_tanggal' => $p->formatted_tanggal,
                'jenis' => $p->jenis,
                'detail' => $p->detail,
                'keterangan' => $p->keterangan,
                'lampiran_path' => $p->lampiran_path,
                'lampiran_nama' => $p->lampiran_nama,
                'preview_url' => $p->preview_url,
                'download_url' => $p->download_url,
                'status' => $p->status,
                'catatan' => $p->catatan,
                'updater_name' => $p->updater?->name,
                'updater_role' => $p->updater?->role,
                'created_at' => $p->created_at?->format('Y-m-d H:i:s'),
                'formatted_created_at' => $p->created_at?->translatedFormat('d M Y H:i'),
            ])->toArray(),
        ];

        $dataScope = RolePermission::getEmployeeDataScope($user);
        $myEmployee = $dataScope !== RolePermission::SCOPE_ALL ? $user?->employeeProfile() : null;
        $userUnits = $dataScope === RolePermission::SCOPE_UNIT ? ($user?->employeeUnits() ?? []) : [];

        return Inertia::render('StaffDetail', [
            'employee' => $employeeData,
            'allEmployees' => function () use ($user, $dataScope, $myEmployee, $userUnits) {
                $cacheKey = $dataScope === RolePermission::SCOPE_ALL
                    ? 'staff_switcher_list_admin'
                    : 'staff_switcher_list_'.($user?->id ?? 'guest').'_'.$dataScope;

                return Cache::remember($cacheKey, 300, function () use ($user, $dataScope, $myEmployee, $userUnits) {
                    $list = Employee::query()
                        ->orderBy('nama')
                        ->with(['positions' => fn ($q) => $q->select(['id', 'employee_id', 'jabatan', 'unit_kerja', 'tmt_jabatan', 'tst_jabatan'])->latest('tmt_jabatan')])
                        ->select(['id', 'nama', 'nipy'])
                        ->get();

                    if ($user && $dataScope !== RolePermission::SCOPE_ALL) {
                        $list = $list
                            ->filter(fn (Employee $emp): bool => RolePermission::canAccessEmployee($user, $emp, $dataScope, $myEmployee, $userUnits))
                            ->values();
                    }

                    return $list
                        ->map(function ($emp) {
                            $latestPos = $emp->activePosition();

                            return [
                                'id' => $emp->id,
                                'nama' => $emp->nama,
                                'nipy' => $emp->nipy,
                                'jabatan' => $latestPos?->jabatan,
                                'unit_kerja' => $latestPos?->unit_kerja,
                            ];
                        })
                        ->toArray();
                });
            },
            'permissions' => function () use ($user, $employee) {
                $supervisorInfo = $employee->getDirectSupervisorPosition();
                $canApprovePermit = $user ? $user->canApprovePermitFor($employee) : false;

                return [
                    'can_update' => RolePermission::canAccess($user, 'employee_detail_history', 'update'),
                    'can_delete' => RolePermission::canAccess($user, 'employee_detail_history', 'delete'),
                    'can_view_kepegawaian' => RolePermission::canAccess($user, 'employee_kepegawaian', 'view'),
                    'can_create_kepegawaian' => RolePermission::canAccess($user, 'employee_kepegawaian', 'create'),
                    'can_update_kepegawaian' => RolePermission::canAccess($user, 'employee_kepegawaian', 'update'),
                    'can_delete_kepegawaian' => RolePermission::canAccess($user, 'employee_kepegawaian', 'delete'),
                    'can_view_penugasan' => RolePermission::canAccess($user, 'employee_positions', 'view'),
                    'can_create_penugasan' => RolePermission::canAccess($user, 'employee_positions', 'create'),
                    'can_update_penugasan' => RolePermission::canAccess($user, 'employee_positions', 'update'),
                    'can_delete_penugasan' => RolePermission::canAccess($user, 'employee_positions', 'delete'),
                    'can_view_documents' => RolePermission::canAccess($user, 'employee_documents', 'view'),
                    'can_create_documents' => RolePermission::canAccess($user, 'employee_documents', 'create'),
                    'can_update_documents' => RolePermission::canAccess($user, 'employee_documents', 'update'),
                    'can_delete_documents' => RolePermission::canAccess($user, 'employee_documents', 'delete'),
                    'can_export_documents' => RolePermission::canAccess($user, 'employee_documents', 'export'),
                    'can_approve_permit' => $canApprovePermit,
                    'permit_supervisor_position' => $supervisorInfo['parent_position_name'],
                    'permit_supervisor_dept' => $supervisorInfo['parent_department_name'],
                ];
            },
            'selectedAcademicYear' => fn () => $selectedYear ? [
                'id' => $selectedYear->id,
                'name' => $selectedYear->name,
                'semester' => $selectedYear->semester,
            ] : null,
            'allAcademicYears' => fn () => Cache::remember('all_academic_years_list', 300, fn () => AcademicYear::orderByDesc('name')->orderByDesc('semester')->get()->map(fn ($y) => [
                'id' => $y->id,
                'name' => $y->name,
                'semester' => $y->semester,
            ])->toArray()),
            'availableUnits' => fn () => $this->getAvailableUnits(),
            'schoolUnits' => fn () => $this->getSchoolUnits(),
            'departments' => fn () => $this->getDepartments(),
        ]);
    }

    /**
     * Update the specified employee in storage.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_detail_history', 'update')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengubah data pegawai.');
        }

        $employee = Employee::with('positions')->findOrFail($id);

        if ($user && ! RolePermission::canAccessEmployee($user, $employee)) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki cakupan akses untuk mengubah data profil pegawai ini.');
        }

        $isIdentityTab = $request->input('_tab') === 'identitas';
        $identityRule = $isIdentityTab ? 'required' : 'nullable';

        $isAddressTab = $request->input('_tab') === 'alamat';
        $addressRule = $isAddressTab ? 'required' : 'nullable';

        $validated = $request->validate([
            // Identitas
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'nipy' => ['nullable', 'string', 'max:50'],
            'nik' => [
                $identityRule,
                'string',
                'max:50',
                Rule::unique('employees', 'nik')->ignore($employee->id),
            ],
            'jk' => [$identityRule, 'in:L,P'],
            'tempat_lahir' => [$identityRule, 'string', 'max:100'],
            'tanggal_lahir' => [$identityRule, 'date'],
            'no_wa' => [$identityRule, 'string', 'max:50'],
            'email' => [$identityRule, 'email', 'max:100'],
            'skill' => ['nullable', 'string', 'max:2000'],

            // Alamat Domisili
            'provinsi_domisili' => [$addressRule, 'string', 'max:100'],
            'kab_domisili' => [$addressRule, 'string', 'max:100'],
            'kecamatan_domisili' => [$addressRule, 'string', 'max:100'],
            'desa_domisili' => [$addressRule, 'string', 'max:100'],
            'dusun_domisili' => [$addressRule, 'string', 'max:100'],
            'rt_rw_domisili' => [$addressRule, 'string', 'max:50'],
            'jalan_domisili' => [$addressRule, 'string', 'max:255'],

            // Alamat Tinggal
            'provinsi_tinggal' => [$addressRule, 'string', 'max:100'],
            'kabupaten_tinggal' => [$addressRule, 'string', 'max:100'],
            'kecamatan_tinggal' => [$addressRule, 'string', 'max:100'],
            'desa_tinggal' => [$addressRule, 'string', 'max:100'],
            'dusun_tinggal' => [$addressRule, 'string', 'max:100'],
            'rt_rw_tinggal' => [$addressRule, 'string', 'max:50'],
            'jalan_tinggal' => [$addressRule, 'string', 'max:255'],
            'status_rumah' => [$addressRule, 'string', 'max:50'],
            'kepemilikan_bpjs' => [$identityRule, 'string', 'max:50'],
            'penanggung_bpjs' => [$identityRule, 'string', 'max:100'],

            // Keluarga
            'status_pernikahan' => ['nullable', 'string', 'max:50'],
            'nama_suami_istri' => ['nullable', 'string', 'max:255'],
            'ttl_suami_istri' => ['nullable', 'string', 'max:100'],
            'pekerjaan_suami_istri' => ['nullable', 'string', 'max:100'],
            'tanggal_menikah' => ['nullable', 'date'],
            'jumlah_anak' => ['nullable', 'integer', 'min:0'],
            'nama_ibu' => ['nullable', 'string', 'max:255'],
            'nama_ayah' => ['nullable', 'string', 'max:255'],
            'alamat_orangtua' => ['nullable', 'string', 'max:255'],
            'kontak_darurat' => ['nullable', 'string', 'max:50'],
            'hubungan_kontak_darurat' => ['nullable', 'string', 'max:100'],

            // Data Statis Kepegawaian (Sheet 1)
            'tmt_pengangkatan' => ['nullable', 'date'],
            'tst_pengangkatan' => ['nullable', 'date'],
            'keaktifan_dapodik' => ['nullable', 'string', 'max:50'],
            'unit_keaktifan_dapodik' => ['nullable', 'string', 'max:100'],
            'status_keaktifan' => ['nullable', 'string', 'max:50'],
            'keterangan_tidak_aktif' => ['nullable', 'string', 'max:255'],

            // Kepegawaian (Sheet 3)
            'jenjang_kepegawaian' => ['nullable', 'string', 'max:50'],
            'tmt_kenaikan_jenjang' => ['nullable', 'date'],
            'tst_kenaikan_jenjang' => ['nullable', 'date'],
            'tst_jenjang' => ['nullable', 'date'],

            // Jabatan (Sheet 4)
            'unit_kerja' => ['nullable', 'string', 'max:100'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'jenis_kepegawaian' => ['nullable', 'string', 'max:100'],
            'tmt_jabatan' => ['nullable', 'date'],
            'tst_jabatan' => ['nullable', 'date'],

            // Riwayat Pendidikan
            'riwayat_pendidikan' => ['nullable', 'array'],
            'riwayat_pendidikan.*.jenjang_pendidikan' => ['nullable', 'string', 'max:50'],
            'riwayat_pendidikan.*.jurusan' => ['nullable', 'string', 'max:100'],
            'riwayat_pendidikan.*.instansi_pendidikan' => ['nullable', 'string', 'max:150'],
            'riwayat_pendidikan.*.tahun_lulus' => ['nullable', 'string', 'max:20'],
            'riwayat_pendidikan.*.pembiayaan' => ['nullable', 'string', 'max:50'],

            // Riwayat Kepegawaian array (opsional jika diedit multi-row)
            'riwayat_kepegawaian' => ['nullable', 'array'],
            'riwayat_kepegawaian.*.id' => ['nullable'],
            'riwayat_kepegawaian.*.jenjang_kepegawaian' => ['nullable', 'string', 'max:50'],
            'riwayat_kepegawaian.*.no_sk' => ['nullable', 'string', 'max:100'],
            'riwayat_kepegawaian.*.tmt_kenaikan_jenjang' => ['nullable', 'date'],
            'riwayat_kepegawaian.*.tst_kenaikan_jenjang' => ['nullable', 'date'],
            // Riwayat Jabatan array (opsional jika diedit multi-row)
            'riwayat_jabatan' => ['nullable', 'array'],
            'riwayat_jabatan.*.id' => ['nullable'],
            'riwayat_jabatan.*.unit_kerja' => ['nullable', 'string', 'max:100'],
            'riwayat_jabatan.*.jabatan' => ['nullable', 'string', 'max:100'],
            'riwayat_jabatan.*.jenis_kepegawaian' => ['nullable', 'string', 'max:100'],
            'riwayat_jabatan.*.no_sk' => ['nullable', 'string', 'max:100'],
            'riwayat_jabatan.*.tmt_jabatan' => ['nullable', 'date'],
            'riwayat_jabatan.*.tst_jabatan' => ['nullable', 'date'],
            // Riwayat Pendidikan array
            'riwayat_pendidikan' => ['nullable', 'array'],
            'riwayat_pendidikan.*.id' => ['nullable'],
            'riwayat_pendidikan.*.jenjang_pendidikan' => ['nullable', 'string', 'max:50'],
            'riwayat_pendidikan.*.jurusan' => ['nullable', 'string', 'max:100'],
            'riwayat_pendidikan.*.instansi_pendidikan' => ['nullable', 'string', 'max:150'],
            'riwayat_pendidikan.*.tahun_lulus' => ['nullable', 'string', 'max:20'],
            'riwayat_pendidikan.*.pembiayaan' => ['nullable', 'string', 'max:50'],
            // Riwayat Pelatihan dan Nonformal array
            'riwayat_pelatihan' => ['nullable', 'array'],
            'riwayat_pelatihan.*.id' => ['nullable'],
            'riwayat_pelatihan.*.bidang' => ['nullable', 'string', 'max:150'],
            'riwayat_pelatihan.*.keahlian' => ['nullable', 'string', 'max:150'],
            'riwayat_pelatihan.*.instansi_penyelenggara' => ['nullable', 'string', 'max:150'],
            'riwayat_pelatihan.*.tahun' => ['nullable', 'string', 'max:20'],
            'riwayat_pelatihan.*.pembiayaan' => ['nullable', 'string', 'max:100'],

            // Riwayat Perizinan array
            'riwayat_perizinan' => ['nullable', 'array'],
            'riwayat_perizinan.*.id' => ['nullable'],
            'riwayat_perizinan.*.tanggal' => ['nullable', 'date'],
            'riwayat_perizinan.*.tanggal_selesai' => ['nullable', 'date'],
            'riwayat_perizinan.*.jenis' => ['nullable', 'string', 'max:100'],
            'riwayat_perizinan.*.detail' => ['nullable', 'string', 'max:255'],
            'riwayat_perizinan.*.keterangan' => ['nullable', 'string'],
            'riwayat_perizinan.*.status' => ['nullable', 'string', 'in:diajukan,disetujui,ditolak'],
            'riwayat_perizinan.*.catatan' => ['nullable', 'string'],
            'riwayat_perizinan.*.lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nik.required' => 'NIK (Nomor Induk Kependudukan) wajib diisi.',
            'nik.unique' => 'NIK sudah digunakan oleh pegawai lain.',
            'jk.required' => 'Jenis kelamin wajib dipilih.',
            'jk.in' => 'Pilihan jenis kelamin tidak valid.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'tanggal_lahir.date' => 'Format tanggal lahir tidak valid.',
            'no_wa.required' => 'Nomor WhatsApp wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'kepemilikan_bpjs.required' => 'Kepemilikan BPJS wajib dipilih.',
            'penanggung_bpjs.required' => 'Penanggung BPJS wajib dipilih.',
            'provinsi_domisili.required' => 'Provinsi domisili wajib dipilih.',
            'kab_domisili.required' => 'Kabupaten/Kota domisili wajib dipilih.',
            'kecamatan_domisili.required' => 'Kecamatan domisili wajib dipilih.',
            'desa_domisili.required' => 'Desa/Kelurahan domisili wajib dipilih.',
            'dusun_domisili.required' => 'Dusun/Dukuh domisili wajib diisi.',
            'rt_rw_domisili.required' => 'RT/RW domisili wajib diisi.',
            'jalan_domisili.required' => 'Jalan/Alamat domisili wajib diisi.',
            'provinsi_tinggal.required' => 'Provinsi tinggal wajib dipilih.',
            'kabupaten_tinggal.required' => 'Kabupaten/Kota tinggal wajib dipilih.',
            'kecamatan_tinggal.required' => 'Kecamatan tinggal wajib dipilih.',
            'desa_tinggal.required' => 'Desa/Kelurahan tinggal wajib dipilih.',
            'dusun_tinggal.required' => 'Dusun/Dukuh tinggal wajib diisi.',
            'rt_rw_tinggal.required' => 'RT/RW tinggal wajib diisi.',
            'jalan_tinggal.required' => 'Jalan/Alamat tinggal wajib diisi.',
            'status_rumah.required' => 'Status kepemilikan rumah wajib dipilih.',
        ]);

        $canUpdateKepegawaian = RolePermission::canAccess($user, 'employee_kepegawaian', 'update');
        if (! $canUpdateKepegawaian) {
            unset(
                $validated['nipy'],
                $validated['tmt_pengangkatan'],
                $validated['tst_pengangkatan'],
                $validated['keaktifan_dapodik'],
                $validated['unit_keaktifan_dapodik'],
                $validated['status_keaktifan'],
                $validated['keterangan_tidak_aktif'],
                $validated['jenjang_kepegawaian'],
                $validated['tmt_kenaikan_jenjang'],
                $validated['tst_kenaikan_jenjang'],
                $validated['tst_jenjang'],
                $validated['riwayat_kepegawaian']
            );
        }

        $canUpdatePositions = RolePermission::canAccess($user, 'employee_positions', 'update');
        if (! $canUpdatePositions) {
            unset($validated['riwayat_jabatan']);
        }

        DB::transaction(function () use ($employee, $validated, $user, $request) {
            $employee->loadMissing(['positions', 'records', 'educationHistories', 'trainingHistories']);
            $previousIdentity = $employee->snapshotUserLinkIdentity();

            $employee->update(collect($validated)->only([
                'nama', 'gelar_depan', 'gelar_belakang', 'nipy', 'nik', 'jk', 'tempat_lahir', 'tanggal_lahir', 'no_wa', 'email', 'skill',
                'jalan_domisili', 'rt_rw_domisili', 'dusun_domisili', 'desa_domisili', 'kecamatan_domisili', 'kab_domisili', 'provinsi_domisili',
                'jalan_tinggal', 'rt_rw_tinggal', 'dusun_tinggal', 'desa_tinggal', 'kecamatan_tinggal', 'kabupaten_tinggal', 'provinsi_tinggal',
                'status_rumah', 'kepemilikan_bpjs', 'penanggung_bpjs',
                'status_pernikahan', 'nama_suami_istri', 'ttl_suami_istri', 'pekerjaan_suami_istri', 'tanggal_menikah', 'jumlah_anak',
                'nama_ibu', 'nama_ayah', 'alamat_orangtua', 'kontak_darurat', 'hubungan_kontak_darurat',
                'tmt_pengangkatan', 'tst_pengangkatan', 'keaktifan_dapodik', 'unit_keaktifan_dapodik', 'status_keaktifan', 'keterangan_tidak_aktif',
            ])->toArray());

            // Handle Jabatan / Penugasan (Sheet 4)
            if (isset($validated['riwayat_jabatan']) && is_array($validated['riwayat_jabatan'])) {
                $keptPositionIds = [];
                $existingPositions = $employee->positions->keyBy('id');

                foreach ($validated['riwayat_jabatan'] as $pos) {
                    if (! empty($pos['unit_kerja']) || ! empty($pos['jabatan']) || ! empty($pos['tmt_jabatan'])) {
                        $posData = [
                            'unit_kerja' => $pos['unit_kerja'] ?? null,
                            'jabatan' => $pos['jabatan'] ?? null,
                            'jenis_kepegawaian' => $pos['jenis_kepegawaian'] ?? null,
                            'no_sk' => $pos['no_sk'] ?? null,
                            'tmt_jabatan' => $pos['tmt_jabatan'] ?? null,
                            'tst_jabatan' => $pos['tst_jabatan'] ?? null,
                        ];

                        if (! empty($pos['id'])) {
                            $existingPos = $existingPositions->get($pos['id']);
                            if ($existingPos) {
                                $existingPos->fill($posData);
                                if ($existingPos->isDirty()) {
                                    $existingPos->save();
                                }
                                $keptPositionIds[] = $existingPos->id;

                                continue;
                            }
                        }

                        $newPos = $employee->positions()->create($posData);
                        $keptPositionIds[] = $newPos->id;
                    }
                }

                $positionsToDelete = $employee->positions->whereNotIn('id', $keptPositionIds);
                if ($positionsToDelete->isNotEmpty()) {
                    $delIds = $positionsToDelete->pluck('id')->toArray();
                    $employee->documents()->where('record_type', 'position')->whereIn('record_id', $delIds)->delete();
                    $employee->positions()->whereIn('id', $delIds)->delete();
                }
            } elseif (! empty($validated['unit_kerja']) || ! empty($validated['jabatan']) || ! empty($validated['tmt_jabatan'])) {
                $latestPos = $employee->positions()->latest('tmt_jabatan')->first();
                if ($latestPos) {
                    $latestPos->update([
                        'unit_kerja' => $validated['unit_kerja'] ?? null,
                        'jabatan' => $validated['jabatan'] ?? null,
                        'jenis_kepegawaian' => $validated['jenis_kepegawaian'] ?? null,
                        'tmt_jabatan' => $validated['tmt_jabatan'] ?? $latestPos->tmt_jabatan,
                        'tst_jabatan' => array_key_exists('tst_jabatan', $validated) ? $validated['tst_jabatan'] : $latestPos->tst_jabatan,
                    ]);
                } else {
                    $employee->positions()->create([
                        'unit_kerja' => $validated['unit_kerja'] ?? null,
                        'jabatan' => $validated['jabatan'] ?? null,
                        'jenis_kepegawaian' => $validated['jenis_kepegawaian'] ?? null,
                        'tmt_jabatan' => $validated['tmt_jabatan'] ?? null,
                        'tst_jabatan' => $validated['tst_jabatan'] ?? null,
                    ]);
                }
            }

            // Handle Riwayat Kepegawaian (Sheet 3)
            $tstJenjangVal = $validated['tst_kenaikan_jenjang'] ?? ($validated['tst_jenjang'] ?? null);
            if (isset($validated['riwayat_kepegawaian']) && is_array($validated['riwayat_kepegawaian'])) {
                $keptRecordIds = [];
                $existingRecords = $employee->records->keyBy('id');

                foreach ($validated['riwayat_kepegawaian'] as $rec) {
                    if (! empty($rec['jenjang_kepegawaian']) || ! empty($rec['tmt_kenaikan_jenjang'])) {
                        $recordData = [
                            'jenjang_kepegawaian' => $rec['jenjang_kepegawaian'] ?? null,
                            'no_sk' => $rec['no_sk'] ?? null,
                            'tmt_kenaikan_jenjang' => $rec['tmt_kenaikan_jenjang'] ?? null,
                            'tst_kenaikan_jenjang' => $rec['tst_kenaikan_jenjang'] ?? ($rec['tst_jenjang'] ?? null),
                        ];

                        if (! empty($rec['id'])) {
                            $existingRecord = $existingRecords->get($rec['id']);
                            if ($existingRecord) {
                                $existingRecord->fill($recordData);
                                if ($existingRecord->isDirty()) {
                                    $existingRecord->save();
                                }
                                $keptRecordIds[] = $existingRecord->id;

                                continue;
                            }
                        }

                        $newRecord = $employee->records()->create($recordData);
                        $keptRecordIds[] = $newRecord->id;
                    }
                }

                // Delete records that were removed by the user
                $recordsToDelete = $employee->records->whereNotIn('id', $keptRecordIds);
                if ($recordsToDelete->isNotEmpty()) {
                    $delIds = $recordsToDelete->pluck('id')->toArray();
                    $employee->documents()->where('record_type', 'record')->whereIn('record_id', $delIds)->delete();
                    $employee->records()->whereIn('id', $delIds)->delete();
                }
            } elseif (! empty($validated['jenjang_kepegawaian']) || ! empty($validated['tmt_kenaikan_jenjang'])) {
                $latestRec = $employee->records()->latest('tmt_kenaikan_jenjang')->first();
                if ($latestRec) {
                    $hasTstJenjangKey = array_key_exists('tst_kenaikan_jenjang', $validated) || array_key_exists('tst_jenjang', $validated);
                    $latestRec->update([
                        'jenjang_kepegawaian' => $validated['jenjang_kepegawaian'] ?? null,
                        'tmt_kenaikan_jenjang' => $validated['tmt_kenaikan_jenjang'] ?? $latestRec->tmt_kenaikan_jenjang,
                        'tst_kenaikan_jenjang' => $hasTstJenjangKey ? $tstJenjangVal : $latestRec->tst_kenaikan_jenjang,
                    ]);
                } else {
                    $employee->records()->create([
                        'jenjang_kepegawaian' => $validated['jenjang_kepegawaian'] ?? null,
                        'tmt_kenaikan_jenjang' => $validated['tmt_kenaikan_jenjang'] ?? null,
                        'tst_kenaikan_jenjang' => $tstJenjangVal,
                    ]);
                }
            }

            // Handle Pendidikan (Sheet 2)
            if (isset($validated['riwayat_pendidikan']) && is_array($validated['riwayat_pendidikan'])) {
                $keptEducationIds = [];
                $existingEducations = $employee->educationHistories->keyBy('id');

                foreach ($validated['riwayat_pendidikan'] as $edu) {
                    if (! empty($edu['jenjang_pendidikan']) || ! empty($edu['instansi_pendidikan']) || ! empty($edu['jurusan'])) {
                        $eduData = [
                            'jenjang_pendidikan' => $edu['jenjang_pendidikan'] ?? null,
                            'jurusan' => $edu['jurusan'] ?? null,
                            'instansi_pendidikan' => $edu['instansi_pendidikan'] ?? null,
                            'tahun_lulus' => $edu['tahun_lulus'] ?? null,
                            'pembiayaan' => $edu['pembiayaan'] ?? null,
                        ];

                        if (! empty($edu['id'])) {
                            $existingEdu = $existingEducations->get($edu['id']);
                            if ($existingEdu) {
                                $existingEdu->fill($eduData);
                                if ($existingEdu->isDirty()) {
                                    $existingEdu->save();
                                }
                                $keptEducationIds[] = $existingEdu->id;

                                continue;
                            }
                        }

                        $newEdu = $employee->educationHistories()->create($eduData);
                        $keptEducationIds[] = $newEdu->id;
                    }
                }

                $educationToDelete = $employee->educationHistories->whereNotIn('id', $keptEducationIds);
                if ($educationToDelete->isNotEmpty()) {
                    $delIds = $educationToDelete->pluck('id')->toArray();
                    $employee->documents()->where('record_type', 'education')->whereIn('record_id', $delIds)->delete();
                    $employee->educationHistories()->whereIn('id', $delIds)->delete();
                }
            }

            // Handle Pelatihan dan Pendidikan Nonformal
            if (isset($validated['riwayat_pelatihan']) && is_array($validated['riwayat_pelatihan'])) {
                $keptTrainingIds = [];
                $existingTrainings = $employee->trainingHistories->keyBy('id');

                foreach ($validated['riwayat_pelatihan'] as $training) {
                    if (! empty($training['bidang']) || ! empty($training['keahlian']) || ! empty($training['instansi_penyelenggara']) || ! empty($training['tahun'])) {
                        $trainingData = [
                            'bidang' => $training['bidang'] ?? null,
                            'keahlian' => $training['keahlian'] ?? null,
                            'instansi_penyelenggara' => $training['instansi_penyelenggara'] ?? null,
                            'tahun' => $training['tahun'] ?? null,
                            'pembiayaan' => $training['pembiayaan'] ?? null,
                        ];

                        if (! empty($training['id'])) {
                            $existingTraining = $existingTrainings->get($training['id']);
                            if ($existingTraining) {
                                $existingTraining->fill($trainingData);
                                if ($existingTraining->isDirty()) {
                                    $existingTraining->save();
                                }
                                $keptTrainingIds[] = $existingTraining->id;

                                continue;
                            }
                        }

                        $newTraining = $employee->trainingHistories()->create($trainingData);
                        $keptTrainingIds[] = $newTraining->id;
                    }
                }

                $trainingsToDelete = $employee->trainingHistories->whereNotIn('id', $keptTrainingIds);
                if ($trainingsToDelete->isNotEmpty()) {
                    $delIds = $trainingsToDelete->pluck('id')->toArray();
                    $employee->documents()->where('record_type', 'training')->whereIn('record_id', $delIds)->delete();
                    $employee->trainingHistories()->whereIn('id', $delIds)->delete();
                }
            }

            // Handle Perizinan Pegawai
            if (isset($validated['riwayat_perizinan']) && is_array($validated['riwayat_perizinan'])) {
                $canApprove = $user?->canApprovePermitFor($employee) ?? false;
                $keptPermitIds = [];
                foreach ($validated['riwayat_perizinan'] as $index => $permitItem) {
                    if (! empty($permitItem['jenis'])) {
                        $status = ($canApprove && ! empty($permitItem['status'])) ? $permitItem['status'] : 'diajukan';

                        $permitData = [
                            'tanggal' => ! empty($permitItem['tanggal']) ? $permitItem['tanggal'] : now()->toDateString(),
                            'tanggal_selesai' => ! empty($permitItem['tanggal_selesai']) ? $permitItem['tanggal_selesai'] : null,
                            'jenis' => $permitItem['jenis'],
                            'detail' => $permitItem['detail'] ?? null,
                            'keterangan' => $permitItem['keterangan'] ?? null,
                            'status' => $status,
                            'catatan' => $permitItem['catatan'] ?? null,
                            'updated_by' => $user?->id,
                        ];

                        if ($request->hasFile("riwayat_perizinan.{$index}.lampiran")) {
                            $file = $request->file("riwayat_perizinan.{$index}.lampiran");
                            $permitData['lampiran_nama'] = $file->getClientOriginalName();
                            $permitData['lampiran_path'] = $file->store("employee_permits/{$employee->id}", 'local');
                        }

                        if (! empty($permitItem['id'])) {
                            $existingPermit = $employee->permits()->find($permitItem['id']);
                            if ($existingPermit) {
                                if (! $canApprove && ($existingPermit->status === 'disetujui' || $existingPermit->status !== 'diajukan')) {
                                    // Perizinan yang sudah disetujui / diproses tidak dapat diubah oleh pemohon
                                    $keptPermitIds[] = $existingPermit->id;

                                    continue;
                                }

                                if (! $canApprove) {
                                    $permitData['status'] = $existingPermit->status;
                                    $permitData['catatan'] = $existingPermit->catatan;
                                }
                                if (! empty($permitData['lampiran_path']) && $existingPermit->lampiran_path && $existingPermit->lampiran_path !== $permitData['lampiran_path'] && Storage::disk('local')->exists($existingPermit->lampiran_path)) {
                                    Storage::disk('local')->delete($existingPermit->lampiran_path);
                                }
                                $existingPermit->update($permitData);
                                $keptPermitIds[] = $existingPermit->id;

                                continue;
                            }
                        }

                        $permitData['created_by'] = $user?->id;
                        $newPermit = $employee->permits()->create($permitData);
                        $keptPermitIds[] = $newPermit->id;
                    }
                }

                $permitsToDelete = $employee->permits()->whereNotIn('id', $keptPermitIds)->get();
                foreach ($permitsToDelete as $delPermit) {
                    if (! $canApprove && ($delPermit->status === 'disetujui' || $delPermit->status !== 'diajukan')) {
                        // Pemohon tidak dapat menghapus perizinan yang sudah disetujui / diproses
                        continue;
                    }
                    if ($delPermit->lampiran_path && Storage::disk('local')->exists($delPermit->lampiran_path)) {
                        Storage::disk('local')->delete($delPermit->lampiran_path);
                    }
                    $delPermit->delete();
                }
            }

            $employee->unsetRelation('positions')->load('positions');
            $employee->syncLinkedUsers($previousIdentity);
        });

        Cache::forget('staff_switcher_list_admin');
        if ($user) {
            Cache::forget('staff_switcher_list_'.$user->id);
        }

        return back()->with('success', "Data pegawai '{$employee->nama}' berhasil diperbarui.");
    }

    /**
     * Authorize that the current user can perform an action on this employee profile or relation.
     */
    protected function authorizeEmployeeAction(string $id, string $permissionCategory = 'employee_detail_history', string $action = 'update'): Employee
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, $permissionCategory, $action)) {
            $actionLabel = match ($action) {
                'create' => 'menambahkan',
                'delete' => 'menghapus',
                default => 'mengubah',
            };
            abort(403, "Akses ditolak: Role Anda tidak memiliki izin untuk {$actionLabel} data ini.");
        }

        $employee = Employee::with('positions')->findOrFail($id);

        if ($user && ! RolePermission::canAccessEmployee($user, $employee)) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki cakupan akses untuk mengelola data profil pegawai ini.');
        }

        return $employee;
    }

    /**
     * Authorize that the current user can update this employee profile or relation.
     */
    protected function authorizeEmployeeUpdate(string $id, string $permissionCategory = 'employee_detail_history'): Employee
    {
        return $this->authorizeEmployeeAction($id, $permissionCategory, 'update');
    }

    /**
     * Store or update a position history record for the employee.
     */
    public function storePosition(Request $request, string $id): RedirectResponse
    {
        $isUpdate = ! empty($request->input('id'));
        $requiredAction = $isUpdate ? 'update' : 'create';
        $employee = $this->authorizeEmployeeAction($id, 'employee_positions', $requiredAction);

        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'unit_kerja' => ['nullable', 'string', 'max:100'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'jenis_kepegawaian' => ['nullable', 'string', 'max:100'],
            'no_sk' => ['nullable', 'string', 'max:100'],
            'tmt_jabatan' => ['nullable', 'date'],
            'tst_jabatan' => ['nullable', 'date'],
        ]);

        if (empty($validated['unit_kerja']) && empty($validated['jabatan'])) {
            return back()->with('error', 'Unit Kerja atau Nama Jabatan wajib diisi.');
        }

        $positionData = [
            'unit_kerja' => $validated['unit_kerja'] ?? null,
            'jabatan' => $validated['jabatan'] ?? null,
            'jenis_kepegawaian' => $validated['jenis_kepegawaian'] ?? null,
            'no_sk' => $validated['no_sk'] ?? null,
            'tmt_jabatan' => $validated['tmt_jabatan'] ?? null,
            'tst_jabatan' => ! empty($validated['tst_jabatan']) ? $validated['tst_jabatan'] : null,
        ];

        if (! empty($validated['id'])) {
            $pos = $employee->positions()->findOrFail($validated['id']);
            $pos->update($positionData);
            $msg = 'Riwayat penugasan & jabatan berhasil diperbarui.';
        } else {
            $employee->positions()->create($positionData);
            $msg = 'Riwayat penugasan & jabatan berhasil ditambahkan.';
        }

        $employee->syncLinkedUserPosition();

        Department::forgetOrganizationCaches();

        return back()->with('success', $msg);
    }

    /**
     * Delete a position history record.
     */
    public function destroyPosition(Request $request, string $id, string $positionId): RedirectResponse
    {
        $employee = $this->authorizeEmployeeAction($id, 'employee_positions', 'delete');
        $pos = $employee->positions()->findOrFail($positionId);

        $employee->documents()->where('record_type', 'position')->where('record_id', $pos->id)->delete();
        $pos->delete();

        $employee->syncLinkedUserPosition();

        Department::forgetOrganizationCaches();

        return back()->with('success', 'Riwayat penugasan & jabatan berhasil dihapus.');
    }

    /**
     * Store or update a rank/career history record for the employee.
     */
    public function storeRecord(Request $request, string $id): RedirectResponse
    {
        $isUpdate = ! empty($request->input('id'));
        $requiredAction = $isUpdate ? 'update' : 'create';
        $employee = $this->authorizeEmployeeAction($id, 'employee_kepegawaian', $requiredAction);

        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'jenjang_kepegawaian' => ['nullable', 'string', 'max:50'],
            'no_sk' => ['nullable', 'string', 'max:100'],
            'tmt_kenaikan_jenjang' => ['nullable', 'date'],
            'tst_kenaikan_jenjang' => ['nullable', 'date'],
        ]);

        if (empty($validated['jenjang_kepegawaian']) && empty($validated['tmt_kenaikan_jenjang'])) {
            return back()->with('error', 'Jenjang kepegawaian atau TMT Kenaikan Jenjang wajib diisi.');
        }

        $recordData = [
            'jenjang_kepegawaian' => $validated['jenjang_kepegawaian'] ?? null,
            'no_sk' => $validated['no_sk'] ?? null,
            'tmt_kenaikan_jenjang' => $validated['tmt_kenaikan_jenjang'] ?? null,
            'tst_kenaikan_jenjang' => ! empty($validated['tst_kenaikan_jenjang']) ? $validated['tst_kenaikan_jenjang'] : null,
        ];

        if (! empty($validated['id'])) {
            $rec = $employee->records()->findOrFail($validated['id']);
            $rec->update($recordData);
            $msg = 'Riwayat jenjang kepegawaian berhasil diperbarui.';
        } else {
            $employee->records()->create($recordData);
            $msg = 'Riwayat jenjang kepegawaian berhasil ditambahkan.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Delete a rank/career history record.
     */
    public function destroyRecord(Request $request, string $id, string $recordId): RedirectResponse
    {
        $employee = $this->authorizeEmployeeAction($id, 'employee_kepegawaian', 'delete');
        $rec = $employee->records()->findOrFail($recordId);

        $employee->documents()->where('record_type', 'record')->where('record_id', $rec->id)->delete();
        $rec->delete();

        return back()->with('success', 'Riwayat jenjang kepegawaian berhasil dihapus.');
    }

    /**
     * Store or update an education history record for the employee.
     */
    public function storeEducation(Request $request, string $id): RedirectResponse
    {
        $employee = $this->authorizeEmployeeUpdate($id, 'employee_detail_history');

        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'jenjang_pendidikan' => ['nullable', 'string', 'max:50'],
            'jurusan' => ['nullable', 'string', 'max:100'],
            'instansi_pendidikan' => ['nullable', 'string', 'max:150'],
            'tahun_lulus' => ['nullable', 'string', 'max:20'],
            'pembiayaan' => ['nullable', 'string', 'max:50'],
        ]);

        if (empty($validated['jenjang_pendidikan']) && empty($validated['instansi_pendidikan'])) {
            return back()->with('error', 'Jenjang atau Instansi Pendidikan wajib diisi.');
        }

        if (! empty($validated['id'])) {
            $edu = $employee->educationHistories()->findOrFail($validated['id']);
            $edu->update($validated);
            $msg = 'Riwayat pendidikan berhasil diperbarui.';
        } else {
            $employee->educationHistories()->create($validated);
            $msg = 'Riwayat pendidikan berhasil ditambahkan.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Delete an education history record.
     */
    public function destroyEducation(Request $request, string $id, string $educationId): RedirectResponse
    {
        $employee = $this->authorizeEmployeeUpdate($id, 'employee_detail_history');
        $edu = $employee->educationHistories()->findOrFail($educationId);

        $employee->documents()->where('record_type', 'education')->where('record_id', $edu->id)->delete();
        $edu->delete();

        return back()->with('success', 'Riwayat pendidikan berhasil dihapus.');
    }

    /**
     * Store or update a training history record for the employee.
     */
    public function storeTraining(Request $request, string $id): RedirectResponse
    {
        $employee = $this->authorizeEmployeeUpdate($id, 'employee_detail_history');

        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'bidang' => ['nullable', 'string', 'max:150'],
            'keahlian' => ['nullable', 'string', 'max:150'],
            'instansi_penyelenggara' => ['nullable', 'string', 'max:150'],
            'tahun' => ['nullable', 'string', 'max:20'],
            'pembiayaan' => ['nullable', 'string', 'max:100'],
        ]);

        if (empty($validated['bidang']) && empty($validated['keahlian']) && empty($validated['instansi_penyelenggara'])) {
            return back()->with('error', 'Bidang, Keahlian, atau Penyelenggara pelatihan wajib diisi.');
        }

        if (! empty($validated['id'])) {
            $t = $employee->trainingHistories()->findOrFail($validated['id']);
            $t->update($validated);
            $msg = 'Riwayat pelatihan & nonformal berhasil diperbarui.';
        } else {
            $employee->trainingHistories()->create($validated);
            $msg = 'Riwayat pelatihan & nonformal berhasil ditambahkan.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Delete a training history record.
     */
    public function destroyTraining(Request $request, string $id, string $trainingId): RedirectResponse
    {
        $employee = $this->authorizeEmployeeUpdate($id, 'employee_detail_history');
        $t = $employee->trainingHistories()->findOrFail($trainingId);

        $employee->documents()->where('record_type', 'training')->where('record_id', $t->id)->delete();
        $t->delete();

        return back()->with('success', 'Riwayat pelatihan & nonformal berhasil dihapus.');
    }

    /**
     * Handle XLSX employee import.
     */
    public function import(Request $request, EmployeeImportService $importService): RedirectResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'import') || RolePermission::getEmployeeDataScope($user) === RolePermission::SCOPE_SELF) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengimpor data pegawai.');
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ], [
            'file.required' => 'File Excel template wajib diunggah.',
            'file.mimes' => 'Format file harus berupa .xlsx atau .xls.',
            'file.max' => 'Ukuran file tidak boleh melebihi 10MB.',
        ]);

        $result = $importService->import($request->file('file'));

        if (! $result['success']) {
            return back()->with('error', 'Gagal mengimpor data: '.($result['errors'][0] ?? 'Terjadi kesalahan sistem.'));
        }

        $summaryMsg = "Berhasil memproses {$result['total_employees']} pegawai ({$result['created_count']} baru, {$result['updated_count']} diperbarui), {$result['education_count']} riwayat pendidikan, {$result['records_count']} catatan jenjang kepegawaian, dan {$result['positions_count']} riwayat jabatan.";

        return back()
            ->with('success', $summaryMsg)
            ->with('import_summary', $result);
    }

    /**
     * Download the XLSX template file.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'export') || RolePermission::getEmployeeDataScope($user) === RolePermission::SCOPE_SELF) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengunduh template data pegawai.');
        }

        $spreadsheet = $this->buildTemplate();

        $tmpFile = tempnam(sys_get_temp_dir(), 'employee_template_');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpFile);

        return response()->download($tmpFile, 'Template_Data_Pegawai.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Show the form for creating a new employee manually.
     */
    public function create(): Response
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'create') || RolePermission::getEmployeeDataScope($user) === RolePermission::SCOPE_SELF) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk menambah data pegawai.');
        }

        return Inertia::render('Staff/Create', [
            'availableUnits' => $this->getAvailableUnits(),
            'schoolUnits' => $this->getSchoolUnits(),
            'departments' => $this->getDepartments(),
        ]);
    }

    /**
     * Store a newly created employee in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'create') || RolePermission::getEmployeeDataScope($user) === RolePermission::SCOPE_SELF) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk menambah data pegawai.');
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'nipy' => ['nullable', 'string', 'max:50'],
            'nik' => ['required', 'string', 'max:50', Rule::unique('employees', 'nik')],
            'jk' => ['required', 'in:L,P'],
            'tempat_lahir' => ['required', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date'],
            'no_wa' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:100'],
            'kepemilikan_bpjs' => ['required', 'in:Ya,Tidak'],
            'penanggung_bpjs' => ['required', 'string', 'max:100'],
            'skill' => ['nullable', 'string', 'max:2000'],

            'jalan_domisili' => ['nullable', 'string', 'max:255'],
            'rt_rw_domisili' => ['nullable', 'string', 'max:50'],
            'dusun_domisili' => ['nullable', 'string', 'max:100'],
            'desa_domisili' => ['nullable', 'string', 'max:100'],
            'kecamatan_domisili' => ['nullable', 'string', 'max:100'],
            'kab_domisili' => ['nullable', 'string', 'max:100'],
            'provinsi_domisili' => ['nullable', 'string', 'max:100'],

            'jalan_tinggal' => ['nullable', 'string', 'max:255'],
            'rt_rw_tinggal' => ['nullable', 'string', 'max:50'],
            'dusun_tinggal' => ['nullable', 'string', 'max:100'],
            'desa_tinggal' => ['nullable', 'string', 'max:100'],
            'kecamatan_tinggal' => ['nullable', 'string', 'max:100'],
            'kabupaten_tinggal' => ['nullable', 'string', 'max:100'],
            'provinsi_tinggal' => ['nullable', 'string', 'max:100'],
            'status_rumah' => ['nullable', 'string', 'max:50'],

            'status_pernikahan' => ['nullable', 'string', 'max:50'],
            'nama_suami_istri' => ['nullable', 'string', 'max:255'],
            'ttl_suami_istri' => ['nullable', 'string', 'max:100'],
            'pekerjaan_suami_istri' => ['nullable', 'string', 'max:100'],
            'tanggal_menikah' => ['nullable', 'date'],
            'jumlah_anak' => ['nullable', 'integer', 'min:0'],
            'nama_ibu' => ['nullable', 'string', 'max:255'],
            'nama_ayah' => ['nullable', 'string', 'max:255'],
            'alamat_orangtua' => ['nullable', 'string', 'max:255'],
            'kontak_darurat' => ['nullable', 'string', 'max:50'],
            'hubungan_kontak_darurat' => ['nullable', 'string', 'max:100'],

            'tmt_pengangkatan' => ['nullable', 'date'],
            'tst_pengangkatan' => ['nullable', 'date'],
            'keaktifan_dapodik' => ['nullable', 'string', 'max:50'],
            'unit_keaktifan_dapodik' => ['nullable', 'string', 'max:100'],
            'status_keaktifan' => ['nullable', 'string', 'max:50'],
            'keterangan_tidak_aktif' => ['nullable', 'string', 'max:255'],

            'jenjang_kepegawaian' => ['nullable', 'string', 'max:50'],
            'tmt_kenaikan_jenjang' => ['nullable', 'date'],
            'unit_kerja' => ['nullable', 'string', 'max:100'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'jenis_kepegawaian' => ['nullable', 'string', 'max:100'],
            'tmt_jabatan' => ['nullable', 'date'],
        ], [
            'nama.required' => 'Nama lengkap pegawai wajib diisi.',
            'nik.required' => 'NIK pegawai wajib diisi.',
            'nik.unique' => 'NIK sudah terdaftar untuk pegawai lain.',
            'jk.required' => 'Jenis kelamin wajib dipilih.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'no_wa.required' => 'Nomor WhatsApp wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'kepemilikan_bpjs.required' => 'Kepemilikan BPJS wajib dipilih.',
            'penanggung_bpjs.required' => 'Penanggung BPJS wajib diisi.',
        ]);

        $employee = DB::transaction(function () use ($validated) {
            $employee = Employee::create([
                'nama' => $validated['nama'],
                'gelar_depan' => $validated['gelar_depan'] ?? null,
                'gelar_belakang' => $validated['gelar_belakang'] ?? null,
                'nipy' => $validated['nipy'] ?? null,
                'nik' => $validated['nik'],
                'jk' => $validated['jk'],
                'tempat_lahir' => $validated['tempat_lahir'],
                'tanggal_lahir' => $validated['tanggal_lahir'],
                'no_wa' => $validated['no_wa'],
                'email' => $validated['email'],
                'kepemilikan_bpjs' => $validated['kepemilikan_bpjs'],
                'penanggung_bpjs' => $validated['penanggung_bpjs'],
                'skill' => $validated['skill'] ?? null,
                'jalan_domisili' => $validated['jalan_domisili'] ?? null,
                'rt_rw_domisili' => $validated['rt_rw_domisili'] ?? null,
                'dusun_domisili' => $validated['dusun_domisili'] ?? null,
                'desa_domisili' => $validated['desa_domisili'] ?? null,
                'kecamatan_domisili' => $validated['kecamatan_domisili'] ?? null,
                'kab_domisili' => $validated['kab_domisili'] ?? null,
                'provinsi_domisili' => $validated['provinsi_domisili'] ?? null,
                'jalan_tinggal' => $validated['jalan_tinggal'] ?? null,
                'rt_rw_tinggal' => $validated['rt_rw_tinggal'] ?? null,
                'dusun_tinggal' => $validated['dusun_tinggal'] ?? null,
                'desa_tinggal' => $validated['desa_tinggal'] ?? null,
                'kecamatan_tinggal' => $validated['kecamatan_tinggal'] ?? null,
                'kabupaten_tinggal' => $validated['kabupaten_tinggal'] ?? null,
                'provinsi_tinggal' => $validated['provinsi_tinggal'] ?? null,
                'status_rumah' => $validated['status_rumah'] ?? null,
                'status_pernikahan' => $validated['status_pernikahan'] ?? null,
                'nama_suami_istri' => $validated['nama_suami_istri'] ?? null,
                'ttl_suami_istri' => $validated['ttl_suami_istri'] ?? null,
                'pekerjaan_suami_istri' => $validated['pekerjaan_suami_istri'] ?? null,
                'tanggal_menikah' => $validated['tanggal_menikah'] ?? null,
                'jumlah_anak' => $validated['jumlah_anak'] ?? null,
                'nama_ibu' => $validated['nama_ibu'] ?? null,
                'nama_ayah' => $validated['nama_ayah'] ?? null,
                'alamat_orangtua' => $validated['alamat_orangtua'] ?? null,
                'kontak_darurat' => $validated['kontak_darurat'] ?? null,
                'hubungan_kontak_darurat' => $validated['hubungan_kontak_darurat'] ?? null,
                'tmt_pengangkatan' => $validated['tmt_pengangkatan'] ?? null,
                'tst_pengangkatan' => $validated['tst_pengangkatan'] ?? null,
                'keaktifan_dapodik' => $validated['keaktifan_dapodik'] ?? null,
                'unit_keaktifan_dapodik' => $validated['unit_keaktifan_dapodik'] ?? null,
                'status_keaktifan' => $validated['status_keaktifan'] ?? 'Aktif',
                'keterangan_tidak_aktif' => $validated['keterangan_tidak_aktif'] ?? null,
            ]);

            if (! empty($validated['jenjang_kepegawaian'])) {
                EmployeeRecord::create([
                    'employee_id' => $employee->id,
                    'jenjang_kepegawaian' => $validated['jenjang_kepegawaian'],
                    'tmt_kenaikan_jenjang' => $validated['tmt_kenaikan_jenjang'] ?? $validated['tmt_pengangkatan'] ?? now()->toDateString(),
                ]);
            }

            if (! empty($validated['unit_kerja']) || ! empty($validated['jabatan'])) {
                EmployeePosition::create([
                    'employee_id' => $employee->id,
                    'unit_kerja' => $validated['unit_kerja'] ?? null,
                    'jabatan' => $validated['jabatan'] ?? null,
                    'jenis_kepegawaian' => $validated['jenis_kepegawaian'] ?? null,
                    'tmt_jabatan' => $validated['tmt_jabatan'] ?? $validated['tmt_pengangkatan'] ?? now()->toDateString(),
                ]);
            }

            return $employee;
        });

        $this->forgetEmployeeSwitcherCaches($user);

        return redirect()
            ->route('staff.show', ['id' => $employee->id])
            ->with('success', "Data pegawai '{$employee->nama}' berhasil ditambahkan.");
    }

    /**
     * Show the bulk inline editing spreadsheet page for employees.
     */
    public function inlineEdit(): Response
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'update')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengubah data pegawai secara massal.');
        }

        $dataScope = RolePermission::getEmployeeDataScope($user);
        $myEmployee = $dataScope !== RolePermission::SCOPE_ALL ? $user?->employeeProfile() : null;
        $userUnits = $dataScope === RolePermission::SCOPE_UNIT ? ($user?->employeeUnits() ?? []) : [];

        $employeeCollection = Employee::with(['records', 'positions'])
            ->orderBy('nama')
            ->get();

        if ($user && $dataScope !== RolePermission::SCOPE_ALL) {
            $employeeCollection = $employeeCollection
                ->filter(fn (Employee $emp): bool => RolePermission::canAccessEmployee($user, $emp, $dataScope, $myEmployee, $userUnits))
                ->values();
        }

        $employees = $employeeCollection->map(function (Employee $emp): array {
            $latestPos = $emp->positions->sortByDesc('tmt_jabatan')->first();
            $latestRec = $emp->records->sortByDesc('tmt_kenaikan_jenjang')->first();

            return [
                'id' => $emp->id,
                'nipy' => $emp->nipy,
                'nama' => $emp->nama,
                'gelar_depan' => $emp->gelar_depan,
                'gelar_belakang' => $emp->gelar_belakang,
                'nik' => $emp->nik,
                'jk' => $emp->jk,
                'tempat_lahir' => $emp->tempat_lahir,
                'tanggal_lahir' => $emp->tanggal_lahir?->format('Y-m-d'),
                'no_wa' => $emp->no_wa,
                'email' => $emp->email,
                'kepemilikan_bpjs' => $emp->kepemilikan_bpjs,
                'penanggung_bpjs' => $emp->penanggung_bpjs,
                'skill' => $emp->skill,
                'status_keaktifan' => $emp->status_keaktifan ?: 'Aktif',
                'keterangan_tidak_aktif' => $emp->keterangan_tidak_aktif,
                'keaktifan_dapodik' => $emp->keaktifan_dapodik,
                'unit_keaktifan_dapodik' => $emp->unit_keaktifan_dapodik,
                'tmt_pengangkatan' => $emp->tmt_pengangkatan?->format('Y-m-d'),
                'tst_pengangkatan' => $emp->tst_pengangkatan?->format('Y-m-d'),
                'unit_kerja' => $latestPos?->unit_kerja,
                'jabatan' => $latestPos?->jabatan,
                'jenjang_kepegawaian' => $latestRec?->jenjang_kepegawaian,
            ];
        })->values()->all();

        return Inertia::render('Staff/InlineEdit', [
            'employees' => $employees,
            'availableUnits' => $this->getAvailableUnits(),
            'schoolUnits' => $this->getSchoolUnits(),
            'departments' => $this->getDepartments(),
        ]);
    }

    /**
     * Process batch updates from bulk inline employee editing.
     */
    public function inlineUpdate(Request $request): RedirectResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'update')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengubah data pegawai secara massal.');
        }

        $validated = $request->validate([
            'employees' => ['required', 'array', 'min:1'],
            'employees.*.id' => ['required', 'integer', 'exists:employees,id'],
            'employees.*.nipy' => ['nullable', 'string', 'max:50'],
            'employees.*.nama' => ['required', 'string', 'max:255'],
            'employees.*.gelar_depan' => ['nullable', 'string', 'max:50'],
            'employees.*.gelar_belakang' => ['nullable', 'string', 'max:50'],
            'employees.*.nik' => ['nullable', 'string', 'max:50'],
            'employees.*.jk' => ['nullable', 'in:L,P'],
            'employees.*.tempat_lahir' => ['nullable', 'string', 'max:100'],
            'employees.*.tanggal_lahir' => ['nullable', 'date'],
            'employees.*.no_wa' => ['nullable', 'string', 'max:50'],
            'employees.*.email' => ['nullable', 'email', 'max:100'],
            'employees.*.kepemilikan_bpjs' => ['nullable', 'string', 'max:50'],
            'employees.*.penanggung_bpjs' => ['nullable', 'string', 'max:100'],
            'employees.*.skill' => ['nullable', 'string', 'max:2000'],
            'employees.*.status_keaktifan' => ['nullable', 'string', 'max:50'],
            'employees.*.keterangan_tidak_aktif' => ['nullable', 'string', 'max:255'],
            'employees.*.keaktifan_dapodik' => ['nullable', 'string', 'max:50'],
            'employees.*.unit_keaktifan_dapodik' => ['nullable', 'string', 'max:100'],
            'employees.*.tmt_pengangkatan' => ['nullable', 'date'],
            'employees.*.tst_pengangkatan' => ['nullable', 'date'],
        ]);

        $dataScope = RolePermission::getEmployeeDataScope($user);
        $myEmployee = $dataScope !== RolePermission::SCOPE_ALL ? $user?->employeeProfile() : null;
        $userUnits = $dataScope === RolePermission::SCOPE_UNIT ? ($user?->employeeUnits() ?? []) : [];

        $updatedCount = 0;

        DB::transaction(function () use ($validated, $user, $dataScope, $myEmployee, $userUnits, &$updatedCount) {
            foreach ($validated['employees'] as $item) {
                $employee = Employee::with('positions')->find($item['id']);
                if (! $employee) {
                    continue;
                }

                if ($user && $dataScope !== RolePermission::SCOPE_ALL && ! RolePermission::canAccessEmployee($user, $employee, $dataScope, $myEmployee, $userUnits)) {
                    continue;
                }

                $previousIdentity = $employee->snapshotUserLinkIdentity();
                $nik = trim((string) ($item['nik'] ?? ''));

                if ($nik !== '' && $nik !== (string) $employee->nik && Employee::where('nik', $nik)->where('id', '!=', $employee->id)->exists()) {
                    throw ValidationException::withMessages([
                        'employees' => "NIK '{$nik}' untuk {$item['nama']} sudah dipakai oleh pegawai lain.",
                    ]);
                }

                $employee->update([
                    'nipy' => $item['nipy'] ?? null,
                    'nama' => $item['nama'],
                    'gelar_depan' => $item['gelar_depan'] ?? null,
                    'gelar_belakang' => $item['gelar_belakang'] ?? null,
                    'nik' => $nik !== '' ? $nik : $employee->nik,
                    'jk' => $item['jk'] ?? $employee->jk,
                    'tempat_lahir' => $item['tempat_lahir'] ?? null,
                    'tanggal_lahir' => $item['tanggal_lahir'] ?? null,
                    'no_wa' => $item['no_wa'] ?? null,
                    'email' => $item['email'] ?? null,
                    'kepemilikan_bpjs' => $item['kepemilikan_bpjs'] ?? null,
                    'penanggung_bpjs' => $item['penanggung_bpjs'] ?? null,
                    'skill' => $item['skill'] ?? null,
                    'status_keaktifan' => $item['status_keaktifan'] ?: 'Aktif',
                    'keterangan_tidak_aktif' => $item['keterangan_tidak_aktif'] ?? null,
                    'keaktifan_dapodik' => $item['keaktifan_dapodik'] ?? null,
                    'unit_keaktifan_dapodik' => $item['unit_keaktifan_dapodik'] ?? null,
                    'tmt_pengangkatan' => $item['tmt_pengangkatan'] ?? null,
                    'tst_pengangkatan' => $item['tst_pengangkatan'] ?? null,
                ]);

                $employee->syncLinkedUsers($previousIdentity);
                $updatedCount++;
            }
        });

        $this->forgetEmployeeSwitcherCaches($user);

        return back()->with('success', "{$updatedCount} data pegawai berhasil diperbarui.");
    }

    /**
     * Batch upload employee photos matched by NIK (ZIP or multiple image files).
     */
    public function uploadPhotos(Request $request): RedirectResponse
    {
        $user = auth()->user();
        if (! RolePermission::canAccess($user, 'employee_directory', 'update') && ! RolePermission::canAccess($user, 'employee_directory', 'create')) {
            abort(403, 'Akses ditolak: Role Anda tidak memiliki izin untuk mengunggah foto pegawai.');
        }

        if ($request->hasFile('zip')) {
            return $this->handlePhotoZipUpload($request);
        }

        $request->validate([
            'photos' => ['required', 'array', 'min:1'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ], [
            'photos.required' => 'Pilih minimal 1 file foto.',
            'photos.*.image' => 'File harus berupa gambar.',
            'photos.*.mimes' => 'Format foto harus jpeg, png, jpg, atau webp.',
            'photos.*.max' => 'Ukuran foto maksimal 5MB per file.',
        ]);

        [$matched, $unmatched, $total] = $this->processEmployeePhotoFiles($request->file('photos'));

        return $this->buildPhotoUploadResponse($matched, $total, $unmatched);
    }

    /**
     * Serve stored employee photo safely for authenticated users.
     */
    public function showPhoto(string $filename): BinaryFileResponse|HttpResponse
    {
        $safe = basename($filename);
        if (! preg_match('/^[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp)$/', $safe)) {
            abort(404, 'Foto pegawai tidak ditemukan.');
        }

        $path = 'employee-photos/'.$safe;
        if (! Storage::disk('local')->exists($path)) {
            abort(404, 'Foto pegawai tidak ditemukan.');
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Permanently delete an employee record and associated local files.
     */
    public function destroy(string $id): RedirectResponse
    {
        $employee = $this->authorizeEmployeeAction($id, 'employee_detail_history', 'delete');
        $employee->load(['documents', 'permits']);

        $nama = $employee->nama;
        $filesToDelete = [];

        if ($employee->foto) {
            $filesToDelete[] = $employee->foto;
        }
        foreach ($employee->documents as $doc) {
            if ($doc->file_path) {
                $filesToDelete[] = $doc->file_path;
            }
        }
        foreach ($employee->permits as $permit) {
            if ($permit->lampiran_path) {
                $filesToDelete[] = $permit->lampiran_path;
            }
        }

        DB::transaction(function () use ($employee) {
            $employee->delete();
        });

        foreach (array_unique($filesToDelete) as $path) {
            if (Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        $this->forgetEmployeeSwitcherCaches(auth()->user());

        return redirect()
            ->route('staff.index')
            ->with('success', "Data pegawai \"{$nama}\" berhasil dihapus.");
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    private function resolvePhotoUrl(?string $foto): ?string
    {
        if (! $foto) {
            return null;
        }

        return route('staff.photo', ['filename' => basename($foto)], false);
    }

    private function forgetEmployeeSwitcherCaches(mixed $user): void
    {
        Cache::forget('staff_switcher_list_admin');
        if ($user) {
            Cache::forget('staff_switcher_list_'.$user->id);
            foreach ([RolePermission::SCOPE_ALL, RolePermission::SCOPE_UNIT, RolePermission::SCOPE_SELF] as $scope) {
                Cache::forget('staff_switcher_list_'.$user->id.'_'.$scope);
            }
        }
    }

    private function handlePhotoZipUpload(Request $request): RedirectResponse
    {
        $request->validate([
            'zip' => ['required', 'file', 'mimes:zip', 'max:102400'],
        ], [
            'zip.required' => 'File ZIP wajib diunggah.',
            'zip.mimes' => 'File harus berformat .zip.',
            'zip.max' => 'Ukuran ZIP maksimal 100MB.',
        ]);

        $zipPath = $request->file('zip')->getRealPath();
        $zip = new \ZipArchive;

        if ($zip->open($zipPath) !== true) {
            return back()->with('error', 'File ZIP tidak valid atau rusak.');
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        $extractedFiles = [];
        $tmpDir = sys_get_temp_dir().'/employee_photos_'.uniqid();
        @mkdir($tmpDir, 0755, true);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (str_ends_with($name, '/') || ! in_array($ext, $allowedExtensions, true)) {
                continue;
            }

            $basename = basename($name);
            $tmpPath = $tmpDir.'/'.$basename;
            file_put_contents($tmpPath, $zip->getFromIndex($i));
            $extractedFiles[] = ['path' => $tmpPath, 'name' => $basename];
        }

        $zip->close();

        [$matched, $unmatched] = $this->matchAndStoreEmployeePhotos($extractedFiles, unlinkSource: true);
        @rmdir($tmpDir);

        return $this->buildPhotoUploadResponse($matched, count($extractedFiles), $unmatched);
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     * @return array{int, array<int, string>, int}
     */
    private function processEmployeePhotoFiles(array $photos): array
    {
        $items = [];
        foreach ($photos as $photo) {
            $items[] = [
                'path' => (string) $photo->getRealPath(),
                'name' => $photo->getClientOriginalName(),
            ];
        }

        [$matched, $unmatched] = $this->matchAndStoreEmployeePhotos($items, unlinkSource: false);

        return [$matched, $unmatched, count($photos)];
    }

    /**
     * @param  array<int, array{path: string, name: string}>  $files
     * @return array{int, array<int, string>}
     */
    private function matchAndStoreEmployeePhotos(array $files, bool $unlinkSource): array
    {
        $candidates = Employee::whereNotNull('nik')
            ->get(['id', 'nik', 'foto'])
            ->map(function (Employee $emp): array {
                $rawNik = trim((string) $emp->nik);
                $digits = preg_replace('/\D+/', '', $rawNik) ?? '';

                return [
                    'id' => $emp->id,
                    'raw_nik' => $rawNik,
                    'digits' => $digits,
                    'foto' => $emp->foto,
                ];
            })
            ->filter(fn (array $item): bool => strlen($item['digits']) >= 6 || strlen($item['raw_nik']) >= 6)
            ->sortByDesc(fn (array $item): int => max(strlen($item['digits']), strlen($item['raw_nik'])))
            ->values()
            ->all();

        $matched = 0;
        $unmatched = [];

        foreach ($files as $fileInfo) {
            $originalName = pathinfo($fileInfo['name'], PATHINFO_FILENAME);
            $nameDigits = preg_replace('/\D+/', '', $originalName) ?? '';

            $found = null;
            foreach ($candidates as $cand) {
                if (
                    ($cand['raw_nik'] !== '' && str_contains($originalName, $cand['raw_nik']))
                    || ($cand['digits'] !== '' && str_contains($nameDigits, $cand['digits']))
                ) {
                    $found = $cand;
                    break;
                }
            }

            if (! $found) {
                $unmatched[] = $fileInfo['name'];
                if ($unlinkSource) {
                    @unlink($fileInfo['path']);
                }

                continue;
            }

            $fileKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $found['digits'] ?: $found['raw_nik']);
            $storagePath = 'employee-photos/'.$fileKey.'.jpg';

            if (! empty($found['foto']) && $found['foto'] !== $storagePath) {
                Storage::disk('local')->delete($found['foto']);
            }

            $destAbsolutePath = Storage::disk('local')->path($storagePath);
            $this->compressAndSaveAsJpeg($fileInfo['path'], $destAbsolutePath, 1000, 1000, 82);

            if ($unlinkSource) {
                @unlink($fileInfo['path']);
            }

            Employee::where('id', $found['id'])->update(['foto' => $storagePath]);
            $matched++;
        }

        return [$matched, $unmatched];
    }

    /**
     * @param  array<int, string>  $unmatched
     */
    private function buildPhotoUploadResponse(int $matched, int $total, array $unmatched): RedirectResponse
    {
        $msg = "{$matched} dari {$total} foto berhasil dicocokkan berdasarkan NIK pegawai dan disimpan.";

        if (count($unmatched) > 0) {
            $failedList = implode(', ', array_slice($unmatched, 0, 5));
            $msg .= ' File tidak cocok: '.$failedList;
            if (count($unmatched) > 5) {
                $msg .= ' dan '.(count($unmatched) - 5).' lainnya';
            }
            $msg .= '.';
        }

        return back()->with($matched > 0 ? 'success' : 'error', $msg);
    }

    private function compressAndSaveAsJpeg(string $sourcePath, string $targetPath, int $maxWidth = 1000, int $maxHeight = 1000, int $quality = 82): bool
    {
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        if (! extension_loaded('gd') || ! file_exists($sourcePath)) {
            return @copy($sourcePath, $targetPath);
        }

        $imageInfo = @getimagesize($sourcePath);
        if (! $imageInfo) {
            return @copy($sourcePath, $targetPath);
        }

        [$origWidth, $origHeight, $imageType] = $imageInfo;

        $sourceImage = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            default => false,
        };

        if (! $sourceImage) {
            return @copy($sourcePath, $targetPath);
        }

        $ratio = min($maxWidth / max(1, $origWidth), $maxHeight / max(1, $origHeight), 1.0);
        $newWidth = max(1, (int) round($origWidth * $ratio));
        $newHeight = max(1, (int) round($origHeight * $ratio));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

        $saved = imagejpeg($canvas, $targetPath, $quality);
        imagedestroy($sourceImage);
        imagedestroy($canvas);

        return $saved;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEmployeeForList(Employee $employee): array
    {
        $latestPosition = $employee->positions->sortByDesc('tmt_jabatan')->first();
        $latestRecord = $employee->records->sortByDesc('tmt_kenaikan_jenjang')->first();

        return [
            'id' => $employee->id,
            'nipy' => $employee->nipy,
            'nama' => $employee->nama,
            'gelar_depan' => $employee->gelar_depan,
            'gelar_belakang' => $employee->gelar_belakang,
            'nama_lengkap_gelar' => $employee->nama,
            'foto' => $this->resolvePhotoUrl($employee->foto),
            'jk' => $employee->jk,
            'ttl' => $employee->ttl,
            'nik' => $employee->nik,
            'no_wa' => $employee->no_wa,
            'email' => $employee->email,
            'unit_kerja' => $latestPosition?->unit_kerja,
            'jabatan' => $latestPosition?->jabatan,
            'status_keaktifan' => $employee->status_keaktifan ?? 'Aktif',
            'jenjang_kepegawaian' => $latestRecord?->jenjang_kepegawaian,
            'status_pernikahan' => $employee->status_pernikahan,
            'skill' => $employee->skill,
        ];
    }

    private function buildTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;

        $headerFill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1A6B3C']];
        $headerFont = ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10];
        $exampleFill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F5E9']];
        $borderStyle = [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => 'CCCCCC'],
            ],
        ];

        // ---- Sheet 1: Data Pegawai ----
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('1. Data Pegawai');

        $headers1 = [
            'A' => 'NIPY',
            'B' => 'Nama Lengkap',
            'C' => 'Gelar Depan',
            'D' => 'Gelar Belakang',
            'E' => 'JK (L/P)',
            'F' => 'Tempat Lahir',
            'G' => 'Tanggal Lahir',
            'H' => 'NIK',
            'I' => 'TMT Pengangkatan',
            'J' => 'TST Pengangkatan',
            'K' => 'Keaktifan Dapodik',
            'L' => 'Unit Keaktifan Dapodik',
            'M' => 'Status Keaktifan',
            'N' => 'Keterangan Tidak Aktif',
            'O' => 'No WA',
            'P' => 'Email',
            'Q' => 'Jalan Domisili',
            'R' => 'RT/RW Domisili',
            'S' => 'Dusun Domisili',
            'T' => 'Desa Domisili',
            'U' => 'Kecamatan Domisili',
            'V' => 'Kab Domisili',
            'W' => 'Provinsi Domisili',
            'X' => 'Jalan Tinggal',
            'Y' => 'RT/RW Tinggal',
            'Z' => 'Dusun Tinggal',
            'AA' => 'Desa Tinggal',
            'AB' => 'Kecamatan Tinggal',
            'AC' => 'Kabupaten Tinggal',
            'AD' => 'Provinsi Tinggal',
            'AE' => 'Status Rumah',
            'AF' => 'Kepemilikan BPJS (Ya/Tidak)',
            'AG' => 'Penanggung BPJS',
            'AH' => 'Skill',
            'AI' => 'Status Pernikahan',
            'AJ' => 'Nama Suami/Istri',
            'AK' => 'TTL Suami/Istri',
            'AL' => 'Pekerjaan Suami/Istri',
            'AM' => 'Tanggal Menikah',
            'AN' => 'Jumlah Anak',
            'AO' => 'Nama Ibu',
            'AP' => 'Nama Ayah',
            'AQ' => 'Alamat Orangtua',
            'AR' => 'Kontak Darurat',
            'AS' => 'Hubungan Kontak Darurat',
        ];

        foreach ($headers1 as $col => $label) {
            $sheet1->setCellValue("{$col}1", $label);
            $sheet1->getStyle("{$col}1")->applyFromArray([
                'fill' => $headerFill,
                'font' => $headerFont,
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet1->getColumnDimension($col)->setWidth(20);
        }

        // Format Text columns explicitly so leading zeros/numbers survive
        $sheet1->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@'); // NIPY
        $sheet1->getStyle('H2:H1000')->getNumberFormat()->setFormatCode('@'); // NIK
        $sheet1->getStyle('O2:O1000')->getNumberFormat()->setFormatCode('@'); // No WA

        // Format Date columns
        $sheet1->getStyle('G2:G1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd'); // Tanggal Lahir
        $sheet1->getStyle('I2:I1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd'); // TMT Pengangkatan
        $sheet1->getStyle('J2:J1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd'); // TST Pengangkatan
        $sheet1->getStyle('AM2:AM1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd'); // Tanggal Menikah

        // Example row for Sheet 1
        $example1 = [
            'A' => '1001', 'B' => 'Ahmad Fauzi', 'C' => 'Dr.', 'D' => 'S.Pd', 'E' => 'L', 'F' => 'Semarang', 'G' => '1985/06/15',
            'H' => '3301150678900001', 'I' => '2015/07/01', 'J' => '', 'K' => 'Aktif', 'L' => 'SDIT Ulil Albab', 'M' => 'Aktif', 'N' => '-',
            'O' => '081234567890', 'P' => 'ahmad@sekolah.sch.id',
            'Q' => 'Jl. Merdeka No. 10', 'R' => '002/005', 'S' => 'Gondang', 'T' => 'Gondangrejo',
            'U' => 'Karanganyar', 'V' => 'Karanganyar', 'W' => 'Jawa Tengah',
            'X' => 'Jl. Merdeka No. 10', 'Y' => '002/005', 'Z' => 'Gondang', 'AA' => 'Gondangrejo',
            'AB' => 'Karanganyar', 'AC' => 'Karanganyar', 'AD' => 'Jawa Tengah', 'AE' => 'Milik Sendiri',
            'AF' => 'Ya', 'AG' => 'Pribadi',
            'AH' => 'Matematika, MS Office', 'AI' => 'Menikah', 'AJ' => 'Siti Rahayu', 'AK' => 'Solo, 10/03/1987',
            'AL' => 'Guru', 'AM' => '2010/12/20', 'AN' => '2',
            'AO' => 'Siti Aminah', 'AP' => 'Budi Santoso', 'AQ' => 'Jl. Damai No. 5, Semarang',
            'AR' => '082345678901', 'AS' => 'Saudara Kandung',
        ];

        foreach ($example1 as $col => $val) {
            $sheet1->setCellValue("{$col}2", $val);
            $sheet1->getStyle("{$col}2")->applyFromArray(['fill' => $exampleFill]);
        }

        $lastCol1 = 'AS';
        $sheet1->getStyle("A1:{$lastCol1}1")->applyFromArray(['borders' => $borderStyle]);
        $sheet1->getStyle("A2:{$lastCol1}2")->applyFromArray(['borders' => $borderStyle]);

        // ---- Sheet 2: Riwayat Pendidikan ----
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('2. Riwayat Pendidikan');

        $headers2 = [
            'A' => 'NIK',
            'B' => 'Nama Lengkap',
            'C' => 'Jenjang Pendidikan',
            'D' => 'Jurusan',
            'E' => 'Instansi Pendidikan',
            'F' => 'Tahun Lulus',
            'G' => 'Pembiayaan',
        ];

        foreach ($headers2 as $col => $label) {
            $sheet2->setCellValue("{$col}1", $label);
            $sheet2->getStyle("{$col}1")->applyFromArray([
                'fill' => $headerFill,
                'font' => $headerFont,
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet2->getColumnDimension($col)->setWidth(22);
        }

        $sheet2->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@');

        $example2 = [
            'A' => '3301150678900001', 'B' => 'Ahmad Fauzi, S.Pd', 'C' => 'S1',
            'D' => 'Pendidikan Matematika', 'E' => 'UNS Surakarta', 'F' => '2008', 'G' => 'Beasiswa',
        ];

        foreach ($example2 as $col => $val) {
            $sheet2->setCellValue("{$col}2", $val);
            $sheet2->getStyle("{$col}2")->applyFromArray(['fill' => $exampleFill]);
        }

        $sheet2->getStyle('A1:G1')->applyFromArray(['borders' => $borderStyle]);
        $sheet2->getStyle('A2:G2')->applyFromArray(['borders' => $borderStyle]);

        // ---- Sheet 3: Riwayat Kepegawaian (Jenjang Kepegawaian murni TMT & TST) ----
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('3. Riwayat Kepegawaian');

        $headers3 = [
            'A' => 'NIK',
            'B' => 'Nama Lengkap',
            'C' => 'TMT Kenaikan Jenjang',
            'D' => 'TST Kenaikan Jenjang',
            'E' => 'Jenjang Kepegawaian',
        ];

        foreach ($headers3 as $col => $label) {
            $sheet3->setCellValue("{$col}1", $label);
            $sheet3->getStyle("{$col}1")->applyFromArray([
                'fill' => $headerFill,
                'font' => $headerFont,
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet3->getColumnDimension($col)->setWidth(22);
        }

        $sheet3->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@');
        $sheet3->getStyle('C2:C1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd');
        $sheet3->getStyle('D2:D1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd');

        $example3 = [
            'A' => '3301150678900001', 'B' => 'Ahmad Fauzi, S.Pd',
            'C' => '2020/07/01', 'D' => '', 'E' => 'GTY',
        ];

        foreach ($example3 as $col => $val) {
            $sheet3->setCellValue("{$col}2", $val);
            $sheet3->getStyle("{$col}2")->applyFromArray(['fill' => $exampleFill]);
        }

        $sheet3->getStyle('A1:E1')->applyFromArray(['borders' => $borderStyle]);
        $sheet3->getStyle('A2:E2')->applyFromArray(['borders' => $borderStyle]);

        // ---- Sheet 4: Riwayat Jabatan (NIK, Nama Lengkap, TMT Jabatan, TST Jabatan, Unit Kerja, Jabatan, Jenis Kepegawaian) ----
        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('4. Riwayat Jabatan');

        $headers4 = [
            'A' => 'NIK',
            'B' => 'Nama Lengkap',
            'C' => 'TMT Jabatan',
            'D' => 'TST Jabatan',
            'E' => 'Unit Kerja',
            'F' => 'Jabatan',
            'G' => 'Jenis Kepegawaian',
        ];

        foreach ($headers4 as $col => $label) {
            $sheet4->setCellValue("{$col}1", $label);
            $sheet4->getStyle("{$col}1")->applyFromArray([
                'fill' => $headerFill,
                'font' => $headerFont,
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet4->getColumnDimension($col)->setWidth(22);
        }

        $sheet4->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@');
        $sheet4->getStyle('C2:C1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd');
        $sheet4->getStyle('D2:D1000')->getNumberFormat()->setFormatCode('yyyy/mm/dd');

        $example4 = [
            'A' => '3301150678900001', 'B' => 'Ahmad Fauzi, S.Pd',
            'C' => '2020/07/01', 'D' => '',
            'E' => 'SDIT Ulil Albab', 'F' => 'Guru Kelas', 'G' => 'Tenaga Pendidik',
        ];

        foreach ($example4 as $col => $val) {
            $sheet4->setCellValue("{$col}2", $val);
            $sheet4->getStyle("{$col}2")->applyFromArray(['fill' => $exampleFill]);
        }

        $sheet4->getStyle('A1:G1')->applyFromArray(['borders' => $borderStyle]);
        $sheet4->getStyle('A2:G2')->applyFromArray(['borders' => $borderStyle]);

        // Set active sheet to sheet 1
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Get departments with positions (cached for 180s).
     */
    protected function getDepartments(): array
    {
        return Cache::remember('departments_with_positions', 180, function () {
            return Schema::hasTable('departments') && Schema::hasTable('department_positions')
                ? Department::with('positions')->orderBy('order')->orderBy('name')->get()->map(fn ($dept) => [
                    'id' => $dept->id,
                    'name' => $dept->name,
                    'positions' => $dept->relationLoaded('positions')
                        ? $dept->positions->pluck('name')->values()->toArray()
                        : [],
                ])->toArray()
                : [];
        });
    }

    /**
     * Get school units with departments (cached for 180s).
     */
    protected function getSchoolUnits(): array
    {
        return Cache::remember('school_units_list', 180, function () {
            $departments = $this->getDepartments();
            $deptKeyed = collect($departments)->keyBy(fn (array $dept): string => mb_strtolower(trim((string) $dept['name'])));

            return Schema::hasTable('school_units')
                ? SchoolUnit::orderBy('name')->get()->map(function ($unit) use ($deptKeyed) {
                    $dept = $deptKeyed->get(mb_strtolower(trim((string) $unit->name)));

                    return [
                        'id' => $unit->id,
                        'name' => $unit->name,
                        'positions' => $dept ? $dept['positions'] : [],
                    ];
                })->toArray()
                : [];
        });
    }

    /**
     * Get available distinct units (cached for 180s).
     */
    protected function getAvailableUnits(): array
    {
        return Cache::remember('available_units_list', 180, function () {
            $schoolUnits = $this->getSchoolUnits();
            $departments = $this->getDepartments();
            $units = array_column($schoolUnits, 'name');
            $deptNames = array_column($departments, 'name');
            $posUnits = EmployeePosition::whereNotNull('unit_kerja')->distinct()->pluck('unit_kerja')->toArray();
            $availableUnits = array_values(array_unique(array_filter(array_merge($units, $deptNames, $posUnits))));
            sort($availableUnits);

            return $availableUnits;
        });
    }
}
