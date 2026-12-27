<?php

namespace App\Console\Commands;

use App\Domain\Listings\Models\Listing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecountListingCountersCommand extends Command
{
    protected $signature = 'listings:recount-counters {--fix : Persist corrected counters}';

    protected $description = 'Compare stored favourites/reports counters against actual rows';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');
        $mismatches = 0;
        $fixed = 0;

        Listing::withTrashed()
            ->withCount([
                'favourites as favourites_actual_count',
                'reports as open_reports_count' => fn ($query) => $query->where('status', 'open'),
            ])
            ->lazyById(500)
            ->each(function (Listing $listing) use ($fix, &$mismatches, &$fixed): void {
                $favourites = (int) $listing->favourites_count;
                $actualFavourites = (int) $listing->favourites_actual_count;
                $reports = (int) $listing->reports_count;
                $actualReports = (int) $listing->open_reports_count;

                if ($favourites === $actualFavourites && $reports === $actualReports) {
                    return;
                }

                $mismatches++;

                if ($fix) {
                    DB::table('listings')->where('id', $listing->id)->update([
                        'favourites_count' => $actualFavourites,
                        'reports_count' => $actualReports,
                    ]);
                    $fixed++;
                }
            });

        $this->info("Mismatches: {$mismatches}; fixed: {$fixed}");

        return self::SUCCESS;
    }
}
