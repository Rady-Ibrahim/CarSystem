<?php

namespace App\Domain\Search;

use App\Domain\Listings\Models\Listing;

class SearchTextBuilder
{
    public function build(Listing $listing): string
    {
        $listing->load([
            'brand',
            'model',
            'color',
            'governorate',
            'area',
            'bodyType',
            'fuelType',
            'transmission',
            'condition',
        ]);

        $parts = [
            $listing->title,
            $listing->description,
            $listing->brand?->name_ar,
            $listing->brand?->name_en,
            ...($listing->brand?->aliases ?? []),
            $listing->model?->name_ar,
            $listing->model?->name_en,
            ...($listing->model?->aliases ?? []),
            $listing->year,
            $listing->color?->name_ar,
            $listing->governorate?->name_ar,
            $listing->area?->name_ar,
            $listing->bodyType?->name_ar,
            $listing->fuelType?->name_ar,
            $listing->transmission?->name_ar,
            $listing->condition?->name_ar,
        ];

        $parts = array_filter(array_map(
            static fn ($part) => is_scalar($part) ? trim((string) $part) : '',
            $parts,
        ), static fn (string $part) => $part !== '');

        return SearchTextNormalizer::normalize(implode(' ', $parts));
    }

    public function apply(Listing $listing): Listing
    {
        $listing->search_text = $this->build($listing);

        return $listing;
    }
}
