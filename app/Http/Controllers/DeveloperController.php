<?php

namespace Modules\ModuleMarket\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\ModuleMarket\Models\Developer;

class DeveloperController extends BaseController
{
    /**
     * 开发者列表
     */
    public function index(Request $request)
    {
        $query = Developer::query()->approved()->with('user');

        if ($request->filled('keyword')) {
            $keyword = $request->input('keyword');
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%");
            });
        }

        $developers = $query->withCount('modules')
            ->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->success($developers);
    }

    /**
     * 开发者详情
     */
    public function show(string $slug)
    {
        $developer = Developer::where('slug', $slug)
            ->approved()
            ->with('user')
            ->withCount('modules')
            ->firstOrFail();

        return $this->success($developer);
    }

    /**
     * 申请成为开发者
     */
    public function apply(Request $request)
    {
        $user = $this->getUser($request);

        if (!$user) {
            return $this->error('请先登录', null, 401);
        }

        // 检查是否已申请
        $existing = Developer::where('user_id', $user->id)->first();

        if ($existing) {
            if ($existing->isApproved()) {
                return $this->error('您已是开发者');
            }
            return $this->error('您的申请正在审核中');
        }

        $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'required|string|max:50|unique:market_developers,slug|regex:/^[a-z0-9-]+$/',
            'email' => 'required|email',
            'website' => 'nullable|url',
            'description' => 'nullable|string|max:500',
            'logo' => 'nullable|string|max:255',
        ]);

        $needModeration = config('modulemarket.developer.moderation', true);

        $developer = Developer::create([
            'user_id' => $user->id,
            'name' => $request->input('name'),
            'slug' => $request->input('slug'),
            'email' => $request->input('email'),
            'website' => $request->input('website'),
            'description' => $request->input('description'),
            'logo' => $request->input('logo'),
            'status' => $needModeration ? Developer::STATUS_PENDING : Developer::STATUS_APPROVED,
            'verified_at' => $needModeration ? null : now(),
        ]);

        return $this->success($developer, $needModeration ? '申请已提交，等待审核' : '申请成功');
    }

    /**
     * 获取当前用户的开发者信息
     */
    public function me(Request $request)
    {
        $user = $this->getUser($request);

        if (!$user) {
            return $this->error('请先登录', null, 401);
        }

        $developer = Developer::where('user_id', $user->id)
            ->withCount('modules')
            ->first();

        if (!$developer) {
            return $this->error('您还不是开发者', null, 404);
        }

        return $this->success($developer);
    }

    /**
     * 更新开发者信息
     */
    public function update(Request $request)
    {
        $user = $this->getUser($request);

        if (!$user) {
            return $this->error('请先登录', null, 401);
        }

        $developer = Developer::where('user_id', $user->id)->first();

        if (!$developer) {
            return $this->error('您还不是开发者', null, 404);
        }

        $request->validate([
            'name' => 'sometimes|string|max:100',
            'email' => 'sometimes|email',
            'website' => 'nullable|url',
            'description' => 'nullable|string|max:500',
            'logo' => 'nullable|string|max:255',
        ]);

        $developer->update($request->only(['name', 'email', 'website', 'description', 'logo']));

        return $this->success($developer, '更新成功');
    }
}
