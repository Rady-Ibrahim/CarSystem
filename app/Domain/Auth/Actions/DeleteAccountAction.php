<?php

namespace App\Domain\Auth\Actions;

use App\Domain\Analytics\Models\AnalyticsEvent;
use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Auth\Events\AccountAnonymized;
use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\OtpService;
use App\Domain\Auth\Services\PhoneNormalizer;
use App\Domain\Engagement\Models\ContactEvent;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class DeleteAccountAction
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly ListingWorkflow $workflow,
    ) {
    }

    public function execute(User $user, string $code, ?string $ip = null): void
    {
        if (! is_string($user->phone) || $user->phone === '') {
            throw DomainException::unauthorized();
        }

        $phone = $user->phone;
        $result = $this->otp->verify($phone, $code, OtpPurpose::DeleteAccount, null, $ip);

        if ((int) $result['user']->id !== (int) $user->id) {
            throw new DomainException(ErrorCode::OTP_INVALID);
        }

        DB::transaction(function () use ($user, $phone): void {
            $locked = User::query()->withTrashed()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $listingIds = Listing::query()
                ->where('user_id', $locked->id)
                ->where('status', '!=', ListingStatus::Deleted->value)
                ->pluck('id');

            foreach ($listingIds as $listingId) {
                $this->workflow->transition(
                    (int) $listingId,
                    ListingStatus::Deleted,
                    ActorType::User,
                    (int) $locked->id,
                    'account_deleted',
                );
            }

            $locked->tokens()->delete();
            DeviceToken::query()->where('user_id', $locked->id)->delete();
            Favourite::query()->where('user_id', $locked->id)->delete();
            $locked->notifications()->delete();

            Report::query()->where('reporter_user_id', $locked->id)->update(['reporter_user_id' => null]);
            ContactEvent::query()->where('user_id', $locked->id)->update(['user_id' => null]);
            AnalyticsEvent::query()->where('user_id', $locked->id)->update(['user_id' => null]);
            OtpCode::query()->where('phone', $phone)->delete();

            $locked->forceFill([
                'name' => null,
                'avatar_path' => null,
                'phone' => null,
                'phone_hash' => PhoneNormalizer::hash($phone),
                'status' => UserStatus::Deleted,
                'push_enabled' => false,
                'phone_verified_at' => null,
                'anonymized_at' => now(),
                'deleted_at' => now(),
            ]);

            $locked->save();
        });

        DB::afterCommit(fn () => event(new AccountAnonymized((int) $user->id)));
    }
}
