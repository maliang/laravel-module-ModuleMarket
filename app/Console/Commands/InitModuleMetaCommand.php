<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * 初始化模块元数据命令
 * 为现有模块的 module.json 添加 source、version 等字段
 */
class InitModuleMetaCommand extends Command
{
    protected $signature = 'module:init-meta 
                            {--dry-run : 仅显示将要修改的内容，不实际修改}';

    protected $description = '初始化所有模块的元数据（添加 source、version 等字段）';

    /**
     * 核心模块列表
     */
    protected array $coreModules = [
        'Member',
        'Commerce',
        'Payment',
        'FileStorage',
        'Notify',
        'Points',
        'Review',
        'Comment',
        'ModuleMarket',
        'Organization',
    ];

    public function handle(): int
    {
        $modulesPath = base_path('Modules');
        $directories = File::directories($modulesPath);
        
        $dryRun = $this->option('dry-run');
        
        if ($dryRun) {
            $this->warn("=== 试运行模式，不会实际修改文件 ===");
            $this->line("");
        }

        $updated = 0;
        $skipped = 0;

        foreach ($directories as $dir) {
            $moduleName = basename($dir);
            $moduleJsonPath = "{$dir}/module.json";

            if (!File::exists($moduleJsonPath)) {
                $this->warn("跳过 {$moduleName}: 缺少 module.json");
                $skipped++;
                continue;
            }

            $data = json_decode(File::get($moduleJsonPath), true);
            
            if (!$data) {
                $this->warn("跳过 {$moduleName}: module.json 解析失败");
                $skipped++;
                continue;
            }

            $changes = [];

            // 添加 version（如果没有）
            if (!isset($data['version'])) {
                $data['version'] = '1.0.0';
                $changes[] = 'version: 1.0.0';
            }

            // 添加 source
            if (!isset($data['source'])) {
                $source = in_array($moduleName, $this->coreModules) ? 'core' : 'local';
                $data['source'] = $source;
                $changes[] = "source: {$source}";
            }

            // 添加 license（如果没有）
            if (!isset($data['license'])) {
                $data['license'] = [
                    'type' => 'free',
                    'key' => null,
                    'domains' => null,
                    'expires_at' => null,
                ];
                $changes[] = 'license: {type: free}';
            }

            // 标准化 requires 格式
            if (isset($data['requires']) && is_array($data['requires'])) {
                // 如果是简单数组，保持不变
                // 如果需要转换为新格式，可以在这里处理
            }

            if (empty($changes)) {
                $this->line("<fg=gray>跳过 {$moduleName}: 已是最新格式</>");
                $skipped++;
                continue;
            }

            $this->info("更新 {$moduleName}:");
            foreach ($changes as $change) {
                $this->line("  + {$change}");
            }

            if (!$dryRun) {
                // 重新排序字段
                $orderedData = $this->reorderFields($data);
                
                $json = json_encode($orderedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                File::put($moduleJsonPath, $json . "\n");
            }

            $updated++;
        }

        $this->line("");
        $this->info("完成: 更新 {$updated} 个模块, 跳过 {$skipped} 个模块");

        if ($dryRun && $updated > 0) {
            $this->line("");
            $this->warn("这是试运行，实际运行请去掉 --dry-run 参数");
        }

        return self::SUCCESS;
    }

    /**
     * 重新排序字段，使输出更整洁
     */
    protected function reorderFields(array $data): array
    {
        $order = [
            'name',
            'alias',
            'description',
            'version',
            'type',
            'priority',
            'source',
            'market_id',
            'repository',
            'keywords',
            'requires',
            'license',
            'installed',
            'providers',
            'files',
        ];

        $ordered = [];

        foreach ($order as $key) {
            if (isset($data[$key])) {
                $ordered[$key] = $data[$key];
            }
        }

        // 添加其他未在列表中的字段
        foreach ($data as $key => $value) {
            if (!isset($ordered[$key])) {
                $ordered[$key] = $value;
            }
        }

        return $ordered;
    }
}
