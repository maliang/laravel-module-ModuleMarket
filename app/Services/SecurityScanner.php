<?php

namespace Modules\ModuleMarket\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Collection;

/**
 * 安全扫描服务
 * 自动扫描模块代码中的安全风险
 */
class SecurityScanner
{
    /**
     * 危险函数列表
     */
    protected array $dangerousFunctions;

    /**
     * 危险模式列表
     */
    protected array $dangerousPatterns;

    public function __construct()
    {
        $this->dangerousFunctions = config('modulemarket.security.dangerous_functions', [
            'eval',
            'exec',
            'shell_exec',
            'system',
            'passthru',
            'popen',
            'proc_open',
            'pcntl_exec',
            'assert',
            'create_function',
        ]);

        $this->dangerousPatterns = config('modulemarket.security.dangerous_patterns', []);
    }

    /**
     * 扫描模块目录
     */
    public function scan(string $modulePath): ScanResult
    {
        if (!File::isDirectory($modulePath)) {
            return new ScanResult(false, '目录不存在', []);
        }

        $issues = collect();

        // 扫描 PHP 文件
        $phpFiles = File::allFiles($modulePath);

        foreach ($phpFiles as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $fileIssues = $this->scanFile($file->getRealPath());
            $issues = $issues->merge($fileIssues);
        }

        $passed = $issues->where('severity', 'critical')->isEmpty();

        return new ScanResult(
            $passed,
            $passed ? '安全扫描通过' : '发现安全问题',
            $issues->toArray()
        );
    }

    /**
     * 扫描单个文件
     */
    protected function scanFile(string $filePath): Collection
    {
        $issues = collect();
        $content = File::get($filePath);
        $lines = explode("\n", $content);
        $relativePath = $this->getRelativePath($filePath);

        foreach ($lines as $lineNumber => $line) {
            // 跳过注释行
            $trimmedLine = trim($line);
            if (str_starts_with($trimmedLine, '//') || str_starts_with($trimmedLine, '*') || str_starts_with($trimmedLine, '/*')) {
                continue;
            }

            // 检查危险函数
            foreach ($this->dangerousFunctions as $func) {
                if ($this->containsFunction($line, $func)) {
                    $issues->push([
                        'file' => $relativePath,
                        'line' => $lineNumber + 1,
                        'type' => 'dangerous_function',
                        'severity' => $this->getFunctionSeverity($func),
                        'message' => "发现危险函数: {$func}()",
                        'code' => trim($line),
                    ]);
                }
            }

            // 检查危险模式
            foreach ($this->dangerousPatterns as $pattern) {
                if (preg_match($pattern, $line)) {
                    $issues->push([
                        'file' => $relativePath,
                        'line' => $lineNumber + 1,
                        'type' => 'dangerous_pattern',
                        'severity' => 'critical',
                        'message' => '发现危险代码模式',
                        'code' => trim($line),
                    ]);
                }
            }
        }

        // 检查文件级别的问题
        $fileIssues = $this->scanFileLevel($filePath, $content);
        $issues = $issues->merge($fileIssues);

        return $issues;
    }

    /**
     * 检查是否包含函数调用
     */
    protected function containsFunction(string $line, string $func): bool
    {
        // 匹配函数调用，排除字符串中的内容
        $pattern = '/\b' . preg_quote($func, '/') . '\s*\(/i';
        
        // 简单检查：如果行中有该函数名后跟括号
        if (!preg_match($pattern, $line)) {
            return false;
        }

        // 排除在字符串中的情况（简单处理）
        // 移除字符串内容后再检查
        $lineWithoutStrings = preg_replace('/(["\'])(?:(?!\1|\\\\).|\\\\.)*\1/', '', $line);
        
        return preg_match($pattern, $lineWithoutStrings) === 1;
    }

    /**
     * 获取函数的严重程度
     */
    protected function getFunctionSeverity(string $func): string
    {
        $critical = ['eval', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'pcntl_exec'];
        $warning = ['assert', 'create_function', 'popen'];

        if (in_array($func, $critical)) {
            return 'critical';
        }

        if (in_array($func, $warning)) {
            return 'warning';
        }

        return 'info';
    }

    /**
     * 文件级别扫描
     */
    protected function scanFileLevel(string $filePath, string $content): Collection
    {
        $issues = collect();
        $relativePath = $this->getRelativePath($filePath);

        // 检查是否有 PHP 短标签
        if (preg_match('/<\?(?!php|=)/i', $content)) {
            $issues->push([
                'file' => $relativePath,
                'line' => null,
                'type' => 'short_open_tag',
                'severity' => 'warning',
                'message' => '使用了 PHP 短标签，可能导致兼容性问题',
                'code' => null,
            ]);
        }

        // 检查是否有硬编码的密钥/密码
        $sensitivePatterns = [
            '/password\s*=\s*["\'][^"\']+["\']/i' => '可能包含硬编码密码',
            '/api_key\s*=\s*["\'][^"\']+["\']/i' => '可能包含硬编码 API 密钥',
            '/secret\s*=\s*["\'][^"\']+["\']/i' => '可能包含硬编码密钥',
        ];

        foreach ($sensitivePatterns as $pattern => $message) {
            if (preg_match($pattern, $content, $matches)) {
                $issues->push([
                    'file' => $relativePath,
                    'line' => null,
                    'type' => 'hardcoded_secret',
                    'severity' => 'warning',
                    'message' => $message,
                    'code' => null,
                ]);
            }
        }

        // 检查 SQL 注入风险
        $sqlPatterns = [
            '/\$_(GET|POST|REQUEST)\s*\[.*\].*\.\s*["\'].*SELECT/i',
            '/\$_(GET|POST|REQUEST)\s*\[.*\].*\.\s*["\'].*INSERT/i',
            '/\$_(GET|POST|REQUEST)\s*\[.*\].*\.\s*["\'].*UPDATE/i',
            '/\$_(GET|POST|REQUEST)\s*\[.*\].*\.\s*["\'].*DELETE/i',
            '/DB::raw\s*\(\s*\$_(GET|POST|REQUEST)/i',
            '/whereRaw\s*\(\s*\$_(GET|POST|REQUEST)/i',
        ];

        foreach ($sqlPatterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $issues->push([
                    'file' => $relativePath,
                    'line' => null,
                    'type' => 'sql_injection',
                    'severity' => 'critical',
                    'message' => '可能存在 SQL 注入风险',
                    'code' => null,
                ]);
                break;
            }
        }

        // 检查文件包含风险
        $includePatterns = [
            '/include\s*\(\s*\$_(GET|POST|REQUEST)/i',
            '/require\s*\(\s*\$_(GET|POST|REQUEST)/i',
            '/include_once\s*\(\s*\$_(GET|POST|REQUEST)/i',
            '/require_once\s*\(\s*\$_(GET|POST|REQUEST)/i',
        ];

        foreach ($includePatterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $issues->push([
                    'file' => $relativePath,
                    'line' => null,
                    'type' => 'file_inclusion',
                    'severity' => 'critical',
                    'message' => '可能存在文件包含漏洞',
                    'code' => null,
                ]);
                break;
            }
        }

        return $issues;
    }

    /**
     * 获取相对路径
     */
    protected function getRelativePath(string $filePath): string
    {
        $basePath = base_path('Modules');
        
        if (str_starts_with($filePath, $basePath)) {
            return substr($filePath, strlen($basePath) + 1);
        }

        return $filePath;
    }

    /**
     * 扫描 ZIP 包
     */
    public function scanZip(string $zipPath): ScanResult
    {
        if (!File::exists($zipPath)) {
            return new ScanResult(false, 'ZIP 文件不存在', []);
        }

        $tempDir = storage_path('app/temp/' . uniqid('scan_'));

        try {
            // 解压到临时目录
            $zip = new \ZipArchive();
            if ($zip->open($zipPath) !== true) {
                return new ScanResult(false, '无法打开 ZIP 文件', []);
            }

            $zip->extractTo($tempDir);
            $zip->close();

            // 扫描解压后的目录
            $result = $this->scan($tempDir);

            // 清理临时目录
            File::deleteDirectory($tempDir);

            return $result;

        } catch (\Exception $e) {
            if (File::isDirectory($tempDir)) {
                File::deleteDirectory($tempDir);
            }

            return new ScanResult(false, '扫描失败: ' . $e->getMessage(), []);
        }
    }

    /**
     * 生成扫描报告
     */
    public function generateReport(ScanResult $result): string
    {
        $issues = collect($result->getIssues());

        $report = "# 安全扫描报告\n\n";
        $report .= "**扫描结果**: " . ($result->isPassed() ? '✅ 通过' : '❌ 未通过') . "\n";
        $report .= "**扫描时间**: " . now()->toDateTimeString() . "\n\n";

        if ($issues->isEmpty()) {
            $report .= "未发现安全问题。\n";
            return $report;
        }

        // 按严重程度分组
        $grouped = $issues->groupBy('severity');

        foreach (['critical', 'warning', 'info'] as $severity) {
            $severityIssues = $grouped->get($severity, collect());
            
            if ($severityIssues->isEmpty()) {
                continue;
            }

            $severityLabel = match ($severity) {
                'critical' => '🔴 严重',
                'warning' => '🟡 警告',
                'info' => '🔵 信息',
                default => $severity,
            };

            $report .= "## {$severityLabel} ({$severityIssues->count()})\n\n";

            foreach ($severityIssues as $issue) {
                $report .= "- **{$issue['file']}**";
                if ($issue['line']) {
                    $report .= " (行 {$issue['line']})";
                }
                $report .= "\n";
                $report .= "  {$issue['message']}\n";
                if ($issue['code']) {
                    $report .= "  ```php\n  {$issue['code']}\n  ```\n";
                }
                $report .= "\n";
            }
        }

        return $report;
    }
}

/**
 * 扫描结果
 */
class ScanResult
{
    protected bool $passed;
    protected string $message;
    protected array $issues;

    public function __construct(bool $passed, string $message, array $issues = [])
    {
        $this->passed = $passed;
        $this->message = $message;
        $this->issues = $issues;
    }

    public function isPassed(): bool
    {
        return $this->passed;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getIssues(): array
    {
        return $this->issues;
    }

    public function getCriticalCount(): int
    {
        return collect($this->issues)->where('severity', 'critical')->count();
    }

    public function getWarningCount(): int
    {
        return collect($this->issues)->where('severity', 'warning')->count();
    }

    public function toArray(): array
    {
        return [
            'passed' => $this->passed,
            'message' => $this->message,
            'issues' => $this->issues,
            'summary' => [
                'critical' => $this->getCriticalCount(),
                'warning' => $this->getWarningCount(),
                'total' => count($this->issues),
            ],
        ];
    }
}
