<?php

namespace Database\Seeders;

use App\Enums\DishStatus;
use App\Enums\SelectionType;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Loads the Ember House menu from the approved design (database/seeders/data/menu.json)
 * and copies the dish photos into public storage (storage/app/public/menu).
 * Safe to run again: records are matched by slug / name and updated in place.
 */
class MenuSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{option_groups: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>} $data */
        $data = json_decode(File::get(database_path('seeders/data/menu.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $groupIds = $this->seedOptionGroups($data['option_groups']);
            $this->seedCategories($data['categories'], $groupIds);

            // Feature the ribs as chef's special, unless the team already picked one.
            if (! Dish::query()->where('is_special', true)->exists()) {
                Dish::query()->where('slug', 'signature-bbq-ribs')->update(['is_special' => true]);
            }
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<string, int> design key → option group id
     */
    private function seedOptionGroups(array $groups): array
    {
        $ids = [];

        foreach ($groups as $g) {
            $group = OptionGroup::query()->updateOrCreate(['name' => $g['name']], [
                'title' => $g['title'],
                'hint' => $g['hint'],
                'selection' => $g['selection'] === 'multiple' ? SelectionType::Multiple : SelectionType::Single,
                'is_required' => $g['required'],
                'max_choices' => $g['max'],
                'is_free' => $g['free'],
            ]);

            foreach ($g['choices'] as $i => $c) {
                OptionChoice::query()->updateOrCreate(
                    ['option_group_id' => $group->id, 'name' => $c['name']],
                    ['note' => $c['note'], 'price' => $c['price'], 'is_default' => $c['default'], 'position' => $i + 1],
                );
            }

            $ids[$g['key']] = $group->id;
        }

        return $ids;
    }

    /**
     * @param  array<int, array<string, mixed>>  $categories
     * @param  array<string, int>  $groupIds
     */
    private function seedCategories(array $categories, array $groupIds): void
    {
        foreach ($categories as $ci => $c) {
            $category = Category::query()->updateOrCreate(['slug' => Str::slug($c['name'])], [
                'name' => $c['name'],
                'description' => $c['description'],
                'position' => $ci + 1,
                'is_visible' => true,
            ]);

            foreach ($c['dishes'] as $di => $d) {
                $dish = Dish::withTrashed()->updateOrCreate(['slug' => Str::slug($d['name'])], [
                    'category_id' => $category->id,
                    'name' => $d['name'],
                    'description' => $d['description'],
                    'price' => $d['price'],
                    'compare_at_price' => $d['compare_at_price'],
                    'image_path' => $this->storePhoto($d['image']),
                    'prep_minutes' => $d['prep_minutes'],
                    'status' => DishStatus::from($d['status']),
                    'tags' => $d['tags'],
                    'allergens' => $d['allergens'],
                    'allergen_note' => $d['allergen_note'],
                    'available_from' => $d['available_from'],
                    'available_until' => $d['available_until'],
                    'available_days' => $d['available_days'],
                    'availability_label' => $d['availability_label'],
                    'position' => $di + 1,
                    'deleted_at' => null,
                ]);

                $attach = [];
                foreach ($d['option_groups'] as $gi => $key) {
                    if (isset($groupIds[$key])) {
                        $attach[$groupIds[$key]] = ['position' => $gi + 1];
                    }
                }
                $dish->optionGroups()->sync($attach);
            }
        }
    }

    /** Copy a seed photo into public storage once; returns the stored path. */
    private function storePhoto(?string $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $source = database_path('seeders/images/menu/'.$file);
        $target = 'menu/'.$file;

        if (File::exists($source) && ! Storage::disk('public')->exists($target)) {
            Storage::disk('public')->put($target, File::get($source));
        }

        return Storage::disk('public')->exists($target) ? $target : null;
    }
}
