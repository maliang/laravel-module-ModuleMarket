<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\LicenseService;

/**
 * 列出模块命令
 */
class ListModulesCommand extends Command
{
    protected $signature = 'module:list 
                            {--source= : 按来源筛选 (core|market|local)}
                            {--json : 输出 JSON 格式}';

    protected $description = '列出所有已安装的模块';

    protected ModuleManager $moduleManager;
    protected LicenseService $licenseService;

    public function __construct(ModuleManager $moduleManager, LicenseService $licenseService)
    {
        parent::__construct();
        $this->moduleManager = $moduleManager;
        $this->licenseService = $licenseService;
    }

    public function handle(): int
    {
        $source = $this->option('source');

        if ($source) {
            $modules = $this->moduleManager->getBySource($source);
        } else {
            $modules = $this->moduleManager->all();
        }

        if ($modules->isEmpty()) {
            $this->info("没有找到模块");
            return self::SUCCESS;
        }

        // JSON 输出
        if ($this->option('json')) {
            $this->line($modules->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        // 表格输出
        $rows = $modules->map(function ($module) {
            $source = $module['source'] ?? 'local';
            $sourceLabel = match ($source) {
                'core' => '<fg=blue>核心</>',
                'market' => '<fg=green>市场</>',
                'local' => '<fg=yellow>本地</>',
                default => $source,
            };

            $license = $module['license'] ?? [];
            $licenseType = $license['type'] ?? 'free';
            $licenseLabel = match ($licenseType) {
                'free' => '免费',
                'commercial' => '商业',
                'subscription' => '订阅',
                default => $licenseType,
            };

            // 检查许可证状态
            if ($licenseType !== 'free') {
                $result = $this->licenseService->verify($module['name']);
                if (!$result->isValid()) {
                    $licenseLabel = "<fg=red>{$licenseLabel} ✗</>";
                } elseif ($result->hasWarning()) {
                    $licenseLabel = "<fg=yellow>{$licenseLabel} !</>";
                } else {
                    $licenseLabel = "<fg=green>{$licenseLabel} ✓</>";
                }
            }

            return [
                $module['name'],
                $module['version'] ?? '-',
                $sourceLabel,
                $module['type'] ?? '-',
                $licenseLabel,
            ];
        })->toArray();

        $this->table(
            ['模块名', '版本', '来源', '类型', '许可证'],
            $rows
        );

        // 统计
        $this->line("");
        $this->line("统计:");
        $this->line("  核心模块: " . $modules->where('source', 'core')->count());
        $this->line("  市场模块: " . $modules->where('source', 'market')->count());
        $this->line("  本地模块: " . $modules->filter(fn($m) => ($m['source'] ?? 'local') === 'local')->count());
        $this->line("  总计: " . $modules->count());

        return self::SUCCESS;
    }
}
