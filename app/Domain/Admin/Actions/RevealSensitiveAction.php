<?php

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Models\Admin;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;

class RevealSensitiveAction
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return array{phone: ?string, plate_number: ?string, vin: ?string}
     */
    public function execute(Listing $listing, Admin $admin, ?string $reason = null): array
    {
        if (! $admin->isSuperAdmin()) {
            throw DomainException::forbidden(ErrorCode::FORBIDDEN);
        }

        $owner = $listing->user()->withTrashed()->first();

        $this->audit->log(
            'listing.sensitive_revealed',
            $listing,
            [],
            [],
            array_filter([
                'reason' => $reason,
                'fields' => ['phone', 'plate_number', 'vin'],
            ]),
            $admin,
        );

        return [
            'phone' => $owner?->phone,
            'plate_number' => $listing->plate_number,
            'vin' => $listing->vin,
        ];
    }
}
