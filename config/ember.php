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

    // The "Getting here" notes on the Contact page. Empty ones are left off.
    'getting_here' => [
        'car' => 'Free lot behind the restaurant, entrance on 3rd Avenue. Two accessible spaces by the side door.',
        'bus' => 'Routes 4 and 11 stop at Market and 3rd, a 1-minute walk.',
        'access' => 'Step-free entrance, accessible restroom and wide aisles throughout.',
    ],

    // Full links to your pages. Empty ones are left off the contact page.
    'social' => [
        'Instagram' => env('RESTAURANT_INSTAGRAM'),
        'Facebook' => env('RESTAURANT_FACEBOOK'),
        'TikTok' => env('RESTAURANT_TIKTOK'),
    ],

    // Hides the "Template text" notice on the policy pages. Set it once a lawyer has
    // reviewed App\Support\Policies and the chef has checked every dish's allergens.
    'policies_reviewed' => env('RESTAURANT_POLICIES_REVIEWED', false),

    // Two letters, e.g. "gb": address searches stay in this country.
    'country' => env('RESTAURANT_COUNTRY'),

    // Off until launch: no page shows on Google. When on, the public website can be
    // listed; accounts, checkout, staff and admin never are.
    'search_engines' => env('ALLOW_SEARCH_ENGINES', false),

    // The chat assistant on customer pages. CHATBOT_ENABLED=false hides it.
    'chatbot' => env('CHATBOT_ENABLED', true),

    // The chat's AI (phase 2). "off": buttons and keywords only, no cost. "claude": needs
    // ANTHROPIC_API_KEY. "groq" / "openrouter": hosted models with free tiers, need their key.
    // "ollama": a free model you run yourself (ollama.com).
    'chat_ai' => [
        'provider' => env('CHATBOT_AI', 'off'),
        'claude_model' => env('CHATBOT_CLAUDE_MODEL', 'claude-opus-5-5'),
        'ollama_url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
        'ollama_model' => env('CHATBOT_OLLAMA_MODEL', 'qwen2.5:3b'),
        // Groq's free tier allows about 10 requests a minute and 100 a day for this model; one
        // question can take 2–4 requests when it looks things up.
        'groq_model' => env('CHATBOT_GROQ_MODEL', 'openai/gpt-oss-20b'),
        // Pick one that supports tool use; free ones end in ":free".
        'openrouter_model' => env('CHATBOT_OPENROUTER_MODEL'),
        // Questions each visitor can ask the AI per hour.
        'messages_per_hour' => (int) env('CHATBOT_MESSAGES_PER_HOUR', 20),
        // Most to spend on Claude per day, in US dollars. After that, buttons only until tomorrow.
        'daily_budget' => (float) env('CHATBOT_DAILY_BUDGET', 2),
        // US dollars per million tokens, for the daily budget. These are Claude Opus 5.5's; update
        // them if you change the model. Ollama costs nothing here.
        'prices' => ['input' => 4.0, 'output' => 20.0, 'cache_read' => 0.20, 'cache_write' => 5.0],
    ],

    /*
    | Starting values for Admin → Hours & delivery. Once that page has been saved,
    | the database is used and changes here do nothing. Read them through
    | App\Operations\Operations. Days are 1 (Monday) to 7 (Sunday).
    */
    'operations' => [
        'week' => [
            1 => ['open' => true, 'from' => '12:00', 'to' => '23:00'],
            2 => ['open' => true, 'from' => '12:00', 'to' => '23:00'],
            3 => ['open' => true, 'from' => '12:00', 'to' => '23:00'],
            4 => ['open' => true, 'from' => '12:00', 'to' => '23:00'],
            5 => ['open' => true, 'from' => '12:00', 'to' => '01:00'],
            6 => ['open' => true, 'from' => '12:00', 'to' => '01:00'],
            7 => ['open' => true, 'from' => '12:00', 'to' => '01:00'],
        ],
        'holidays' => [],
        'delivery_slot' => 15,
        'pickup_slot' => 15,
        // Scheduled orders per half-hour window. The team can change today's on Menu & slots.
        'per_window' => 8,
        'notice' => 45,
        'last_order_before' => 75,
        // Orders this big must be scheduled, with this many hours' notice.
        'large_amount' => 150.00,
        'large_hours' => 24,
        // ZIP codes we deliver to. Empty means anywhere.
        'zips' => [],
        // Delivery fee by distance from the restaurant's map pin, nearest first:
        // [['upto' => 3, 'fee' => 2.99], ...]. Beyond the last we don't deliver.
        // Empty means one flat fee, with the ZIP list deciding where.
        'bands' => [],
        // 'mi' or 'km', for the bands.
        'unit' => 'mi',
        // Roads aren't straight: the straight-line distance times this is close to the drive.
        'road_factor' => 1.3,
        // New delivery addresses need a pin on the map (once the restaurant's pin is set).
        'pin_required' => true,
        // Shown before prices everywhere. Card payments are charged in CASHIER_CURRENCY.
        'currency' => '$',
        // The restaurant on the map, for the delivery radius and the Contact page.
        'lat' => null,
        'lng' => null,
        'delivery_fee' => 3.99,
        'free_over' => 35.00,
        'min_order' => 0.00,
        // Percent. US-style: added on top of the food after discounts. UK/AU-style (tax_included):
        // already in the menu prices and delivery/service fees, and shown as "VAT (included)".
        'tax' => 8.25,
        'tax_included' => in_array(strtolower((string) env('RESTAURANT_COUNTRY')), ['gb', 'au'], true),
        'tax_name' => match (strtolower((string) env('RESTAURANT_COUNTRY'))) {
            'gb' => 'VAT',
            'au' => 'GST',
            default => 'Tax',
        },
        'service_fee' => 1.50,
    ],

    /*
    | The top of the home page, until it's changed in Admin → Home page.
    | image_mode: "special" shows the chef's special (or top guest favourite); "custom" an uploaded picture.
    */
    'home_hero' => [
        'badge' => 'Wood-fired kitchen · Springfield',
        'headline' => 'Fire-kissed flavors, made fresh every day',
        'highlight' => 'made fresh',
        'intro' => 'Slow-smoked ribs, charcoal-grilled favorites and sides made from scratch. Eat in, take away or get it delivered hot to your door.',
        'image_mode' => 'special',
        'image_path' => null,
        'image_alt' => '',
        'show_from' => true,
        // The small dish card on the picture: "auto" (chef's special, or top guest favourite), "none", or a dish id.
        'card_dish' => 'auto',
        // Under the dish name on the card. Empty: "Chef’s special" or "Guest favourite".
        'card_label' => '',
        // The yellow "order now" strip lower down. {free} becomes the free delivery amount.
        'banner_title' => 'Hungry now? We deliver it hot.',
        'banner_text' => 'Free delivery on orders over {free}. Order direct for the best price.',
        'stats' => [
            ['value' => '12 hr', 'label' => 'Slow-smoked meats'],
            ['value' => '30 min', 'label' => 'Average delivery'],
            ['value' => '100%', 'label' => 'Halal, made in-house'],
        ],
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
        'schedule_days' => 7,
        // Customers can cancel a scheduled order until this long before it.
        'free_cancel_hours' => 2,
        // ASAP orders are matched against the menu this far ahead.
        'asap_lead_minutes' => 30,
        // Scheduled orders are limited per window. The team can change today's on Menu & slots.
        'window_minutes' => 30,
    ],

    'delivery' => [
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
        'tip_percentages' => [0, 10, 15, 20],
        'default_tip' => 0,
        'max_quantity' => 20,
        // This many items makes a large order too, whatever it costs.
        'large_order_items' => 15,
        // Riders carry up to this much change. Shown to customers; it doesn't limit the order total.
        'cash_change_up_to' => 50.00,
    ],

    'loyalty' => [
        // What each birthday treat takes off an order. Double points has no value of its own.
        'birthday_treats' => [
            'dessert' => ['name' => 'Free dessert', 'value' => 8.99],
            'drink' => ['name' => 'Free drink', 'value' => 4.99],
            'double' => ['name' => 'Double points for the day', 'value' => null],
            // {amount} becomes the value with the currency sign, e.g. "$10 off" or "Rs 10 off".
            'ten' => ['name' => '{amount} off', 'value' => 10.00],
        ],
    ],

    /*
    | Starting values for Admin → Reservations. Once that page has been saved, the
    | database is used. Read them through App\Reservations\BookingRules. Only
    | "lead_minutes" and "sittings" are still set here alone.
    */
    'reservations' => [
        'online' => true,
        'book_days_ahead' => 14,
        // Bookings close this long before the table time.
        'lead_minutes' => 30,
        'slot_minutes' => 30,
        'sittings' => [
            ['label' => 'Lunch', 'from' => '12:00', 'until' => '14:30'],
            ['label' => 'Dinner', 'from' => '17:00', 'until' => '21:30'],
        ],
        // A slot is full when the guests already seated over a sitting would leave too few seats.
        'tables' => [
            ['name' => '2-seat tables', 'seats' => 2, 'count' => 6],
            ['name' => '4-seat tables', 'seats' => 4, 'count' => 5],
            ['name' => '6-seat tables', 'seats' => 6, 'count' => 2],
            ['name' => 'Chef’s counter seats', 'seats' => 1, 'count' => 4],
            ['name' => 'Patio tables (4 seats)', 'seats' => 4, 'count' => 3],
        ],
        // Guests who can book online for the same start time.
        'per_slot' => 60,
        // Days without online bookings: date and reason.
        'blocked' => [],
        'sitting_minutes' => 90,
        // Online bookings are for up to this many guests; bigger groups call.
        'max_party' => 8,
        // Groups this size and up hold a card (when Stripe is set up).
        'card_hold' => true,
        'card_hold_from' => 6,
        'no_show_fee_per_guest' => 10.00,
        'free_cancel_hours' => 2,
        'hold_table_minutes' => 15,
    ],

];
