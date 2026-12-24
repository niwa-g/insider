<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

class SettleReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('reimbursement_payable')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'money_account_id' => ['required', 'ulid', 'exists:money_accounts,id'],
            'settled_on' => ['required', 'date'],
        ];
    }
}
