<?php

namespace Modules\ModuleMarket\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\ModuleMarket\Console\Commands\Install;
use Modules\ModuleMarket\Console\Commands\Uninstall;
use Modules\ModuleMarket\Console\Commands\PackCommand;
use Modules\ModuleMarket\Console\Commands\InstallModuleCommand;
use Modules\ModuleMarket\Console\Commands\UpdateModuleCommand;
use Modules\ModuleMarket\Console\Commands\ScanModuleCommand;
use Modules\ModuleMarket\Console\Commands\RollbackModuleCommand;
use Modules\ModuleMarket\Console\Commands\ListModulesCommand;
use Modules\ModuleMarket\Console\Commands\InitModuleMetaCommand;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\LicenseService;
use Modules\ModuleMarket\Services\UpdateService;
use Modules\ModuleMarket\Services\SecurityScanner;

class ModuleMarketServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'ModuleMarket';
    protected string $moduleNameLower = 'modulemarket';

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/config.php',
            $this->moduleNameLower
        );

        // 注册服务
        $this->app->singleton(ModuleManager::class, function ($app) {
            return new ModuleManager();
        });

        $this->app->singleton(LicenseService::class, function ($app) {
            return new LicenseService($app->make(ModuleManager::class));
        });

        $this->app->singleton(UpdateService::class, function ($app) {
            return new UpdateService($app->make(ModuleManager::class));
        });

        $this->app->singleton(SecurityScanner::class, function ($app) {
            return new SecurityScanner();
        });
    }

    public function boot(): void
    {
        $this->registerConfig();
        $this->registerCommands();
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                // 模块市场安装/卸载
                Install::class,
                Uninstall::class,
                // 模块管理命令
                PackCommand::class,
                InstallModuleCommand::class,
                UpdateModuleCommand::class,
                ScanModuleCommand::class,
                RollbackModuleCommand::class,
                ListModulesCommand::class,
                InitModuleMetaCommand::class,
            ]);
        }
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/config.php' => config_path($this->moduleNameLower . '.php'),
        ], 'modulemarket-config');
    }

    public function provides(): array
    {
        return [
            ModuleManager::class,
            LicenseService::class,
            UpdateService::class,
            SecurityScanner::class,
        ];
    }
}
