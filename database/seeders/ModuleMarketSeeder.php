<?php

namespace Modules\ModuleMarket\Database\Seeders;

use Illuminate\Database\Seeder;
use Lartrix\Models\Menu;
use Lartrix\Models\Permission;
use Modules\ModuleMarket\Models\Category;

class ModuleMarketSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCategories();
        $this->seedPermissions();
        $this->seedMenus();
    }

    protected function seedCategories(): void
    {
        $categories = [
            ['name' => '后台管理', 'slug' => 'admin', 'icon' => 'mdi:view-dashboard', 'sort' => 1],
            ['name' => '用户系统', 'slug' => 'user', 'icon' => 'mdi:account-group', 'sort' => 2],
            ['name' => '内容管理', 'slug' => 'content', 'icon' => 'mdi:file-document', 'sort' => 3],
            ['name' => '电商支付', 'slug' => 'ecommerce', 'icon' => 'mdi:cart', 'sort' => 4],
            ['name' => '社交互动', 'slug' => 'social', 'icon' => 'mdi:forum', 'sort' => 5],
            ['name' => '工具扩展', 'slug' => 'tools', 'icon' => 'mdi:wrench', 'sort' => 6],
            ['name' => 'API 集成', 'slug' => 'api', 'icon' => 'mdi:api', 'sort' => 7],
            ['name' => '主题模板', 'slug' => 'theme', 'icon' => 'mdi:palette', 'sort' => 8],
            ['name' => '其他', 'slug' => 'other', 'icon' => 'mdi:dots-horizontal', 'sort' => 99],
        ];

        foreach ($categories as $category) {
            Category::firstOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }

    protected function seedPermissions(): void
    {
        $guard = config('lartrix.guard', 'admin');

        $permissions = [
            // 模块市场
            ['name' => 'modulemarket', 'title' => '模块市场', 'module' => 'modulemarket', 'sort' => 1],
            ['name' => 'modulemarket.browse', 'title' => '浏览市场', 'module' => 'modulemarket', 'parent' => 'modulemarket', 'sort' => 1],
            ['name' => 'modulemarket.install', 'title' => '安装模块', 'module' => 'modulemarket', 'parent' => 'modulemarket', 'sort' => 2],
            ['name' => 'modulemarket.uninstall', 'title' => '卸载模块', 'module' => 'modulemarket', 'parent' => 'modulemarket', 'sort' => 3],

            // 模块管理
            ['name' => 'modulemarket.module', 'title' => '模块管理', 'module' => 'modulemarket', 'sort' => 2],
            ['name' => 'modulemarket.module.list', 'title' => '模块列表', 'module' => 'modulemarket', 'parent' => 'modulemarket.module', 'sort' => 1],
            ['name' => 'modulemarket.module.create', 'title' => '创建模块', 'module' => 'modulemarket', 'parent' => 'modulemarket.module', 'sort' => 2],
            ['name' => 'modulemarket.module.update', 'title' => '编辑模块', 'module' => 'modulemarket', 'parent' => 'modulemarket.module', 'sort' => 3],
            ['name' => 'modulemarket.module.delete', 'title' => '删除模块', 'module' => 'modulemarket', 'parent' => 'modulemarket.module', 'sort' => 4],
            ['name' => 'modulemarket.module.audit', 'title' => '审核模块', 'module' => 'modulemarket', 'parent' => 'modulemarket.module', 'sort' => 5],

            // 分类管理
            ['name' => 'modulemarket.category', 'title' => '分类管理', 'module' => 'modulemarket', 'sort' => 3],
            ['name' => 'modulemarket.category.list', 'title' => '分类列表', 'module' => 'modulemarket', 'parent' => 'modulemarket.category', 'sort' => 1],
            ['name' => 'modulemarket.category.create', 'title' => '创建分类', 'module' => 'modulemarket', 'parent' => 'modulemarket.category', 'sort' => 2],
            ['name' => 'modulemarket.category.update', 'title' => '编辑分类', 'module' => 'modulemarket', 'parent' => 'modulemarket.category', 'sort' => 3],
            ['name' => 'modulemarket.category.delete', 'title' => '删除分类', 'module' => 'modulemarket', 'parent' => 'modulemarket.category', 'sort' => 4],

            // 开发者管理
            ['name' => 'modulemarket.developer', 'title' => '开发者管理', 'module' => 'modulemarket', 'sort' => 4],
            ['name' => 'modulemarket.developer.list', 'title' => '开发者列表', 'module' => 'modulemarket', 'parent' => 'modulemarket.developer', 'sort' => 1],
            ['name' => 'modulemarket.developer.audit', 'title' => '审核开发者', 'module' => 'modulemarket', 'parent' => 'modulemarket.developer', 'sort' => 2],
            ['name' => 'modulemarket.developer.update', 'title' => '编辑开发者', 'module' => 'modulemarket', 'parent' => 'modulemarket.developer', 'sort' => 3],
            ['name' => 'modulemarket.developer.delete', 'title' => '删除开发者', 'module' => 'modulemarket', 'parent' => 'modulemarket.developer', 'sort' => 4],
        ];

        $parentIds = [];

        foreach ($permissions as $permission) {
            $parentName = $permission['parent'] ?? null;
            unset($permission['parent']);

            $permission['guard_name'] = $guard;
            if ($parentName && isset($parentIds[$parentName])) {
                $permission['parent_id'] = $parentIds[$parentName];
            }

            $created = Permission::firstOrCreate(
                ['name' => $permission['name'], 'guard_name' => $guard],
                $permission
            );

            $parentIds[$permission['name']] = $created->id;
        }
    }

    protected function seedMenus(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $apiPrefix = '/' . ltrim(config('lartrix.api_prefix', 'api/admin'), '/');

        // 模块市场父菜单
        $marketMenu = Menu::firstOrCreate(
            ['name' => 'modulemarket', 'guard_name' => $guard],
            [
                'guard_name' => $guard,
                'parent_id' => null,
                'name' => 'modulemarket',
                'path' => '/modulemarket',
                'redirect' => '/modulemarket/browse',
                'title' => '模块市场',
                'icon' => 'mdi:store',
                'order' => 80,
                'component' => null,
                'permissions' => null,
                'keep_alive' => true,
                'use_json_renderer' => false,
                'schema_source' => null,
            ]
        );

        $menus = [
            ['name' => 'modulemarket.browse', 'path' => '/modulemarket/browse', 'title' => '浏览市场', 'icon' => 'mdi:shopping', 'order' => 1, 'schema_source' => $apiPrefix . '/modulemarket/schema/browse'],
            ['name' => 'modulemarket.module', 'path' => '/modulemarket/module', 'title' => '模块管理', 'icon' => 'mdi:puzzle', 'order' => 2, 'schema_source' => $apiPrefix . '/modulemarket/schema/module'],
            ['name' => 'modulemarket.category', 'path' => '/modulemarket/category', 'title' => '分类管理', 'icon' => 'mdi:folder', 'order' => 3, 'schema_source' => $apiPrefix . '/modulemarket/schema/category'],
            ['name' => 'modulemarket.developer', 'path' => '/modulemarket/developer', 'title' => '开发者管理', 'icon' => 'mdi:account-hard-hat', 'order' => 4, 'schema_source' => $apiPrefix . '/modulemarket/schema/developer'],
        ];

        foreach ($menus as $menu) {
            Menu::firstOrCreate(
                ['name' => $menu['name'], 'guard_name' => $guard],
                array_merge($menu, [
                    'guard_name' => $guard,
                    'parent_id' => $marketMenu->id,
                    'component' => null,
                    'permissions' => null,
                    'keep_alive' => true,
                    'use_json_renderer' => true,
                ])
            );
        }
    }
}
