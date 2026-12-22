<?php

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // public form; CSRF, rate limit and the honeypot guard it
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'website' => ['prohibited'], // hidden field only a bot fills in
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => __('Your name'), 'phone' => __('Phone number'), 'address' => __('Address'), 'note' => __('Note')];
    }
}
