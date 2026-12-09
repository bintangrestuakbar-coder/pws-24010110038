<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProvinceRequest extends FormRequest
{
    /**
     * Menentukan apakah request diizinkan.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan validasi data provinsi.
     */
    public function rules(): array
    {
        $wajib = $this->isMethod('patch')
            ? 'sometimes'
            : 'required';

        $province = $this->route('province');

        $unique = Rule::unique('provinces', 'code');

        if ($province) {
            $unique->ignore($province->id);
        }

        return [
            'code' => [
                $wajib,
                'string',
                'max:10',
                $unique,
            ],

            'name' => [
                $wajib,
                'string',
                'max:100',
            ],
        ];
    }
}
