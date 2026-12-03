<?php

namespace App\Http\Requests\API\V1\Network;

use Illuminate\Validation\Rule;

class BatchPlatformNetworkStatusRequest extends BatchPlatformNetworkIdsRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'status' => ['required', 'string', Rule::in(['ACTIVE', 'INACTIVE', 'BANNED'])],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
