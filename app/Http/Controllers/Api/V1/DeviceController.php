<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'string', 'in:ios,android'],
            'token' => ['required', 'string', 'max:255'],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();

        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $user->id,
                'platform' => $data['platform'],
                'app_version' => $data['app_version'] ?? null,
                'is_active' => true,
                'last_used_at' => now(),
            ],
        );

        return ApiResponse::success([
            'id' => $device->public_id,
            'platform' => $device->platform,
            'is_active' => (bool) $device->is_active,
        ], $device->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, string $device): Response
    {
        $user = $request->user();

        $model = DeviceToken::query()
            ->where('public_id', $device)
            ->where('user_id', $user->id)
            ->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::NOT_FOUND);
        }

        $model->delete();

        return response()->noContent();
    }
}
