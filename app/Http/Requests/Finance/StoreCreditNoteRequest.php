<?php

namespace App\Http\Requests\Finance;

use App\Domains\Finance\Enums\CreditNoteKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Domains\Finance\Models\CreditNote::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(CreditNoteKind::class)],
            'invoice_id' => ['nullable', 'required_if:kind,client', 'ulid', 'exists:invoices,id'],
            'vendor_bill_id' => ['nullable', 'required_if:kind,vendor', 'ulid', 'exists:vendor_bills,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'issue_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'money_account_id' => ['nullable', 'ulid', 'exists:money_accounts,id'],
        ];
    }
}
