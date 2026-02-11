<?php

namespace Modules\ModuleMarket\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;

/**
 * 模块管理器
 * 统一管理本地模块的元数据、状态和操作
 */
class ModuleManager
{
    /**
     * 模块目录
     */
    protected string $modulesPath;

    /**
     * 缓存键
     */
    protected string $cacheKey = 'module_market:modules';

    /**
     * 缓存时间（分钟）
     */
    protected int $cacheTtl = 60;

    public function __construct()
    {
        $this->modulesPath = base_path('Modules');
    }

    /**
     * 获取所有模块
     */
    public function all(): Collection
    {
        return Cache::remember($this->cacheKey, $this->cacheTtl * 60, function () {
            return $this->scanModules();
        });
    }

    /**
     * 清除缓存
     */
    public function clearCache(): void
    {
        Cache::forget($this->cacheKey);
    }

    /**
     * 扫描所有模块
     */
    protected function scanModules(): Collection
    {
        $modules = collect();

        if (!File::isDirectory($this->modulesPath)) {
            return $modules;
        }

        $directories = File::directories($this->modulesPath);

        foreach ($directories as $directory) {
            $moduleJson = $directory . '/module.json';
            
            if (File::exists($moduleJson)) {
                $data = json_decode(File::get($moduleJson), true);
                
                if ($data) {
                    $data['path'] = $directory;
                    $data['basename'] = basename($directory);
                    $modules->push($this->normalizeModuleData($data));
                }
            }
        }

        return $modules->sortBy('priority');
    }

    /**
     * 标准化模块数据（填充默认值）
     */
    protected function normalizeModuleData(array $data): array
    {
        return array_merge([
            'name' => '',
            'alias' => '',
            'description' => '',
            'version' => '1.0.0',
            'type' => 'business',
            'priority' => 0,
            'source' => 'local',           // core | market | local
            'market_id' => null,
            'repository' => null,
            'installed' => null,
            'license' => [
                'type' => 'free',
                'key' => null,
                'domains' => null,
                'expires_at' => null,
            ],
            'requires' => [],
            'providers' => [],
        ], $data);
    }

    /**
     * 获取单个模块
     */
    public function get(string $name): ?array
    {
        return $this->all()->firstWhere('name', $name);
    }

    /**
     * 按来源筛选模块
     */
    public function getBySource(string $source): Collection
    {
        return $this->all()->where('source', $source);
    }

    /**
     * 获取核心模块
     */
    public function getCoreModules(): Collection
    {
        return $this->getBySource('core');
    }

    /**
     * 获取市场安装的模块
     */
    public function getMarketModules(): Collection
    {
        return $this->getBySource('market');
    }

    /**
     * 获取本地开发模块
     */
    public function getLocalModules(): Collection
    {
        return $this->getBySource('local');
    }

    /**
     * 检查模块是否存在
     */
    public function exists(string $name): bool
    {
        return $this->get($name) !== null;
    }

    /**
     * 检查模块是否为核心模块
     */
    public function isCore(string $name): bool
    {
        $module = $this->get($name);
        return $module && ($module['source'] ?? 'local') === 'core';
    }

    /**
     * 检查模块是否可卸载
     */
    public function canUninstall(string $name): bool
    {
        // 核心模块不可卸载
        if ($this->isCore($name)) {
            return false;
        }

        // 检查是否有其他模块依赖此模块
        $dependents = $this->getDependents($name);
        
        return $dependents->isEmpty();
    }

    /**
     * 获取依赖此模块的其他模块
     */
    public function getDependents(string $name): Collection
    {
        return $this->all()->filter(function ($module) use ($name) {
            $requires = $module['requires'] ?? [];
            
            // 支持两种格式：['Member', 'Commerce'] 或 {'modules': {'Member': '>=1.0'}}
            if (isset($requires['modules'])) {
                return array_key_exists($name, $requires['modules']);
            }
            
            return in_array($name, $requires);
        });
    }

    /**
     * 获取模块的依赖
     */
    public function getDependencies(string $name): array
    {
        $module = $this->get($name);
        
        if (!$module) {
            return [];
        }

        $requires = $module['requires'] ?? [];
        
        if (isset($requires['modules'])) {
            return array_keys($requires['modules']);
        }
        
        return $requires;
    }

    /**
     * 检查依赖是否满足
     */
    public function checkDependencies(string $name): array
    {
        $missing = [];
        $dependencies = $this->getDependencies($name);

        foreach ($dependencies as $dep) {
            if (!$this->exists($dep)) {
                $missing[] = $dep;
            }
        }

        return $missing;
    }

    /**
     * 读取模块的 module.json
     */
    public function readModuleJson(string $name): ?array
    {
        $path = $this->modulesPath . '/' . $name . '/module.json';
        
        if (!File::exists($path)) {
            return null;
        }

        return json_decode(File::get($path), true);
    }

    /**
     * 写入模块的 module.json
     */
    public function writeModuleJson(string $name, array $data): bool
    {
        $path = $this->modulesPath . '/' . $name . '/module.json';
        
        if (!File::isDirectory(dirname($path))) {
            return false;
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        
        $result = File::put($path, $json);
        
        // 清除缓存
        $this->clearCache();
        
        return $result !== false;
    }

    /**
     * 更新模块的 module.json 中的特定字段
     */
    public function updateModuleJson(string $name, array $updates): bool
    {
        $data = $this->readModuleJson($name);
        
        if (!$data) {
            return false;
        }

        $data = array_merge($data, $updates);
        
        return $this->writeModuleJson($name, $data);
    }

    /**
     * 设置模块的安装信息
     */
    public function setInstalled(string $name, string $version, string $by = 'market'): bool
    {
        return $this->updateModuleJson($name, [
            'source' => 'market',
            'installed' => [
                'at' => now()->toIso8601String(),
                'from_version' => null,
                'by' => $by,
            ],
            'version' => $version,
        ]);
    }

    /**
     * 设置模块的许可证信息
     */
    public function setLicense(string $name, array $license): bool
    {
        return $this->updateModuleJson($name, [
            'license' => $license,
        ]);
    }

    /**
     * 获取模块路径
     */
    public function getModulePath(string $name): string
    {
        return $this->modulesPath . '/' . $name;
    }

    /**
     * 获取模块目录
     */
    public function getModulesPath(): string
    {
        return $this->modulesPath;
    }
}
