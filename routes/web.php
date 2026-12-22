<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HenkatenController;
use App\Http\Controllers\LineController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\LineReplayController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\OplController;
use App\Http\Controllers\OperationalContextController;
use App\Http\Controllers\OriginController;
use App\Http\Controllers\QualityInspectionController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\PlanningRotationController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\skillController;
use App\Http\Controllers\SkillMatrixController;
use App\Http\Controllers\StandardController;
use App\Http\Controllers\themeController;
use App\Http\Controllers\YellController;
use App\Http\Controllers\WhatsAppDeliveryController;
use App\Http\Controllers\TrialController;
use App\Http\Middleware\EnsureOriginAccess;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Yell;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
Route::get('/auto-update', [HenkatenController::class, 'autoUpdate'])->name('auto-update');

Route::get('/admin', function () {
    return view('pages.admin.index');
});

Route::middleware(['guest'])->group(function () {
    Route::get('/', function () {
        return view('pages.auth.login');
    });

    Route::get('/login', [LoginController::class, 'index'])->name('login.index');
    Route::post('/login', [LoginController::class, 'authenticate'])->name('login.authenticate');

    Route::get('/register', [RegisterController::class, 'index'])->name('register.index');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
});

Route::middleware(['auth', EnsureOriginAccess::class])->group(function () {
    Route::get('/trial', function () {
        abort_unless(auth()->user()->isTrial(), 403);

        return response()->view('pages.trial.index')->header('Cache-Control', 'no-store, private');
    })->withoutMiddleware(EnsureOriginAccess::class)->name('trial.index');
    Route::post('/trial/render', [TrialController::class, 'render'])
        ->withoutMiddleware(EnsureOriginAccess::class)->name('trial.render');
    Route::get('/operational-context/{originId}', [OperationalContextController::class, 'show'])->name('operational.context');
    Route::get('/search/{originId}', \App\Http\Controllers\GlobalSearchController::class)->name('global.search');

    // default routes
    // Route::get('/', [DashboardController::class, 'index']);
    Route::get('/portal', [DashboardController::class, 'portal'])->name('portal');
    Route::get('/origins', [OriginController::class, 'index'])->name('origins.index');
    Route::post('/origins', [OriginController::class, 'store'])->name('origins.store');
    Route::patch('/origins/{origin}/status', [OriginController::class, 'updateStatus'])->name('origins.status');
    Route::put('/origins/{origin}/whatsapp', [OriginController::class, 'updateWhatsApp'])->name('origins.whatsapp');
    Route::get('/planning-rotation', [PlanningRotationController::class, 'index'])
        ->withoutMiddleware(EnsureOriginAccess::class)->name('planning-rotation.index');
    Route::put('/planning-rotation', [PlanningRotationController::class, 'update'])
        ->withoutMiddleware(EnsureOriginAccess::class)->name('planning-rotation.update');

    Route::get('line/employees', [EmployeeController::class, 'getEmployees'])->name('line.employees');

    // dashboard
    // Riwayat status line untuk penggeser waktu. Didaftarkan SEBELUM
    // /line/{lineId}/{originId?} — kalau sesudah, "riwayat" akan tertangkap
    // sebagai originId dan tidak pernah sampai ke sini.
    Route::get('/line/{lineId}/riwayat/state', [LineReplayController::class, 'state'])->name('line.replay.state');
    Route::get('/line/{lineId}/riwayat/timeline', [LineReplayController::class, 'timeline'])->name('line.replay.timeline');
    Route::get('/line/{lineId}/riwayat/range', [LineReplayController::class, 'range'])->name('line.replay.range');
    Route::get('/line/{lineId}/man/assignments', [DashboardController::class, 'manAssignments'])->name('line.man.assignments');

    Route::get('/line/{lineId}/{originId?}', [DashboardController::class, 'dashboardLine'])->name('dashboard.line');
    Route::get('/lineDashboard/{originId?}', [DashboardController::class, 'indexLine'])->name('dashboard.indexLine');
    Route::prefix('dashboard')->group(function () {
        Route::get('live/{originId?}', [DashboardController::class, 'live'])->name('dashboard.live');
        Route::get('stream/{originId?}', [DashboardController::class, 'stream'])->name('dashboard.stream');
        Route::get('report/{originId?}', [DashboardController::class, 'report'])->name('dashboard.report');
        Route::get('updateStatus/{lineId}', [DashboardController::class, 'updateLineStatus'])->name('dashboard.line.status');
        Route::get('selectTheme/{theme}', [DashboardController::class, 'selectTheme'])->name('dashboard.theme');
        Route::get('selectFirstPic/{id}', [DashboardController::class, 'selectFirstPic'])->name('dashboard.firstPic');
        Route::get('selectSecondPic/{id}', [DashboardController::class, 'selectSecondPic'])->name('dashboard.SecondPic');
        Route::get('selectSupervisor/{id}', [DashboardController::class, 'selectSupervisor'])->name('dashboard.Supervisor');

        Route::post('storeHenkaten', [HenkatenController::class, 'storeHenkaten'])->name('dashboard.storeHenkaten');
        Route::post('man/{henkaten}/end', [HenkatenController::class, 'endManPeriod'])->name('dashboard.man.end');
        Route::post('man/{henkaten}/extend', [HenkatenController::class, 'extendManPeriod'])->name('dashboard.man.extend');
        Route::post('troubleshootHenkaten', [HenkatenController::class, 'troubleshootHenkaten'])->name('dashboard.troubleshootHenkaten');
        Route::post('troubleshootApproval', [HenkatenController::class, 'troubleshootApproval'])->name('dashboard.troubleshootApproval');
        Route::post('qualityInspection/{henkaten}', [QualityInspectionController::class, 'store'])->name('henkaten.quality.store');

        Route::delete('destroy', [HenkatenController::class, 'destroy'])->name('dashboard.henkaten.destroy');

        /* Route origin opsional paling umum harus berada paling bawah agar
           /dashboard/report tidak terbaca sebagai origin bernama "report". */
        Route::get('{originId?}', [DashboardController::class, 'index'])->name('dashboard.index');
    });

    // get skill for skill matrix
    Route::get('/getSkill', [EmployeeController::class, 'getSkill'])->name('employee.getSkill');

    // employees 
    Route::prefix('/employee')->group(function () {
        // regist employees
        Route::post('/store', [EmployeeController::class, 'employeeStore'])->name('employee.store');

        Route::delete('/destroy/{id}', [EmployeeController::class, 'destroyEmployee'])->name('employee.destroy');
        Route::patch('/status/{id}', [EmployeeController::class, 'updateMasterStatus'])->name('employee.status');

        // planning employees
        Route::get('/planning/{originId?}', [EmployeeController::class, 'employeePlanning'])->name('employeePlanning.index');
        Route::get('/active/{originId?}', [EmployeeController::class, 'active'])->name('employee.active');
        Route::get('/{originId?}', [EmployeeController::class, 'index'])->name('employee.index');
        Route::post('/planning/store', [EmployeeController::class, 'employeePlanningStore'])->name('employeePlanning.store');
        Route::patch('/planning/move', [EmployeeController::class, 'editPlanning'])->name('planning.edit');
        Route::post('/planning/employees', [EmployeeController::class, 'updatePlanningEmployees'])->name('planning.employees.update');
        Route::patch('/planning/roles', [EmployeeController::class, 'updatePlanningRoles'])->name('planning.roles.update');

        // get employee skill from employee
        Route::get('/getSkillEmp', [EmployeeController::class, 'getSkillEmp'])->name('employee.getSkillEmp');
        Route::get('/getSkillPos', [EmployeeController::class, 'getSkillPos'])->name('employee.getSkillPos');

        // get PIC
        Route::get('/getPic', [EmployeeController::class, 'getPic'])->name('employee.getPic');
        
        // store attendance
        Route::get('/attendance/store', [EmployeeController::class, 'storeAttendance'])->name('attendance.store');
        Route::get('/attendance/rollback', [EmployeeController::class, 'rollbackAttendance'])->name('attendance.rollback');

        // edit employees
        Route::get('/{id}/edit', [EmployeeController::class, 'employeeEdit'])->name('editEmployee');
        Route::post('/{id}/update', [EmployeeController::class, 'employeeUpdate'])->name('employee.update');

        Route::get('/{id}/detail', [EmployeeController::class, 'employeeDetail'])->name('detailEmployee');
        Route::delete('/planning/destroy', [EmployeeController::class, 'destroyPlanning'])->name('employee.planning.destroy');
        // hapus semua shift satu line pada periode yang sedang ditampilkan
        Route::delete('/planning/destroyLine', [EmployeeController::class, 'destroyPlanningLine'])->name('employee.planning.destroyLine');
    });

    // attendance
    Route::get('/line/{line}/machines/map', [MachineController::class, 'mapState'])->name('machines.map-state');
    Route::get('/line/{line}/map/live', [MachineController::class, 'liveMap'])->name('line.map.live');
    Route::get('/machines/{machine}/history', [MachineController::class, 'history'])->name('machines.history');
    Route::patch('/machines/{machine}', [MachineController::class, 'update'])->name('machines.update');
    Route::post('/machines', [MachineController::class, 'store'])->name('machines.store');
    Route::get('/machines/{originId?}', [MachineController::class, 'index'])->name('machines.index');

    Route::get('/attendance/history/{originId?}', [\App\Http\Controllers\AttendanceHistoryController::class, 'index'])->name('attendance.history');
    Route::get('/attendance/{originId?}', [EmployeeController::class, 'attendance'])->name('attendance.index');

    // regist employee skill
    Route::prefix('skill')->group(function () {
        Route::post(
            '/regist',
            [skillController::class, 'regist']
        )->name('skill.regist');

        Route::get(
            '/edit/{old}/{new}',
            [skillController::class, 'editSkill']
        )->name('skill.edit');

        Route::get(
            '/checkSkill',
            [skillController::class, 'checkSkill']
        )->name('skill.checkSkill');

        Route::get(
            '/minimum/{originId?}',
            [skillController::class, 'minimumIndex']
        )->name('skill.minimum.index');

        Route::post(
            '/minimumRegist',
            [skillController::class, 'minimumRegist']
        )->name('skill.minimum.regist');

        Route::get(
            '/minimumRegist/{id}/edit',
            [skillController::class, 'minimumRegistEdit']
        )->name('minimumSkill.edit');

        Route::post(
            '/minimumRegist/{id}',
            [skillController::class, 'minimumRegistUpdate']
        )->name('minimumSkill.update');

        Route::delete(
            '/minimum/{id}',
            [skillController::class, 'destroy']
        )->name('minimumSkill.destroy');

        Route::delete(
            '/{name}',
            [skillController::class, 'destroySkill']
        )->name('skill.destroy');

        /*
        * Route paling umum wajib diletakkan paling bawah.
        */
        Route::get(
            '/{originId?}',
            [skillController::class, 'index']
        )->name('skill.index');
    });

    Route::get('/history/{originId?}', [HenkatenController::class, 'history'])->name('history');
    Route::get('/henkaten/{henkaten}', [HenkatenController::class, 'show'])->name('henkaten.show');
    Route::get('/henkaten/{henkaten}/whatsapp', [WhatsAppDeliveryController::class, 'index'])->name('whatsapp-deliveries.index');
    Route::post('/henkaten/whatsapp/{delivery}/retry', [WhatsAppDeliveryController::class, 'retry'])->name('whatsapp-deliveries.retry');
    Route::get('/safetyThemeHistory/{originId?}', [DashboardController::class, 'safetyThemeHistory'])->name('safety.history');

    // system settings
    Route::get('/settings/{originId?}', [SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings/{originId}', [SettingController::class, 'update'])->name('settings.update');

    // theme
    Route::get('/theme', [themeController::class, 'index'])->name('theme');
    Route::post('/themeStore', [themeController::class, 'regist'])->name('theme.regist');
    Route::post('/theme/{id}', [themeController::class, 'destroy'])->name('theme.destroy');
    
    // theme
    Route::get('/yell', [YellController::class, 'index'])->name('yell');
    Route::post('/yellStore', [YellController::class, 'regist'])->name('yell.regist');
    Route::put('/yell/{id}', [YellController::class, 'editYell'])->name('yell.update');
    Route::post('/yell/{id}', [YellController::class, 'destroy'])->name('yell.destroy');
    
    // henkaten management
    Route::get('/henkatenManagement/{originId?}', [HenkatenController::class, 'henkatenManagementIndex'])->name('henkatenManagement.index');
    Route::post('/henkatenManagement/store', [HenkatenController::class, 'henkatenManagementStore'])->name('henkatenManagement.store');
    Route::get('/henkatenManagement/edit/{origin}/{table}/{type}/{item}/{newTable}/{newType}/{newItem}', [HenkatenController::class, 'editHankatenManagement'])->name('henkatenManagement.edit');        
    Route::get('/henkatenExport', [HenkatenController::class, 'export'])->name('henkaten.export');
    Route::post('/henkatenImport', [HenkatenController::class, 'henkatenImport'])->name('henkaten.import');
    Route::delete('/henkatenManagement/remove', [HenkatenController::class, 'henkatenManagementRemove'])->name('henkatenManagement.remove');
    
    // OPL 
    Route::prefix('/opl')->group(function () {
        Route::get('/{originId?}', [OplController::class, 'index']);
        Route::post('/submit-form', [OplController::class, 'handleFormSubmission'])->name('opl.submit');
    });

    Route::prefix('/standard')->group(function () {
        Route::get('/{originId?}', [StandardController::class, 'index']);
        Route::post('/submit-form', [StandardController::class, 'handleFormSubmission'])->name('standard.submit');
    });

    Route::prefix('/skillMatrix')->group(function () {
        Route::get('/{originId?}', [SkillMatrixController::class, 'index'])->name('skillMatrix.index');
        Route::post('/submit-form', [SkillMatrixController::class, 'handleFormSubmission'])->name('skillMatrix.submit');
    });

    
    Route::get('/mappingAllLine', function () {
        return view('welcome');
    });

    Route::prefix('lines')->name('lines.')->group(function () {
        Route::get('/{originId?}', [LineController::class, 'index'])->name('index');
        Route::post('/store', [LineController::class, 'store'])->name('store');
        Route::put('/update/{id}', [LineController::class, 'update'])->name('update');
        Route::patch('/status/{id}', [LineController::class, 'updateMasterStatus'])->name('status');
        Route::delete('/delete/{id}', [LineController::class, 'destroy'])->name('destroy');
    });

    // logout
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout.auth');
});
