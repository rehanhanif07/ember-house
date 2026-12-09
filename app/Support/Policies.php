<?php

namespace App\Support;

use App\Models\LoyaltySettings;
use App\Operations\Operations;
use App\Reservations\BookingRules;

/**
 * The policy texts. Numbers the admin can change (fees, notice, points) are filled in
 * from the settings, so the pages can't drift from what the site does.
 * Draft wording: have a lawyer review it, then set RESTAURANT_POLICIES_REVIEWED=true.
 */
class Policies
{
    /** Change this whenever the wording changes. */
    public const UPDATED = 'December 4, 2026';

    public const NAMES = ['privacy', 'terms', 'refunds', 'allergens'];

    public function __construct(private Operations $operations, private BookingRules $rules) {}

    /** @return array<string, array{title: string, short: string, intro: string, sections: array<int, array{id: string, title: string, paragraphs: array<int, string>}>}> */
    public function all(): array
    {
        return ['privacy' => $this->privacy(), 'terms' => $this->terms(), 'refunds' => $this->refunds(), 'allergens' => $this->allergens()];
    }

    /** @return array<string, mixed> */
    private function privacy(): array
    {
        $address = $this->address();
        $email = config('ember.email');

        return $this->document('Privacy policy', 'Privacy', 'This policy explains what personal information Ember House collects when you use our website, order food or book a table, how we use it, and the choices you have.', [
            'who' => ['Who we are', "Ember House (“we”, “us”) is a restaurant at {$address}. We are responsible for the personal information described in this policy."],
            'collect' => ['What we collect',
                'Details you give us: your name, email, phone number, delivery addresses, order history, reservation details, allergy and dietary notes, your birthday if you choose to add it, and messages you send us.',
                'Payment details: card payments are handled by our payment provider. We receive only the card type and last four digits, never your full card number.',
                'Automatic details: your IP address and browser type, kept with your sign-in session for security.'],
            'use' => ['How we use it',
                'To prepare and deliver your orders, hold your reservations and send confirmations and status updates.',
                'To run your account and rewards points, including emails about points that are about to expire and birthday treats, and to remember favorites and saved addresses.',
                'To answer your questions, handle refunds and improve our menu and website.',
                'Notes our team keeps about allergies or your preferences are used only to serve you.'],
            'share' => ['Who we share it with',
                'Our delivery riders receive your name, address, phone number and delivery notes for the order they are carrying.',
                'Service providers that help us run the business, such as our payment processor, website host and email provider. They may use your information only to provide services to us.',
                'To check that a delivery address is in our area, we look up the street address, town and '.lcfirst(Region::labels()['postcode']).' with our map service (Geoapify, using OpenStreetMap data). It does not receive your name or contact details. The map on our Contact page also loads from OpenStreetMap, which sees your IP address like any website you visit.',
                'Authorities, when the law requires it.',
                'We do not sell your personal information.'],
            'cookies' => ['Cookies', 'We use only essential cookies and browser storage, to keep you signed in and remember your order. We do not use advertising or analytics cookies.'],
            'keep' => ['How long we keep it', 'We keep order and payment records for 7 years for tax purposes. Account details are kept while your account is open and deleted within 30 days after you close it. Messages to our team are kept for 2 years.'],
            'rights' => ['Your choices and rights',
                'You can view and update your details in your account, and delete your account from your profile.',
                "You can ask us for a copy of your information, or ask us to correct or delete it, by emailing {$email}. We will reply within 30 days.",
                'If you live in a state with its own privacy law, such as California, you may have additional rights. We will honor them and will not treat you differently for using them.'],
            'kids' => ['Children', 'Our website is not intended for children under 13, and we do not knowingly collect their information.'],
            'security' => ['Security', 'We use encryption, access controls and trusted providers to protect your information. No system is perfectly secure, so please use a strong password and keep it private.'],
            'changes' => ['Changes to this policy', 'If we make important changes, we will update the date at the top and let account holders know by email.'],
            'contact' => ['Contact us', "Questions about privacy? Email {$email} or write to Ember House, {$address}."],
        ]);
    }

    /** @return array<string, mixed> */
    private function terms(): array
    {
        $o = $this->operations->all();
        $r = $this->rules->all();
        $items = config('ember.checkout.large_order_items');
        $days = config('ember.ordering.schedule_days');
        $club = LoyaltySettings::current();
        $points = round($club->points_per_dollar, 2);
        $expiry = $club->expiry_months > 0 ? " and expire after {$club->expiry_months} months without an order" : '';

        return $this->document('Terms of service', 'Terms', 'These terms apply when you use the Ember House website, place an order, book a table or join our rewards program. By using our services you agree to them.', [
            'account' => ['Your account', 'You need to be at least 13 to create an account. Keep your sign-in details safe and let us know right away if you think someone else has used your account.'],
            'orders' => ['Orders and prices',
                'Prices are shown in US dollars and include all options you select. Tax, delivery fees, service fees and tips are shown before you place your order.',
                'We may cancel an order if an item is unavailable, a price was shown in error, or we cannot deliver to your address. If we cancel, you will get a full refund.'],
            'preorder' => ['Scheduled orders',
                "You can schedule delivery or pickup up to {$days} days ahead, in {$o['delivery_slot']}-minute delivery windows or {$o['pickup_slot']}-minute pickup windows. Each window takes a limited number of orders, so popular times can fill up.",
                'Orders of '.Money::sign().$this->plain($o['large_amount'])." or more, or with {$items} or more items, need at least {$o['large_hours']} hours’ notice so our kitchen can prepare.",
                'Some dishes are only served at lunch or dinner and can only be scheduled for those times.'],
            'payment' => ['Payment', 'We accept the payment methods shown at checkout. Card payments are processed securely by our payment provider when you place your order. Cash is paid on delivery or pickup.'],
            'delivery' => ['Delivery and pickup',
                'Delivery times are estimates. Please be available to receive your order. If our rider cannot reach you after waiting 10 minutes, the order may be returned to the restaurant and treated as delivered.',
                'Pickup orders are held for 30 minutes after the ready time.'],
            'reservations' => ['Reservations',
                "We hold tables for {$r['hold_table_minutes']} minutes after the booking time. Please cancel at least {$r['free_cancel_hours']} hours ahead if your plans change. Repeated no-shows may lead us to decline future online bookings.",
                "For groups of {$r['card_hold_from']} or more we may hold a card when you book. Nothing is charged at booking. If nobody arrives within {$r['hold_table_minutes']} minutes and you did not cancel at least {$r['free_cancel_hours']} hours ahead, we may charge ".Money::sign()."{$this->plain($r['no_show_fee_per_guest'])} per guest."],
            'rewards' => ['Rewards program',
                "You earn {$this->plain($points)} ".($points === 1.0 ? 'point' : 'points').' for every '.Money::sign().'1 spent'.($club->food_only ? ' on food and drinks, before tax, fees and tips' : '').". Points have no cash value, cannot be transferred{$expiry}. We may change the program with 30 days’ notice.",
                'A reward takes up to its value off the food in one order. Any value left over is not carried forward.'],
            'promos' => ['Promo codes', 'Promo codes are one per order, cannot be exchanged for cash and may have an expiry date.'],
            'use' => ['Using our website fairly', 'Please do not misuse the site, place fake orders, try to access other people’s accounts or copy our content, photos or brand without permission.'],
            'liability' => ['Our responsibility to you', 'We work hard to get every order right. To the extent the law allows, our responsibility for any order is limited to the amount you paid for it. Nothing in these terms limits rights you have under consumer protection law.'],
            'law' => ['Governing law', 'These terms are governed by the laws of the State of Illinois.'],
            'changes' => ['Changes', 'We may update these terms. The date at the top shows the latest version.'],
            'contact' => ['Contact us', 'Questions about these terms? Email '.config('ember.email').' or call '.config('ember.phone').'.'],
        ]);
    }

    /** @return array<string, mixed> */
    private function refunds(): array
    {
        $phone = config('ember.phone');
        $hours = config('ember.ordering.free_cancel_hours');
        $tableHours = $this->rules->get('free_cancel_hours');

        return $this->document('Refund and cancellation policy', 'Refunds', 'If something isn’t right, we want to fix it. Here is how cancellations and refunds work.', [
            'cancel' => ['Cancelling an order',
                "You can cancel for a full refund until the kitchen starts preparing your food, usually within a few minutes of ordering. Call us at {$phone} as soon as possible.",
                'Once cooking has started, we can’t cancel the order, but we will always try to help.'],
            'scheduled' => ['Cancelling a scheduled order',
                "You can cancel a scheduled order free of charge until {$hours} hours before its time, from your account or by calling us. You will receive a full refund.",
                "Within {$hours} hours of that time the kitchen may already be preparing your food. Call us and we will do our best to help.",
                'If we ever need to cancel a scheduled order, for example because of severe weather, we will tell you as early as possible and refund you in full.'],
            'wrong' => ['Missing, wrong or poor-quality food',
                'Tell us within 24 hours through our contact page or by phone. Include your order number.',
                'We will refund the affected items or send a replacement, whichever you prefer.'],
            'late' => ['Late deliveries', 'If your delivery arrives more than 30 minutes after the latest estimated time, tell us and we will refund the delivery fee.'],
            'reservations' => ['Reservation cancellations', "Booking a table is free. Please cancel at least {$tableHours} hours ahead from your confirmation email or by calling us. For larger groups and private dining, the deposit terms we agree with you apply."],
            'catering' => ['Catering and events', 'Catering orders and events require a 25% deposit. The deposit is fully refundable up to 7 days before the event and 50% refundable up to 48 hours before.'],
            'how' => ['How refunds are paid', 'Refunds go back to the original payment method and usually appear within 5 to 10 business days, depending on your bank. Cash orders are refunded in cash or by check.'],
            'contact' => ['Questions', 'Email '.config('ember.email')." or call {$phone}. We reply within 1 business day."],
        ]);
    }

    /** @return array<string, mixed> */
    private function allergens(): array
    {
        return $this->document('Allergen guide', 'Allergens', 'Pick the allergens you avoid and we’ll show which dishes list them as an ingredient. Always read the note under each dish as well.', [
            'cross' => ['Cross-contact',
                'Our kitchen handles all major allergens. We take care to avoid cross-contact, but we cannot guarantee any dish is completely free of an allergen.',
                'Our fryers are shared. Fried items may come into contact with gluten, milk and eggs.'],
            'options' => ['Options and extras', 'This guide covers each dish as it normally comes. Sauces, sides and extras you add can contain other allergens, so please ask us about them.'],
            'tell' => ['Tell us before you order', 'Add your allergy in the special instructions when ordering online, mention it when you book a table, and remind your server when you arrive. For severe allergies, please call us at '.config('ember.phone').' before ordering so the chef can advise.'],
            'changes' => ['Recipes can change', 'We update this guide when a recipe or supplier changes. Always check the latest version before ordering.'],
        ]);
    }

    /**
     * @param  array<string, array<int, string>>  $sections  id → title, then its paragraphs
     * @return array<string, mixed>
     */
    private function document(string $title, string $short, string $intro, array $sections): array
    {
        return [
            'title' => $title,
            'short' => $short,
            'intro' => $intro,
            'sections' => collect($sections)->map(fn (array $s, string $id) => ['id' => $id, 'title' => $s[0], 'paragraphs' => array_slice($s, 1)])->values()->all(),
        ];
    }

    private function address(): string
    {
        return str(config('ember.address'))->before(',').', '.config('ember.city_line');
    }

    /** 150 and 8.5, not 150.00. */
    private function plain(float|int $number): string
    {
        return (string) round($number, 2);
    }
}
