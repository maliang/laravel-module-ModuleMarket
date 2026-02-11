<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\UpdateService;
use Modules\ModuleMarket\Services\SecurityScanner;
use ZipArchive;

/**
 * 安装模块命令（从 ZIP 包安装）
 */
class InstallModuleCommand extends Command
{
    protected $signature = 'module:install 
                            {path : ZIP 包路径或 URL}
                            {--force : 强制安装，覆盖已存在的模块}
                            {--skip-scan : 跳过安全扫描}';

    protected $description = '从 ZIP 包安装模块';

    protected ModuleManager $moduleManager;
    protected SecurityScanner $securityScanner;

    public function __construct(ModuleManager $moduleManager, SecurityScanner $securityScanner)
    {
        parent::__construct();
        $this->moduleManager = $moduleManager;
        $this->securityScanner = $securityScanner;
    }

    public function handle(): int
    {
        $path = $this->argument('path');

        // 如果是 URL，先下载
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $this->info("正在下载: {$path}");
            $downloadResult = $this->download($path);
            
            if (!$downloadResult['success']) {
                $this->error("下载失败: {$downloadResult['message']}");
                return self::FAILURE;
            }
            
            $zipPath = $downloadResult['path'];
            $shouldCleanup = true;
        } else {
            if (!File::exists($path)) {
                $this->error("文件不存在: {$path}");
                return self::FAILURE;
            }
            $zipPath = $path;
            $shouldCleanup = false;
        }

        // 安全扫描
        if (!$this->option('skip-scan')) {
            $this->info("正在进行安全扫描...");
            $scanResult = $this->securityScanner->scanZip($zipPath);
            
            if (!$scanResult->isPassed()) {
                $this->error("安全扫描未通过!");
                $this->line("");
                
                foreach ($scanResult->getIssues() as $issue) {
                    $severity = match ($issue['severity']) {
                        'critical' => '<fg=red>严重</>',
                        'warning' => '<fg=yellow>警告</>',
                        default => '<fg=blue>信息</>',
                    };
                    $this->line("  [{$severity}] {$issue['file']}: {$issue['message']}");
                }
                
                if (!$this->option('force')) {
                    $this->cleanup($zipPath, $shouldCleanup);
                    return self::FAILURE;
                }
                
                $this->warn("使用 --force 强制安装，跳过安全检查");
            } else {
                $this->info("安全扫描通过 ✓");
            }
        }

        // 解压并获取模块信息
        $tempDir = storage_path('app/temp/' . uniqid('install_'));
        
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $this->error("无法打开 ZIP 文件");
            $this->cleanup($zipPath, $shouldCleanup);
            return self::FAILURE;
        }

        $zip->extractTo($tempDir);
        $zip->close();

        // 查找 module.json
        $moduleDir = $this->findModuleDir($tempDir);
        if (!$moduleDir) {
            $this->error("无效的模块包：找不到 module.json");
            File::deleteDirectory($tempDir);
            $this->cleanup($zipPath, $shouldCleanup);
            return self::FAILURE;
        }

        $moduleJson = json_decode(File::get("{$moduleDir}/module.json"), true);
        $moduleName = $moduleJson['name'] ?? null;

        if (!$moduleName) {
            $this->error("无效的 module.json：缺少 name 字段");
            File::deleteDirectory($tempDir);
            $this->cleanup($zipPath, $shouldCleanup);
            return self::FAILURE;
        }

        $version = $moduleJson['version'] ?? '1.0.0';
        $this->info("正在安装: {$moduleName} v{$version}");

        // 检查是否已存在
        $targetPath = base_path("Modules/{$moduleName}");
        if (File::isDirectory($targetPath)) {
            if (!$this->option('force')) {
                $this->error("模块已存在: {$moduleName}");
                $this->line("使用 --force 覆盖安装");
                File::deleteDirectory($tempDir);
                $this->cleanup($zipPath, $shouldCleanup);
                return self::FAILURE;
            }
            
            $this->warn("覆盖已存在的模块...");
            File::deleteDirectory($targetPath);
        }

        // 检查依赖
        $requires = $moduleJson['requires'] ?? [];
        if (is_array($requires) && !empty($requires)) {
            $deps = isset($requires['modules']) ? array_keys($requires['modules']) : $requires;
            $missing = [];
            
            foreach ($deps as $dep) {
                if (!$this->moduleManager->exists($dep)) {
                    $missing[] = $dep;
                }
            }
            
            if (!empty($missing)) {
                $this->error("缺少依赖模块: " . implode(', ', $missing));
                File::deleteDirectory($tempDir);
                $this->cleanup($zipPath, $shouldCleanup);
                return self::FAILURE;
            }
        }

        // 复制模块
        File::copyDirectory($moduleDir, $targetPath);

        // 更新 module.json
        $this->moduleManager->updateModuleJson($moduleName, [
            'source' => 'market',
            'installed' => [
                'at' => now()->toIso8601String(),
                'from_version' => null,
                'by' => 'cli',
            ],
        ]);

        // 清理
        File::deleteDirectory($tempDir);
        $this->cleanup($zipPath, $shouldCleanup);

        $this->info("模块安装成功: {$moduleName}");
        $this->line("");
        $this->line("后续步骤:");
        $this->line("  1. 运行迁移: php artisan migrate");
        $alias = $moduleJson['alias'] ?? strtolower($moduleName);
        $this->line("  2. 如果模块有安装命令: php artisan {$alias}:install");

        return self::SUCCESS;
    }

    /**
     * 下载文件
     */
    protected function download(string $url): array
    {
        try {
            $tempPath = storage_path('app/temp/' . uniqid('download_') . '.zip');
            
            if (!File::isDirectory(dirname($tempPath))) {
                File::makeDirectory(dirname($tempPath), 0755, true);
            }

            $content = file_get_contents($url);
            if ($content === false) {
                return ['success' => false, 'message' => '下载失败'];
            }

            File::put($tempPath, $content);
            
            return ['success' => true, 'path' => $tempPath];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * 查找模块目录
     */
    protected function findModuleDir(string $extractPath): ?string
    {
        if (File::exists("{$extractPath}/module.json")) {
            return $extractPath;
        }

        $directories = File::directories($extractPath);
        foreach ($directories as $dir) {
            if (File::exists("{$dir}/module.json")) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * 清理临时文件
     */
    protected function cleanup(string $path, bool $shouldCleanup): void
    {
        if ($shouldCleanup && File::exists($path)) {
            File::delete($path);
        }
    }
}
