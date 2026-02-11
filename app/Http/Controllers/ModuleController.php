<?php

namespace Modules\ModuleMarket\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\ModuleMarket\Models\Developer;
use Modules\ModuleMarket\Models\MarketModule;
use Modules\ModuleMarket\Models\ModuleVersion;
use Modules\ModuleMarket\Models\ModuleDownload;
use Modules\ModuleMarket\Models\ModuleRating;

class ModuleController extends BaseController
{
    /**
     * 模块列表
     */
    public function index(Request $request)
    {
        $query = MarketModule::query()
            ->published()
            ->with(['developer', 'category', 'latestVersion']);

        // 分类筛选
        if ($request->filled('category')) {
            $query->whereHas('category', function ($q) use ($request) {
                $q->where('slug', $request->input('category'));
            });
        }

        // 开发者筛选
        if ($request->filled('developer')) {
            $query->whereHas('developer', function ($q) use ($request) {
                $q->where('slug', $request->input('developer'));
            });
        }

        // 标签筛选
        if ($request->filled('tag')) {
            $query->whereJsonContains('tags', $request->input('tag'));
        }

        // 关键词搜索
        if ($request->filled('keyword')) {
            $keyword = $request->input('keyword');
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('title', 'like', "%{$keyword}%")
                    ->orWhere('summary', 'like', "%{$keyword}%");
            });
        }

        // 价格筛选
        if ($request->filled('price_type')) {
            if ($request->input('price_type') === 'free') {
                $query->where('price', 0);
            } elseif ($request->input('price_type') === 'paid') {
                $query->where('price', '>', 0);
            }
        }

        // 排序
        $sortBy = $request->input('sort_by', 'downloads');
        $sortOrder = $request->input('sort_order', 'desc');

        switch ($sortBy) {
            case 'downloads':
                $query->orderBy('downloads_count', $sortOrder);
                break;
            case 'rating':
                $query->orderBy('rating_avg', $sortOrder);
                break;
            case 'newest':
                $query->orderBy('published_at', $sortOrder);
                break;
            case 'updated':
                $query->orderBy('updated_at', $sortOrder);
                break;
            default:
                $query->orderByDesc('downloads_count');
        }

        $modules = $query->paginate($request->input('per_page', 15));

        return $this->success($modules);
    }

    /**
     * 模块详情
     */
    public function show(string $slug)
    {
        $module = MarketModule::where('slug', $slug)
            ->published()
            ->with(['developer', 'category', 'latestVersion', 'versions' => function ($q) {
                $q->published()->orderByDesc('created_at');
            }])
            ->withCount(['ratings' => function ($q) {
                $q->approved();
            }])
            ->firstOrFail();

        return $this->success($module);
    }

    /**
     * 模块版本列表
     */
    public function versions(string $slug)
    {
        $module = MarketModule::where('slug', $slug)->published()->firstOrFail();

        $versions = $module->versions()
            ->published()
            ->orderByDesc('created_at')
            ->get();

        return $this->success($versions);
    }

    /**
     * 下载模块
     */
    public function download(Request $request, string $slug, ?string $version = null)
    {
        $module = MarketModule::where('slug', $slug)->published()->firstOrFail();

        // 获取版本
        if ($version) {
            $moduleVersion = $module->versions()
                ->where('version', $version)
                ->published()
                ->firstOrFail();
        } else {
            $moduleVersion = $module->latestVersion;

            if (!$moduleVersion) {
                return $this->error('暂无可用版本', null, 404);
            }
        }

        $user = $this->getUser($request);

        // 记录下载
        ModuleDownload::create([
            'module_id' => $module->id,
            'version_id' => $moduleVersion->id,
            'user_id' => $user?->id,
            'ip' => $request->ip(),
        ]);

        // 更新下载数
        $module->incrementDownloads();
        $moduleVersion->incrementDownloads();

        // 返回下载链接
        $disk = config('modulemarket.storage.disk', 'local');
        $url = Storage::disk($disk)->url($moduleVersion->file_path);

        return $this->success([
            'url' => $url,
            'version' => $moduleVersion->version,
            'file_size' => $moduleVersion->formatted_file_size,
        ]);
    }

    /**
     * 模块评分列表
     */
    public function ratings(Request $request, string $slug)
    {
        $module = MarketModule::where('slug', $slug)->published()->firstOrFail();

        $ratings = $module->ratings()
            ->approved()
            ->with('user')
            ->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->success($ratings);
    }

    /**
     * 提交评分
     */
    public function rate(Request $request, string $slug)
    {
        $user = $this->getUser($request);

        if (!$user) {
            return $this->error('请先登录', null, 401);
        }

        $module = MarketModule::where('slug', $slug)->published()->firstOrFail();

        // 检查是否已评分
        $existing = ModuleRating::where('module_id', $module->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            return $this->error('您已评价过此模块');
        }

        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:500',
        ]);

        $rating = ModuleRating::create([
            'module_id' => $module->id,
            'user_id' => $user->id,
            'rating' => $request->input('rating'),
            'review' => $request->input('review'),
            'status' => ModuleRating::STATUS_APPROVED,
        ]);

        // 更新模块评分统计
        $module->updateRatingStats();

        return $this->success($rating, '评价成功');
    }
}
