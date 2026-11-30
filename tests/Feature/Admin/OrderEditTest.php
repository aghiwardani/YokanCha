<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PoPeriod;
use App\Models\PoPeriodIngredient;
use App\Models\PoPeriodProduct;
use App\Models\Product;
use App\Models\Size;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\StocksMenu;
use Tests\TestCase;

/**
 * The buyer picked the wrong option (e.g. wanted No Sugar) after paying:
 * the admin changes that menu line, stock and total follow.
 */
class OrderEditTest extends TestCase
{
    use RefreshDatabase;
    use StocksMenu;

    private PoPeriod $period;
    private Product $product;
    private PoPeriodIngredient $milkStock;
    private PoPeriodIngredient $sugarStock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());

        Size::create(['name' => '250 ml', 'volume_ml' => 250]);
        Size::create(['name' => '500 ml', 'volume_ml' => 500]);
        $this->sweetness('No Sugar', 0);
        $this->sweetness('Normal', 100);

        $this->period = PoPeriod::create(['name' => 'PO', 'status' => 'closed']);
        $this->product = Product::create([
            'name' => 'Matcha Latte', 'base_price' => 25000,
            'size_options' => ['250 ml', '500 ml'], 'size_prices' => ['250 ml' => 25000, '500 ml' => 45000],
            'sweetness_options' => ['No Sugar', 'Normal'],
        ]);
        PoPeriodProduct::create(['po_period_id' => $this->period->id, 'product_id' => $this->product->id]);

        $milk = $this->ingredient('Susu');
        $sugar = $this->ingredient('Gula', 'g', true);
        foreach (['250 ml' => 1, '500 ml' => 2] as $size => $k) {
            $this->recipe($this->product, $size, $milk, 200 * $k);
            $this->recipe($this->product, $size, $sugar, 10 * $k);
        }
        // 2 bottles of 250 ml Normal already reserved.
        $this->milkStock = $this->stock($this->period, $milk, 1000, 400);
        $this->sugarStock = $this->stock($this->period, $sugar, 100, 20);
    }

    private function order(string $payment = 'paid'): array
    {
        $order = Order::create([
            'po_period_id' => $this->period->id, 'customer_name' => 'Rina', 'customer_whatsapp' => '081234567890',
            'order_number' => 'YC-1-EDIT01', 'payment_status' => $payment, 'order_status' => 'diproses',
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'product_id' => $this->product->id,
            'size' => '250 ml', 'sweetness' => 'Normal', 'qty' => 2, 'unit_price' => 25000,
        ]);
        $item->ingredientUsages()->create(['ingredient_id' => $this->milkStock->ingredient_id, 'amount' => 400]);
        $item->ingredientUsages()->create(['ingredient_id' => $this->sugarStock->ingredient_id, 'amount' => 20]);

        return [$order, $item];
    }

    private function edit(Order $order, OrderItem $item, array $data)
    {
        return $this->post(route('admin.orders.items.update', [$order, $item]), $data + ['item_id' => $item->id]);
    }

    public function test_switching_to_no_sugar_keeps_the_price_and_returns_the_sugar(): void
    {
        [$order, $item] = $this->order();

        $this->get(route('admin.orders.show', $order))
            ->assertSee('Ubah pilihan')
            ->assertSee(route('admin.orders.items.update', [$order, $item]), false);

        $this->edit($order, $item, ['size' => '250 ml', 'sweetness' => 'No Sugar', 'qty' => 2])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('status', 'Matcha Latte diubah jadi 2 botol (250 ml, No Sugar). Totalnya tetap Rp50.000.');

        $item->refresh();
        $this->assertSame('No Sugar', $item->sweetness);
        $this->assertSame(25000, $item->unit_price);
        $this->assertEquals(0, $this->sugarStock->fresh()->used);
        $this->assertEquals(400, $this->milkStock->fresh()->used);
        $this->assertSame([$this->milkStock->ingredient_id], $item->ingredientUsages()->pluck('ingredient_id')->all());
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_size_change_on_a_paid_order_says_what_to_refund_or_collect(): void
    {
        [$order, $item] = $this->order();

        $this->edit($order, $item, ['size' => '500 ml', 'sweetness' => 'Normal', 'qty' => 1])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Total pesanan sekarang Rp45.000.')
                && str_contains($m, 'kembalikan Rp5.000 ke Rina.'));
        $this->assertEquals(400, $this->milkStock->fresh()->used); // 1 × 400 ml

        $this->edit($order, $item, ['size' => '500 ml', 'sweetness' => 'Normal', 'qty' => 2])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'kekurangan Rp45.000 yang perlu ditagih ke Rina.'));
        $this->assertEquals(800, $this->milkStock->fresh()->used);
    }

    public function test_short_stock_needs_the_checkbox_and_nothing_changes_without_it(): void
    {
        [$order, $item] = $this->order();

        $this->edit($order, $item, ['size' => '500 ml', 'sweetness' => 'Normal', 'qty' => 5])
            ->assertSessionHasErrors('allow_short');
        $this->assertSame(2, $item->fresh()->qty);
        $this->assertEquals(400, $this->milkStock->fresh()->used);
        $this->assertEquals(20, $this->sugarStock->fresh()->used);

        $this->edit($order, $item, ['size' => '500 ml', 'sweetness' => 'Normal', 'qty' => 5, 'allow_short' => 1])
            ->assertSessionHasNoErrors();
        $this->assertEquals(2000, $this->milkStock->fresh()->used);
    }

    public function test_rejects_options_the_menu_does_not_have_and_closed_orders(): void
    {
        [$order, $item] = $this->order();

        $this->edit($order, $item, ['size' => '1 Liter', 'sweetness' => 'Normal', 'qty' => 1])->assertSessionHasErrors('size');
        $this->edit($order, $item, ['size' => '250 ml', 'sweetness' => 'Normal', 'qty' => 1, 'extra' => 1])->assertSessionHasErrors('extra');

        $order->update(['order_status' => 'selesai']);
        $this->edit($order, $item, ['size' => '250 ml', 'sweetness' => 'No Sugar', 'qty' => 2])->assertSessionHasErrors('item');
        $this->assertSame('Normal', $item->fresh()->sweetness);
        $this->get(route('admin.orders.show', $order))->assertDontSee(route('admin.orders.items.update', [$order, $item]), false);
    }

    public function test_admin_fixes_the_buyer_name_and_whatsapp(): void
    {
        [$order] = $this->order();

        $this->post(route('admin.orders.customer', $order), ['customer_name' => ' Rina Putri ', 'customer_whatsapp' => '081299998888'])
            ->assertSessionHas('status', 'Data pemesan diperbarui.');
        $this->assertSame('Rina Putri', $order->fresh()->customer_name);

        $this->post(route('admin.orders.customer', $order), ['customer_name' => 'Rina', 'customer_whatsapp' => 'abc'])
            ->assertSessionHasErrors('customer_whatsapp');
    }
}
