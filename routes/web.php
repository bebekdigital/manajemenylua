<?php

use App\Http\Controllers\AcademicYearClassController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DepartmentPositionController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeePermitController;
use App\Http\Controllers\JurnalKbmController;
use App\Http\Controllers\KbmJournalController;
use App\Http\Controllers\PembelajaranController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PsbController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\RppController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\SchoolLevelController;
use App\Http\Controllers\SchoolProgramController;
use App\Http\Controllers\SchoolUnitController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\StudentCompetitionController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\StudentMappingController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeachingAssignmentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WilayahController;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->intended('/beranda');
    }

    return Inertia::render('Auth/Login');
})->name('login');

// TEMPORARY ROUTE: Untuk setup superadmin tanpa terminal
Route::get('/setup-superadmin', function () {
    try {
        // 1. Paksa jalankan migrasi
        Artisan::call('migrate', ['--force' => true]);

        // 2. Buat akun superadmin jika belum ada
        $user = User::updateOrCreate(
            ['username' => 'fathudinmahmud'],
            [
                'name' => 'Fathudin Mahmud',
                'email' => 'fathudinmahmud@admin.com',
                'password' => Hash::make('Terusberkarya100@'),
                'role' => 'superadmin',
            ]
        );

        // 3. Ambil semua data user untuk di-audit
        $allUsers = User::all();

        return response()->json([
            'status' => 'Sukses!',
            'pesan' => 'Migrasi berhasil dijalankan dan akun superadmin telah dibuat.',
            'superadmin_dibuat' => $user,
            'audit_semua_user' => $allUsers,
        ]);
    } catch (Exception $e) {
        return response()->json(['error' => $e->getMessage()]);
    }
});

// ROUTE BANTUAN MIGRASI SERVER (bisa diakses via browser di hosting data.ulilalbabkra.sch.id/run-migration)
Route::get('/run-migration', function () {
    try {
        Artisan::call('migrate', ['--force' => true]);
        $migrateOutput = Artisan::output();

        Artisan::call('db:seed', ['--class' => 'DepartmentSeeder', '--force' => true]);
        Artisan::call('db:seed', ['--class' => 'SchoolPositionSeeder', '--force' => true]);
        $seedOutput = Artisan::output();

        return response()->json([
            'status' => 'Sukses!',
            'pesan' => 'Migrasi dan seeder berhasil dijalankan tanpa menghapus data jabatan.',
            'migrate_output' => $migrateOutput,
            'seed_output' => $seedOutput,
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'status' => 'Gagal',
            'error' => $e->getMessage(),
        ]);
    }
});

Route::post('/login', [AuthController::class, 'login'])->name('login.post');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Force Change Password
    Route::post('/auth/force-change-password', [AuthController::class, 'updateForceChangePassword'])->name('password.force_change.update');

    Route::get('/beranda', [DashboardController::class, 'index'])->name('dashboard');

    // Menu Topbar Utama (Agenda, Info, Persetujuan)
    Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda');
    Route::post('/agenda', [AgendaController::class, 'store'])->name('agenda.store');
    Route::put('/agenda/{agenda}', [AgendaController::class, 'update'])->name('agenda.update');
    Route::delete('/agenda/{agenda}', [AgendaController::class, 'destroy'])->name('agenda.destroy');

    // Web Push Notifications
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'sendTest'])->name('push-subscriptions.test');

    Route::get('/info', [DashboardController::class, 'info'])->name('info');

    Route::get('/persetujuan', [EmployeePermitController::class, 'approvalsPage'])->name('persetujuan');

    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/verval', [StudentController::class, 'verval'])->name('students.verval');
    Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::get('/students/inline-edit', [StudentController::class, 'inlineEdit'])->name('students.inline-edit');
    Route::post('/students/inline-update', [StudentController::class, 'inlineUpdate'])->name('students.inline-update');
    Route::get('/students/template', [StudentController::class, 'downloadTemplate'])->name('students.template');
    Route::post('/students/import', [StudentController::class, 'import'])->name('students.import');
    Route::post('/students/sync-academic-records', [StudentController::class, 'syncAcademicRecords'])->name('students.syncAcademicRecords');

    Route::get('/students/mapping', [StudentMappingController::class, 'index'])->name('students.mapping.index');
    Route::post('/students/mapping', [StudentMappingController::class, 'store'])->name('students.mapping.store');

    // DEBUG ROUTE
    Route::get('/debug-mapping', function () {
        return StudentAcademicRecord::all();
    });
    Route::get('/api/students/mapping/classes', [StudentMappingController::class, 'getClasses'])->name('students.mapping.classes');
    Route::get('/api/students/mapping/students', [StudentMappingController::class, 'getStudents'])->name('students.mapping.students');
    Route::post('/students/upload-photos', [StudentController::class, 'uploadPhotos'])->name('students.upload-photos');
    Route::post('/students/upload-ijazah', [StudentDocumentController::class, 'uploadIjazah'])->name('students.upload-ijazah');
    Route::get('/students/photo/{filename}', [StudentController::class, 'showPhoto'])->name('students.photo');
    Route::post('/students/{id}/documents', [StudentDocumentController::class, 'store'])->name('students.documents.store');
    Route::get('/students/{id}/documents/{documentId}/preview', [StudentDocumentController::class, 'preview'])->name('students.documents.preview');
    Route::get('/students/{id}/documents/{documentId}/download', [StudentDocumentController::class, 'download'])->name('students.documents.download');
    Route::delete('/students/{id}/documents/{documentId}', [StudentDocumentController::class, 'destroy'])->name('students.documents.destroy');
    Route::get('/students/{nisn}', [StudentController::class, 'show'])->name('students.show');
    Route::match(['put', 'post'], '/students/{id}', [StudentController::class, 'update'])->name('students.update');

    // Menu Section Hub (Kategori Layanan Mobile & Desktop)
    Route::get('/section/{slug}', [SectionController::class, 'show'])->name('section.show');

    // Statistik Siswa & Pegawai
    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index');
    Route::get('/students/statistics', [StatisticsController::class, 'index'])->name('students.statistics');
    Route::get('/staff/statistics', [StatisticsController::class, 'staffIndex'])->name('staff.statistics');

    // Penerimaan Siswa Baru (PSB)
    Route::get('/psb', fn () => redirect()->route('psb.summary'))->name('psb.index');
    Route::get('/psb/ringkasan', [PsbController::class, 'summary'])->name('psb.summary');

    // Data Pegawai
    Route::get('/staff', [EmployeeController::class, 'index'])->name('staff.index');
    Route::get('/staff/create', [EmployeeController::class, 'create'])->name('staff.create');
    Route::post('/staff', [EmployeeController::class, 'store'])->name('staff.store');
    Route::get('/staff/inline-edit', [EmployeeController::class, 'inlineEdit'])->name('staff.inline-edit');
    Route::post('/staff/inline-update', [EmployeeController::class, 'inlineUpdate'])->name('staff.inline-update');
    Route::post('/staff/upload-photos', [EmployeeController::class, 'uploadPhotos'])->name('staff.upload-photos');
    Route::get('/staff/photo/{filename}', [EmployeeController::class, 'showPhoto'])->name('staff.photo');
    Route::get('/staff/template', [EmployeeController::class, 'downloadTemplate'])->name('staff.template');
    Route::post('/staff/import', [EmployeeController::class, 'import'])->name('staff.import');
    Route::get('/staff/{id}', [EmployeeController::class, 'show'])->name('staff.show');
    Route::match(['put', 'post'], '/staff/{id}', [EmployeeController::class, 'update'])->name('staff.update');
    Route::delete('/staff/{id}', [EmployeeController::class, 'destroy'])->name('staff.destroy');

    // Riwayat Sub-Resource Pegawai (Dedicated Lightweight Endpoints)
    Route::post('/staff/{id}/positions', [EmployeeController::class, 'storePosition'])->name('staff.positions.store');
    Route::delete('/staff/{id}/positions/{positionId}', [EmployeeController::class, 'destroyPosition'])->name('staff.positions.destroy');
    Route::post('/staff/{id}/records', [EmployeeController::class, 'storeRecord'])->name('staff.records.store');
    Route::delete('/staff/{id}/records/{recordId}', [EmployeeController::class, 'destroyRecord'])->name('staff.records.destroy');
    Route::post('/staff/{id}/education', [EmployeeController::class, 'storeEducation'])->name('staff.education.store');
    Route::delete('/staff/{id}/education/{educationId}', [EmployeeController::class, 'destroyEducation'])->name('staff.education.destroy');
    Route::post('/staff/{id}/training', [EmployeeController::class, 'storeTraining'])->name('staff.training.store');
    Route::delete('/staff/{id}/training/{trainingId}', [EmployeeController::class, 'destroyTraining'])->name('staff.training.destroy');

    // Dokumen Pegawai (Private Storage Opsi A)
    Route::post('/staff/{id}/documents', [EmployeeDocumentController::class, 'store'])->name('staff.documents.store');
    Route::get('/staff/{id}/documents/{documentId}/preview', [EmployeeDocumentController::class, 'preview'])->name('staff.documents.preview');
    Route::get('/staff/{id}/documents/{documentId}/download', [EmployeeDocumentController::class, 'download'])->name('staff.documents.download');
    Route::delete('/staff/{id}/documents/{documentId}', [EmployeeDocumentController::class, 'destroy'])->name('staff.documents.destroy');

    // Perizinan Pegawai
    Route::get('/staff/permits/pending-approvals', [EmployeePermitController::class, 'pendingApprovals'])->name('staff.permits.pending-approvals');
    Route::get('/staff/{id}/permits/realtime', [EmployeePermitController::class, 'getRealtimeData'])->name('staff.permits.realtime');
    Route::post('/staff/{id}/permits', [EmployeePermitController::class, 'store'])->name('staff.permits.store');
    Route::put('/staff/{id}/permits/{permitId}', [EmployeePermitController::class, 'update'])->name('staff.permits.update');
    Route::patch('/staff/{id}/permits/{permitId}/note', [EmployeePermitController::class, 'updateNote'])->name('staff.permits.note');
    Route::delete('/staff/{id}/permits/{permitId}', [EmployeePermitController::class, 'destroy'])->name('staff.permits.destroy');
    Route::get('/staff/{id}/permits/{permitId}/preview', [EmployeePermitController::class, 'preview'])->name('staff.permits.preview');
    Route::get('/staff/{id}/permits/{permitId}/download', [EmployeePermitController::class, 'download'])->name('staff.permits.download');

    // Wilayah Indonesia (Proxy & Caching)
    Route::prefix('api/wilayah')->name('api.wilayah.')->group(function () {
        Route::get('/provinces', [WilayahController::class, 'provinces'])->name('provinces');
        Route::get('/regencies/{provinceId}', [WilayahController::class, 'regencies'])->name('regencies');
        Route::get('/districts/{regencyId}', [WilayahController::class, 'districts'])->name('districts');
        Route::get('/villages/{districtId}', [WilayahController::class, 'villages'])->name('villages');
    });

    // Administrasi & Cetak Berkas Siswa
    Route::get('/administration', [AdministrationController::class, 'index'])->name('administration.index');
    Route::get('/administration/identity-document', [AdministrationController::class, 'identityDocument'])->name('administration.identity-document');
    Route::post('/administration/identity-document/pdf', [AdministrationController::class, 'downloadIdentityPdf'])->name('administration.identity-document.pdf');
    Route::get('/administration/identity-document/template', [AdministrationController::class, 'editTemplate'])->name('administration.template.edit');
    Route::post('/administration/identity-document/template', [AdministrationController::class, 'updateTemplate'])->name('administration.template.update');
    Route::post('/administration/identity-document/template/reset', [AdministrationController::class, 'resetTemplate'])->name('administration.template.reset');
    Route::get('/administration/student-photos', [AdministrationController::class, 'studentPhotos'])->name('administration.student-photos');

    // Pembelajaran (Daftar Kelas, Daftar Halaqah & Jurnal KBM) - Dilindungi Hak Akses Menu Akademik
    Route::middleware('academic.access')->group(function () {
        Route::get('/pembelajaran/kelas', [PembelajaranController::class, 'classrooms'])->name('pembelajaran.classrooms');
    Route::get('/pembelajaran/halaqah', [PembelajaranController::class, 'halaqahs'])->name('pembelajaran.halaqahs');
    Route::post('/pembelajaran/kelas', [PembelajaranController::class, 'storeClassroom'])->name('pembelajaran.classrooms.store');
    Route::put('/pembelajaran/kelas/{classroom}', [PembelajaranController::class, 'updateClassroom'])->name('pembelajaran.classrooms.update');
    Route::delete('/pembelajaran/kelas/{classroom}', [PembelajaranController::class, 'destroyClassroom'])->name('pembelajaran.classrooms.destroy');
    Route::post('/pembelajaran/kelas/add-students', [PembelajaranController::class, 'addStudents'])->name('pembelajaran.classrooms.add-students');
    Route::post('/pembelajaran/kelas/remove-students', [PembelajaranController::class, 'removeStudents'])->name('pembelajaran.classrooms.remove-students');

    Route::get('/pembelajaran/perangkat', [RppController::class, 'index'])->name('pembelajaran.perangkat');
    Route::get('/pembelajaran/mapel', [SubjectController::class, 'index'])->name('pembelajaran.subjects');
    Route::post('/pembelajaran/mapel', [SubjectController::class, 'store'])->name('pembelajaran.subjects.store');
    Route::put('/pembelajaran/mapel/bulk', [SubjectController::class, 'bulkUpdate'])->name('pembelajaran.subjects.bulk-update');
    Route::post('/pembelajaran/mapel/seed-smp', [SubjectController::class, 'seedSmpTemplate'])->name('pembelajaran.subjects.seed-smp');
    Route::put('/pembelajaran/mapel/{subject}', [SubjectController::class, 'update'])->name('pembelajaran.subjects.update');
    Route::delete('/pembelajaran/mapel/{subject}', [SubjectController::class, 'destroy'])->name('pembelajaran.subjects.destroy');
    Route::get('/pembelajaran/mapel/{subject}/materials', [SubjectController::class, 'materialsIndex'])
        ->whereNumber('subject')
        ->name('pembelajaran.subjects.materials.index');
    Route::post('/pembelajaran/mapel/{subject}/materials/save', [SubjectController::class, 'saveMaterials'])
        ->whereNumber('subject')
        ->name('pembelajaran.subjects.materials.save');
    Route::post('/pembelajaran/mapel/{subject}/materials/generate', [SubjectController::class, 'generateMaterials'])
        ->whereNumber('subject')
        ->name('pembelajaran.subjects.materials.generate');
    Route::post('/pembelajaran/pembagian-jp/save', [TeachingAssignmentController::class, 'bulkSave'])->name('pembelajaran.pembagian-jp.save');
    Route::delete('/pembelajaran/pembagian-jp/{teachingAssignment}', [TeachingAssignmentController::class, 'destroy'])
        ->whereNumber('teachingAssignment')
        ->name('pembelajaran.pembagian-jp.destroy');
    Route::post('/pembelajaran/perangkat/rpp/check-ai', [RppController::class, 'checkAiAvailability'])->name('pembelajaran.perangkat.rpp.check-ai');
    Route::post('/pembelajaran/perangkat/rpp/generate', [RppController::class, 'generateAi'])->name('pembelajaran.perangkat.rpp.generate');
    Route::post('/pembelajaran/perangkat/rpp/refine', [RppController::class, 'refineAi'])->name('pembelajaran.perangkat.rpp.refine');
    Route::post('/pembelajaran/perangkat/rpp/generate-image', [RppController::class, 'generateImage'])->name('pembelajaran.perangkat.rpp.generate-image');
    Route::post('/pembelajaran/perangkat/rpp/upload-image', [RppController::class, 'uploadImage'])->name('pembelajaran.perangkat.rpp.upload-image');
    Route::post('/pembelajaran/perangkat/rpp/search-images', [RppController::class, 'searchImages'])->name('pembelajaran.perangkat.rpp.search-images');
    Route::post('/pembelajaran/perangkat/rpp/import-image', [RppController::class, 'importImage'])->name('pembelajaran.perangkat.rpp.import-image');
    Route::get('/pembelajaran/perangkat/rpp/images/{filename}', [RppController::class, 'serveImage'])->name('pembelajaran.perangkat.rpp.image');
    Route::post('/pembelajaran/perangkat/rpp/pdf', [RppController::class, 'downloadPdf'])->name('pembelajaran.perangkat.rpp.pdf');
    Route::post('/pembelajaran/perangkat/rpp/docx', [RppController::class, 'downloadDocx'])->name('pembelajaran.perangkat.rpp.docx');
    Route::post('/pembelajaran/perangkat/rpp/settings', [RppController::class, 'updateSettings'])->name('pembelajaran.perangkat.rpp.settings');
    Route::post('/pembelajaran/perangkat/rpp/test-ai', [RppController::class, 'testSettings'])->name('pembelajaran.perangkat.rpp.test');
    Route::post('/pembelajaran/perangkat/rpp/test-image-ai', [RppController::class, 'testImageSettings'])->name('pembelajaran.perangkat.rpp.test-image');
    Route::post('/pembelajaran/perangkat/rpp', [RppController::class, 'store'])->name('pembelajaran.perangkat.rpp.store');
    Route::put('/pembelajaran/perangkat/rpp/{rppLessonPlan}', [RppController::class, 'update'])
        ->whereNumber('rppLessonPlan')
        ->name('pembelajaran.perangkat.rpp.update');
    Route::delete('/pembelajaran/perangkat/rpp/{rppLessonPlan}', [RppController::class, 'destroy'])
        ->whereNumber('rppLessonPlan')
        ->name('pembelajaran.perangkat.rpp.destroy');

    Route::get('/pembelajaran/jurnal-kbm', [KbmJournalController::class, 'index'])->name('pembelajaran.jurnal-kbm');
    Route::post('/pembelajaran/jurnal-kbm', [KbmJournalController::class, 'store'])->name('pembelajaran.jurnal-kbm.store');
    Route::put('/pembelajaran/jurnal-kbm/{kbmJournal}', [KbmJournalController::class, 'update'])->name('pembelajaran.jurnal-kbm.update');
    Route::delete('/pembelajaran/jurnal-kbm/{kbmJournal}', [KbmJournalController::class, 'destroy'])->name('pembelajaran.jurnal-kbm.destroy');
    Route::get('/pembelajaran/jurnal-halaqah', [JurnalKbmController::class, 'index'])->name('pembelajaran.jurnal-halaqah');
    Route::post('/pembelajaran/jurnal-halaqah', [JurnalKbmController::class, 'store'])->name('pembelajaran.jurnal-halaqah.store');
    Route::put('/pembelajaran/jurnal-halaqah/{journal}', [JurnalKbmController::class, 'update'])->name('pembelajaran.jurnal-halaqah.update');
        Route::delete('/pembelajaran/jurnal-halaqah/{journal}', [JurnalKbmController::class, 'destroy'])->name('pembelajaran.jurnal-halaqah.destroy');
        Route::get('/pembelajaran/jurnal-halaqah/student/{student}', [JurnalKbmController::class, 'studentHistory'])->name('pembelajaran.jurnal-halaqah.student-history');
    });

    // Kesiswaan (Prestasi Siswa)
    Route::get('/kesiswaan/prestasi-siswa', [StudentCompetitionController::class, 'index'])->name('kesiswaan.prestasi.index');
    Route::post('/kesiswaan/prestasi-siswa', [StudentCompetitionController::class, 'store'])->name('kesiswaan.prestasi.store');
    Route::put('/kesiswaan/prestasi-siswa/{competition}', [StudentCompetitionController::class, 'update'])->name('kesiswaan.prestasi.update');
    Route::delete('/kesiswaan/prestasi-siswa/{competition}', [StudentCompetitionController::class, 'destroy'])->name('kesiswaan.prestasi.destroy');
    Route::post('/kesiswaan/prestasi-siswa/{competition}/participants', [StudentCompetitionController::class, 'storeParticipant'])->name('kesiswaan.prestasi.participants.store');
    Route::put('/kesiswaan/prestasi-siswa/{competition}/participants/{participant}', [StudentCompetitionController::class, 'updateParticipant'])->name('kesiswaan.prestasi.participants.update');
    Route::delete('/kesiswaan/prestasi-siswa/{competition}/participants/{participant}', [StudentCompetitionController::class, 'destroyParticipant'])->name('kesiswaan.prestasi.participants.destroy');

    Route::post('/academic-years/switch', function (Request $request) {
        $validated = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
        ]);

        session(['selected_academic_year_id' => $validated['academic_year_id']]);

        return back();
    })->name('academic-years.switch');

    // Portal Management
    Route::get('/portal', [PortalController::class, 'index'])->name('portal.index');
    Route::post('/portal/academic-years', [AcademicYearController::class, 'store'])->name('portal.academic-years.store');
    Route::put('/portal/academic-years/{academicYear}', [AcademicYearController::class, 'update'])->name('portal.academic-years.update');
    Route::delete('/portal/academic-years/{academicYear}', [AcademicYearController::class, 'destroy'])->name('portal.academic-years.destroy');

    Route::get('/portal/academic-years/{id}/active-classes', [AcademicYearClassController::class, 'getActiveClasses'])->name('portal.academic-years.active-classes');

    // Portal Management - Users (Superadmin only inside controller)
    Route::post('/portal/users/generate', [UserController::class, 'generate'])->name('portal.users.generate');
    Route::post('/portal/users', [UserController::class, 'store'])->name('portal.users.store');
    Route::put('/portal/users/{user}', [UserController::class, 'update'])->name('portal.users.update');
    Route::patch('/portal/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('portal.users.toggle-status');
    Route::post('/portal/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('portal.users.reset-password');
    Route::delete('/portal/users/{user}', [UserController::class, 'destroy'])->name('portal.users.destroy');

    // Portal Management - Role Permissions (Hak Akses)
    Route::get('/portal/permissions/matrix', [RolePermissionController::class, 'getMatrix'])->name('portal.permissions.matrix');
    Route::post('/portal/permissions', [RolePermissionController::class, 'update'])->name('portal.permissions.update');

    // Portal Management - School Levels and Units
    Route::post('/portal/school-levels', [SchoolLevelController::class, 'store'])->name('portal.school-levels.store');
    Route::put('/portal/school-levels/{schoolLevel}', [SchoolLevelController::class, 'update'])->name('portal.school-levels.update');
    Route::delete('/portal/school-levels/{schoolLevel}', [SchoolLevelController::class, 'destroy'])->name('portal.school-levels.destroy');

    Route::post('/portal/school-levels/{schoolLevel}/units', [SchoolUnitController::class, 'store'])->name('portal.school-units.store');
    Route::put('/portal/school-units/{schoolUnit}', [SchoolUnitController::class, 'update'])->name('portal.school-units.update');
    Route::delete('/portal/school-units/{schoolUnit}', [SchoolUnitController::class, 'destroy'])->name('portal.school-units.destroy');

    Route::post('/portal/school-units/{schoolUnit}/programs', [SchoolProgramController::class, 'store'])->name('portal.school-programs.store');
    Route::put('/portal/school-programs/{schoolProgram}', [SchoolProgramController::class, 'update'])->name('portal.school-programs.update');
    Route::delete('/portal/school-programs/{schoolProgram}', [SchoolProgramController::class, 'destroy'])->name('portal.school-programs.destroy');

    Route::post('/portal/school-units/{schoolUnit}/classes', [SchoolClassController::class, 'store'])->name('portal.school-classes.store');
    Route::put('/portal/school-classes/{schoolClass}', [SchoolClassController::class, 'update'])->name('portal.school-classes.update');
    Route::delete('/portal/school-classes/{schoolClass}', [SchoolClassController::class, 'destroy'])->name('portal.school-classes.destroy');

    // Portal Management - Departments and Positions (Bidang & Jabatan)
    Route::post('/portal/departments', [DepartmentController::class, 'store'])->name('portal.departments.store');
    Route::put('/portal/departments/{department}', [DepartmentController::class, 'update'])->name('portal.departments.update');
    Route::delete('/portal/departments/{department}', [DepartmentController::class, 'destroy'])->name('portal.departments.destroy');

    Route::post('/portal/department-positions', [DepartmentPositionController::class, 'storeDirect'])->name('portal.department-positions.store-direct');
    Route::post('/portal/departments/{department}/positions', [DepartmentPositionController::class, 'store'])->name('portal.department-positions.store');
    Route::put('/portal/department-positions/{departmentPosition}', [DepartmentPositionController::class, 'update'])->name('portal.department-positions.update');
    Route::delete('/portal/department-positions/{departmentPosition}', [DepartmentPositionController::class, 'destroy'])->name('portal.department-positions.destroy');
    Route::put('/portal/organization-levels/{level}', [DepartmentController::class, 'updateOrganizationLevel'])->name('portal.organization-levels.update');

    // Log Aktivitas User (Superadmin Only Dashboard + Lightweight PSB Beacon)
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::post('/activity-logs/psb-event', [ActivityLogController::class, 'trackPsbEvent'])->name('activity-logs.psb-event');
    Route::delete('/activity-logs/prune', [ActivityLogController::class, 'pruneNow'])->name('activity-logs.prune');
});
