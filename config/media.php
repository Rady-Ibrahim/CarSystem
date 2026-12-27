<?php

$mediaDisk = env('MEDIA_DISK', 'local');

return [
    'public_disk' => env('MEDIA_PUBLIC_DISK', $mediaDisk === 's3' ? 's3' : 'public'),
    'private_disk' => env('MEDIA_PRIVATE_DISK', $mediaDisk === 's3' ? 's3' : 'local'),

    'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],

    'max_mb' => (int) env('MEDIA_MAX_IMAGE_MB', 10),
    'max_dimension' => 8000,
    'max_pixels' => 40000000,

    'variants' => [
        'large' => ['max_side' => 1600, 'quality' => 80],
        'medium' => ['max_side' => 800, 'quality' => 78],
        'thumb' => ['max_side' => 320, 'quality' => 75],
    ],

    'tmp_prefix' => 'tmp/listings',
    'output_prefix' => 'listings',

    'orphan_retention_days' => 7,
    'processing_timeout_minutes' => 30,
];
