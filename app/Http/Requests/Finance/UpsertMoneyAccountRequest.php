<?php

namespace App\Http\Requests\Finance;

use App\Domains\Finance\Enums\MoneyAccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertMoneyAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->route('money_account');

        return $account
            ? ($this->user()?->can('update', $account) ?? false)
            : ($this->user()?->can('create', \App\Domains\Finance\Models\MoneyAccount::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(MoneyAccountType::class)],
            'currency' => ['required', 'string', 'size:3'],
            'owner_user_id' => ['nullable', 'exists:users,id'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'string', 'max:120'],
            'opening_balance' => [$this->route('money_account') ? 'sometimes' : 'required', 'numeric'],
            'opening_on' => [$this->route('money_account') ? 'sometimes' : 'required', 'date'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
