<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $metadata
     */
    public function log(string $action, mixed $entity = null, array $before = [], array $after = [], array $metadata = [], ?Admin $admin = null): AdminAuditLog
    {
        $admin ??= Auth::guard('admin')->user();

        $entityType = null;
        $entityId = null;

        if (is_string($entity)) {
            $entityType = $entity;
        } elseif ($entity instanceof Model) {
            $entityType = class_basename($entity);
            $entityId = (string) ($entity->getAttribute('public_id') ?? $entity->getKey() ?? '');
        }

        return AdminAuditLog::query()->create([
            'admin_id' => $admin?->getKey(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $before === [] ? null : $before,
            'after' => $after === [] ? null : $after,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
