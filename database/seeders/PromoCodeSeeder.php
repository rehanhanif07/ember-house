<?php

namespace Database\Seeders;

use App\Enums\PromoType;
use App\Models\PromoCode;
use Illuminate\Database\Seeder;

class PromoCodeSeeder extends Seeder
{
    public function run(): void
    {
        PromoCode::query()->firstOrCreate(['code' => 'EMBER10'], [
            'description' => 'Welcome offer: 10% off any order',
            'type' => PromoType::Percent,
            'value' => 10,
            'max_uses_per_customer' => 1,
            'is_active' => true,
        ]);
    }
}
