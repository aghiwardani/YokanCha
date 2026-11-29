<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PoPeriod;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Bottle labels (50 × 30 mm, NIIMBOT B1 Pro) for one batch: one label per
 * bottle of every live order, with the buyer, the menu and variant, the
 * production and best-before dates, the order number and "bottle 2/3".
 * The page renders and prints them (browser printer or Bluetooth); the
 * .xlsx is for the NIIMBOT app's Excel import.
 */
class LabelController extends Controller
{
    public function show(Request $request, PoPeriod $period): View
    {
        $made = $this->madeOn($request, $period);

        return view('admin.labels.show', [
            'period' => $period,
            'made' => $made,
            'labels' => $this->labels($period, $made),
        ]);
    }

    public function xlsx(Request $request, PoPeriod $period): Response
    {
        $made = $this->madeOn($request, $period);
        $labels = $this->labels($period, $made);

        $file = SimpleXlsx::build(
            ['Nama', 'Menu', 'Varian', 'Dibuat', 'Best before', 'No pesanan', 'Botol'],
            array_map(fn (array $l) => [$l['name'], $l['menu'], $l['variant'], $l['made'], $l['best'], $l['order'], $l['bottle']], $labels),
            'Label',
        );

        $name = 'label-'.str($period->name)->slug().'-'.$made->format('Y-m-d').'.xlsx';

        return response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * Production day: ?tanggal=YYYY-MM-DD, else the day the PO closes (that's
     * when the batch is made), else today.
     */
    private function madeOn(Request $request, PoPeriod $period): Carbon
    {
        $tz = config('app.timezone');
        $asked = (string) $request->query('tanggal');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) && checkdate((int) substr($asked, 5, 2), (int) substr($asked, 8, 2), (int) substr($asked, 0, 4))) {
            return Carbon::createFromFormat('Y-m-d', $asked, $tz)->startOfDay();
        }

        return ($period->closes_at?->copy()->timezone($tz) ?? Carbon::now($tz))->startOfDay();
    }

    /**
     * One entry per bottle, buyers A–Z, their bottles in menu order.
     *
     * @return list<array{order_id:int, order:string, name:string, menu:string, variant:string, made:string, best:string, bottle:string, paid:bool}>
     */
    private function labels(PoPeriod $period, Carbon $made): array
    {
        $orders = Order::where('po_period_id', $period->id)
            ->where('order_status', '!=', 'cancelled')
            ->with('items.product')
            ->orderBy('customer_name')->orderBy('id')
            ->get();

        $labels = [];
        foreach ($orders as $order) {
            $items = $order->items->sortBy(fn ($item) => [$item->product?->sort_order ?? PHP_INT_MAX, $item->product?->name ?? '', $item->id]);
            $total = (int) $items->sum('qty');
            $n = 0;

            foreach ($items as $item) {
                $best = $made->copy()->addDays($item->product?->shelf_life_days ?? 3);
                for ($i = 0; $i < $item->qty; $i++) {
                    $labels[] = [
                        'order_id' => $order->id,
                        'order' => $order->order_number,
                        'name' => trim($order->customer_name),
                        'menu' => $item->product?->name ?? 'Produk dihapus',
                        'variant' => $item->variantLabel(),
                        'made' => $made->translatedFormat('j M Y'),
                        'best' => $best->translatedFormat('j M Y'),
                        'bottle' => (++$n).'/'.$total,
                        'paid' => $order->payment_status === 'paid',
                    ];
                }
            }
        }

        return $labels;
    }
}
