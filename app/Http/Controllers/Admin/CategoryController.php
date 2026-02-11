<?php

namespace Modules\ModuleMarket\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Lartrix\Controllers\CrudController;
use Lartrix\Schema\Components\NaiveUI\{Input, Select, Button, Space, Popconfirm, InputNumber};
use Lartrix\Schema\Components\Business\{CrudPage, OptForm};
use Lartrix\Schema\Actions\{SetAction, CallAction, FetchAction};
use Modules\ModuleMarket\Models\Category;

class CategoryController extends CrudController
{
    protected function getModelClass(): string
    {
        return Category::class;
    }

    protected function getResourceName(): string
    {
        return '模块分类';
    }

    protected function getDefaultOrder(): array
    {
        return ['sort' => 'asc', 'id' => 'asc'];
    }

    protected function applySearch(Builder $query, Request $request): void
    {
        if ($request->filled('keyword')) {
            $keyword = $request->input('keyword');
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%");
            });
        }
    }

    protected function getStoreRules(): array
    {
        return [
            'parent_id' => 'nullable|integer|exists:market_categories,id',
            'name' => 'required|string|max:50',
            'slug' => 'required|string|max:50|unique:market_categories,slug',
            'icon' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'sort' => 'integer|min:0',
        ];
    }

    protected function getUpdateRules(int $id): array
    {
        return [
            'parent_id' => 'nullable|integer|exists:market_categories,id',
            'name' => 'required|string|max:50',
            'slug' => "required|string|max:50|unique:market_categories,slug,{$id}",
            'icon' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'sort' => 'integer|min:0',
        ];
    }

    protected function listUi(): array
    {
        $parentOptions = Category::root()->get()->map(fn($c) => ['label' => $c->name, 'value' => $c->id])->toArray();

        $form = OptForm::make('formData')
            ->labelWidth(80)
            ->fields([
                ['父分类', 'parent_id', Select::make()->props([
                    'placeholder' => '无（顶级分类）',
                    'clearable' => true,
                    'options' => $parentOptions,
                ]), null],
                ['名称', 'name', Input::make()->props(['placeholder' => '请输入分类名称'])],
                ['标识', 'slug', Input::make()->props(['placeholder' => '请输入唯一标识'])],
                ['图标', 'icon', Input::make()->props(['placeholder' => '请输入图标类名'])],
                ['描述', 'description', Input::make()->props(['type' => 'textarea', 'placeholder' => '请输入描述'])],
                ['排序', 'sort', InputNumber::make()->props(['min' => 0, 'placeholder' => '数字越小越靠前']), 0],
            ])
            ->buttons([
                Button::make()->on('click', SetAction::make('formVisible', false))->text('取消'),
                Button::make()->type('primary')->on('click', ['call' => 'handleSubmit'])->text('确定'),
            ]);

        $schema = CrudPage::make('模块分类管理')
            ->apiPrefix('/api/admin/modulemarket/categories')
            ->columns([
                ['key' => 'id', 'title' => 'ID', 'width' => 80],
                ['key' => 'name', 'title' => '名称', 'width' => 150],
                ['key' => 'slug', 'title' => '标识', 'width' => 150],
                ['key' => 'icon', 'title' => '图标', 'width' => 120],
                ['key' => 'modules_count', 'title' => '模块数', 'width' => 100],
                ['key' => 'sort', 'title' => '排序', 'width' => 80],
                ['key' => 'actions', 'title' => '操作', 'width' => 150, 'fixed' => 'right', 'slot' => [
                    Space::make()->children([
                        Button::make()->size('small')->on('click', [
                            SetAction::make('formData', '{{ slotData.row }}'),
                            SetAction::make('editingId', '{{ slotData.row.id }}'),
                            SetAction::make('formVisible', true),
                        ])->text('编辑'),
                        Popconfirm::make()->props(['positive-text' => '确定', 'negative-text' => '取消'])
                            ->on('positive-click',
                                FetchAction::make('/api/admin/modulemarket/categories/{{ slotData.row.id }}')
                                    ->delete()
                                    ->then([CallAction::make('$message.success', ['删除成功']), CallAction::make('loadData')])
                            )
                            ->children([
                                Button::make()->size('small')->type('error')->text('删除'),
                            ]),
                    ]),
                ]],
            ])
            ->scrollX(900)
            ->search([
                ['关键词', 'keyword', Input::make()->props(['placeholder' => '名称/标识', 'clearable' => true])],
            ])
            ->toolbarLeft([
                Button::make()->type('primary')->on('click', [
                    SetAction::make('formData', $form->getDefaultData()),
                    SetAction::make('editingId', null),
                    SetAction::make('formVisible', true),
                ])->text('新增分类'),
            ])
            ->data([
                'formData' => $form->getDefaultData(),
                'editingId' => null,
            ])
            ->methods([
                'handleSubmit' => [
                    ['if' => 'editingId', 'then' => [
                        FetchAction::make('/api/admin/modulemarket/categories/{{ editingId }}')
                            ->put()
                            ->body('{{ formData }}')
                            ->then([
                                CallAction::make('$message.success', ['更新成功']),
                                SetAction::make('formVisible', false),
                                CallAction::make('loadData'),
                            ]),
                    ], 'else' => [
                        FetchAction::make('/api/admin/modulemarket/categories')
                            ->post()
                            ->body('{{ formData }}')
                            ->then([
                                CallAction::make('$message.success', ['创建成功']),
                                SetAction::make('formVisible', false),
                                CallAction::make('loadData'),
                            ]),
                    ]],
                ],
            ])
            ->modal('form', '{{ editingId ? "编辑分类" : "新增分类" }}', $form);

        return success($schema->build());
    }
}
