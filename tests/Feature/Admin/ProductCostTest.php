<?php

namespace Tests\Feature\Admin;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Size;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCostTest extends TestCase
{
    use RefreshDatabase;

    private Product $americano;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        Size::create(['name' => '250 ml', 'volume_ml' => 250]);
        Size::create(['name' => '1 Liter', 'volume_ml' => 1000]);

        // Recipe book: concentrate Rp19.150 per 340 ml, water Rp21.000 per 19 L.
        $concentrate = Ingredient::create(['name' => 'Konsentrat Cold Brew', 'unit' => 'ml', 'pack_size' => 340, 'pack_price' => 19150]);
        $water = Ingredient::create(['name' => 'Air', 'unit' => 'ml', 'pack_size' => 19000, 'pack_price' => 21000]);
        $syrup = Ingredient::create(['name' => 'Simple Syrup', 'unit' => 'ml', 'is_sugar' => true]); // no price yet

        $this->americano = Product::create([
            'name' => 'Classic Cold Brew Americano', 'category' => 'coffee', 'base_price' => 15000,
            'size_options' => ['250 ml', '1 Liter'], 'size_prices' => ['250 ml' => 15000, '1 Liter' => 55000],
        ]);
        foreach ([[$concentrate, 100], [$water, 150]] as [$ingredient, $amount]) {
            ProductRecipe::create(['product_id' => $this->americano->id, 'size' => '250 ml', 'ingredient_id' => $ingredient->id, 'amount' => $amount]);
        }
        foreach ([[$concentrate, 400], [$water, 600], [$syrup, 20]] as [$ingredient, $amount]) {
            ProductRecipe::create(['product_id' => $this->americano->id, 'size' => '1 Liter', 'ingredient_id' => $ingredient->id, 'amount' => $amount]);
        }
    }

    public function test_cost_estimate_per_size_from_master_prices(): void
    {
        $est = $this->americano->costEstimate();

        // 100 ml × Rp56,32 + 150 ml × Rp1,105 = Rp5.798 (the book says Rp5.797).
        $this->assertEqualsWithDelta(5798.1, $est['250 ml']['cost'], 0.1);
        $this->assertTrue($est['250 ml']['complete']);
        $this->assertSame(15000, $est['250 ml']['price']);
        $this->assertEqualsWithDelta(61.3, $est['250 ml']['margin'], 0.1);

        // Syrup has no price: counted as missing, not as zero silently.
        $this->assertFalse($est['1 Liter']['complete']);
        $this->assertSame(['Simple Syrup'], $est['1 Liter']['missing']);
        $this->assertEqualsWithDelta(23192.6, $est['1 Liter']['cost'], 0.1);
    }

    public function test_product_list_shows_hpp_and_profit(): void
    {
        $this->get(route('admin.master'))->assertOk()
            ->assertSeeInOrder(['250 ml', 'Rp15.000', 'HPP Rp5.798', 'untung 61%'])
            ->assertSeeInOrder(['1 Liter', 'Rp55.000', 'HPP Rp23.193', '*', 'untung 58%'])
            ->assertSee('Belum ada harga beli: Simple Syrup');
    }

    public function test_product_form_has_the_live_estimate(): void
    {
        $this->get(route('admin.products.edit', $this->americano))->assertOk()
            ->assertSee('Estimasi HPP bahan')
            ->assertSee('data-cost-col="250 ml"', false)
            ->assertSee('data-size-price="250 ml"', false)
            ->assertSee('data-unit-price="56.3235', false);
    }
}
