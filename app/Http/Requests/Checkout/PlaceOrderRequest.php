<?php

namespace App\Http\Requests\Checkout;

use App\Support\Region;
use App\Enums\Fulfilment;
use App\Enums\PaymentMethod;
use App\Operations\Operations;
use App\Support\Payments;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends QuoteRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $delivery = $this->input('fulfilment') === Fulfilment::Delivery->value;
        $newAddress = $delivery && blank($this->input('address_id'));

        return [
            ...parent::rules(),
            'phone' => ['required', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
            'sms_updates' => ['boolean'],
            'address.line1' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:120'],
            'address.line2' => ['nullable', 'string', 'max:80'],
            'address.city' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:80'],
            'address.postcode' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:20'],
            'address.latitude' => [Rule::requiredIf($newAddress && app(Operations::class)->pinRequired()), 'nullable', 'numeric', 'between:-90,90', 'required_with:address.longitude'],
            'address.longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:address.latitude'],
            'save_address' => ['boolean'],
            'rider_note' => ['nullable', 'string', 'max:255'],
            'payment_method' => [
                'required',
                Rule::enum(PaymentMethod::class)->only(Payments::cardEnabled() ? PaymentMethod::cases() : [PaymentMethod::Cash]),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'phone.required' => 'Add a phone number so we can reach you about your order.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + or brackets.',
            'address.line1.required' => 'Enter your street address.',
            'address.city.required' => 'Enter your city.',
            'address.postcode.required' => 'Enter your '.lcfirst(Region::labels()['postcode']).'.',
            'address_id.exists' => 'Choose one of your saved addresses.',
            'address.latitude.required' => 'Drop a pin on the map so the rider finds your door.',
            'payment_method.required' => 'Choose how you’d like to pay.',
            'payment_method.enum' => 'Choose how you’d like to pay.',
        ];
    }
}
