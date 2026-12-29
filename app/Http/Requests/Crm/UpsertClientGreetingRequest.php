<?php

namespace App\Http\Requests\Crm;

use App\Domains\Crm\Enums\GreetingOccasion;
use App\Domains\Crm\Models\ClientGreeting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertClientGreetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $greeting = $this->route('greeting');

        if ($greeting instanceof ClientGreeting) {
            return $this->user()?->can('update', $greeting) ?? false;
        }

        return $this->user()?->can('greetings.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = $this->user()?->organization_id;

        return [
            'client_id' => [
                'required',
                'ulid',
                Rule::exists('clients', 'id')->where(
                    fn ($q) => $q->where('organization_id', $organizationId)->whereNull('deleted_at')
                ),
            ],
            'contact_id' => [
                'nullable',
                'ulid',
                Rule::exists('contacts', 'id')->where(
                    fn ($q) => $q->where('organization_id', $organizationId)
                        ->where('client_id', $this->input('client_id'))
                        ->whereNull('deleted_at')
                ),
            ],
            'occasion' => ['nullable', Rule::enum(GreetingOccasion::class)],
            'year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'headline' => ['required', 'string', 'max:120'],
            'personal_message' => ['nullable', 'string', 'max:2000'],
            'signature' => ['nullable', 'string', 'max:120'],
            'expires_at' => ['nullable', 'date'],
            'hide_message_after_open' => ['required', 'boolean'],
            'show_year_together' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'hide_message_after_open' => $this->boolean('hide_message_after_open'),
            'show_year_together' => $this->boolean('show_year_together'),
            'contact_id' => $this->filled('contact_id') ? $this->input('contact_id') : null,
            'expires_at' => $this->filled('expires_at') ? $this->input('expires_at') : null,
        ]);
    }
}
