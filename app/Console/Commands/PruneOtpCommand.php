<?php

namespace App\Console\Commands;

use App\Domain\Auth\Models\OtpCode;
use Illuminate\Console\Command;

class PruneOtpCommand extends Command
{
    protected $signature = 'otp:prune';

    protected $description = 'Delete expired and consumed OTP codes older than one day';

    public function handle(): int
    {
        $threshold = now()->subDay();

        $count = OtpCode::query()
            ->where(function ($query) use ($threshold): void {
                $query->where('expires_at', '<', $threshold)
                    ->orWhere(function ($inner) use ($threshold): void {
                        $inner->whereNotNull('consumed_at')->where('consumed_at', '<', $threshold);
                    });
            })
            ->delete();

        $this->info("Pruned OTP codes: {$count}");

        return self::SUCCESS;
    }
}
