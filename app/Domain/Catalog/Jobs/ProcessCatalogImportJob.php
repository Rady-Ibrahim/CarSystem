<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Admin\Models\CatalogImport;
use App\Domain\Catalog\Services\CatalogImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessCatalogImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $importId) {}

    public function handle(CatalogImporter $importer): void
    {
        $import = CatalogImport::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        $importer->process($import);
    }
}
