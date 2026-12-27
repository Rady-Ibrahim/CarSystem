<?php

return [
    'stale_minutes' => (int) env('CATALOG_IMPORT_STALE_MINUTES', 30),
    'max_file_mb' => (int) env('CATALOG_IMPORT_MAX_MB', 10),
    'max_rows' => (int) env('CATALOG_IMPORT_MAX_ROWS', 50000),
    'batch_size' => 500,
    'disk' => env('CATALOG_IMPORT_DISK', 'local'),
    'types' => ['governorates', 'areas', 'brands', 'models'],
];
