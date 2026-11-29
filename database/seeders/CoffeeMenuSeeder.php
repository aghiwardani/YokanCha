<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Size;
use App\Models\SweetnessLevel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Coffee menu from "Buku Resep & HPP Kopi Botolan Cold Brew (250 ml)":
 * cold brew concentrate 1:5 (100 g House Blend 60:40 + 500 ml water = ±340 ml),
 * four 250 ml bottles, purchase prices from the book's market estimate.
 *
 * Safe to run more than once and on real data:
 *  - ingredients are matched by name (and the names already used here, e.g.
 *    "Extact Kopi", "Outside", "cashew milk"), so nothing is doubled; a purchase
 *    price is only filled in where none is set yet;
 *  - products are matched by name; their 250 ml recipe is set to the book's,
 *    and other sizes they already sell get the same recipe scaled by volume;
 *  - prices of existing products and sizes are left alone.
 *
 * php artisan db:seed --class=CoffeeMenuSeeder
 */
class CoffeeMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->sizes();
            $i = $this->ingredients();

            // Recipes per 250 ml bottle (no ice in the bottle).
            $this->product(['Classic Cold Brew Americano', 'Americano'], [
                'description' => 'Cold brew 1:5 dan air dingin. Bold, bersih, rendah asam.',
                'price' => 15000,
                'sweetness' => null, // keeps what is set; new: no options
                'tone' => 'amber', 'bottle' => 'murni', 'sort' => 11, 'tag' => 'Cold Brew', 'days' => 4,
                'recipe' => [$i['concentrate']->id => 100, $i['water']->id => 150],
            ]);

            $this->product(['Apple Cold Brew Americano'], [
                'description' => 'Cold brew dengan jus apel dan perasan lemon. Segar, manis-asam, aroma kopinya lembut.',
                'price' => 20000,
                'sweetness' => [],
                'tone' => 'sage', 'bottle' => 'strawberry', 'sort' => 12, 'tag' => 'Fruity', 'days' => 4,
                'recipe' => [$i['concentrate']->id => 70, $i['apple']->id => 170, $i['lemon']->id => 10],
            ]);

            $this->product(['Kopi Susu Aren Creamy'], [
                'description' => 'Cold brew, susu UHT, whipped cream, dan gula aren. Tebal dan velvety. Kocok sebelum diminum.',
                'price' => 19000,
                'sweetness' => ['No Sugar', 'Less Sugar', 'Normal', 'Extra Sugar'],
                'tone' => 'oat', 'bottle' => 'maple', 'sort' => 13, 'tag' => 'Creamy', 'days' => 3,
                'recipe' => [$i['concentrate']->id => 70, $i['uht']->id => 130, $i['cream']->id => 25, $i['aren']->id => 25],
            ]);

            $this->product(['Kopi Susu Aren Signature Milk'], [
                'description' => 'Cold brew dengan Signature Milk dan gula aren. Silky dan ringan, ada aroma nutty. Mengandung kacang (cashew).',
                'price' => 21000,
                'sweetness' => ['No Sugar', 'Less Sugar', 'Normal', 'Extra Sugar'],
                'tone' => 'oat', 'bottle' => 'oat', 'sort' => 14, 'tag' => 'Signature Milk', 'days' => 3,
                // Signature Milk 160 ml = 80 UHT + 48 oat + 32 cashew; less aren (oat is sweet).
                'recipe' => [$i['concentrate']->id => 70, $i['uht']->id => 80, $i['oat']->id => 48, $i['cashew']->id => 32, $i['aren']->id => 20],
            ]);
        });
    }

    private function sizes(): void
    {
        if (! Size::where('name', '250 ml')->exists()) {
            Size::create(['name' => '250 ml', 'volume_ml' => 250]);
        }

        foreach (['No Sugar' => 0, 'Less Sugar' => 50, 'Normal' => 100, 'Extra Sugar' => 150] as $name => $percent) {
            if (! SweetnessLevel::where('name', $name)->exists()) {
                SweetnessLevel::create(['name' => $name, 'percent' => $percent]);
            }
        }
    }

    /**
     * @return array<string, Ingredient>
     */
    private function ingredients(): array
    {
        // key => [names to look for (first = name for a new one), unit, flags, pack size, pack price]
        $list = [
            // 100 g blend (Rp186/g) + 500 ml water (Rp1,1/ml) = Rp19.150 for ±340 ml.
            'concentrate' => [['Konsentrat Cold Brew', 'Extact Kopi', 'Extract Kopi', 'Ekstrak Kopi'], 'ml', [], 340, 19150],
            'water' => [['Air Mineral', 'Air'], 'ml', ['is_water' => true], 19000, 21000],
            'uht' => [['Susu UHT Full Cream', 'Susu UHT'], 'ml', ['is_milk' => true], 1000, 19000],
            'oat' => [['Susu Oat', 'Oatside', 'Outside'], 'ml', ['is_milk' => true], 1000, 34000],
            'cashew' => [['Susu Cashew', 'cashew milk', 'Susu Almond'], 'ml', ['is_milk' => true], 1000, 36000],
            'cream' => [['Liquid Whipped Cream'], 'ml', [], 1000, 48000],
            'aren' => [['Gula Aren Cair', 'Gula Aren Cair Kental', 'Gula Aren'], 'ml', ['is_sugar' => true], 1000, 32000],
            'apple' => [['Diamond Apple Juice', 'Jus Apel'], 'ml', [], 1000, 26000],
            'lemon' => [['Air Perasan Lemon', 'Lemon', 'Jeruk Nipis'], 'ml', [], 1000, 35000],
        ];

        $found = [];
        foreach ($list as $key => [$names, $unit, $flags, $packSize, $packPrice]) {
            $ingredient = null;
            foreach ($names as $name) {
                $ingredient = Ingredient::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
                if ($ingredient) {
                    break;
                }
            }

            if (! $ingredient) {
                $ingredient = Ingredient::create(['name' => $names[0], 'unit' => $unit] + $flags + [
                    'pack_size' => $packSize, 'pack_price' => $packPrice,
                ]);
            } elseif ($ingredient->pack_price === null) {
                // Keep a price the admin already typed; fill only empty ones.
                $ingredient->update(['pack_size' => $packSize, 'pack_price' => $packPrice]);
            }

            $found[$key] = $ingredient;
        }

        return $found;
    }

    /**
     * @param  list<string>  $names  first = name to use; others = names it may already have
     */
    private function product(array $names, array $data): void
    {
        $product = null;
        foreach ($names as $name) {
            $product = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if ($product) {
                break;
            }
        }

        if (! $product) {
            $product = Product::create([
                'name' => $names[0],
                'category' => 'coffee',
                'description' => $data['description'],
                'base_price' => $data['price'],
                'size_options' => ['250 ml'],
                'size_prices' => ['250 ml' => $data['price']],
                'sweetness_options' => $data['sweetness'] ?: null,
                'tag' => $data['tag'],
                'tone' => $data['tone'],
                'bottle_style' => $data['bottle'],
                'sort_order' => $data['sort'],
                'is_active' => true,
                'allow_extra_matcha' => false,
                'shelf_life_days' => $data['days'],
            ]);
        } else {
            $sizes = $product->size_options ?: ['250 ml'];
            if (! in_array('250 ml', $sizes, true)) {
                $sizes[] = '250 ml';
            }
            $prices = ($product->size_prices ?? []) + ['250 ml' => $data['price']];

            $product->update([
                'name' => $names[0],
                'category' => 'coffee',
                'description' => $product->description ?: $data['description'],
                'size_options' => $sizes,
                'size_prices' => $prices,
                'tag' => $product->tag ?: $data['tag'],
                'allow_extra_matcha' => false,
                'shelf_life_days' => $data['days'],
            ]);
        }

        // 250 ml is the book's recipe; other sizes scale with their volume.
        $volumes = Size::pluck('volume_ml', 'name');
        foreach ($product->size_options as $size) {
            $factor = ($volumes[$size] ?? Size::volumeFromName($size) ?: 250) / 250;
            ProductRecipe::where('product_id', $product->id)->where('size', $size)->delete();
            foreach ($data['recipe'] as $ingredientId => $amount) {
                ProductRecipe::create([
                    'product_id' => $product->id,
                    'size' => $size,
                    'ingredient_id' => $ingredientId,
                    'amount' => round($amount * $factor, 2),
                ]);
            }
        }
    }
}
