<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\UpdateService;

/**
 * 回滚模块命令
 */
class RollbackModuleCommand extends Command
{
    protected $signature = 'module:rollback 
                            {name : 模块名称}
                            {--list : 列出可用的备份}';

    protected $description = '回滚模块到之前的版本';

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

        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            $this->error("模块不存在: {$moduleName}");
            return self::FAILURE;
        }

        // 获取备份列表
        $backups = $this->updateService->getBackups($moduleName);

        if (empty($backups)) {
            $this->error("没有可用的备份");
            return self::FAILURE;
        }

        // 仅列出备份
        if ($this->option('list')) {
            $this->info("模块 {$moduleName} 的可用备份:");
            $this->line("");

            $this->table(
                ['#', '版本', '备份时间', '大小'],
                array_map(function ($backup, $index) {
                    return [
                        $index + 1,
                        $backup['version'],
                        $this->formatDateTime($backup['created_at']),
                        $this->formatSize($backup['size']),
                    ];
                }, $backups, array_keys($backups))
            );

            return self::SUCCESS;
        }

        // 显示备份列表并选择
        $this->info("模块 {$moduleName} 当前版本: {$module['version']}");
        $this->line("");
        $this->info("可用备份:");

        $choices = [];
        foreach ($backups as $index => $backup) {
            $label = sprintf(
                "%s (%s, %s)",
                $backup['version'],
                $this->formatDateTime($backup['created_at']),
                $this->formatSize($backup['size'])
            );
            $choices[$index] = $label;
        }

        $selected = $this->choice("选择要回滚到的版本", $choices);
        $selectedIndex = array_search($selected, $choices);
        $selectedBackup = $backups[$selectedIndex];

        $this->line("");
        $this->warn("即将回滚到版本: {$selectedBackup['version']}");

        if (!$this->confirm("确定要回滚吗？当前版本将被备份。")) {
            $this->info("已取消");
            return self::SUCCESS;
        }

        $this->info("正在回滚...");

        $result = $this->updateService->rollback($moduleName, $selectedBackup['path']);

        if ($result->isSuccess()) {
            $this->info("回滚成功!");
            $this->line("");
            $this->line("后续步骤:");
            $this->line("  1. 运行迁移: php artisan migrate");
            $this->line("  2. 清除缓存: php artisan cache:clear");
        } else {
            $this->error("回滚失败: {$result->getMessage()}");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * 格式化日期时间
     */
    protected function formatDateTime(?string $datetime): string
    {
        if (!$datetime) {
            return '-';
        }

        // 格式: 20260209_153000
        if (preg_match('/^(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})$/', $datetime, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
        }

        return $datetime;
    }

    /**
     * 格式化文件大小
     */
    protected function formatSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
