<?php

namespace Modules\ModuleMarket\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Lartrix\Controllers\CrudController;
use Lartrix\Schema\Components\NaiveUI\{Input, Select, Button, Space, Popconfirm, Tag, Avatar, Ellipsis};
use Lartrix\Schema\Components\Business\CrudPage;
use Lartrix\Schema\Actions\{SetAction, CallAction, FetchAction};
use Modules\ModuleMarket\Models\MarketModule;
use Modules\ModuleMarket\Models\Category;

class ModuleController extends CrudController
{
    protected function getModelClass(): string
    {
        return MarketModule::class;
    }

    protected function getResourceName(): string
    {
        return '模块';
    }

    protected function getDefaultOrder(): array
    {
        return ['id' => 'desc'];
    }

    protected function getListWith(): array
    {
        return ['developer', 'category'];
    }

    protected function applySearch(Builder $query, Request $request): void
    {
        if ($request->filled('keyword')) {
            $keyword = $request->input('keyword');
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%")
                    ->orWhere('title', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->input('category_id'));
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
            ['label' => '待审核', 'value' => MarketModule::STATUS_PENDING],
            ['label' => '已发布', 'value' => MarketModule::STATUS_PUBLISHED],
            ['label' => '已下架', 'value' => MarketModule::STATUS_UNPUBLISHED],
        ];

        $categoryOptions = Category::all()->map(fn($c) => ['label' => $c->name, 'value' => $c->id])->toArray();

        $schema = CrudPage::make('模块管理')
            ->apiPrefix('/api/admin/modulemarket/modules')
            ->columns([
                ['key' => 'id', 'title' => 'ID', 'width' => 80],
                ['key' => 'icon', 'title' => '图标', 'width' => 80, 'slot' => [
                    Avatar::make()->props([
                        'src' => '{{ slotData.row.icon }}',
                        'size' => 40,
                    ]),
                ]],
                ['key' => 'title', 'title' => '标题', 'width' => 180],
                ['key' => 'name', 'title' => '模块名', 'width' => 120],
                ['key' => 'slug', 'title' => '标识', 'width' => 120],
                ['key' => 'category.name', 'title' => '分类', 'width' => 120, 'slot' => [
                    Tag::make()->props(['type' => 'info'])->children('{{ slotData.row.category?.name || "-" }}'),
                ]],
                ['key' => 'developer.name', 'title' => '开发者', 'width' => 120, 'slot' => [
                    Ellipsis::make()->props(['tooltip' => true])->children('{{ slotData.row.developer?.name || "-" }}'),
                ]],
                ['key' => 'price', 'title' => '价格', 'width' => 100, 'slot' => [
                    Tag::make()
                        ->props(['type' => '{{ slotData.row.price > 0 ? "warning" : "success" }}'])
                        ->children('{{ slotData.row.price > 0 ? "¥" + slotData.row.price : "免费" }}'),
                ]],
                ['key' => 'downloads_count', 'title' => '下载', 'width' => 80],
                ['key' => 'rating_avg', 'title' => '评分', 'width' => 80],
                ['key' => 'status', 'title' => '状态', 'width' => 100, 'slot' => [
                    Tag::make()
                        ->props([
                            'type' => '{{ slotData.row.status === 1 ? "success" : (slotData.row.status === 2 ? "error" : "warning") }}',
                        ])
                        ->children('{{ slotData.row.status === 1 ? "已发布" : (slotData.row.status === 2 ? "已下架" : "待审核") }}'),
                ]],
                ['key' => 'published_at', 'title' => '发布时间', 'width' => 180],
                ['key' => 'actions', 'title' => '操作', 'width' => 200, 'fixed' => 'right', 'slot' => [
                    Space::make()->children([
                        Button::make()->size('small')->type('success')
                            ->if('slotData.row.status !== 1')
                            ->on('click',
                                FetchAction::make('/api/admin/modulemarket/modules/{{ slotData.row.id }}')
                                    ->put()
                                    ->body(['action_type' => 'status', 'status' => MarketModule::STATUS_PUBLISHED])
                                    ->then([CallAction::make('$message.success', ['已发布']), CallAction::make('loadData')])
                            )
                            ->text('发布'),
                        Button::make()->size('small')->type('warning')
                            ->if('slotData.row.status === 1')
                            ->on('click',
                                FetchAction::make('/api/admin/modulemarket/modules/{{ slotData.row.id }}')
                                    ->put()
                                    ->body(['action_type' => 'status', 'status' => MarketModule::STATUS_UNPUBLISHED])
                                    ->then([CallAction::make('$message.success', ['已下架']), CallAction::make('loadData')])
                            )
                            ->text('下架'),
                        Popconfirm::make()->props(['positive-text' => '确定', 'negative-text' => '取消'])
                            ->on('positive-click',
                                FetchAction::make('/api/admin/modulemarket/modules/{{ slotData.row.id }}')
                                    ->delete()
                                    ->then([CallAction::make('$message.success', ['删除成功']), CallAction::make('loadData')])
                            )
                            ->children([
                                Button::make()->size('small')->type('error')->text('删除'),
                            ]),
                    ]),
                ]],
            ])
            ->scrollX(1600)
            ->search([
                ['关键词', 'keyword', Input::make()->props(['placeholder' => '名称/标识/标题', 'clearable' => true])],
                ['分类', 'category_id', Select::make()->props([
                    'placeholder' => '全部分类',
                    'clearable' => true,
                    'options' => $categoryOptions,
                ])],
                ['状态', 'status', Select::make()->props([
                    'placeholder' => '全部状态',
                    'clearable' => true,
                    'options' => $statusOptions,
                ])],
            ]);

        return success($schema->build());
    }
}
