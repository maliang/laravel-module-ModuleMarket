<?php

namespace Modules\ModuleMarket\Http\Controllers;

use Illuminate\Http\Request;
use Modules\ModuleMarket\Models\Category;

class CategoryController extends BaseController
{
    /**
     * 分类列表
     */
    public function index(Request $request)
    {
        $query = Category::query();

        if ($request->boolean('tree')) {
            $categories = $query->root()
                ->with('children')
                ->orderBy('sort')
                ->get();
        } else {
            $categories = $query->orderBy('sort')->get();
        }

        return $this->success($categories);
    }

    /**
     * 分类详情
     */
    public function show(string $slug)
    {
        $category = Category::where('slug', $slug)->firstOrFail();

        return $this->success($category);
    }
}
