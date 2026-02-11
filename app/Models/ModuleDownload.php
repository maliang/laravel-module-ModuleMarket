<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleDownload extends Model
{
    protected $table = 'market_module_downloads';

    protected $fillable = [
        'module_id',
        'version_id',
        'user_id',
        'ip',
    ];

    /**
     * 关联模块
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(MarketModule::class, 'module_id');
    }

    /**
     * 关联版本
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ModuleVersion::class, 'version_id');
    }

    /**
     * 关联用户
     */
    public function user(): BelongsTo
    {
        $model = config('modulemarket.user.model', \Modules\Member\Models\Member::class);
        return $this->belongsTo($model, 'user_id');
    }
}
