<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class UpsertClientServiceHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = $this->route('client_service');

        return $service
            ? ($this->user()?->can('update', $service) ?? false)
            : false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('currency')) {
            $service = $this->route('client_service');
            $this->merge([
                'currency' => $service?->currency
                    ?: ($this->user()?->organization_id
                        ? (\App\Domains\Identity\Models\Organization::query()->whereKey($this->user()->organization_id)->value('currency') ?: 'LKR')
                        : 'LKR'),
            ]);
        }

        if (! $this->filled('cost')) {
            $this->merge(['cost' => 0]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'event' => ['required', 'string', 'in:assigned,price_changed,renewed,invoiced'],
            'occurred_on' => ['required', 'date'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'currency' => ['required', 'string', 'in:LKR,USD'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
