<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Pesanan lama dan tautan checkout yang dibuat sebelum ekspedisi
        // ditambahkan tetap dianggap sebagai serah-terima langsung.
        $this->merge([
            'shipping_method' => $this->input('shipping_method', 'cod'),
        ]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'max:30'],
            'recipient_address' => ['required', 'string', 'max:2000'],
            'recipient_location' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'payment_method' => ['required', Rule::in(['cod', 'qris'])],
            'shipping_method' => ['required', Rule::in(['cod', 'expedition'])],
            'destination_id' => ['nullable', 'required_if:shipping_method,expedition', 'integer', 'min:1'],
            'destination_name' => ['nullable', 'required_if:shipping_method,expedition', 'string', 'max:255'],
            'courier' => ['nullable', 'required_if:shipping_method,expedition', 'string', 'max:50'],
            'service' => ['nullable', 'required_if:shipping_method,expedition', 'string', 'max:100'],
        ];
    }
}
