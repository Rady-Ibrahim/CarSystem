<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverStaleImportsCommand extends Command
{
    protected $signature = 'imports:recover-stale';

    protected $description = 'Mark stale catalog import jobs that never finished as failed';

    public function handle(): int
    {
        $minutes = max(1, (int) config('catalog.stale_minutes', 30));
        $threshold = now()->subMinutes($minutes);

        $recovered = DB::table('catalog_imports')
            ->where('status', 'processing')
            ->where(function ($query) use ($threshold): void {
                $query->where('started_at', '<', $threshold)
                    ->orWhere(function ($inner) use ($threshold): void {
                        $inner->whereNull('started_at')->where('created_at', '<', $threshold);
                    });
            })
            ->update([
                'status' => 'failed',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

        $this->info("Recovered stale imports: {$recovered}");

        return self::SUCCESS;
    }
}
