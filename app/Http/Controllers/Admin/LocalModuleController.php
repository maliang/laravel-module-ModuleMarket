<?php

namespace Modules\ModuleMarket\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Lartrix\Schema\Components\NaiveUI\{Input, Select, Button, Space, Tag, Card, Descriptions, DescriptionsItem, Alert, Progress, Modal};
use Lartrix\Schema\Components\Business\CrudPage;
use Lartrix\Schema\Actions\{SetAction, CallAction, FetchAction};
use Modules\ModuleMarket\Services\ModuleManager;
use Modules\ModuleMarket\Services\LicenseService;
use Modules\ModuleMarket\Services\UpdateService;
use Modules\ModuleMarket\Services\SecurityScanner;

/**
 * 本地模块管理控制器
 * 管理已安装的模块、更新、许可证
 */
class LocalModuleController extends Controller
{
    protected ModuleManager $moduleManager;
    protected LicenseService $licenseService;
    protected UpdateService $updateService;
    protected SecurityScanner $securityScanner;

    public function __construct(
        ModuleManager $moduleManager,
        LicenseService $licenseService,
        UpdateService $updateService,
        SecurityScanner $securityScanner
    ) {
        $this->moduleManager = $moduleManager;
        $this->licenseService = $licenseService;
        $this->updateService = $updateService;
        $this->securityScanner = $securityScanner;
    }

    /**
     * 模块列表页面 Schema
     */
    public function listUi(): JsonResponse
    {
        $sourceOptions = [
            ['label' => '核心模块', 'value' => 'core'],
            ['label' => '市场模块', 'value' => 'market'],
            ['label' => '本地模块', 'value' => 'local'],
        ];

        $schema = CrudPage::make('已安装模块')
            ->apiPrefix('/api/admin/modulemarket/local')
            ->columns([
                ['key' => 'name', 'title' => '模块名', 'width' => 150],
                ['key' => 'description', 'title' => '描述', 'width' => 250],
                ['key' => 'version', 'title' => '版本', 'width' => 100],
                ['key' => 'source', 'title' => '来源', 'width' => 100, 'slot' => [
                    Tag::make()
                        ->props([
                            'type' => '{{ slotData.row.source === "core" ? "info" : (slotData.row.source === "market" ? "success" : "warning") }}',
                        ])
                        ->children('{{ slotData.row.source === "core" ? "核心" : (slotData.row.source === "market" ? "市场" : "本地") }}'),
                ]],
                ['key' => 'type', 'title' => '类型', 'width' => 100],
                ['key' => 'license_status', 'title' => '许可证', 'width' => 120, 'slot' => [
                    Tag::make()
                        ->props([
                            'type' => '{{ slotData.row.license_status === "valid" ? "success" : (slotData.row.license_status === "warning" ? "warning" : (slotData.row.license_status === "free" ? "default" : "error")) }}',
                        ])
                        ->children('{{ slotData.row.license_label }}'),
                ]],
                ['key' => 'has_update', 'title' => '更新', 'width' => 100, 'slot' => [
                    Tag::make()
                        ->if('slotData.row.has_update')
                        ->props(['type' => 'warning'])
                        ->children('有更新'),
                ]],
                ['key' => 'actions', 'title' => '操作', 'width' => 280, 'fixed' => 'right', 'slot' => [
                    Space::make()->children([
                        Button::make()->size('small')
                            ->on('click', [
                                SetAction::make('detailModule', '{{ slotData.row }}'),
                                SetAction::make('detailVisible', true),
                            ])
                            ->text('详情'),
                        Button::make()->size('small')->type('primary')
                            ->if('slotData.row.has_update')
                            ->on('click', [
                                SetAction::make('updateModule', '{{ slotData.row }}'),
                                SetAction::make('updateVisible', true),
                            ])
                            ->text('更新'),
                        Button::make()->size('small')->type('info')
                            ->if('slotData.row.source === "market" && slotData.row.license_type !== "free"')
                            ->on('click', [
                                SetAction::make('licenseModule', '{{ slotData.row }}'),
                                SetAction::make('licenseVisible', true),
                            ])
                            ->text('许可证'),
                        Button::make()->size('small')->type('warning')
                            ->on('click',
                                FetchAction::make('/api/admin/modulemarket/local/{{ slotData.row.name }}/scan')
                                    ->post()
                                    ->then([
                                        SetAction::make('scanResult', '{{ $response.data }}'),
                                        SetAction::make('scanVisible', true),
                                    ])
                            )
                            ->text('扫描'),
                    ]),
                ]],
            ])
            ->scrollX(1200)
            ->search([
                ['来源', 'source', Select::make()->props([
                    'placeholder' => '全部来源',
                    'clearable' => true,
                    'options' => $sourceOptions,
                ])],
                ['关键词', 'keyword', Input::make()->props(['placeholder' => '模块名/描述', 'clearable' => true])],
            ])
            ->toolbarLeft([
                Button::make()->type('primary')
                    ->on('click',
                        FetchAction::make('/api/admin/modulemarket/local/check-updates')
                            ->post()
                            ->then([
                                CallAction::make('$message.success', ['更新检查完成']),
                                CallAction::make('loadData'),
                            ])
                    )
                    ->text('检查更新'),
            ])
            ->data([
                'detailModule' => null,
                'detailVisible' => false,
                'updateModule' => null,
                'updateVisible' => false,
                'licenseModule' => null,
                'licenseVisible' => false,
                'licenseKey' => '',
                'scanResult' => null,
                'scanVisible' => false,
            ])
            ->methods([
                'handleUpdate' => [
                    FetchAction::make('/api/admin/modulemarket/local/{{ updateModule.name }}/update')
                        ->post()
                        ->then([
                            SetAction::make('updateVisible', false),
                            CallAction::make('$message.success', ['更新成功']),
                            CallAction::make('loadData'),
                        ])
                        ->catch([
                            CallAction::make('$message.error', ['{{ $error.message }}']),
                        ]),
                ],
                'handleActivateLicense' => [
                    FetchAction::make('/api/admin/modulemarket/local/{{ licenseModule.name }}/activate')
                        ->post()
                        ->body(['license_key' => '{{ licenseKey }}'])
                        ->then([
                            SetAction::make('licenseVisible', false),
                            SetAction::make('licenseKey', ''),
                            CallAction::make('$message.success', ['许可证激活成功']),
                            CallAction::make('loadData'),
                        ])
                        ->catch([
                            CallAction::make('$message.error', ['{{ $error.message }}']),
                        ]),
                ],
            ])
            ->modal('detail', '模块详情 - {{ detailModule?.name }}', $this->buildDetailContent())
            ->modal('update', '更新模块 - {{ updateModule?.name }}', $this->buildUpdateContent())
            ->modal('license', '许可证管理 - {{ licenseModule?.name }}', $this->buildLicenseContent())
            ->modal('scan', '安全扫描结果', $this->buildScanContent());

        return response()->json(['code' => 0, 'data' => $schema->build()]);
    }

    /**
     * 构建详情弹窗内容
     */
    protected function buildDetailContent(): array
    {
        return [
            Descriptions::make()->props(['column' => 2, 'bordered' => true])->children([
                DescriptionsItem::make()->props(['label' => '模块名'])->children('{{ detailModule?.name }}'),
                DescriptionsItem::make()->props(['label' => '版本'])->children('{{ detailModule?.version }}'),
                DescriptionsItem::make()->props(['label' => '来源'])->children('{{ detailModule?.source }}'),
                DescriptionsItem::make()->props(['label' => '类型'])->children('{{ detailModule?.type }}'),
                DescriptionsItem::make()->props(['label' => '描述', 'span' => 2])->children('{{ detailModule?.description }}'),
                DescriptionsItem::make()->props(['label' => '依赖模块', 'span' => 2])->children('{{ (detailModule?.requires || []).join(", ") || "无" }}'),
                DescriptionsItem::make()->props(['label' => '许可证类型'])->children('{{ detailModule?.license_type }}'),
                DescriptionsItem::make()->props(['label' => '许可证状态'])->children('{{ detailModule?.license_label }}'),
                DescriptionsItem::make()->props(['label' => '安装时间', 'span' => 2])->children('{{ detailModule?.installed_at || "-" }}'),
            ])->build(),
        ];
    }

    /**
     * 构建更新弹窗内容
     */
    protected function buildUpdateContent(): array
    {
        return [
            Alert::make()->props(['type' => 'info', 'title' => '更新信息'])->children([
                '当前版本: {{ updateModule?.version }}',
                '最新版本: {{ updateModule?.latest_version }}',
            ])->build(),
            Space::make()->props(['vertical' => true, 'style' => 'width: 100%; margin-top: 16px'])->children([
                Button::make()->type('primary')->props(['block' => true])
                    ->on('click', ['call' => 'handleUpdate'])
                    ->text('确认更新'),
            ])->build(),
        ];
    }

    /**
     * 构建许可证弹窗内容
     */
    protected function buildLicenseContent(): array
    {
        return [
            Descriptions::make()->props(['column' => 1, 'bordered' => true])->children([
                DescriptionsItem::make()->props(['label' => '许可证类型'])->children('{{ licenseModule?.license_type }}'),
                DescriptionsItem::make()->props(['label' => '当前状态'])->children('{{ licenseModule?.license_label }}'),
                DescriptionsItem::make()->props(['label' => '绑定域名'])->children('{{ licenseModule?.license_domains || "-" }}'),
                DescriptionsItem::make()->props(['label' => '过期时间'])->children('{{ licenseModule?.license_expires || "-" }}'),
            ])->build(),
            Space::make()->props(['vertical' => true, 'style' => 'width: 100%; margin-top: 16px'])->children([
                Input::make()->props([
                    'placeholder' => '输入许可证密钥',
                    'value' => '{{ licenseKey }}',
                ])->on('update:value', SetAction::make('licenseKey', '{{ $event }}')),
                Button::make()->type('primary')->props(['block' => true])
                    ->on('click', ['call' => 'handleActivateLicense'])
                    ->text('激活许可证'),
            ])->build(),
        ];
    }

    /**
     * 构建扫描结果弹窗内容
     */
    protected function buildScanContent(): array
    {
        return [
            Alert::make()
                ->props([
                    'type' => '{{ scanResult?.passed ? "success" : "error" }}',
                    'title' => '{{ scanResult?.passed ? "扫描通过" : "发现安全问题" }}',
                ])
                ->children('{{ scanResult?.message }}')
                ->build(),
        ];
    }

    /**
     * 获取已安装模块列表
     */
    public function index(Request $request): JsonResponse
    {
        $modules = $this->moduleManager->all();

        // 筛选
        if ($request->filled('source')) {
            $modules = $modules->where('source', $request->input('source'));
        }

        if ($request->filled('keyword')) {
            $keyword = strtolower($request->input('keyword'));
            $modules = $modules->filter(function ($module) use ($keyword) {
                return str_contains(strtolower($module['name']), $keyword)
                    || str_contains(strtolower($module['description'] ?? ''), $keyword);
            });
        }

        // 获取更新信息
        $cachedUpdates = collect($this->updateService->getCachedUpdates())->keyBy('name');

        // 添加许可证状态和更新状态
        $modules = $modules->map(function ($module) use ($cachedUpdates) {
            $licenseResult = $this->licenseService->verify($module['name']);
            $license = $module['license'] ?? [];
            $licenseType = $license['type'] ?? 'free';

            $module['license_type'] = $licenseType;
            $module['license_status'] = $licenseType === 'free' ? 'free' : ($licenseResult->isValid() ? ($licenseResult->hasWarning() ? 'warning' : 'valid') : 'invalid');
            $module['license_label'] = $this->getLicenseLabel($licenseType, $licenseResult);
            $module['license_domains'] = isset($license['domains']) ? implode(', ', array_filter((array)$license['domains'])) : null;
            $module['license_expires'] = $license['expires_at'] ?? null;
            $module['installed_at'] = $module['installed']['at'] ?? null;

            // 更新状态
            $updateInfo = $cachedUpdates->get($module['name']);
            $module['has_update'] = $updateInfo['has_update'] ?? false;
            $module['latest_version'] = $updateInfo['latest_version'] ?? $module['version'];

            // 依赖
            $requires = $module['requires'] ?? [];
            $module['requires'] = isset($requires['modules']) ? array_keys($requires['modules']) : $requires;

            return $module;
        });

        return response()->json([
            'code' => 0,
            'data' => [
                'items' => $modules->values()->toArray(),
                'total' => $modules->count(),
            ],
        ]);
    }

    /**
     * 获取许可证标签
     */
    protected function getLicenseLabel(string $type, $result): string
    {
        if ($type === 'free') {
            return '免费';
        }

        if (!$result->isValid()) {
            return '无效';
        }

        if ($result->hasWarning()) {
            return '即将过期';
        }

        return '已授权';
    }

    /**
     * 获取模块详情
     */
    public function show(string $name): JsonResponse
    {
        $module = $this->moduleManager->get($name);

        if (!$module) {
            return response()->json(['code' => 404, 'message' => '模块不存在'], 404);
        }

        $licenseResult = $this->licenseService->verify($name);

        return response()->json([
            'code' => 0,
            'data' => array_merge($module, [
                'license_status' => $licenseResult->toArray(),
                'dependencies' => $this->moduleManager->getDependencies($name),
                'dependents' => $this->moduleManager->getDependents($name)->pluck('name')->toArray(),
                'can_uninstall' => $this->moduleManager->canUninstall($name),
            ]),
        ]);
    }

    /**
     * 检查所有模块更新
     */
    public function checkUpdates(): JsonResponse
    {
        $updates = $this->updateService->checkAll();

        return response()->json([
            'code' => 0,
            'data' => $updates,
            'message' => count($updates) > 0 ? "发现 " . count($updates) . " 个模块可更新" : "所有模块都是最新版本",
        ]);
    }

    /**
     * 更新模块
     */
    public function update(string $name): JsonResponse
    {
        $result = $this->updateService->update($name);

        if ($result->isSuccess()) {
            return response()->json([
                'code' => 0,
                'message' => '更新成功',
                'data' => $result->getData(),
            ]);
        }

        return response()->json([
            'code' => 500,
            'message' => $result->getMessage(),
        ], 500);
    }

    /**
     * 激活许可证
     */
    public function activate(Request $request, string $name): JsonResponse
    {
        $licenseKey = $request->input('license_key');

        if (empty($licenseKey)) {
            return response()->json(['code' => 400, 'message' => '请输入许可证密钥'], 400);
        }

        $result = $this->licenseService->activate($name, $licenseKey);

        if ($result->isValid()) {
            return response()->json([
                'code' => 0,
                'message' => '许可证激活成功',
                'data' => $result->getData(),
            ]);
        }

        return response()->json([
            'code' => 500,
            'message' => $result->getMessage(),
        ], 500);
    }

    /**
     * 扫描模块
     */
    public function scan(string $name): JsonResponse
    {
        $module = $this->moduleManager->get($name);

        if (!$module) {
            return response()->json(['code' => 404, 'message' => '模块不存在'], 404);
        }

        $result = $this->securityScanner->scan($module['path']);

        return response()->json([
            'code' => 0,
            'data' => $result->toArray(),
        ]);
    }

    /**
     * 获取备份列表
     */
    public function backups(string $name): JsonResponse
    {
        $backups = $this->updateService->getBackups($name);

        return response()->json([
            'code' => 0,
            'data' => $backups,
        ]);
    }

    /**
     * 回滚模块
     */
    public function rollback(Request $request, string $name): JsonResponse
    {
        $backupPath = $request->input('backup_path');

        if (empty($backupPath)) {
            return response()->json(['code' => 400, 'message' => '请选择备份版本'], 400);
        }

        $result = $this->updateService->rollback($name, $backupPath);

        if ($result->isSuccess()) {
            return response()->json([
                'code' => 0,
                'message' => '回滚成功',
            ]);
        }

        return response()->json([
            'code' => 500,
            'message' => $result->getMessage(),
        ], 500);
    }
}
