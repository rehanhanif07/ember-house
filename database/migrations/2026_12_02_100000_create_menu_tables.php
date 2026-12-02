<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The menu: categories → dishes, and reusable option groups (sizes, sides, extras, removals)
 * attached to dishes. Deals are dishes in the "Deals & combos" category with a compare-at price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('position')->default(0)->index();
            $table->boolean('is_visible')->default(true);
            // optional serving window for the whole category, e.g. "Lunch specials, weekdays 12–4 pm"
            $table->time('available_from')->nullable();
            $table->time('available_until')->nullable();
            $table->json('available_days')->nullable(); // ISO weekdays 1 (Mon) – 7 (Sun); null = every day
            $table->timestamps();
        });

        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 8, 2);
            $table->decimal('compare_at_price', 8, 2)->nullable(); // deals: the "was" price for "Save $X"
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('prep_minutes')->nullable();
            $table->unsignedSmallInteger('calories')->nullable();
            $table->string('status')->default('available')->index(); // App\Enums\DishStatus
            $table->json('tags')->nullable(); // App\Enums\DishTag values
            $table->json('allergens')->nullable(); // App\Enums\Allergen values
            $table->string('allergen_note')->nullable();
            $table->time('available_from')->nullable();
            $table->time('available_until')->nullable();
            $table->json('available_days')->nullable();
            $table->string('availability_label')->nullable(); // e.g. "Dinner only · from 5 pm"
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();
            $table->softDeletes(); // past orders keep pointing at removed dishes
        });

        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // admin label, e.g. "Burger size"
            $table->string('title'); // customer heading, e.g. "Choose your size"
            $table->string('hint')->nullable(); // e.g. "Optional · up to 5"
            $table->string('selection')->default('single'); // App\Enums\SelectionType
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('max_choices')->nullable(); // multiple selection limit
            $table->boolean('is_free')->default(false); // removals: never show prices
            $table->timestamps();
        });

        Schema::create('option_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('note')->nullable(); // e.g. "Serves 3–4"
            $table->decimal('price', 8, 2)->default(0); // added to the dish price
            $table->boolean('is_default')->default(false);
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('dish_option_group', function (Blueprint $table) {
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['dish_id', 'option_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dish_option_group');
        Schema::dropIfExists('option_choices');
        Schema::dropIfExists('option_groups');
        Schema::dropIfExists('dishes');
        Schema::dropIfExists('categories');
    }
};
