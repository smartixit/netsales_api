<?php

namespace App\\Http\\Requests\\API\\V1\\Network;

use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class UpdatePlatformNetworkStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                Rule::in(['ACTIVE', 'INACTIVE', 'BANNED']),
            ],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
