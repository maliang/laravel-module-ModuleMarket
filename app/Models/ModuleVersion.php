<?php

namespace Modules\ModuleMarket\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModuleVersion extends Model
{
    protected $table = 'market_module_versions';

    protected $fillable = [
        'module_id',
        'version',
        'changelog',
        'file_path',
        'file_size',
        'file_hash',
        'min_php_version',
        'min_laravel_version',
        'dependencies',
        'status',
        'downloads_count',
    ];

    protected $casts = [
        'dependencies' => 'array',
        'file_size' => 'integer',
        'status' => 'integer',
        'downloads_count' => 'integer',
    ];

    const STATUS_PENDING = 0;
    const STATUS_PUBLISHED = 1;
    const STATUS_UNPUBLISHED = 2;

    /**
     * 关联模块
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(MarketModule::class, 'module_id');
    }

    /**
     * 关联下载记录
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(ModuleDownload::class, 'version_id');
    }

    /**
     * 是否已发布
     */
    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * 作用域：已发布
     */
    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * 增加下载数
     */
    public function incrementDownloads(): void
    {
        $this->increment('downloads_count');
    }

    /**
     * 获取格式化的文件大小
     */
    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = $this->file_size;

        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' B';
    }
}
