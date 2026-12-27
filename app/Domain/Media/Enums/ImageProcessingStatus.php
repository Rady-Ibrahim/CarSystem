<?php

namespace App\Domain\Media\Enums;

enum ImageProcessingStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
