<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Lartrix\Models\Menu;
use Lartrix\Models\Permission;

class Uninstall extends Command
{
    protected $signature = 'modulemarket:uninstall {--force : 强制执行}';
    protected $description = '卸载 ModuleMarket 模块';

    protected array $tables = [
        'market_module_ratings',
        'market_module_downloads',
        'market_module_versions',
        'market_modules',
        'market_categories',
        'market_developers',
    ];

    protected array $permissionNames = [
        'modulemarket',
        'modulemarket.browse',
        'modulemarket.install',
        'modulemarket.uninstall',
        'modulemarket.module',
        'modulemarket.module.list',
        'modulemarket.module.create',
        'modulemarket.module.update',
        'modulemarket.module.delete',
        'modulemarket.module.audit',
        'modulemarket.category',
        'modulemarket.category.list',
        'modulemarket.category.create',
        'modulemarket.category.update',
        'modulemarket.category.delete',
        'modulemarket.developer',
        'modulemarket.developer.list',
        'modulemarket.developer.audit',
        'modulemarket.developer.update',
        'modulemarket.developer.delete',
    ];

    protected array $menuNames = [
        'modulemarket.developer',
        'modulemarket.category',
        'modulemarket.module',
        'modulemarket.browse',
        'modulemarket',
    ];

    public function handle(): int
    {
        $this->warn('Uninstalling ModuleMarket module...');
        $this->line('');

        if (!$this->option('force') && !$this->confirm('This will delete all module market data, permissions and menus. Continue?')) {
            return self::SUCCESS;
        }

        // 1. 删除数据库表
        $this->info('Step 1: Dropping tables...');
        Schema::disableForeignKeyConstraints();
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
                $this->line("  Dropped: {$table}");
            }
        }
        Schema::enableForeignKeyConstraints();

        // 2. 删除权限
        $this->info('Step 2: Removing permissions...');
        $this->removePermissions();

        // 3. 删除菜单
        $this->info('Step 3: Removing menus...');
        $this->removeMenus();

        $this->line('');
        $this->info('ModuleMarket module uninstalled successfully!');
        return self::SUCCESS;
    }

    protected function removePermissions(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $count = Permission::where('guard_name', $guard)
            ->whereIn('name', $this->permissionNames)
            ->delete();
        $this->line("  Removed {$count} permissions.");
    }

    protected function removeMenus(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $count = Menu::where('guard_name', $guard)
            ->whereIn('name', $this->menuNames)
            ->delete();
        $this->line("  Removed {$count} menus.");
    }
}
