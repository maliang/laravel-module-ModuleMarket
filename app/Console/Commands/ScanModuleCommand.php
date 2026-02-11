<?php

namespace Modules\ModuleMarket\Console\Commands;

use Illuminate\Console\Command;
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\SecurityScanner;

/**
 * 扫描模块安全命令
 */
class ScanModuleCommand extends Command
{
    protected $signature = 'module:scan 
                            {name : 模块名称或 ZIP 包路径}
                            {--report : 生成详细报告}';

    protected $description = '扫描模块的安全问题';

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
        $name = $this->argument('name');

        // 判断是模块名还是文件路径
        if (str_ends_with($name, '.zip') && file_exists($name)) {
            $this->info("正在扫描 ZIP 包: {$name}");
            $result = $this->securityScanner->scanZip($name);
        } else {
            $module = $this->moduleManager->get($name);
            
            if (!$module) {
                $this->error("模块不存在: {$name}");
                return self::FAILURE;
            }

            $this->info("正在扫描模块: {$name}");
            $result = $this->securityScanner->scan($module['path']);
        }

        $this->line("");

        if ($result->isPassed()) {
            $this->info("✓ 安全扫描通过");
        } else {
            $this->error("✗ 安全扫描未通过");
        }

        $this->line("");
        $this->line("扫描结果:");
        $this->line("  严重问题: {$result->getCriticalCount()}");
        $this->line("  警告: {$result->getWarningCount()}");
        $this->line("  总计: " . count($result->getIssues()));

        $issues = $result->getIssues();

        if (!empty($issues)) {
            $this->line("");
            $this->line("问题详情:");
            $this->line("");

            foreach ($issues as $issue) {
                $severity = match ($issue['severity']) {
                    'critical' => '<fg=red>[严重]</>',
                    'warning' => '<fg=yellow>[警告]</>',
                    default => '<fg=blue>[信息]</>',
                };

                $location = $issue['file'];
                if ($issue['line']) {
                    $location .= ":{$issue['line']}";
                }

                $this->line("  {$severity} {$location}");
                $this->line("    {$issue['message']}");
                
                if ($issue['code']) {
                    $this->line("    <fg=gray>{$issue['code']}</>");
                }
                
                $this->line("");
            }
        }

        // 生成报告
        if ($this->option('report')) {
            $report = $this->securityScanner->generateReport($result);
            $reportPath = storage_path('app/security-reports/' . $name . '-' . date('Ymd_His') . '.md');
            
            if (!is_dir(dirname($reportPath))) {
                mkdir(dirname($reportPath), 0755, true);
            }
            
            file_put_contents($reportPath, $report);
            
            $this->line("");
            $this->info("报告已保存: {$reportPath}");
        }

        return $result->isPassed() ? self::SUCCESS : self::FAILURE;
    }
}
