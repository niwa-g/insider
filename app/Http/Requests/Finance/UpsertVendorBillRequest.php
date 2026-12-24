<?php

namespace App\Http\Requests\Finance;

use App\Domains\Finance\Enums\BillLineAllocation;
use App\Domains\Finance\Enums\FinancialEntryCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertVendorBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Domains\Finance\Models\VendorBill::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'ulid', 'exists:vendors,id'],
            'client_id' => ['nullable', 'ulid', 'exists:clients,id'],
            'client_service_id' => ['nullable', 'ulid', 'exists:client_services,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.amount' => ['required', 'numeric', 'min:0.01'],
            'lines.*.client_id' => ['nullable', 'ulid', 'exists:clients,id'],
            'lines.*.client_service_id' => ['nullable', 'ulid', 'exists:client_services,id'],
            'lines.*.allocation' => ['nullable', Rule::enum(BillLineAllocation::class)],
            'lines.*.category' => ['nullable', Rule::enum(FinancialEntryCategory::class)],
        ];
    }
}
