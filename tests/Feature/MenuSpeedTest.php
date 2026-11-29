<?php

namespace Tests\Feature;

use App\Models\PoPeriod;
use App\Models\PoPeriodProduct;
use App\Models\Product;
use App\Models\Size;
use App\Services\MenuAvailability;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\StocksMenu;
use Tests\TestCase;

/**
 * "Tambah" on the menu recalculates every card. That used to read the
 * recipe and the stock again for each size × sweetness (400+ queries for
 * nine menus); now each is read once per calculation.
 */
class MenuSpeedTest extends TestCase
{
    use RefreshDatabase;
    use StocksMenu;

    public function test_menu_availability_reads_recipes_and_stock_once(): void
    {
        foreach (['250 ml' => 250, '500 ml' => 500, '1 Liter' => 1000] as $name => $ml) {
            Size::create(['name' => $name, 'volume_ml' => $ml, 'extra_matcha_price' => 5000, 'extra_matcha_percent' => 50]);
        }
        $period = PoPeriod::create(['name' => 'PO', 'status' => 'open']);
        $matcha = \App\Models\Ingredient::create(['name' => 'Matcha', 'unit' => 'g', 'is_matcha' => true]);
        $milk = $this->ingredient('Susu');
        $this->stock($period, $matcha, 1000);
        $this->stock($period, $milk, 100000);

        for ($i = 1; $i <= 8; $i++) {
            $product = Product::create([
                'name' => "Menu {$i}", 'base_price' => 25000,
                'size_options' => ['250 ml', '500 ml', '1 Liter'],
                'sweetness_options' => ['No Sugar', 'Less Sugar', 'Normal', 'Extra Sugar'],
            ]);
            foreach (['250 ml' => 1, '500 ml' => 2, '1 Liter' => 4] as $size => $k) {
                $this->recipe($product, $size, $matcha, 3 * $k);
                $this->recipe($product, $size, $milk, 200 * $k);
            }
            PoPeriodProduct::create(['po_period_id' => $period->id, 'product_id' => $product->id]);
        }
        $items = PoPeriodProduct::with('product')->get();

        $queries = 0;
        DB::listen(function () use (&$queries) { $queries++; });
        $result = app(MenuAvailability::class)->forItems($items);

        $this->assertCount(8, $result);
        $this->assertSame(333, $result[$items[0]->id]['cells']['250 ml']['Normal']); // 1000 g / 3 g
        $this->assertSame(222, $result[$items[0]->id]['extraCells']['250 ml']['Normal']); // 4,5 g with extra
        // ~3 per product (recipes, extra matcha prices) + stock; far below the old 400+.
        $this->assertLessThan(40, $queries);
    }

    public function test_outside_the_menu_calculation_stock_is_read_fresh(): void
    {
        $period = PoPeriod::create(['name' => 'PO', 'status' => 'open']);
        $milk = $this->ingredient('Susu');
        $product = Product::create(['name' => 'Latte', 'base_price' => 20000]);
        $this->recipe($product, '-', $milk, 100);
        $row = $this->stock($period, $milk, 300);
        $ppp = PoPeriodProduct::create(['po_period_id' => $period->id, 'product_id' => $product->id]);

        $stock = app(StockService::class);
        $this->assertSame(3, $stock->remembering(fn () => $stock->available($ppp, '-', '-')));

        $row->update(['stock' => 500]);
        $this->assertSame(5, $stock->available($ppp, '-', '-'));
    }
}
