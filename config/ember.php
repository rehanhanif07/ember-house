<?php

return [

    /*
    | Restaurant details shown across the customer site.
    */
    'address' => env('RESTAURANT_ADDRESS', '245 Market Street, Springfield'),
    'phone' => env('RESTAURANT_PHONE', '(555) 012-3456'),
    'email' => env('RESTAURANT_EMAIL', 'hello@emberhouse.example'),
    'city_line' => env('RESTAURANT_CITY_LINE', 'Springfield, IL 62701'),
    'founded' => 2014,

    // Dining room hours as shown on the site (online ordering closes earlier, see "ordering").
    'hours' => [
        'Mon–Thu · 12 pm – 11 pm',
        'Fri–Sun · 12 pm – 1 am',
    ],

    /*
    | Guest reviews on the home page. These are the design's samples and say so;
    | replace them with real reviews (with permission) before launch, or empty
    | the list to hide the section.
    */
    'reviews' => [
        ['quote' => 'The brisket melts in your mouth. Best smoked meat I’ve had outside of Texas.', 'name' => 'Sarah M.', 'meta' => 'Dined in · Sample review'],
        ['quote' => 'Ordered the family feast for game night. Arrived hot and everyone went back for seconds.', 'name' => 'James R.', 'meta' => 'Delivery · Sample review'],
        ['quote' => 'Warm staff, cozy room and that chicken tikka is unreal. Our new Friday spot.', 'name' => 'Priya K.', 'meta' => 'Dined in · Sample review'],
    ],

    /*
    | Serving windows, opening hours and schedules are read in this time zone.
    */
    'timezone' => env('RESTAURANT_TIMEZONE', env('APP_TIMEZONE', 'UTC')),

    'ordering' => [
        'opens' => '12:00',
        'last_order' => '21:45',
        'slot_minutes' => 15,
        'schedule_days' => 7,
        // Earliest scheduled slot today is at least this far ahead.
        'schedule_lead_minutes' => 45,
        // ASAP orders are matched against the menu this far ahead.
        'asap_lead_minutes' => 30,
    ],

    'delivery' => [
        'fee' => 3.99,
        'free_over' => 35.00,
        'eta' => '25–35 min',
        // For the tracking page: latest expected arrival after ordering, and the ride itself.
        'eta_minutes' => 35,
        'ride_minutes' => 15,
    ],

    'pickup' => [
        'eta' => '15–20 min',
        'eta_minutes' => 20,
    ],

    'checkout' => [
        'service_fee' => 1.50,
        // Sales tax, charged on the subtotal after discounts.
        'tax_rate' => 0.0825,
        'tip_percentages' => [0, 10, 15, 20],
        'default_tip' => 15,
        'max_quantity' => 20,
        // Orders this big must be scheduled at least a day ahead.
        'large_order_subtotal' => 150.00,
        'large_order_items' => 15,
        'large_order_lead_hours' => 24,
        // Riders carry change for cash orders up to this amount.
        'cash_limit' => 50.00,
    ],

    'reservations' => [
        'book_days_ahead' => 14,
        // Bookings close this long before the table time.
        'lead_minutes' => 30,
        'slot_minutes' => 30,
        'sittings' => [
            ['label' => 'Lunch', 'from' => '12:00', 'until' => '14:30'],
            ['label' => 'Dinner', 'from' => '17:00', 'until' => '21:30'],
        ],
        // A slot is full when the guests already seated over a sitting would leave too few seats.
        'seats' => 60,
        'sitting_minutes' => 90,
        // Online bookings are for up to this many guests; bigger groups call.
        'max_party' => 8,
        // Groups this size and up hold a card (when Stripe is set up).
        'card_hold_from' => 6,
        'no_show_fee_per_guest' => 10.00,
        'free_cancel_hours' => 2,
        'hold_table_minutes' => 15,
    ],

];
