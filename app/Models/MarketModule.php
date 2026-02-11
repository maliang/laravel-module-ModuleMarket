<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Comment\Traits\HasComments;

class MarketModule extends Model
{
    use HasComments;

    protected $table = 'market_modules';

    protected $fillable = [
        'developer_id',
        'category_id',
        'name',
        'slug',
        'title',
        'summary',
        'description',
        'icon',
        'screenshots',
        'tags',
        'homepage',
        'repository',
        'documentation',
        'license',
        'price',
        'status',
        'downloads_count',
        'ratings_count',
        'rating_avg',
        'published_at',
    ];

    protected $casts = [
        'screenshots' => 'array',
        'tags' => 'array',
        'price' => 'decimal:2',
        'status' => 'integer',
        'downloads_count' => 'integer',
        'ratings_count' => 'integer',
        'rating_avg' => 'decimal:2',
        'published_at' => 'datetime',
    ];

    const STATUS_PENDING = 0;
    const STATUS_PUBLISHED = 1;
    const STATUS_UNPUBLISHED = 2;

    /**
     * 关联开发者
     */
    public function developer(): BelongsTo
    {
        return $this->belongsTo(Developer::class, 'developer_id');
    }

    /**
     * 关联分类
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * 关联版本
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ModuleVersion::class, 'module_id')->orderByDesc('created_at');
    }

    /**
     * 最新版本
     */
    public function latestVersion()
    {
        return $this->hasOne(ModuleVersion::class, 'module_id')
            ->published()
            ->orderByDesc('created_at');
    }

    /**
     * 关联下载记录
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(ModuleDownload::class, 'module_id');
    }

    /**
     * 关联评分
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ModuleRating::class, 'module_id');
    }

    /**
     * 是否已发布
     */
    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * 是否免费
     */
    public function isFree(): bool
    {
        return $this->price <= 0;
    }

    /**
     * 作用域：已发布
     */
    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * 作用域：待审核
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * 增加下载数
     */
    public function incrementDownloads(): void
    {
        $this->increment('downloads_count');
    }

    /**
     * 更新评分统计
     */
    public function updateRatingStats(): void
    {
        $ratings = $this->ratings()->where('status', 1);

        $this->update([
            'ratings_count' => $ratings->count(),
            'rating_avg' => $ratings->avg('rating') ?? 0,
        ]);
    }
}
