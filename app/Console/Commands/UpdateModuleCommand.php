<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\UpdateService;

/**
 * 更新模块命令
 */
class UpdateModuleCommand extends Command
{
    protected $signature = 'module:update 
                            {name? : 模块名称，不指定则检查所有模块}
                            {--check : 仅检查更新，不执行更新}
                            {--force : 强制更新，跳过确认}';

    protected $description = '检查并更新模块';

    protected ModuleManager $moduleManager;
    protected UpdateService $updateService;

    public function __construct(ModuleManager $moduleManager, UpdateService $updateService)
    {
        parent::__construct();
        $this->moduleManager = $moduleManager;
        $this->updateService = $updateService;
    }

    public function handle(): int
    {
        $moduleName = $this->argument('name');

        if ($moduleName) {
            return $this->updateSingle($moduleName);
        }

        return $this->updateAll();
    }

    /**
     * 更新单个模块
     */
    protected function updateSingle(string $moduleName): int
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            $this->error("模块不存在: {$moduleName}");
            return self::FAILURE;
        }

        if (($module['source'] ?? 'local') !== 'market') {
            $this->error("只能更新从市场安装的模块");
            return self::FAILURE;
        }

        $this->info("正在检查更新: {$moduleName}");

        $updateInfo = $this->updateService->check($moduleName);

        if (!$updateInfo || !$updateInfo['has_update']) {
            $this->info("已是最新版本: {$module['version']}");
            return self::SUCCESS;
        }

        $this->line("");
        $this->line("  当前版本: {$updateInfo['current_version']}");
        $this->line("  最新版本: <fg=green>{$updateInfo['latest_version']}</>");
        
        if ($updateInfo['changelog']) {
            $this->line("");
            $this->line("  更新日志:");
            $this->line("  " . str_replace("\n", "\n  ", $updateInfo['changelog']));
        }

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        $this->line("");

        if (!$this->option('force') && !$this->confirm("是否更新到 {$updateInfo['latest_version']}？")) {
            $this->info("已取消");
            return self::SUCCESS;
        }

        $this->info("正在更新...");

        $result = $this->updateService->update($moduleName);

        if ($result->isSuccess()) {
            $this->info("更新成功!");
            $this->line("");
            $this->line("后续步骤:");
            $this->line("  1. 运行迁移: php artisan migrate");
            $this->line("  2. 清除缓存: php artisan cache:clear");
        } else {
            $this->error("更新失败: {$result->getMessage()}");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * 检查并更新所有模块
     */
    protected function updateAll(): int
    {
        $this->info("正在检查所有模块的更新...");
        $this->line("");

        $updates = $this->updateService->checkAll();

        if (empty($updates)) {
            $this->info("所有模块都是最新版本");
            return self::SUCCESS;
        }

        // 显示可用更新
        $this->table(
            ['模块', '当前版本', '最新版本'],
            array_map(function ($update) {
                return [
                    $update['name'],
                    $update['current_version'],
                    $update['latest_version'],
                ];
            }, $updates)
        );

        if ($this->option('check')) {
            $this->line("");
            $this->info("共有 " . count($updates) . " 个模块可更新");
            return self::SUCCESS;
        }

        $this->line("");

        if (!$this->option('force') && !$this->confirm("是否更新以上 " . count($updates) . " 个模块？")) {
            $this->info("已取消");
            return self::SUCCESS;
        }

        $success = 0;
        $failed = 0;

        foreach ($updates as $update) {
            $this->line("");
            $this->info("正在更新: {$update['name']}");

            $result = $this->updateService->update($update['name']);

            if ($result->isSuccess()) {
                $this->info("  ✓ 更新成功");
                $success++;
            } else {
                $this->error("  ✗ 更新失败: {$result->getMessage()}");
                $failed++;
            }
        }

        $this->line("");
        $this->info("更新完成: 成功 {$success}, 失败 {$failed}");

        if ($success > 0) {
            $this->line("");
            $this->line("后续步骤:");
            $this->line("  1. 运行迁移: php artisan migrate");
            $this->line("  2. 清除缓存: php artisan cache:clear");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
