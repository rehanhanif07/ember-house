<?php

namespace App\Http\Controllers;

use App\Support\Region;
use App\Geo\DeliveryArea;
use App\Geo\MapSettings;
use App\Models\ContactMessage;
use App\Operations\Operations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function show(Request $request, Operations $operations, DeliveryArea $area): Response
    {
        $user = $request->user();
        $zips = $operations->get('zips');

        return Inertia::render('contact', [
            'topics' => ContactMessage::TOPICS,
            'topic' => array_key_exists((string) $request->string('topic'), ContactMessage::TOPICS) ? (string) $request->string('topic') : null,
            // "Report a problem with my order" fills in the order, if it's theirs.
            'order' => $user?->orders()->where('number', (string) $request->string('order'))->value('number'),
            'contact' => ['name' => $user?->name ?? '', 'email' => $user?->email ?? '', 'phone' => $user?->phone ?? ''],
            'status' => $operations->status(),
            'week' => $operations->days(),
            'holidays' => $operations->holidays(),
            'lastOrderBefore' => (int) $operations->get('last_order_before'),
            'deliveryArea' => match (true) {
                ($summary = $area->summary()) !== null => $summary.' The exact fee is shown at checkout.',
                $zips !== [] => 'We deliver to these '.Region::labels()['postcodes'].': '.implode(', ', $zips).'. Fees are shown at checkout.',
                default => null,
            },
            'map' => MapSettings::forPage($operations),
            'restaurant' => [
                'address' => config('ember.address'),
                'cityLine' => config('ember.city_line'),
                'phone' => config('ember.phone'),
                'email' => config('ember.email'),
                'social' => array_filter(config('ember.social')),
                'gettingHere' => collect(['car' => 'By car', 'bus' => 'By bus', 'access' => 'Accessibility'])
                    ->map(fn (string $title, string $key) => ['title' => $title, 'text' => trim((string) (config('ember.getting_here')[$key] ?? ''))])
                    ->filter(fn (array $note) => $note['text'] !== '')
                    ->values(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'topic' => ['required', Rule::in(array_keys(ContactMessage::TOPICS))],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
            'order_number' => ['nullable', 'string', 'max:20'],
            'message' => ['required', 'string', 'min:10', 'max:1000'],
            'event_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now(config('ember.timezone'))->toDateString()],
            'guests' => ['nullable', 'integer', 'between:1,1000'],
        ], [
            'name.*' => 'Enter your name.',
            'email.*' => 'Enter a valid email so we can reply.',
            'event_date.*' => 'Choose a date from today on.',
            'guests.*' => 'Enter the number of guests.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + or brackets.',
            'message.max' => 'Keep it under 1,000 characters.',
            'message.*' => 'Write at least a short sentence (10+ characters).',
        ]);

        // People never see this field; only bots fill it in. Let them think it worked.
        if (filled($request->input('website'))) {
            return back();
        }

        $message = ContactMessage::query()->create([
            ...$data,
            'order_number' => filled($data['order_number'] ?? null) ? strtoupper(trim($data['order_number'])) : null,
            'user_id' => $request->user()?->id,
        ]);

        // It's saved either way, so a mail problem isn't the visitor's problem.
        rescue(fn () => Mail::raw(
            collect([
                "{$message->name} ({$message->email})",
                $message->phone ? "Phone: {$message->phone}" : null,
                $message->order_number ? "Order: {$message->order_number}" : null,
                $message->event_date ? "Event date: {$message->event_date->format('D, M j, Y')}" : null,
                $message->guests ? "Guests: {$message->guests}" : null,
            ])->filter()->join("\n")."\n\n{$message->message}\n",
            fn (Message $mail) => $mail->to(config('ember.email'))->replyTo($message->email, $message->name)->subject("Contact page: {$message->topicLabel()}"),
        ));

        return back();
    }

    /** "Report this broken link" on the not-found page. */
    public function brokenLink(Request $request): RedirectResponse
    {
        $path = $request->validate(['path' => ['required', 'string', 'max:300', 'starts_with:/']])['path'];

        ContactMessage::query()->whereNull('handled_at')->firstOrCreate(
            ['topic' => ContactMessage::BROKEN_LINK, 'message' => $path],
            ['name' => 'Website visitor'],
        );

        return back();
    }
}
