<?php

namespace App\Http\Requests\API\V1\Network;

use App\Http\Requests\Traits\LoadsCustomValidationMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class UpdateNetworkRequest extends FormRequest
{
    use LoadsCustomValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        if (is_string($this->network_name)) {
            $data['network_name'] = trim($this->network_name);
        }
        if (! empty($data)) {
            $this->merge($data);
        }
    }

    public function rules(): array
    {
        $networkId = $this->route('id') ?? ($this->route('network')?->network_id ?? $this->route('network'));

        return [
            'network_name' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('networks', 'network_name')
                    ->ignore($networkId, 'network_id')
                    ->whereNull('deleted_at'),
            ],
            'governorate_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('governorates', 'governorate_id')->whereNull('deleted_at'),
            ],
            'directorate_id' => [
                'sometimes',
                'required',
                'required_with:governorate_id',
                'integer',
                Rule::exists('directorates', 'directorate_id')->where('governorate_id', $this->input('governorate_id') ?? DB::table('networks')->where('network_id', $networkId)->value('governorate_id'))->whereNull('deleted_at'),
            ],
            'network_address' => [
                'nullable',
                'string',
                'max:150',
            ],
            'network_profile_logo' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],
        ];
    }
}
