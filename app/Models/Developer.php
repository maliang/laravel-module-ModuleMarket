<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Developer extends Model
{
    protected $table = 'market_developers';

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'email',
        'website',
        'description',
        'logo',
        'status',
        'verified_at',
    ];

    protected $casts = [
        'status' => 'integer',
        'verified_at' => 'datetime',
    ];

    const STATUS_PENDING = 0;
    const STATUS_APPROVED = 1;
    const STATUS_REJECTED = 2;

    /**
     * 关联用户
     */
    public function user(): BelongsTo
    {
        $model = config('modulemarket.user.model', \Modules\Member\Models\Member::class);
        return $this->belongsTo($model, 'user_id');
    }

    /**
     * 关联模块
     */
    public function modules(): HasMany
    {
        return $this->hasMany(MarketModule::class, 'developer_id');
    }

    /**
     * 是否已通过审核
     */
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * 作用域：已通过审核
     */
    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }
}
