{{--
    Two-step cancel: open, (optionally) write why, confirm. Used on the order
    list (from=list, saved in the background) and on the order page.
--}}
@php
    $fromList = ($from ?? null) === 'list';
    $paidOrder = $order->payment_status === 'paid';
@endphp
<details class="group {{ $fromList ? 'sm:ml-auto open:basis-full' : 'basis-full' }}" data-cancel>
    <summary class="inline-flex cursor-pointer list-none items-center rounded-full border border-charcoal/40 px-3 py-1 text-xs font-semibold text-charcoal hover:bg-oat-deep group-open:bg-oat-deep [&::-webkit-details-marker]:hidden">
        <span class="group-open:hidden">Batalkan pesanan</span>
        <span class="hidden group-open:inline">Tutup</span>
    </summary>

    <form action="{{ route('admin.orders.cancel', $order) }}" method="POST"
          class="mt-3 flex flex-col gap-3 rounded-brand border border-charcoal bg-surface p-4"
          @if ($fromList) data-quick @endif>
        @csrf
        @if ($fromList)
            <input type="hidden" name="from" value="list">
        @endif

        <p class="text-sm font-bold text-charcoal">Batalkan pesanan {{ $order->customer_name }}?</p>

        @if ($paidOrder)
            <p class="rounded-brand bg-amber-soft px-3 py-2 text-sm text-amber-text">
                Pesanan ini sudah dibayar Rp{{ number_format($order->total(), 0, ',', '.') }}. Uangnya perlu kamu kembalikan ke pembeli.
            </p>
        @endif

        <div class="flex flex-col gap-1">
            <label for="cancel_reason_{{ $order->id }}" class="text-xs font-semibold text-muted">Alasan (opsional, ikut terlihat di halaman Cek pesanan pembeli)</label>
            <input type="text" id="cancel_reason_{{ $order->id }}" name="cancel_reason" maxlength="200"
                   placeholder="Misal: bahan habis, pembeli minta batal"
                   class="rounded-brand border border-line px-3 py-2 text-sm text-charcoal focus:outline-none focus:ring-2 focus:ring-brand">
        </div>

        <p class="text-xs text-muted">Bahan pesanan ini dikembalikan ke stok. Pesanan yang sudah dibatalkan tidak bisa diaktifkan lagi.</p>

        <div>
            <button type="submit" class="rounded-full bg-charcoal px-4 py-2 text-sm font-semibold text-surface hover:opacity-90">
                Ya, batalkan pesanan
            </button>
        </div>
    </form>
</details>
