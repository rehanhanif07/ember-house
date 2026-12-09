<?php

namespace App\Http\Requests\Checkout;

use App\Checkout\OrderTiming;
use App\Enums\Fulfilment;
use App\Models\Address;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.dishId' => ['required', 'integer'],
            'lines.*.choiceIds' => ['present', 'array', 'max:40'],
            'lines.*.choiceIds.*' => ['integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.config('ember.checkout.max_quantity')],
            'lines.*.note' => ['nullable', 'string', 'max:200'],
            'fulfilment' => ['required', Rule::enum(Fulfilment::class)],
            'scheduled_date' => ['nullable', 'date_format:Y-m-d', 'required_with:scheduled_minutes'],
            'scheduled_minutes' => ['nullable', 'integer', 'min:0', 'max:1439', 'required_with:scheduled_date'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'reward' => ['nullable', 'string', 'max:20'],
            'tip_percent' => ['nullable', 'integer', Rule::in(config('ember.checkout.tip_percentages'))],
            'address_id' => ['nullable', Rule::exists('addresses', 'id')->where('user_id', $this->user()?->id)],
            'address.line1' => ['nullable', 'string', 'max:120'],
            'address.line2' => ['nullable', 'string', 'max:80'],
            'address.city' => ['nullable', 'string', 'max:80'],
            'address.postcode' => ['nullable', 'string', 'max:20'],
            // Where the customer put the pin, if they used the map.
            'address.latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:address.longitude'],
            'address.longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:address.latitude'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lines.required' => 'Your order is empty.',
            'lines.min' => 'Your order is empty.',
        ];
    }

    /** @return array<int, array{dishId: int, choiceIds: array<int, int>, qty: int, note: string|null}> */
    public function lines(): array
    {
        return collect($this->validated('lines'))->map(fn (array $l) => [
            'dishId' => (int) $l['dishId'],
            'choiceIds' => array_map('intval', $l['choiceIds'] ?? []),
            'qty' => (int) $l['qty'],
            'note' => $l['note'] ?? null,
        ])->values()->all();
    }

    public function fulfilment(): Fulfilment
    {
        return Fulfilment::from($this->validated('fulfilment'));
    }

    public function timing(): OrderTiming
    {
        $date = $this->validated('scheduled_date');

        return $date ? OrderTiming::scheduled($date, (int) $this->validated('scheduled_minutes')) : OrderTiming::asap();
    }

    /** Where a delivery goes: a saved address, or a new one once it's complete. Not saved here. */
    public function address(): ?Address
    {
        if ($this->fulfilment() !== Fulfilment::Delivery) {
            return null;
        }

        if ($id = $this->validated('address_id')) {
            return $this->user()->addresses()->find($id);
        }

        $fields = ['line1', 'line2', 'city', 'postcode'];
        $address = new Address(['label' => null, ...collect($fields)->mapWithKeys(fn (string $f) => [$f => $this->validated("address.{$f}")])->all()]);

        // The customer's own pin beats looking the address up.
        if (is_numeric($this->validated('address.latitude')) && is_numeric($this->validated('address.longitude'))) {
            $address->forceFill(['latitude' => $this->validated('address.latitude'), 'longitude' => $this->validated('address.longitude')]);
        }

        return filled($address->line1) && filled($address->city) && filled($address->postcode) ? $address : null;
    }

    public function tipPercent(): int
    {
        return (int) ($this->validated('tip_percent') ?? 0);
    }
}
