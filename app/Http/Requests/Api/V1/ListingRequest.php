<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Catalog\Models\CarModel;
use App\Domain\Geo\Models\Area;
use Illuminate\Foundation\Http\FormRequest;

class ListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('vin'))) {
            $this->merge(['vin' => strtoupper(trim((string) $this->input('vin')))]);
        }

        if (is_string($this->input('plate_number'))) {
            $this->merge(['plate_number' => trim((string) $this->input('plate_number'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'sometimes' : 'sometimes';

        return [
            'type' => ['sometimes', 'string', 'in:car'],
            'brand_id' => [$required, 'nullable', 'integer', 'exists:brands,id'],
            'model_id' => ['sometimes', 'nullable', 'integer', 'exists:car_models,id'],
            'governorate_id' => ['sometimes', 'nullable', 'integer', 'exists:governorates,id'],
            'area_id' => ['sometimes', 'nullable', 'integer', 'exists:areas,id'],
            'color_id' => ['sometimes', 'nullable', 'integer', 'exists:colors,id'],
            'body_type_id' => ['sometimes', 'nullable', 'integer', 'exists:body_types,id'],
            'fuel_type_id' => ['sometimes', 'nullable', 'integer', 'exists:fuel_types,id'],
            'transmission_id' => ['sometimes', 'nullable', 'integer', 'exists:transmissions,id'],
            'condition_id' => ['sometimes', 'nullable', 'integer', 'exists:listing_conditions,id'],
            'year' => ['sometimes', 'nullable', 'integer', 'between:'.(int) config('listings.year_min', 1980).','.(now()->year + (int) config('listings.year_max_offset', 1))],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:'.(float) config('listings.price_min', 1), 'max:'.(float) config('listings.price_max', 9999999999.99)],
            'mileage' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.(int) config('listings.mileage_max', 2000000)],
            'title' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('listings.title_max', 150)],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('listings.description_max', 5000)],
            'plate_number' => ['sometimes', 'nullable', 'string', 'max:15', 'regex:/^[\p{L}\p{N}\s\-]{1,15}$/u'],
            'vin' => ['sometimes', 'nullable', 'string', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $data = $validator->getData();

            $brandId = $data['brand_id'] ?? null;
            $modelId = $data['model_id'] ?? null;

            if ($brandId !== null && $modelId !== null) {
                $model = CarModel::query()->find($modelId);
                if (! $model || (int) $model->brand_id !== (int) $brandId) {
                    $validator->errors()->add('model_id', 'الموديل المختار لا يتبع الماركة.');
                }
            }

            $govId = $data['governorate_id'] ?? null;
            $areaId = $data['area_id'] ?? null;

            if ($govId !== null && $areaId !== null) {
                $area = Area::query()->find($areaId);
                if (! $area || (int) $area->governorate_id !== (int) $govId) {
                    $validator->errors()->add('area_id', 'المنطقة المختارة لا تتبع المحافظة.');
                }
            }
        });
    }
}
