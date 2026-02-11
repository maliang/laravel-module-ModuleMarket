<?php

namespace Modules\ModuleMarket\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 许可证服务
 * 处理模块许可证的验证、域名检查、在线验证
 */
class LicenseService
{
    protected ModuleManager $moduleManager;

    /**
     * 验证结果缓存前缀
     */
    protected string $cachePrefix = 'module_license:';

    public function __construct(ModuleManager $moduleManager)
    {
        $this->moduleManager = $moduleManager;
    }

    /**
     * 验证模块许可证
     */
    public function verify(string $moduleName): LicenseResult
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            return new LicenseResult(false, '模块不存在');
        }

        $license = $module['license'] ?? [];
        $licenseType = $license['type'] ?? 'free';

        // 免费模块直接通过
        if ($licenseType === 'free') {
            return new LicenseResult(true, '免费模块');
        }

        // 开发环境跳过验证
        if ($this->shouldSkipInLocal()) {
            return new LicenseResult(true, '开发环境跳过验证');
        }

        // 检查许可证密钥
        if (empty($license['key'])) {
            return new LicenseResult(false, '缺少许可证密钥');
        }

        // 检查域名
        $domainResult = $this->verifyDomain($license);
        if (!$domainResult->isValid()) {
            return $domainResult;
        }

        // 检查有效期
        $expiryResult = $this->verifyExpiry($license);
        if (!$expiryResult->isValid()) {
            return $expiryResult;
        }

        // 在线验证（如果启用）
        if ($this->shouldVerifyOnline($moduleName)) {
            return $this->verifyOnline($moduleName, $license);
        }

        return new LicenseResult(true, '许可证有效');
    }

    /**
     * 检查是否应该跳过本地验证
     */
    protected function shouldSkipInLocal(): bool
    {
        return config('modulemarket.license.skip_in_local', true) 
            && app()->environment('local');
    }

    /**
     * 验证域名
     */
    protected function verifyDomain(array $license): LicenseResult
    {
        $domains = $license['domains'] ?? null;

        if (empty($domains)) {
            return new LicenseResult(true, '无域名限制');
        }

        $currentDomain = $this->getCurrentDomain();

        // 支持单域名字符串或多域名数组
        if (is_string($domains)) {
            $domains = ['production' => $domains];
        }

        $allowedDomains = array_values(array_filter($domains));

        // 检查当前域名是否在允许列表中
        foreach ($allowedDomains as $domain) {
            if ($this->matchDomain($currentDomain, $domain)) {
                return new LicenseResult(true, '域名验证通过');
            }
        }

        return new LicenseResult(
            false, 
            "域名不匹配：当前域名 {$currentDomain} 不在授权列表中",
            ['current_domain' => $currentDomain, 'allowed_domains' => $allowedDomains]
        );
    }

    /**
     * 获取当前域名
     */
    protected function getCurrentDomain(): string
    {
        return request()->getHost();
    }

    /**
     * 匹配域名（支持通配符）
     */
    protected function matchDomain(string $current, string $pattern): bool
    {
        // 精确匹配
        if ($current === $pattern) {
            return true;
        }

        // 通配符匹配（*.example.com）
        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 1); // .example.com
            return str_ends_with($current, $suffix);
        }

        return false;
    }

    /**
     * 验证有效期
     */
    protected function verifyExpiry(array $license): LicenseResult
    {
        $expiresAt = $license['expires_at'] ?? null;

        if (empty($expiresAt)) {
            return new LicenseResult(true, '永久授权');
        }

        $expiryDate = \Carbon\Carbon::parse($expiresAt);

        if ($expiryDate->isPast()) {
            return new LicenseResult(
                false, 
                "许可证已过期：{$expiresAt}",
                ['expires_at' => $expiresAt]
            );
        }

        // 提前 7 天警告
        if ($expiryDate->diffInDays(now()) <= 7) {
            return new LicenseResult(
                true, 
                "许可证即将过期：{$expiresAt}",
                ['expires_at' => $expiresAt, 'warning' => true]
            );
        }

        return new LicenseResult(true, '有效期验证通过');
    }

    /**
     * 检查是否需要在线验证
     */
    protected function shouldVerifyOnline(string $moduleName): bool
    {
        $interval = config('modulemarket.license.verify_interval', 24);

        if ($interval <= 0) {
            return false;
        }

        $cacheKey = $this->cachePrefix . $moduleName . ':last_verify';
        $lastVerify = Cache::get($cacheKey);

        if (!$lastVerify) {
            return true;
        }

        $hoursSinceLastVerify = now()->diffInHours(\Carbon\Carbon::parse($lastVerify));

        return $hoursSinceLastVerify >= $interval;
    }

    /**
     * 在线验证许可证
     */
    protected function verifyOnline(string $moduleName, array $license): LicenseResult
    {
        $verifyUrl = config('modulemarket.license.verify_url');

        if (empty($verifyUrl)) {
            return new LicenseResult(true, '未配置在线验证');
        }

        try {
            $response = Http::timeout(10)->post($verifyUrl, [
                'module' => $moduleName,
                'license_key' => $license['key'],
                'domain' => $this->getCurrentDomain(),
            ]);

            if ($response->successful()) {
                $data = $response->json();

                if ($data['valid'] ?? false) {
                    // 记录验证时间
                    $cacheKey = $this->cachePrefix . $moduleName . ':last_verify';
                    Cache::put($cacheKey, now()->toIso8601String(), 86400 * 7);

                    return new LicenseResult(true, '在线验证通过', $data);
                }

                return new LicenseResult(false, $data['message'] ?? '许可证无效', $data);
            }

            // 服务器错误时，允许继续使用（宽容模式）
            Log::warning("模块许可证在线验证失败: {$moduleName}", [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return new LicenseResult(true, '在线验证服务暂时不可用，跳过验证');

        } catch (\Exception $e) {
            Log::warning("模块许可证在线验证异常: {$moduleName}", [
                'error' => $e->getMessage(),
            ]);

            // 网络错误时，允许继续使用
            return new LicenseResult(true, '在线验证服务暂时不可用，跳过验证');
        }
    }

    /**
     * 激活许可证
     */
    public function activate(string $moduleName, string $licenseKey): LicenseResult
    {
        $activateUrl = config('modulemarket.api.base_url') . '/license/activate';

        try {
            $response = Http::timeout(30)->post($activateUrl, [
                'module' => $moduleName,
                'license_key' => $licenseKey,
                'domain' => $this->getCurrentDomain(),
            ]);

            if ($response->successful()) {
                $data = $response->json();

                if ($data['success'] ?? false) {
                    // 保存许可证信息到 module.json
                    $this->moduleManager->setLicense($moduleName, [
                        'type' => $data['license_type'] ?? 'commercial',
                        'key' => $licenseKey,
                        'domains' => [
                            'production' => $data['domain'] ?? $this->getCurrentDomain(),
                            'development' => $data['dev_domain'] ?? null,
                        ],
                        'expires_at' => $data['expires_at'] ?? null,
                        'features' => $data['features'] ?? ['all'],
                        'activated_at' => now()->toIso8601String(),
                    ]);

                    return new LicenseResult(true, '许可证激活成功', $data);
                }

                return new LicenseResult(false, $data['message'] ?? '激活失败', $data);
            }

            return new LicenseResult(false, '激活服务响应错误: ' . $response->status());

        } catch (\Exception $e) {
            return new LicenseResult(false, '激活服务连接失败: ' . $e->getMessage());
        }
    }

    /**
     * 检查模块功能是否可用
     */
    public function hasFeature(string $moduleName, string $feature): bool
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            return false;
        }

        $license = $module['license'] ?? [];
        $features = $license['features'] ?? ['all'];

        // 'all' 表示所有功能可用
        if (in_array('all', $features)) {
            return true;
        }

        return in_array($feature, $features);
    }

    /**
     * 获取许可证状态摘要
     */
    public function getStatus(string $moduleName): array
    {
        $module = $this->moduleManager->get($moduleName);

        if (!$module) {
            return [
                'valid' => false,
                'message' => '模块不存在',
            ];
        }

        $license = $module['license'] ?? [];
        $result = $this->verify($moduleName);

        return [
            'valid' => $result->isValid(),
            'message' => $result->getMessage(),
            'type' => $license['type'] ?? 'free',
            'expires_at' => $license['expires_at'] ?? null,
            'domains' => $license['domains'] ?? null,
            'data' => $result->getData(),
        ];
    }
}

/**
 * 许可证验证结果
 */
class LicenseResult
{
    protected bool $valid;
    protected string $message;
    protected array $data;

    public function __construct(bool $valid, string $message, array $data = [])
    {
        $this->valid = $valid;
        $this->message = $message;
        $this->data = $data;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function hasWarning(): bool
    {
        return $this->data['warning'] ?? false;
    }

    public function toArray(): array
    {
        return [
            'valid' => $this->valid,
            'message' => $this->message,
            'data' => $this->data,
        ];
    }
}
