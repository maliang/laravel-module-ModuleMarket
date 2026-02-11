<?php

namespace Modules\ModuleMarket\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\ModuleMarket\Models\Developer;
use Modules\ModuleMarket\Models\MarketModule;
use Modules\ModuleMarket\Models\ModuleVersion;

class PublishController extends BaseController
{
    /**
     * 获取当前开发者
     */
    protected function getDeveloper(Request $request): ?Developer
    {
        $user = $this->getUser($request);

        if (!$user) {
            return null;
        }

        return Developer::where('user_id', $user->id)->approved()->first();
    }

    /**
     * 我的模块列表
     */
    public function myModules(Request $request)
    {
        $developer = $this->getDeveloper($request);

        if (!$developer) {
            return $this->error('请先成为开发者', null, 403);
        }

        $modules = $developer->modules()
            ->with(['category', 'latestVersion'])
            ->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->success($modules);
    }

    /**
     * 创建模块
     */
    public function store(Request $request)
    {
        $developer = $this->getDeveloper($request);

        if (!$developer) {
            return $this->error('请先成为开发者', null, 403);
        }

        $request->validate([
            'name' => 'required|string|max:100|regex:/^[a-z0-9-]+$/',
            'title' => 'required|string|max:200',
            'category_id' => 'nullable|exists:market_categories,id',
            'summary' => 'nullable|string|max:300',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'screenshots' => 'nullable|array',
            'tags' => 'nullable|array',
            'homepage' => 'nullable|url',
            'repository' => 'nullable|url',
            'documentation' => 'nullable|url',
            'license' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
        ]);

        // 生成唯一 slug
        $slug = $request->input('name');
        $originalSlug = $slug;
        $counter = 1;

        while (MarketModule::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter++;
        }

        $needModeration = config('modulemarket.module.moderation', true);

        $module = MarketModule::create([
            'developer_id' => $developer->id,
            'category_id' => $request->input('category_id'),
            'name' => $request->input('name'),
            'slug' => $slug,
            'title' => $request->input('title'),
            'summary' => $request->input('summary'),
            'description' => $request->input('description'),
            'icon' => $request->input('icon'),
            'screenshots' => $request->input('screenshots'),
            'tags' => $request->input('tags'),
            'homepage' => $request->input('homepage'),
            'repository' => $request->input('repository'),
            'documentation' => $request->input('documentation'),
            'license' => $request->input('license', 'MIT'),
            'price' => $request->input('price', 0),
            'status' => $needModeration ? MarketModule::STATUS_PENDING : MarketModule::STATUS_PUBLISHED,
            'published_at' => $needModeration ? null : now(),
        ]);

        return $this->success($module, '模块创建成功' . ($needModeration ? '，等待审核' : ''));
    }

    /**
     * 更新模块
     */
    public function update(Request $request, int $id)
    {
        $developer = $this->getDeveloper($request);

        if (!$developer) {
            return $this->error('请先成为开发者', null, 403);
        }

        $module = MarketModule::where('id', $id)
            ->where('developer_id', $developer->id)
            ->firstOrFail();

        $request->validate([
            'title' => 'sometimes|string|max:200',
            'category_id' => 'nullable|exists:market_categories,id',
            'summary' => 'nullable|string|max:300',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'screenshots' => 'nullable|array',
            'tags' => 'nullable|array',
            'homepage' => 'nullable|url',
            'repository' => 'nullable|url',
            'documentation' => 'nullable|url',
            'license' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
        ]);

        $module->update($request->only([
            'title', 'category_id', 'summary', 'description', 'icon',
            'screenshots', 'tags', 'homepage', 'repository', 'documentation',
            'license', 'price',
        ]));

        return $this->success($module, '更新成功');
    }

    /**
     * 上传版本
     */
    public function uploadVersion(Request $request, int $id)
    {
        $developer = $this->getDeveloper($request);

        if (!$developer) {
            return $this->error('请先成为开发者', null, 403);
        }

        $module = MarketModule::where('id', $id)
            ->where('developer_id', $developer->id)
            ->firstOrFail();

        $maxSize = config('modulemarket.module.max_size', 50);
        $allowedExtensions = config('modulemarket.module.allowed_extensions', ['zip']);

        $request->validate([
            'version' => 'required|string|max:20',
            'changelog' => 'nullable|string',
            'file' => 'required|file|max:' . ($maxSize * 1024) . '|mimes:' . implode(',', $allowedExtensions),
            'min_php_version' => 'nullable|string|max:10',
            'min_laravel_version' => 'nullable|string|max:10',
            'dependencies' => 'nullable|array',
        ]);

        // 检查版本是否已存在
        if ($module->versions()->where('version', $request->input('version'))->exists()) {
            return $this->error('该版本已存在');
        }

        // 上传文件
        $file = $request->file('file');
        $disk = config('modulemarket.storage.disk', 'local');
        $path = config('modulemarket.storage.path', 'modules');

        $fileName = $module->slug . '-' . $request->input('version') . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs($path . '/' . $module->slug, $fileName, $disk);

        $needModeration = config('modulemarket.module.moderation', true);

        $version = ModuleVersion::create([
            'module_id' => $module->id,
            'version' => $request->input('version'),
            'changelog' => $request->input('changelog'),
            'file_path' => $filePath,
            'file_size' => $file->getSize(),
            'file_hash' => hash_file('sha256', $file->getRealPath()),
            'min_php_version' => $request->input('min_php_version'),
            'min_laravel_version' => $request->input('min_laravel_version'),
            'dependencies' => $request->input('dependencies'),
            'status' => $needModeration ? ModuleVersion::STATUS_PENDING : ModuleVersion::STATUS_PUBLISHED,
        ]);

        return $this->success($version, '版本上传成功' . ($needModeration ? '，等待审核' : ''));
    }

    /**
     * 删除模块
     */
    public function destroy(Request $request, int $id)
    {
        $developer = $this->getDeveloper($request);

        if (!$developer) {
            return $this->error('请先成为开发者', null, 403);
        }

        $module = MarketModule::where('id', $id)
            ->where('developer_id', $developer->id)
            ->firstOrFail();

        // 删除文件
        $disk = config('modulemarket.storage.disk', 'local');
        foreach ($module->versions as $version) {
            Storage::disk($disk)->delete($version->file_path);
        }

        $module->versions()->delete();
        $module->delete();

        return $this->success('删除成功');
    }
}
