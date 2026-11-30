@extends('layouts.admin')

@section('title', 'Detail Pesanan - YokanCha')

@section('admin-content')
<div class="min-h-screen bg-oat py-12 px-4">
    <div class="max-w-3xl mx-auto space-y-8">
        <div class="flex items-center justify-between">
            <h1 class="text-3xl font-bold text-charcoal">Detail Pesanan</h1>
            <a href="{{ route('admin.orders') }}" class="text-sm font-semibold text-charcoal underline">
                Kembali
            </a>
        </div>

        @if (session('status'))
            <div class="p-4 bg-brand bg-opacity-10 border-2 border-brand rounded-brand text-charcoal text-sm">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 bg-amber-soft border-2 border-cta rounded-brand text-amber-text text-sm" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="bg-surface rounded-brand shadow-sm p-8 space-y-6">
            <div>
                <p class="font-semibold text-charcoal text-lg">{{ $order->order_number }}</p>
                <p class="text-sm text-charcoal opacity-75">
                    {{ $order->customer_name }} &mdash; {{ $order->customer_whatsapp }}
                </p>
                <details class="group my-1" data-customer-edit @if ($errors->has('customer_name') || $errors->has('customer_whatsapp')) open @endif>
                    <summary class="inline-flex cursor-pointer list-none text-xs font-semibold text-brand underline [&::-webkit-details-marker]:hidden">
                        <span class="group-open:hidden">Ubah nama / WhatsApp</span>
                        <span class="hidden group-open:inline">Tutup</span>
                    </summary>
                    <form action="{{ route('admin.orders.customer', $order) }}" method="POST" class="mt-2 flex flex-wrap items-end gap-3 rounded-brand bg-oat p-3">
                        @csrf
                        <label class="flex flex-col gap-1 text-xs font-semibold text-muted">
                            Nama
                            <input type="text" name="customer_name" maxlength="255" required value="{{ old('customer_name', $order->customer_name) }}"
                                   class="rounded-brand border border-line bg-surface px-2 py-1.5 text-sm text-charcoal">
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-semibold text-muted">
                            WhatsApp
                            <input type="tel" name="customer_whatsapp" maxlength="30" required value="{{ old('customer_whatsapp', $order->customer_whatsapp) }}"
                                   class="rounded-brand border border-line bg-surface px-2 py-1.5 text-sm text-charcoal">
                        </label>
                        <button type="submit" class="rounded-full bg-brand px-4 py-1.5 text-sm font-semibold text-surface hover:opacity-90">Simpan</button>
                    </form>
                </details>
                <p class="text-xs text-charcoal opacity-60">
                    Periode: {{ optional($order->poPeriod)->name }}
                </p>
            </div>

            <div class="flex gap-2">
                <span class="inline-block px-3 py-1 text-xs font-semibold rounded-brand {{ $order->payment_status === 'paid' ? 'bg-sage-soft text-brand' : 'bg-amber-soft text-amber-text' }}">
                    {{ $order->payment_status === 'paid' ? 'Sudah Bayar' : 'Belum Bayar' }}
                </span>
                <span class="inline-block px-3 py-1 text-xs font-semibold rounded-brand bg-charcoal text-surface">
                    @switch($order->order_status)
                        @case('new') Baru @break
                        @case('diproses') Diproses @break
                        @case('siap_diambil') Siap Diambil @break
                        @case('selesai') Selesai @break
                        @case('cancelled') Dibatalkan @break
                        @default {{ $order->order_status }}
                    @endswitch
                </span>
            </div>

            @if ($order->order_status === 'cancelled')
                <div class="rounded-brand bg-oat-deep px-4 py-3 text-sm text-charcoal" data-cancel-info>
                    <p class="font-semibold">
                        Dibatalkan{{ $order->cancelled_at ? ' '.$order->cancelled_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H.i') : '' }}
                    </p>
                    <p class="mt-0.5 text-muted">Alasan: {{ $order->cancel_reason ?: 'tidak ditulis' }}</p>
                    @if ($order->payment_status === 'paid')
                        <p class="mt-2 text-amber-text">Pesanan ini sudah dibayar. Pastikan uangnya sudah dikembalikan ke pembeli.</p>
                    @endif
                </div>
            @endif

            <div>
                <h2 class="text-lg font-bold text-charcoal mb-3">Item Pesanan</h2>
                @php
                    // Per-menu cancel only while the order is still running and
                    // something would be left (the last bottle = cancel the order).
                    $editable = ! in_array($order->order_status, ['cancelled', 'selesai'], true);
                    $bottles = $order->items->sum('qty');
                @endphp
                <div class="space-y-2">
                    @foreach ($order->items as $item)
                        <div class="border-2 border-brand rounded-brand p-3">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-charcoal">{{ optional($item->product)->name }}</p>
                                    <p class="text-xs text-charcoal opacity-60">
                                        {{ $item->size }} / {{ $item->sweetness }}{{ $item->extra_matcha ? ' / Extra matcha' : '' }} &mdash; Qty: {{ $item->qty }}
                                    </p>
                                </div>
                                <p class="font-semibold text-charcoal">
                                    Rp{{ number_format($item->unit_price * $item->qty, 0, ',', '.') }}
                                </p>
                            </div>

                            @if ($editable && $item->product)
                                @php
                                    $p = $item->product;
                                    $sizeChoices = $p->sizesSmallestFirst() ?: ['-'];
                                    $sweetChoices = array_keys($p->sweetnessLeastFirst()) ?: ['-'];
                                    $extraPrices = $p->extraMatchaPrices();
                                    $errorsHere = (int) old('item_id') === $item->id;
                                @endphp
                                <details class="group mt-2" data-item-edit @if ($errorsHere) open @endif>
                                    <summary class="inline-flex cursor-pointer list-none rounded-full border border-brand px-3 py-0.5 text-xs font-semibold text-brand hover:bg-sage-soft group-open:bg-sage-soft [&::-webkit-details-marker]:hidden">
                                        <span class="group-open:hidden">Ubah pilihan</span>
                                        <span class="hidden group-open:inline">Tutup</span>
                                    </summary>
                                    <form action="{{ route('admin.orders.items.update', [$order, $item]) }}" method="POST"
                                          class="mt-2 grid grid-cols-2 gap-3 rounded-brand bg-sage-soft/60 p-3 sm:grid-cols-4">
                                        @csrf
                                        <input type="hidden" name="item_id" value="{{ $item->id }}">
                                        @if (count($sizeChoices) > 1 || $sizeChoices[0] !== '-')
                                            <label class="flex flex-col gap-1 text-xs font-semibold text-muted">
                                                Ukuran
                                                <select name="size" class="rounded-brand border border-line bg-surface px-2 py-1.5 text-sm text-charcoal">
                                                    @foreach ($sizeChoices as $s)
                                                        <option value="{{ $s }}" @selected(($errorsHere ? old('size') : $item->size) === $s)>{{ $s }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        @else
                                            <input type="hidden" name="size" value="-">
                                        @endif
                                        @if (count($sweetChoices) > 1 || $sweetChoices[0] !== '-')
                                            <label class="flex flex-col gap-1 text-xs font-semibold text-muted">
                                                Manis
                                                <select name="sweetness" class="rounded-brand border border-line bg-surface px-2 py-1.5 text-sm text-charcoal">
                                                    @foreach ($sweetChoices as $s)
                                                        <option value="{{ $s }}" @selected(($errorsHere ? old('sweetness') : $item->sweetness) === $s)>{{ $s }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        @else
                                            <input type="hidden" name="sweetness" value="-">
                                        @endif
                                        <label class="flex flex-col gap-1 text-xs font-semibold text-muted">
                                            Jumlah botol
                                            <input type="number" name="qty" min="1" max="999" value="{{ $errorsHere ? old('qty') : $item->qty }}"
                                                   class="rounded-brand border border-line bg-surface px-2 py-1.5 text-sm text-charcoal">
                                        </label>
                                        @if ($extraPrices)
                                            <label class="flex items-center gap-2 self-end pb-1.5 text-sm text-charcoal">
                                                <input type="hidden" name="extra" value="0">
                                                <input type="checkbox" name="extra" value="1" @checked($errorsHere ? old('extra') : $item->extra_matcha)>
                                                Extra matcha
                                            </label>
                                        @endif
                                        <label class="col-span-full flex items-center gap-2 text-xs text-muted">
                                            <input type="checkbox" name="allow_short" value="1" @checked($errorsHere && old('allow_short'))>
                                            Tetap simpan walau stok kurang (botolnya sudah dibuat)
                                        </label>
                                        <div class="col-span-full flex flex-wrap items-center gap-3">
                                            <button type="submit" class="rounded-full bg-brand px-4 py-1.5 text-sm font-semibold text-surface hover:opacity-90">Simpan perubahan</button>
                                            <p class="text-xs text-muted">Ganti tingkat manis atau jumlah tidak mengubah harga per botol. Ganti ukuran atau extra matcha memakai harga yang berlaku sekarang. Stok bahan ikut disesuaikan.</p>
                                        </div>
                                    </form>
                                </details>
                            @endif

                            @if ($editable && $bottles > 1)
                                @php $most = min($item->qty, $bottles - 1); @endphp
                                <details class="group mt-2" data-item-cancel>
                                    <summary class="inline-flex cursor-pointer list-none rounded-full border border-charcoal/40 px-3 py-0.5 text-xs font-semibold text-charcoal hover:bg-oat-deep group-open:bg-oat-deep [&::-webkit-details-marker]:hidden">
                                        <span class="group-open:hidden">Batalkan menu ini</span>
                                        <span class="hidden group-open:inline">Tutup</span>
                                    </summary>
                                    <form action="{{ route('admin.orders.items.cancel', [$order, $item]) }}" method="POST"
                                          class="mt-2 flex flex-wrap items-end gap-3 rounded-brand bg-oat p-3">
                                        @csrf
                                        @if ($most > 1)
                                            <div class="flex flex-col gap-1">
                                                <label for="qty_{{ $item->id }}" class="text-xs font-semibold text-muted">Berapa botol?</label>
                                                <select id="qty_{{ $item->id }}" name="qty" class="rounded-brand border border-line bg-surface px-3 py-1.5 text-sm">
                                                    @for ($n = 1; $n <= $most; $n++)
                                                        <option value="{{ $n }}" @selected($n === $most)>{{ $n }} dari {{ $item->qty }} botol</option>
                                                    @endfor
                                                </select>
                                            </div>
                                        @else
                                            <input type="hidden" name="qty" value="1">
                                            <p class="text-sm text-charcoal">Batalkan 1 botol {{ optional($item->product)->name }}?</p>
                                        @endif
                                        <button type="submit" class="rounded-full bg-charcoal px-4 py-1.5 text-sm font-semibold text-surface hover:opacity-90">
                                            Ya, batalkan
                                        </button>
                                        <p class="basis-full text-xs text-muted">
                                            Bahannya dikembalikan ke stok dan total pesanan ikut berkurang.
                                            @if ($order->payment_status === 'paid') Pesanan ini sudah dibayar, selisihnya perlu kamu kembalikan ke pembeli. @endif
                                        </p>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap gap-3 pt-4 border-t-2 border-brand">
                @if ($order->payment_status !== 'paid')
                    <form action="{{ route('admin.orders.mark-paid', $order) }}" method="POST">
                        @csrf
                        <button
                            type="submit"
                            class="px-4 py-2 bg-cta text-surface font-semibold rounded-brand hover:bg-opacity-90 transition duration-200"
                        >
                            Tandai Sudah Bayar
                        </button>
                    </form>
                @else
                    <form action="{{ route('admin.orders.mark-unpaid', $order) }}" method="POST">
                        @csrf
                        <button
                            type="submit"
                            class="px-4 py-2 border-2 border-cta text-amber-text font-semibold rounded-brand hover:bg-amber-soft transition duration-200"
                        >
                            Tandai Belum Bayar
                        </button>
                    </form>
                @endif

                @if ($order->order_status !== 'cancelled')
                    <form action="{{ route('admin.orders.status', $order) }}" method="POST" class="flex items-center gap-2">
                        @csrf
                        <select
                            name="order_status"
                            class="px-3 py-2 border-2 border-brand rounded-brand focus:outline-none focus:ring-2 focus:ring-cta"
                        >
                            <option value="new" @selected($order->order_status === 'new')>Baru</option>
                            <option value="diproses" @selected($order->order_status === 'diproses')>Diproses</option>
                            <option value="siap_diambil" @selected($order->order_status === 'siap_diambil')>Siap Diambil</option>
                            <option value="selesai" @selected($order->order_status === 'selesai')>Selesai</option>
                        </select>
                        <button
                            type="submit"
                            class="px-4 py-2 bg-brand text-surface font-semibold rounded-brand hover:bg-opacity-90 transition duration-200"
                        >
                            Ubah Status
                        </button>
                    </form>

                    @if ($order->order_status !== 'selesai')
                        @include('admin.orders._cancel', ['order' => $order])
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
