<?php

namespace App\Http\Requests;

use App\Models\City;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('patch')
            ? 'sometimes'
            : 'required';

        $city = $this->route('city');

        $uniqueCode = Rule::unique('cities', 'code');

        if ($city instanceof City) {
            $uniqueCode->ignore($city->id);
        } elseif ($city !== null) {
            $uniqueCode->ignore($city);
        }

        return [
            'province_id' => [
                $required,
                'integer',
                Rule::exists('provinces', 'id')->whereNull('deleted_at'),
            ],
            'code' => [
                $required,
                'string',
                'max:10',
                $uniqueCode,
            ],
            'name' => [
                $required,
                'string',
                'max:100',
            ],
        ];
    }
}
