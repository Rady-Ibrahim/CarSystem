<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admin\Services\FeatureFlagService;
use App\Domain\Admin\Services\SettingsService;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Geo\Services\GeoLookupService;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ConfigController extends Controller
{
    public function config(FeatureFlagService $features, SettingsService $settings): JsonResponse
    {
        $flags = $features->all();
        $flags['spare_parts_enabled'] = (bool) ($flags['spare_parts_enabled'] ?? false);

        $reasons = [];

        foreach ((array) config('listings.report_reasons', []) as $code => $label) {
            $reasons[] = ['code' => $code, 'label' => $label];
        }

        return ApiResponse::success([
            'feature_flags' => $flags,
            'limits' => $settings->publicLimits(),
            'report_reasons' => $reasons,
            'supported_mime' => (array) config('media.allowed_mimes', []),
            'support' => [
                'email' => (string) config('app.support_email', 'support@carsystem.app'),
                'whatsapp' => config('app.support_whatsapp'),
            ],
        ]);
    }

    public function governorates(Request $request, GeoLookupService $geo): JsonResponse|Response
    {
        return $this->cachedJson($request, $geo->governorates());
    }

    public function areas(Request $request, string $governorate, GeoLookupService $geo): JsonResponse|Response
    {
        $exists = Governorate::query()->whereKey((int) $governorate)->where('is_active', true)->exists();

        if (! $exists) {
            throw new DomainException(ErrorCode::NOT_FOUND);
        }

        return $this->cachedJson($request, $geo->areas((int) $governorate));
    }

    public function brands(Request $request, GeoLookupService $geo): JsonResponse|Response
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'popular' => ['sometimes', 'nullable', 'string', 'in:0,1'],
        ]);

        return $this->cachedJson(
            $request,
            $geo->brands($data['q'] ?? null, ($data['popular'] ?? '0') === '1'),
        );
    }

    public function models(Request $request, string $brand, GeoLookupService $geo): JsonResponse|Response
    {
        $data = $request->validate([
            'year' => ['sometimes', 'nullable', 'integer', 'between:1900,2100'],
        ]);

        $exists = Brand::query()->whereKey((int) $brand)->where('is_active', true)->exists();

        if (! $exists) {
            throw new DomainException(ErrorCode::NOT_FOUND);
        }

        return $this->cachedJson($request, $geo->models((int) $brand, isset($data['year']) ? (int) $data['year'] : null));
    }

    public function options(Request $request, GeoLookupService $geo): JsonResponse|Response
    {
        return $this->cachedJson($request, $geo->options());
    }

    private function cachedJson(Request $request, mixed $data): JsonResponse|Response
    {
        $payload = json_encode(['data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $etag = '"'.md5((string) $payload).'"';

        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=300, stale-while-revalidate=600',
        ];

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304, $headers);
        }

        return new JsonResponse(['data' => $data], 200, $headers);
    }
}
