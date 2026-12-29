<?php

namespace App\Http\Requests;

use App\Models\Transfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTransfersRequest extends FormRequest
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
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Transfer::STATUS_COMPLETED,
                    Transfer::STATUS_PENDING,
                    Transfer::STATUS_CANCELLED,
                    Transfer::STATUS_EXPIRED,
                ]),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
