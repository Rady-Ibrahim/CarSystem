<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Actions\DeleteAccountAction;
use App\Domain\Auth\Actions\RequestDeleteAccountOtpAction;
use App\Domain\Auth\Actions\VerifyOtpAction;
use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Auth\Services\OtpService;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RequestOtpRequest;
use App\Http\Requests\Api\V1\Auth\VerifyOtpRequest;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function requestOtp(RequestOtpRequest $request, OtpService $otp): JsonResponse
    {
        $otp->request(
            (string) $request->validated('phone'),
            OtpPurpose::Login,
            $request->ip(),
        );

        return ApiResponse::message(
            ['sent' => true],
            __('api.messages.otp_requested'),
        );
    }

    public function verifyOtp(VerifyOtpRequest $request, VerifyOtpAction $action): JsonResponse
    {
        $result = $action->execute($request->validated(), $request->ip(), $request->userAgent());

        return ApiResponse::success([
            'token' => $result['token'],
            'token_expires_at' => ApiResponse::isoDate($result['token_expires_at']),
            'user' => UserResource::make($result['user'])->resolve(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(UserResource::make($user->loadCount(['listings', 'favourites']))->resolve());
    }

    public function updateMe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'push_enabled' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->fill($data);

        if ($user->isDirty()) {
            $user->save();
        }

        return ApiResponse::message(UserResource::make($user->fresh())->resolve(), __('api.messages.account_updated'));
    }

    public function logout(Request $request, AnalyticsRecorder $analytics): JsonResponse
    {
        $data = $request->validate([
            'device_token' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $current = $user->currentAccessToken();

        if ($current !== null && method_exists($current, 'delete')) {
            $current->delete();
        }

        if (! empty($data['device_token'])) {
            DeviceToken::query()
                ->where('user_id', $user->id)
                ->where('token', $data['device_token'])
                ->update(['is_active' => false]);
        }

        $analytics->record('user_logged_out', $user->id);

        return ApiResponse::message(null, __('api.messages.logged_out'));
    }

    public function requestDeleteOtp(Request $request, RequestDeleteAccountOtpAction $action): JsonResponse
    {
        $action->execute($request->user(), $request->ip());

        return ApiResponse::message(null, __('api.messages.account_delete_otp_sent'));
    }

    public function deleteAccount(Request $request, DeleteAccountAction $action): Response
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'digits:'.(int) config('otp.length', 6)],
        ]);

        $action->execute($request->user(), (string) $data['code'], $request->ip());

        return response()->noContent();
    }
}
