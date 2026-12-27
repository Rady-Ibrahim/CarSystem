<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'digits:'.(int) config('otp.length', 6)],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'device' => ['sometimes', 'array'],
            'device.platform' => ['required_with:device', 'string', 'in:ios,android'],
            'device.token' => ['sometimes', 'nullable', 'string', 'max:255'],
            'device.app_version' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }
}
