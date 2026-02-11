<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'market_categories';

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'icon',
        'description',
        'sort',
        'modules_count',
    ];

    protected $casts = [
        'sort' => 'integer',
        'modules_count' => 'integer',
    ];

    /**
     * 父分类
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * 子分类
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort');
    }

    /**
     * 关联模块
     */
    public function modules(): HasMany
    {
        return $this->hasMany(MarketModule::class, 'category_id');
    }

    /**
     * 作用域：顶级分类
     */
    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    /**
     * 更新模块数量
     */
    public function updateModulesCount(): void
    {
        $this->update([
            'modules_count' => $this->modules()->published()->count(),
        ]);
    }
}
