<?php

use Illuminate\Support\Facades\Route;
use Modules\ModuleMarket\Http\Controllers\CategoryController;
use Modules\ModuleMarket\Http\Controllers\DeveloperController;
use Modules\ModuleMarket\Http\Controllers\ModuleController;
use Modules\ModuleMarket\Http\Controllers\PublishController;
use Modules\ModuleMarket\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use Modules\ModuleMarket\Http\Controllers\Admin\DeveloperController as AdminDeveloperController;
use Modules\ModuleMarket\Http\Controllers\Admin\ModuleController as AdminModuleController;
use Modules\ModuleMarket\Http\Controllers\Admin\LocalModuleController;

Route::prefix('api/market')->group(function () {
    // 公开接口
    // 分类
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{slug}', [CategoryController::class, 'show']);

    // 开发者
    Route::get('developers', [DeveloperController::class, 'index']);
    Route::get('developers/{slug}', [DeveloperController::class, 'show']);

    // 模块
    Route::get('modules', [ModuleController::class, 'index']);
    Route::get('modules/{slug}', [ModuleController::class, 'show']);
    Route::get('modules/{slug}/versions', [ModuleController::class, 'versions']);
    Route::get('modules/{slug}/download/{version?}', [ModuleController::class, 'download']);
    Route::get('modules/{slug}/ratings', [ModuleController::class, 'ratings']);

    // 需要登录的接口
    Route::middleware('auth:member')->group(function () {
        // 开发者申请
        Route::post('developers/apply', [DeveloperController::class, 'apply']);
        Route::get('developers/me', [DeveloperController::class, 'me']);
        Route::put('developers/me', [DeveloperController::class, 'update']);

        // 模块评分
        Route::post('modules/{slug}/rate', [ModuleController::class, 'rate']);

        // 模块发布管理
        Route::get('publish/modules', [PublishController::class, 'myModules']);
        Route::post('publish/modules', [PublishController::class, 'store']);
        Route::put('publish/modules/{id}', [PublishController::class, 'update']);
        Route::post('publish/modules/{id}/versions', [PublishController::class, 'uploadVersion']);
        Route::delete('publish/modules/{id}', [PublishController::class, 'destroy']);
    });
});

/*
|--------------------------------------------------------------------------
| 后台管理 API 路由
|--------------------------------------------------------------------------
*/
Route::prefix('api/admin/modulemarket')->middleware(['auth:admin', \Lartrix\Middleware\Authenticate::class])->group(function () {
    // 市场模块管理（远程模块市场的模块）
    Route::resource('categories', AdminCategoryController::class)->parameters(['categories' => 'id'])->except(['create', 'edit']);
    Route::resource('developers', AdminDeveloperController::class)->parameters(['developers' => 'id'])->except(['create', 'edit']);
    Route::resource('modules', AdminModuleController::class)->parameters(['modules' => 'id'])->except(['create', 'edit']);

    // 本地模块管理（已安装的模块）
    Route::get('local/ui', [LocalModuleController::class, 'listUi']);
    Route::get('local', [LocalModuleController::class, 'index']);
    Route::get('local/{name}', [LocalModuleController::class, 'show']);
    Route::post('local/check-updates', [LocalModuleController::class, 'checkUpdates']);
    Route::post('local/{name}/update', [LocalModuleController::class, 'update']);
    Route::post('local/{name}/activate', [LocalModuleController::class, 'activate']);
    Route::post('local/{name}/scan', [LocalModuleController::class, 'scan']);
    Route::get('local/{name}/backups', [LocalModuleController::class, 'backups']);
    Route::post('local/{name}/rollback', [LocalModuleController::class, 'rollback']);
});
