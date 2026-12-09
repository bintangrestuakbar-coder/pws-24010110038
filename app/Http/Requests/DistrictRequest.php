<?php

namespace App\Http\Requests;

use App\Models\District;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DistrictRequest extends FormRequest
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

        $district = $this->route('district');

        $uniqueCode = Rule::unique('districts', 'code');

        if ($district instanceof District) {
            $uniqueCode->ignore($district->id);
        } elseif ($district !== null) {
            $uniqueCode->ignore($district);
        }

        return [
            'city_id' => [
                $required,
                'integer',
                Rule::exists('cities', 'id')->whereNull('deleted_at'),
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
