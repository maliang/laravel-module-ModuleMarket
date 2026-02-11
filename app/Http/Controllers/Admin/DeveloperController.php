<?php

namespace Modules\ModuleMarket\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Lartrix\Controllers\CrudController;
use Lartrix\Schema\Components\NaiveUI\{Input, Select, Button, Space, Popconfirm, Tag, Avatar};
use Lartrix\Schema\Components\Business\CrudPage;
use Lartrix\Schema\Actions\{SetAction, CallAction, FetchAction};
use Modules\ModuleMarket\Models\Developer;

class DeveloperController extends CrudController
{
    protected function getModelClass(): string
    {
        return Developer::class;
    }

    protected function getResourceName(): string
    {
        return '开发者';
    }

    protected function getDefaultOrder(): array
    {
        return ['id' => 'desc'];
    }

    protected function getListWith(): array
    {
        return ['user'];
    }

    protected function applySearch(Builder $query, Request $request): void
    {
        if ($request->filled('keyword')) {
            $keyword = $request->input('keyword');
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
    }

    protected function getUpdateRules(int $id): array
    {
        return [
            'status' => 'required|integer|in:0,1,2',
        ];
    }

    protected function listUi(): array
    {
        $statusOptions = [
            ['label' => '待审核', 'value' => Developer::STATUS_PENDING],
            ['label' => '已通过', 'value' => Developer::STATUS_APPROVED],
            ['label' => '已拒绝', 'value' => Developer::STATUS_REJECTED],
        ];

        $schema = CrudPage::make('开发者管理')
            ->apiPrefix('/api/admin/modulemarket/developers')
            ->columns([
                ['key' => 'id', 'title' => 'ID', 'width' => 80],
                ['key' => 'logo', 'title' => 'Logo', 'width' => 80, 'slot' => [
                    Avatar::make()->props([
                        'src' => '{{ slotData.row.logo }}',
                        'size' => 40,
                    ]),
                ]],
                ['key' => 'name', 'title' => '名称', 'width' => 150],
                ['key' => 'slug', 'title' => '标识', 'width' => 120],
                ['key' => 'email', 'title' => '邮箱', 'width' => 180],
                ['key' => 'website', 'title' => '网站', 'width' => 180],
                ['key' => 'user.nickname', 'title' => '关联用户', 'width' => 120, 'slot' => [
                    Tag::make()->props(['type' => 'info'])->children('{{ slotData.row.user?.nickname || slotData.row.user?.username || "-" }}'),
                ]],
                ['key' => 'status', 'title' => '状态', 'width' => 100, 'slot' => [
                    Tag::make()
                        ->props([
                            'type' => '{{ slotData.row.status === 1 ? "success" : (slotData.row.status === 2 ? "error" : "warning") }}',
                        ])
                        ->children('{{ slotData.row.status === 1 ? "已通过" : (slotData.row.status === 2 ? "已拒绝" : "待审核") }}'),
                ]],
                ['key' => 'verified_at', 'title' => '认证时间', 'width' => 180],
                ['key' => 'created_at', 'title' => '申请时间', 'width' => 180],
                ['key' => 'actions', 'title' => '操作', 'width' => 200, 'fixed' => 'right', 'slot' => [
                    Space::make()->children([
                        Button::make()->size('small')->type('success')
                            ->if('slotData.row.status !== 1')
                            ->on('click',
                                FetchAction::make('/api/admin/modulemarket/developers/{{ slotData.row.id }}')
                                    ->put()
                                    ->body(['action_type' => 'status', 'status' => Developer::STATUS_APPROVED])
                                    ->then([CallAction::make('$message.success', ['已通过']), CallAction::make('loadData')])
                            )
                            ->text('通过'),
                        Button::make()->size('small')->type('warning')
                            ->if('slotData.row.status !== 2')
                            ->on('click',
                                FetchAction::make('/api/admin/modulemarket/developers/{{ slotData.row.id }}')
                                    ->put()
                                    ->body(['action_type' => 'status', 'status' => Developer::STATUS_REJECTED])
                                    ->then([CallAction::make('$message.success', ['已拒绝']), CallAction::make('loadData')])
                            )
                            ->text('拒绝'),
                        Popconfirm::make()->props(['positive-text' => '确定', 'negative-text' => '取消'])
                            ->on('positive-click',
                                FetchAction::make('/api/admin/modulemarket/developers/{{ slotData.row.id }}')
                                    ->delete()
                                    ->then([CallAction::make('$message.success', ['删除成功']), CallAction::make('loadData')])
                            )
                            ->children([
                                Button::make()->size('small')->type('error')->text('删除'),
                            ]),
                    ]),
                ]],
            ])
            ->scrollX(1500)
            ->search([
                ['关键词', 'keyword', Input::make()->props(['placeholder' => '名称/标识/邮箱', 'clearable' => true])],
                ['状态', 'status', Select::make()->props([
                    'placeholder' => '全部状态',
                    'clearable' => true,
                    'options' => $statusOptions,
                ])],
            ]);

        return success($schema->build());
    }
}
