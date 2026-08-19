<?php

use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BatchEquipmentController;
use App\Http\Controllers\BatchMaterialController;
use App\Http\Controllers\BatchRecordController;
use App\Http\Controllers\BatchReviewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviationController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\IpcControlController;
use App\Http\Controllers\LineClearanceController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QcReviewController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::get('login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('products', [ProductController::class, 'index'])->name('products.index')->middleware('permission:products.view');
    Route::resource('products', ProductController::class)->except(['index', 'show'])->middleware('permission:products.manage');

    Route::get('materials', [MaterialController::class, 'index'])->name('materials.index')->middleware('permission:materials.view');
    Route::resource('materials', MaterialController::class)->except(['index', 'show'])->middleware('permission:materials.manage');

    Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index')->middleware('permission:equipment.view');
    Route::resource('equipment', EquipmentController::class)->except(['index', 'show'])->middleware('permission:equipment.manage');

    Route::middleware('permission:batches.view')->group(function () {
        Route::get('batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('batches/create', [BatchController::class, 'create'])->name('batches.create')->middleware('permission:batches.create');
        Route::post('batches', [BatchController::class, 'store'])->name('batches.store')->middleware('permission:batches.create');
        Route::get('batches/{batch}', [BatchController::class, 'show'])->name('batches.show')->middleware('workflow:mutate');
        Route::get('batches/{batch}/record', [BatchRecordController::class, 'show'])->name('batches.record');
        Route::get('batches/{batch}/record/print', [BatchRecordController::class, 'printRecord'])->name('batches.record.print');
        Route::post('batches/{batch}/transition', [BatchController::class, 'transition'])->name('batches.transition')->middleware('permission:batches.execute', 'workflow');
        Route::post('batches/{batch}/steps/{step}/execute', [BatchController::class, 'executeStep'])->name('batches.steps.execute')->middleware('permission:batches.execute', 'workflow:mutate');
        Route::post('batches/{batch}/materials', [BatchMaterialController::class, 'store'])->name('batches.materials.store')->middleware('permission:materials.verify', 'workflow:mutate');
        Route::post('batches/{batch}/materials/{material}/verify', [BatchMaterialController::class, 'verify'])->name('batches.materials.verify')->middleware('permission:materials.verify', 'workflow:mutate');
        Route::post('batches/{batch}/materials/{material}/dispense', [BatchMaterialController::class, 'dispense'])->name('batches.materials.dispense')->middleware('permission:materials.verify', 'workflow:mutate');
        Route::post('batches/{batch}/equipment', [BatchEquipmentController::class, 'store'])->name('batches.equipment.store')->middleware('permission:equipment.verify', 'workflow:mutate');
        Route::post('batches/{batch}/equipment/{batchEquipment}/verify', [BatchEquipmentController::class, 'verify'])->name('batches.equipment.verify')->middleware('permission:equipment.verify', 'workflow:mutate');
        Route::post('batches/{batch}/line-clearance', [LineClearanceController::class, 'confirm'])->name('batches.line-clearance.confirm')->middleware('permission:line_clearance.confirm', 'workflow:mutate');
        Route::post('batches/{batch}/line-clearance/verify', [LineClearanceController::class, 'verify'])->name('batches.line-clearance.verify')->middleware('permission:line_clearance.verify', 'workflow:mutate');
        Route::post('batches/{batch}/ipc', [IpcControlController::class, 'store'])->name('batches.ipc.store')->middleware('permission:ipc.manage', 'workflow:mutate');
        Route::post('batches/{batch}/qc', [BatchController::class, 'storeQc'])->name('batches.qc.store')->middleware('permission:batches.qc', 'workflow');
        Route::post('batches/{batch}/qc/{result}/review', [QcReviewController::class, 'review'])->name('batches.qc.review')->middleware('permission:batches.qc', 'workflow:mutate');
        Route::post('batches/{batch}/sign', [BatchController::class, 'sign'])->name('batches.sign')->middleware('permission:batches.approve', 'workflow');
        Route::get('batches/{batch}/review', [BatchReviewController::class, 'show'])->name('batches.review.show')->middleware('permission:batches.review', 'workflow:mutate');
        Route::post('batches/{batch}/review/reconciliation', [BatchReviewController::class, 'storeReconciliation'])->name('batches.review.reconciliation')->middleware('permission:batches.review', 'workflow:mutate');
        Route::post('batches/{batch}/review/approve', [BatchReviewController::class, 'approve'])->name('batches.review.approve')->middleware('permission:batches.review', 'workflow:mutate');
        Route::post('batches/{batch}/review/reject', [BatchReviewController::class, 'reject'])->name('batches.review.reject')->middleware('permission:batches.review', 'workflow:mutate');
    });

    Route::middleware('permission:deviations.view')->group(function () {
        Route::get('deviations', [DeviationController::class, 'index'])->name('deviations.index');
        Route::get('deviations/create', [DeviationController::class, 'create'])->name('deviations.create')->middleware('permission:deviations.manage');
        Route::post('deviations', [DeviationController::class, 'store'])->name('deviations.store')->middleware('permission:deviations.manage');
        Route::post('deviations/{deviation}/investigate', [DeviationController::class, 'investigate'])->name('deviations.investigate')->middleware('permission:deviations.manage');
        Route::post('deviations/{deviation}/resolve', [DeviationController::class, 'resolve'])->name('deviations.resolve')->middleware('permission:deviations.manage');
        Route::post('deviations/{deviation}/review', [DeviationController::class, 'review'])->name('deviations.review')->middleware('permission:deviations.manage');
        Route::post('deviations/{deviation}/close', [DeviationController::class, 'close'])->name('deviations.close')->middleware('permission:deviations.manage');
    });

    Route::middleware('permission:audit.view')->group(function () {
        Route::get('audit', [AuditTrailController::class, 'index'])->name('audit.index');
    });

    Route::middleware('permission:reports.view')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/batches', [ReportController::class, 'batches'])->name('reports.batches');
        Route::get('reports/qc', [ReportController::class, 'qc'])->name('reports.qc');
        Route::get('reports/deviations', [ReportController::class, 'deviations'])->name('reports.deviations');
    });

    Route::middleware('permission:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::get('roles', [UserController::class, 'roles'])->name('roles.index');
        Route::post('roles/{role}/permissions', [UserController::class, 'updateRolePermissions'])->name('roles.permissions.update');
    });
});
