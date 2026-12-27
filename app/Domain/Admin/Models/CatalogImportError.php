<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogImportError extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'catalog_import_errors';

    protected $fillable = [
        'import_id',
        'row_number',
        'column_name',
        'error_code',
        'message',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'import_id' => 'integer',
            'row_number' => 'integer',
            'raw_data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(CatalogImport::class, 'import_id');
    }
}
