<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * 打包模块命令
 */
class PackCommand extends Command
{
    protected $signature = 'module:pack 
                            {name : 模块名称}
                            {--output= : 输出目录，默认为 storage/app/modules}';

    protected $description = '打包模块为 ZIP 文件';

    public function handle(): int
    {
        $moduleName = $this->argument('name');
        $modulePath = base_path("Modules/{$moduleName}");

        if (!File::isDirectory($modulePath)) {
            $this->error("模块不存在: {$moduleName}");
            return self::FAILURE;
        }

        // 读取 module.json
        $moduleJsonPath = "{$modulePath}/module.json";
        if (!File::exists($moduleJsonPath)) {
            $this->error("模块缺少 module.json 文件");
            return self::FAILURE;
        }

        $moduleJson = json_decode(File::get($moduleJsonPath), true);
        $version = $moduleJson['version'] ?? '1.0.0';

        // 验证必要文件
        $requiredFiles = ['module.json', 'README.md'];
        foreach ($requiredFiles as $file) {
            if (!File::exists("{$modulePath}/{$file}")) {
                $this->warn("缺少推荐文件: {$file}");
            }
        }

        // 输出目录
        $outputDir = $this->option('output') ?: storage_path('app/modules');
        if (!File::isDirectory($outputDir)) {
            File::makeDirectory($outputDir, 0755, true);
        }

        // 生成文件名
        $slug = strtolower($moduleName);
        $zipFileName = "{$slug}-{$version}.zip";
        $zipPath = "{$outputDir}/{$zipFileName}";

        // 如果文件已存在，询问是否覆盖
        if (File::exists($zipPath)) {
            if (!$this->confirm("文件 {$zipFileName} 已存在，是否覆盖？")) {
                $this->info('操作已取消');
                return self::SUCCESS;
            }
            File::delete($zipPath);
        }

        $this->info("正在打包模块: {$moduleName} v{$version}");

        // 创建 ZIP
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("无法创建 ZIP 文件");
            return self::FAILURE;
        }

        // 添加文件
        $files = File::allFiles($modulePath);
        $count = 0;

        foreach ($files as $file) {
            $relativePath = $moduleName . '/' . $file->getRelativePathname();
            
            // 跳过不需要打包的文件
            if ($this->shouldSkip($file->getRelativePathname())) {
                continue;
            }

            $zip->addFile($file->getRealPath(), $relativePath);
            $count++;
        }

        $zip->close();

        $size = $this->formatSize(File::size($zipPath));
        
        $this->info("打包完成!");
        $this->line("  文件: {$zipPath}");
        $this->line("  大小: {$size}");
        $this->line("  文件数: {$count}");

        return self::SUCCESS;
    }

    /**
     * 判断是否应该跳过文件
     */
    protected function shouldSkip(string $relativePath): bool
    {
        $skipPatterns = [
            '/^\.git/',
            '/^\.idea/',
            '/^\.vscode/',
            '/^node_modules/',
            '/^vendor/',
            '/\.DS_Store$/',
            '/Thumbs\.db$/',
        ];

        foreach ($skipPatterns as $pattern) {
            if (preg_match($pattern, $relativePath)) {
                return true;
            }
        }

        return false;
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
