<?php

namespace App\Http\Requests\API\V1\Network;

use App\Enums\NetworkStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexNetworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route permissions and tenant scoping are enforced by middleware and controller.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $fields = ['network', 'owner', 'phone', 'location', 'status', 'created'];
        $operators = [
            'contains',
            'not_contains',
            'starts_with',
            'not_starts_with',
            'ends_with',
            'not_ends_with',
            'equals',
            'not_equals',
            'less_than',
            'less_than_or_equal',
            'greater_than',
            'greater_than_or_equal',
            'is_empty',
            'is_not_empty',
            'is_null',
            'is_not_null',
        ];

        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::enum(NetworkStatus::class)],
            'governorate_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'directorate_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'column_filters' => ['sometimes', 'array', 'max:12'],
            'column_filters.*.field' => ['required', 'string', Rule::in($fields)],
            'column_filters.*.operator' => ['required', 'string', Rule::in($operators)],
            'column_filters.*.value' => ['nullable', 'string', 'max:200'],
            'column_filters.*.logic' => ['sometimes', 'string', Rule::in(['and', 'or'])],
            'sorts' => ['sometimes', 'array', 'max:6'],
            'sorts.*.field' => ['required', 'string', 'distinct', Rule::in($fields)],
            'sorts.*.direction' => ['required', 'string', Rule::in(['asc', 'desc'])],
        ];
    }
}
