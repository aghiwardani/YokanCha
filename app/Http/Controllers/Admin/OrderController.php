<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PoPeriod;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    private const STATUSES = ['new', 'diproses', 'siap_diambil', 'selesai', 'cancelled'];

    public function __construct(private StockService $stock)
    {
    }

    public function index(Request $request): View
    {
        $periods = PoPeriod::orderByDesc('created_at')->get();

        $query = Order::with('poPeriod', 'items.product')->orderByDesc('created_at')->orderByDesc('id');

        if ($request->filled('po_period_id')) {
            $query->where('po_period_id', $request->input('po_period_id'));
        }

        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_whatsapp', 'like', "%{$search}%")
                    ->orWhere('order_number', 'like', "%{$search}%");
            });
        }

        // Small shop: the period's orders fit in memory, so the summary and
        // the status counts are worked out from one query.
        $all = $query->get();
        $live = $all->where('order_status', '!=', 'cancelled');
        $totalOf = fn ($orders) => $orders->sum(fn (Order $o) => $o->total());

        $summary = [
            'orders' => $live->count(),
            'bottles' => $live->sum(fn (Order $o) => $o->items->sum('qty')),
            'revenue' => $totalOf($live),
            'paid' => $totalOf($live->where('payment_status', 'paid')),
            'unpaid' => $totalOf($live->where('payment_status', '!=', 'paid')),
            'unpaidCount' => $live->where('payment_status', '!=', 'paid')->count(),
        ];

        $statusCounts = $all->countBy('order_status');

        $payment = $request->input('payment');
        $status = $request->input('status');

        $orders = $all
            ->when($payment === 'paid', fn ($c) => $c->where('payment_status', 'paid'))
            ->when($payment === 'unpaid', fn ($c) => $c->where('payment_status', '!=', 'paid'))
            ->when(in_array($status, self::STATUSES, true), fn ($c) => $c->where('order_status', $status))
            ->values();

        return view('admin.orders.index', [
            'orders' => $orders,
            'periods' => $periods,
            'selectedPeriodId' => $request->input('po_period_id'),
            'summary' => $summary,
            'statusCounts' => $statusCounts,
            'payment' => $payment,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(Order $order): View
    {
        $order->load('poPeriod', 'items.product');

        return view('admin.orders.show', [
            'order' => $order,
        ]);
    }

    public function markPaid(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $order->update(['payment_status' => 'paid']);

        return $this->backTo($request, $order, "Pesanan {$order->customer_name} ditandai sudah bayar.");
    }

    // Undo for a payment marked by mistake.
    public function markUnpaid(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $order->update(['payment_status' => 'unpaid']);

        return $this->backTo($request, $order, "Pesanan {$order->customer_name} ditandai belum bayar.");
    }

    /**
     * Changes made from the order list go back to the same list (filters
     * kept) and scroll to the order; the rest go to the order's page.
     */
    private function backTo(Request $request, Order $order, string $message): RedirectResponse|JsonResponse
    {
        // The order list sends these in the background and refreshes itself.
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        if ($request->input('from') === 'list') {
            $previous = strtok(url()->previous(), '#');
            $list = route('admin.orders');
            $target = str_starts_with($previous, $list) ? $previous : $list;

            return redirect()->to($target.'#order-'.$order->id)->with('status', $message);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', $message);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'order_status' => ['required', 'in:new,diproses,siap_diambil,selesai'],
        ]);

        // A cancelled order's stock has already been returned. Transitioning
        // it to any other status would make it "live" again without
        // re-reserving stock, so cancelled orders can never be revived here.
        if ($order->order_status === 'cancelled') {
            throw ValidationException::withMessages([
                'order_status' => 'Pesanan yang sudah dibatalkan tidak dapat diubah statusnya.',
            ]);
        }

        $order->update(['order_status' => $validated['order_status']]);

        $label = ['new' => 'Baru', 'diproses' => 'Diproses', 'siap_diambil' => 'Siap diambil', 'selesai' => 'Selesai'][$validated['order_status']];

        return $this->backTo($request, $order, "Status pesanan {$order->customer_name} diubah ke {$label}.");
    }

    /**
     * Cancel some (or all) bottles of one menu in an order, e.g. the buyer
     * changed their mind about one item. The rest of the order stays.
     */
    public function cancelItem(Request $request, Order $order, OrderItem $item): RedirectResponse
    {
        abort_unless($item->order_id === $order->id, 404);

        $validated = $request->validate([
            'qty' => ['required', 'integer', 'min:1', 'max:'.$item->qty],
        ], [
            'qty.max' => "Menu ini cuma {$item->qty} botol.",
        ]);
        $qty = (int) $validated['qty'];

        $result = DB::transaction(function () use ($order, $item, $qty) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $line = OrderItem::query()->lockForUpdate()->find($item->id);

            if (! $line || in_array($locked->order_status, ['cancelled', 'selesai'], true)) {
                return 'closed';
            }
            if ($qty > $line->qty) {
                return 'stale';
            }
            // Cancelling every bottle left is cancelling the order: use that
            // button, so the order gets its "Dibatalkan" status and reason.
            if ($locked->items()->sum('qty') - $qty < 1) {
                return 'last';
            }

            $this->stock->releaseItem($line, $qty);

            if ($qty >= $line->qty) {
                $line->ingredientUsages()->delete();
                $line->delete();
            } else {
                $line->update(['qty' => $line->qty - $qty]);
            }

            return 'done';
        });

        $errors = [
            'closed' => 'Pesanan yang sudah dibatalkan atau selesai tidak bisa diubah.',
            'stale' => 'Jumlah botolnya sudah berubah. Coba lagi.',
            'last' => 'Ini botol terakhir di pesanan. Kalau mau dibatalkan semua, pakai tombol Batalkan pesanan.',
        ];
        if (isset($errors[$result])) {
            throw ValidationException::withMessages(['qty' => $errors[$result]]);
        }

        $order->load('items');
        $rupiah = fn (int $amount) => 'Rp'.number_format($amount, 0, ',', '.');
        $variant = $item->variantLabel();
        $message = "{$qty} botol ".($item->product?->name ?? 'produk').($variant ? " ({$variant})" : '')
            .' dibatalkan, bahannya dikembalikan ke stok. Total pesanan sekarang '.$rupiah($order->total()).'.';

        if ($order->payment_status === 'paid') {
            $message .= ' Pesanan ini sudah dibayar, jangan lupa kembalikan '.$rupiah($qty * $item->unit_price)." ke {$order->customer_name}.";
        }

        return redirect()->route('admin.orders.show', $order)->with('status', $message);
    }

    public function cancel(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:200'],
        ]);
        $reason = trim((string) ($validated['cancel_reason'] ?? '')) ?: null;
        $wasPaid = $order->payment_status === 'paid';

        $wasCancelled = DB::transaction(function () use ($order, $reason) {
            // Re-fetch and lock the order row so two near-simultaneous cancel
            // requests can't both pass the guard and both return stock.
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($locked->order_status, ['cancelled', 'selesai'], true)) {
                return 'none';
            }

            $released = $this->stock->release($locked);

            $locked->update([
                'order_status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
            ]);

            return $released ? 'released' : 'nothing';
        });

        $message = match ($wasCancelled) {
            'released' => 'Pesanan dibatalkan dan bahan dikembalikan ke stok.',
            'nothing' => 'Pesanan dibatalkan. Pesanan ini dibuat sebelum stok bahan dicatat, jadi tidak ada bahan yang dikembalikan.',
            default => 'Pesanan tidak dapat dibatalkan (sudah dibatalkan atau selesai).',
        };

        if ($wasCancelled !== 'none' && $wasPaid) {
            $message .= " Pesanan ini sudah dibayar, jangan lupa kembalikan uangnya ke {$order->customer_name}.";
        }

        return $this->backTo($request, $order, $message);
    }
}
