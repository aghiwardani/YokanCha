<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Size;
use Database\Seeders\CoffeeMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoffeeMenuSeederTest extends TestCase
{
    use RefreshDatabase;

    private function recipeOf(string $product, string $size = '250 ml'): array
    {
        return ProductRecipe::where('product_id', Product::where('name', $product)->value('id'))
            ->where('size', $size)->with('ingredient')->get()
            ->mapWithKeys(fn ($r) => [$r->ingredient->name => (float) $r->amount])->sortKeys()->all();
    }

    public function test_it_builds_the_four_coffee_menus_from_the_recipe_book(): void
    {
        $this->seed(CoffeeMenuSeeder::class);

        $this->assertSame(4, Product::where('category', 'coffee')->count());
        $this->assertSame(['Air Mineral' => 150.0, 'Konsentrat Cold Brew' => 100.0], $this->recipeOf('Classic Cold Brew Americano'));
        $this->assertSame(['Air Perasan Lemon' => 10.0, 'Diamond Apple Juice' => 170.0, 'Konsentrat Cold Brew' => 70.0], $this->recipeOf('Apple Cold Brew Americano'));
        $this->assertSame(['Gula Aren Cair' => 25.0, 'Konsentrat Cold Brew' => 70.0, 'Liquid Whipped Cream' => 25.0, 'Susu UHT Full Cream' => 130.0], $this->recipeOf('Kopi Susu Aren Creamy'));
        $this->assertSame([
            'Gula Aren Cair' => 20.0, 'Konsentrat Cold Brew' => 70.0, 'Susu Cashew' => 32.0, 'Susu Oat' => 48.0, 'Susu UHT Full Cream' => 80.0,
        ], $this->recipeOf('Kopi Susu Aren Signature Milk'));

        // Every recipe fills the 250 ml bottle.
        foreach (Product::where('category', 'coffee')->pluck('name') as $name) {
            $this->assertEqualsWithDelta(250, array_sum($this->recipeOf($name)), 0.01, $name);
        }

        // Purchase prices from the book: concentrate Rp19.150 per 340 ml (≈Rp56,3/ml).
        $this->assertEqualsWithDelta(56.32, Ingredient::where('name', 'Konsentrat Cold Brew')->first()->unitPrice(), 0.01);
        $this->assertTrue(Ingredient::where('name', 'Gula Aren Cair')->first()->is_sugar);

        $signature = Product::where('name', 'Kopi Susu Aren Signature Milk')->first();
        $this->assertSame(21000, $signature->priceFor('250 ml'));
        $this->assertFalse($signature->allow_extra_matcha);
        $this->assertStringNotContainsString('D.O.A', $signature->name.$signature->description);
    }

    public function test_it_reuses_what_is_already_there_and_can_run_twice(): void
    {
        foreach (['250 ml' => 250, '500 ml' => 500, '1 Liter' => 1000] as $name => $ml) {
            Size::create(['name' => $name, 'volume_ml' => $ml]);
        }
        $extract = Ingredient::create(['name' => 'Extact Kopi', 'unit' => 'ml']);
        $water = Ingredient::create(['name' => 'Air', 'unit' => 'ml', 'pack_size' => 19000, 'pack_price' => 18000]);
        $oat = Ingredient::create(['name' => 'Outside', 'unit' => 'ml']);
        $americano = Product::create([
            'name' => 'Americano', 'category' => 'coffee', 'base_price' => 15000,
            'size_options' => ['250 ml', '500 ml', '1 Liter'],
            'size_prices' => ['250 ml' => 15000, '500 ml' => 30000, '1 Liter' => 60000],
            'sweetness_options' => ['No Sugar'],
        ]);

        $this->seed(CoffeeMenuSeeder::class);
        $this->seed(CoffeeMenuSeeder::class);

        $this->assertSame(4, Product::where('category', 'coffee')->count());
        $this->assertSame(0, Ingredient::whereIn('name', ['Konsentrat Cold Brew', 'Air Mineral', 'Susu Oat'])->count());

        $americano->refresh();
        $this->assertSame('Classic Cold Brew Americano', $americano->name);
        $this->assertSame(['250 ml' => 15000, '500 ml' => 30000, '1 Liter' => 60000], $americano->size_prices);
        $this->assertSame(['No Sugar'], $americano->sweetness_options);
        $this->assertSame(['Air' => 150.0, 'Extact Kopi' => 100.0], $this->recipeOf('Classic Cold Brew Americano'));
        $this->assertSame(['Air' => 600.0, 'Extact Kopi' => 400.0], $this->recipeOf('Classic Cold Brew Americano', '1 Liter'));

        // Empty prices are filled, typed ones kept.
        $this->assertSame(19150, $extract->fresh()->pack_price);
        $this->assertSame(18000, $water->fresh()->pack_price);
        $this->assertSame(34000, $oat->fresh()->pack_price);
    }
}
