<?php

namespace Modules\ModuleMarket\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use ZipArchive;

/**
 * 更新服务
 * 处理模块的版本检测、下载、备份、回滚
 */
class UpdateService
{
    protected ModuleManager $moduleManager;

    /**
     * 缓存键
     */
    protected string $cacheKey = 'module_market:updates';

    public function __construct(ModuleManager $moduleManager)
    {
        $this->moduleManager = $moduleManager;
    }

    /**
     * 检查所有模块的更新
     */
    public function checkAll(): array
    {
        $modules = $this->moduleManager->getMarketModules();
        $updates = [];

        foreach ($modules as $module) {
            $update = $this->check($module['name']);
            if ($update && $update['has_update']) {
                $updates[] = $update;
            }
        }

        // 缓存更新信息
        Cache::put($this->cacheKey, $updates, 3600);

        return $updates;
    }

    /**
     * 检查单个模块的更新
     */
    public function check(string $moduleName): ?array
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module || ($module['source'] ?? 'local') !== 'market') {
            return null;
        }

        $marketId = $module['market_id'] ?? $moduleName;
        $currentVersion = $module['version'] ?? '0.0.0';

        try {
            $checkUrl = config('modulemarket.update.check_url');
            
            $response = Http::timeout(10)->get($checkUrl, [
                'module' => $marketId,
                'current_version' => $currentVersion,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'name' => $moduleName,
                    'market_id' => $marketId,
                    'current_version' => $currentVersion,
                    'latest_version' => $data['latest_version'] ?? $currentVersion,
                    'has_update' => version_compare($data['latest_version'] ?? $currentVersion, $currentVersion, '>'),
                    'changelog' => $data['changelog'] ?? null,
                    'download_url' => $data['download_url'] ?? null,
                    'requires' => $data['requires'] ?? [],
                    'checked_at' => now()->toIso8601String(),
                ];
            }

        } catch (\Exception $e) {
            Log::warning("检查模块更新失败: {$moduleName}", ['error' => $e->getMessage()]);
        }

        return [
            'name' => $moduleName,
            'market_id' => $marketId,
            'current_version' => $currentVersion,
            'latest_version' => $currentVersion,
            'has_update' => false,
            'error' => '无法连接更新服务器',
        ];
    }

    /**
     * 获取缓存的更新信息
     */
    public function getCachedUpdates(): array
    {
        return Cache::get($this->cacheKey, []);
    }

    /**
     * 更新模块
     */
    public function update(string $moduleName, ?string $downloadUrl = null): UpdateResult
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            return new UpdateResult(false, '模块不存在');
        }

        // 核心模块不能通过市场更新
        if (($module['source'] ?? 'local') === 'core') {
            return new UpdateResult(false, '核心模块不能通过市场更新');
        }

        // 获取下载地址
        if (!$downloadUrl) {
            $updateInfo = $this->check($moduleName);
            if (!$updateInfo || !$updateInfo['has_update']) {
                return new UpdateResult(false, '没有可用更新');
            }
            $downloadUrl = $updateInfo['download_url'] ?? null;
        }

        if (!$downloadUrl) {
            return new UpdateResult(false, '无法获取下载地址');
        }

        // 备份当前版本
        if (config('modulemarket.update.auto_backup', true)) {
            $backupResult = $this->backup($moduleName);
            if (!$backupResult->isSuccess()) {
                return new UpdateResult(false, '备份失败: ' . $backupResult->getMessage());
            }
        }

        // 下载新版本
        $downloadResult = $this->download($downloadUrl);
        if (!$downloadResult['success']) {
            return new UpdateResult(false, '下载失败: ' . $downloadResult['message']);
        }

        // 安装新版本
        $installResult = $this->install($moduleName, $downloadResult['path']);

        // 清理临时文件
        if (File::exists($downloadResult['path'])) {
            File::delete($downloadResult['path']);
        }

        if ($installResult->isSuccess()) {
            // 更新 module.json 中的安装信息
            $this->moduleManager->updateModuleJson($moduleName, [
                'installed' => [
                    'at' => now()->toIso8601String(),
                    'from_version' => $module['version'] ?? null,
                    'by' => 'market',
                ],
            ]);

            // 清除模块缓存
            $this->moduleManager->clearCache();
        }

        return $installResult;
    }

    /**
     * 下载模块包
     */
    protected function download(string $url): array
    {
        try {
            $response = Http::timeout(120)->get($url);

            if (!$response->successful()) {
                return ['success' => false, 'message' => 'HTTP 错误: ' . $response->status()];
            }

            // 保存到临时文件
            $tempPath = storage_path('app/temp/' . uniqid('module_') . '.zip');
            
            if (!File::isDirectory(dirname($tempPath))) {
                File::makeDirectory(dirname($tempPath), 0755, true);
            }

            File::put($tempPath, $response->body());

            return ['success' => true, 'path' => $tempPath];

        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * 安装模块包
     */
    protected function install(string $moduleName, string $zipPath): UpdateResult
    {
        if (!File::exists($zipPath)) {
            return new UpdateResult(false, '安装包不存在');
        }

        $modulePath = $this->moduleManager->getModulePath($moduleName);
        $tempExtractPath = storage_path('app/temp/' . uniqid('extract_'));

        try {
            // 解压到临时目录
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                return new UpdateResult(false, '无法打开安装包');
            }

            $zip->extractTo($tempExtractPath);
            $zip->close();

            // 查找模块目录（可能在子目录中）
            $sourceDir = $this->findModuleDir($tempExtractPath, $moduleName);
            if (!$sourceDir) {
                File::deleteDirectory($tempExtractPath);
                return new UpdateResult(false, '安装包结构无效');
            }

            // 删除旧模块（保留 module.json 中的 license 信息）
            $oldModuleJson = $this->moduleManager->readModuleJson($moduleName);
            
            if (File::isDirectory($modulePath)) {
                File::deleteDirectory($modulePath);
            }

            // 复制新模块
            File::copyDirectory($sourceDir, $modulePath);

            // 恢复许可证信息
            if ($oldModuleJson && isset($oldModuleJson['license'])) {
                $newModuleJson = $this->moduleManager->readModuleJson($moduleName);
                if ($newModuleJson) {
                    $newModuleJson['license'] = $oldModuleJson['license'];
                    $newModuleJson['source'] = 'market';
                    $this->moduleManager->writeModuleJson($moduleName, $newModuleJson);
                }
            }

            // 清理临时目录
            File::deleteDirectory($tempExtractPath);

            return new UpdateResult(true, '安装成功');

        } catch (\Exception $e) {
            // 清理临时目录
            if (File::isDirectory($tempExtractPath)) {
                File::deleteDirectory($tempExtractPath);
            }

            return new UpdateResult(false, '安装失败: ' . $e->getMessage());
        }
    }

    /**
     * 在解压目录中查找模块目录
     */
    protected function findModuleDir(string $extractPath, string $moduleName): ?string
    {
        // 直接在根目录
        if (File::exists($extractPath . '/module.json')) {
            return $extractPath;
        }

        // 在子目录中查找
        $directories = File::directories($extractPath);
        foreach ($directories as $dir) {
            if (File::exists($dir . '/module.json')) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * 备份模块
     */
    public function backup(string $moduleName): UpdateResult
    {
        $modulePath = $this->moduleManager->getModulePath($moduleName);

        if (!File::isDirectory($modulePath)) {
            return new UpdateResult(false, '模块目录不存在');
        }

        $module = $this->moduleManager->get($moduleName);
        $version = $module['version'] ?? 'unknown';
        $timestamp = now()->format('Ymd_His');

        $backupDir = storage_path(config('modulemarket.storage.backup_path', 'module-backups'));
        $backupPath = "{$backupDir}/{$moduleName}_{$version}_{$timestamp}.zip";

        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return new UpdateResult(false, '无法创建备份文件');
            }

            $this->addDirectoryToZip($zip, $modulePath, $moduleName);
            $zip->close();

            // 清理旧备份
            $this->cleanOldBackups($moduleName);

            return new UpdateResult(true, '备份成功', ['path' => $backupPath]);

        } catch (\Exception $e) {
            return new UpdateResult(false, '备份失败: ' . $e->getMessage());
        }
    }

    /**
     * 将目录添加到 ZIP
     */
    protected function addDirectoryToZip(ZipArchive $zip, string $path, string $prefix): void
    {
        $files = File::allFiles($path);

        foreach ($files as $file) {
            $relativePath = $prefix . '/' . $file->getRelativePathname();
            $zip->addFile($file->getRealPath(), $relativePath);
        }
    }

    /**
     * 清理旧备份
     */
    protected function cleanOldBackups(string $moduleName): void
    {
        $backupDir = storage_path(config('modulemarket.storage.backup_path', 'module-backups'));
        $keepCount = config('modulemarket.update.backup_count', 3);

        $pattern = "{$backupDir}/{$moduleName}_*.zip";
        $backups = glob($pattern);

        if (count($backups) > $keepCount) {
            // 按时间排序，删除最旧的
            usort($backups, function ($a, $b) {
                return filemtime($a) - filemtime($b);
            });

            $toDelete = array_slice($backups, 0, count($backups) - $keepCount);
            foreach ($toDelete as $file) {
                File::delete($file);
            }
        }
    }

    /**
     * 获取模块的备份列表
     */
    public function getBackups(string $moduleName): array
    {
        $backupDir = storage_path(config('modulemarket.storage.backup_path', 'module-backups'));
        $pattern = "{$backupDir}/{$moduleName}_*.zip";
        $backups = glob($pattern);

        $result = [];
        foreach ($backups as $backup) {
            $filename = basename($backup);
            preg_match('/^(.+)_(.+)_(\d{8}_\d{6})\.zip$/', $filename, $matches);

            $result[] = [
                'path' => $backup,
                'filename' => $filename,
                'version' => $matches[2] ?? 'unknown',
                'created_at' => $matches[3] ?? null,
                'size' => File::size($backup),
            ];
        }

        // 按时间倒序
        usort($result, function ($a, $b) {
            return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
        });

        return $result;
    }

    /**
     * 回滚到指定备份
     */
    public function rollback(string $moduleName, string $backupPath): UpdateResult
    {
        if (!File::exists($backupPath)) {
            return new UpdateResult(false, '备份文件不存在');
        }

        // 先备份当前版本
        $currentBackup = $this->backup($moduleName);
        if (!$currentBackup->isSuccess()) {
            return new UpdateResult(false, '无法备份当前版本: ' . $currentBackup->getMessage());
        }

        // 安装备份版本
        return $this->install($moduleName, $backupPath);
    }
}

/**
 * 更新结果
 */
class UpdateResult
{
    protected bool $success;
    protected string $message;
    protected array $data;

    public function __construct(bool $success, string $message, array $data = [])
    {
        $this->success = $success;
        $this->message = $message;
        $this->data = $data;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'message' => $this->message,
            'data' => $this->data,
        ];
    }
}
