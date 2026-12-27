<?php

namespace App\Domain\Listings\Enums;

enum ListingStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Sold = 'sold';
    case Expired = 'expired';
    case Deleted = 'deleted';

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Pending, self::Deleted],
            self::Pending => [self::Published, self::Rejected, self::Draft, self::Deleted],
            self::Published => [self::Pending, self::Suspended, self::Sold, self::Expired, self::Deleted],
            self::Rejected => [self::Pending, self::Deleted],
            self::Suspended => [self::Published, self::Rejected, self::Deleted],
            self::Sold => [self::Deleted],
            self::Expired => [self::Pending, self::Deleted],
            self::Deleted => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function label(): string
    {
        return (string) __('admin.statuses.'.$this->value);
    }

    public function isPubliclyVisible(): bool
    {
        return $this === self::Published;
    }

    public function isEditableByOwner(): bool
    {
        return in_array($this, [self::Draft, self::Rejected, self::Pending, self::Published], true);
    }

    public function allowsImageChanges(): bool
    {
        return in_array($this, [self::Draft, self::Rejected, self::Pending, self::Published], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
