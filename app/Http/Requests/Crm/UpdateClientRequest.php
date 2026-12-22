<?php

namespace App\Http\Requests\Crm;

use App\Domains\Crm\Enums\ClientStatus;
use App\Domains\Crm\Enums\ClientType;
use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        return $this->user()?->can('update', $client) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('country')) {
            $this->merge([
                'country' => Countries::normalize($this->input('country')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = $this->user()?->organization_id;
        $client = $this->route('client');

        return [
            'company_name' => ['required', 'string', 'max:255'],
            'trading_name' => ['nullable', 'string', 'max:255'],
            'client_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('clients', 'client_code')
                    ->where(fn ($q) => $q->where('organization_id', $organizationId)->whereNull('deleted_at'))
                    ->ignore($client?->id),
            ],
            'client_type' => ['nullable', Rule::enum(ClientType::class)],
            'industry' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'country' => ['nullable', 'string', Rule::in($this->allowedCountries())],
            'billing_information' => ['nullable', 'string'],
            'tax_information' => ['nullable', 'string'],
            'status' => ['required', Rule::enum(ClientStatus::class)],
            'account_manager_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['ulid', 'exists:client_groups,id'],
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedCountries(): array
    {
        $allowed = array_keys(Countries::options());
        $current = $this->route('client')?->country;

        if (is_string($current) && $current !== '') {
            $allowed[] = $current;
            $normalized = Countries::normalize($current);
            if (is_string($normalized) && $normalized !== '') {
                $allowed[] = $normalized;
            }
        }

        return array_values(array_unique($allowed));
    }
}
