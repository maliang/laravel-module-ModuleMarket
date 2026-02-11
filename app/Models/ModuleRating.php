<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleRating extends Model
{
    protected $table = 'market_module_ratings';

    protected $fillable = [
        'module_id',
        'user_id',
        'rating',
        'review',
        'status',
    ];

    protected $casts = [
        'rating' => 'integer',
        'status' => 'integer',
    ];

    const STATUS_PENDING = 0;
    const STATUS_APPROVED = 1;
    const STATUS_REJECTED = 2;

    /**
     * 关联模块
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(MarketModule::class, 'module_id');
    }

    /**
     * 关联用户
     */
    public function user(): BelongsTo
    {
        $model = config('modulemarket.user.model', \Modules\Member\Models\Member::class);
        return $this->belongsTo($model, 'user_id');
    }

    /**
     * 是否已通过
     */
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * 作用域：已通过
     */
    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }
}
