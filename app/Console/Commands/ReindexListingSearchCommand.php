<?php

namespace App\Console\Commands;

use App\Domain\Listings\Models\Listing;
use App\Domain\Search\SearchTextBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReindexListingSearchCommand extends Command
{
    protected $signature = 'listings:reindex-search {--chunk=500}';

    protected $description = 'Rebuild the normalized search_text column for all listings';

    public function handle(SearchTextBuilder $builder): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $processed = 0;
        $updated = 0;

        Listing::withTrashed()
            ->select('id')
            ->chunkById($chunk, function ($listings) use ($builder, &$processed, &$updated): void {
                foreach ($listings as $row) {
                    $listing = Listing::withTrashed()->find($row->id);

                    if ($listing === null) {
                        continue;
                    }

                    $processed++;
                    $searchText = $builder->build($listing);

                    if ($searchText === (string) $listing->search_text) {
                        continue;
                    }

                    DB::table('listings')->where('id', $listing->id)->update(['search_text' => $searchText]);
                    $updated++;
                }
            });

        $this->info("Processed listings: {$processed}; updated: {$updated}");

        return self::SUCCESS;
    }
}
