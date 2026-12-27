<?php

namespace App\Domain\Admin\Models;

use App\Domain\Auth\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogImport extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';

    public const STATUS_FAILED = 'failed';

    protected $table = 'catalog_imports';

    protected $fillable = [
        'admin_id',
        'type',
        'original_filename',
        'disk',
        'path',
        'status',
        'total_rows',
        'created_rows',
        'updated_rows',
        'failed_rows',
        'error_file_path',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'admin_id' => 'integer',
            'total_rows' => 'integer',
            'created_rows' => 'integer',
            'updated_rows' => 'integer',
            'failed_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(CatalogImportError::class, 'import_id');
    }
}
