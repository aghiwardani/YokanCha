<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\PoPeriod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class LabelTest extends TestCase
{
    use RefreshDatabase;

    private PoPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());

        $this->period = PoPeriod::create([
            'name' => 'PO Jumat', 'status' => 'closed',
            'closes_at' => '2026-11-27 20:00:00',
        ]);
        $latte = Product::create(['name' => 'Maple Signature', 'base_price' => 28000, 'sort_order' => 1]);
        $americano = Product::create(['name' => 'Classic Cold Brew Americano', 'category' => 'coffee', 'base_price' => 15000, 'sort_order' => 2, 'shelf_life_days' => 4]);

        $rina = $this->order('Rina', 'paid');
        $rina->items()->create(['product_id' => $americano->id, 'size' => '250 ml', 'sweetness' => 'No Sugar', 'qty' => 1, 'unit_price' => 15000]);
        $rina->items()->create(['product_id' => $latte->id, 'size' => '250 ml', 'sweetness' => 'Less Sugar', 'extra_matcha' => true, 'qty' => 2, 'unit_price' => 34000]);

        $this->order('Budi', 'unpaid')->items()->create(['product_id' => $latte->id, 'size' => '1 Liter', 'sweetness' => 'Normal', 'qty' => 1, 'unit_price' => 105000]);
        $this->order('Batal', 'unpaid', 'cancelled')->items()->create(['product_id' => $latte->id, 'size' => '250 ml', 'sweetness' => 'Normal', 'qty' => 5, 'unit_price' => 28000]);
    }

    private function order(string $name, string $paid, string $status = 'new'): Order
    {
        return Order::create([
            'po_period_id' => $this->period->id, 'customer_name' => $name, 'customer_whatsapp' => '081234567890',
            'payment_status' => $paid, 'order_status' => $status, 'order_number' => Order::newNumber($this->period->id),
        ]);
    }

    public function test_page_lists_one_label_per_bottle_of_live_orders(): void
    {
        $response = $this->get(route('admin.periods.labels', $this->period))->assertOk()
            ->assertSee('Label botol PO Jumat')
            ->assertSee('value="2026-11-27"', false) // day the PO closed
            ->assertSee('niimbluelib.min.js', false);
        $this->assertFileExists(public_path('vendor/niimbluelib-0.49.1/niimbluelib.min.js'));

        $labels = $response->viewData('labels');
        $this->assertCount(4, $labels);

        // Budi first (A–Z), then Rina's bottles in menu order: latte ×2, then Americano.
        $this->assertSame(['Budi', 'Rina', 'Rina', 'Rina'], array_column($labels, 'name'));
        $this->assertSame(['1/1', '1/3', '2/3', '3/3'], array_column($labels, 'bottle'));
        $this->assertSame('250 ml, Less Sugar, Extra matcha', $labels[1]['variant']);

        // Best before follows each product's days: latte 3, Americano 4.
        $this->assertSame('27 Nov 2026', $labels[1]['made']);
        $this->assertSame('30 Nov 2026', $labels[1]['best']);
        $this->assertSame('1 Des 2026', $labels[3]['best']);
    }

    public function test_production_date_can_be_changed(): void
    {
        $labels = $this->get(route('admin.periods.labels', ['period' => $this->period, 'tanggal' => '2026-11-28']))
            ->assertOk()->viewData('labels');
        $this->assertSame('28 Nov 2026', $labels[0]['made']);
        $this->assertSame('1 Des 2026', $labels[0]['best']);

        // A broken date falls back to the closing day.
        $labels = $this->get(route('admin.periods.labels', ['period' => $this->period, 'tanggal' => '2026-02-31']))->viewData('labels');
        $this->assertSame('27 Nov 2026', $labels[0]['made']);
    }

    public function test_excel_for_the_niimbot_app(): void
    {
        $response = $this->get(route('admin.periods.labels.xlsx', $this->period))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('label-po-jumat-2026-11-27.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'valid zip');
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse($zip->getFromName('[Content_Types].xml'));
        $zip->close();
        unlink($path);

        $xml = simplexml_load_string($sheet);
        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $cells[] = (string) $c->is->t;
            }
            $rows[] = $cells;
        }
        $this->assertSame(['Nama', 'Menu', 'Varian', 'Dibuat', 'Best before', 'No pesanan', 'Botol'], $rows[0]);
        $this->assertCount(5, $rows); // header + 4 bottles
        $this->assertSame(['Rina', 'Classic Cold Brew Americano', '250 ml, No Sugar', '27 Nov 2026', '1 Des 2026'], array_slice($rows[4], 0, 5));
        $this->assertSame('3/3', $rows[4][6]);
    }

    public function test_links_and_shelf_life_in_the_product_form(): void
    {
        $this->get(route('admin.periods.production', $this->period))->assertSee(route('admin.periods.labels', $this->period));
        $this->get(route('admin.periods'))->assertSee(route('admin.periods.labels', $this->period));
        $this->get(route('admin.products.edit', Product::first()))->assertSee('Tahan berapa hari');
    }
}
