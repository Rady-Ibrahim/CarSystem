<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unread' => ['sometimes', 'nullable', 'string', 'in:0,1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $request->user()->notifications()->orderByDesc('created_at');

        if (($data['unread'] ?? '0') === '1') {
            $query->whereNull('read_at');
        }

        $paginator = $query->paginate((int) ($data['per_page'] ?? 20))->withQueryString();

        return ApiResponse::paginated($paginator, NotificationResource::class);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->first();

        if ($item === null) {
            throw new DomainException(ErrorCode::NOT_FOUND);
        }

        if ($item->read_at === null) {
            $item->markAsRead();
        }

        return ApiResponse::success([
            'id' => $item->id,
            'read_at' => ApiResponse::isoDate($item->read_at ?? now()),
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = $request->user()->unreadNotifications()->count();

        if ($count > 0) {
            $request->user()->unreadNotifications->markAsRead();
        }

        return ApiResponse::success(['updated' => $count]);
    }
}
