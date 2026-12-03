<?php

namespace App\Http\Requests\Checkout;

use App\Checkout\OrderTiming;
use App\Enums\Fulfilment;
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

    public function tipPercent(): int
    {
        return (int) ($this->validated('tip_percent') ?? 0);
    }
}
