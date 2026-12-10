<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeliveryCashTransferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sale_id' => ['required', 'integer', 'exists:others_outlet_sales,id'],
            'date' => ['required', 'date'],
            // Amount and "transfer from" are recomputed on the server from the invoice's
            // posted payments; whatever the browser sends is ignored.
            'amount' => 'nullable',
            'credit_account_id' => 'nullable',
            'debit_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'narration' => 'nullable|string|max:1000',
            'reference_no' => 'nullable|string|max:255',
        ];
    }
}
