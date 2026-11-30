@extends('layouts.app')

@section('title', 'Cek Pesanan - YokanCha')

@php
    $paymentLabels = ['unpaid' => 'Belum bayar', 'paid' => 'Sudah bayar'];
    $statusLabels = [
        'new' => 'Baru',
        'diproses' => 'Diproses',
        'siap_diambil' => 'Siap diambil',
        'selesai' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];
@endphp

@section('content')
    <main class="yc-container flex max-w-[800px] flex-col gap-6 py-10 lg:py-16">
        <div class="flex flex-col gap-3">
            <h1 class="yc-h2">Cek pesanan</h1>
            <p class="text-base leading-[26px] text-muted">Masukin nomor pesanan dan nomor WhatsApp yang kamu pakai waktu pesan.</p>
        </div>

        @include('partials.errors')

        <form action="{{ route('orders.lookup.search') }}" method="POST" class="flex flex-col gap-5 rounded-card border border-charcoal bg-surface p-5 lg:p-6">
            @csrf

            <div class="flex flex-col gap-2">
                <label for="order_number" class="yc-mono text-muted">Nomor pesanan</label>
                <input
                    type="text"
                    id="order_number"
                    name="order_number"
                    value="{{ old('order_number', request('order_number')) }}"
                    placeholder="YC-1-ABCDEF"
                    required
                    class="rounded-brand border border-charcoal bg-surface px-4 py-3 text-base uppercase text-charcoal focus:outline focus:outline-2 focus:outline-brand"
                />
            </div>

            <div class="flex flex-col gap-2">
                <label for="customer_whatsapp" class="yc-mono text-muted">Nomor WhatsApp</label>
                <input
                    type="tel"
                    id="customer_whatsapp"
                    name="customer_whatsapp"
                    value="{{ old('customer_whatsapp', request('customer_whatsapp')) }}"
                    placeholder="081234567890"
                    inputmode="tel"
                    required
                    class="rounded-brand border border-charcoal bg-surface px-4 py-3 text-base text-charcoal focus:outline focus:outline-2 focus:outline-brand"
                />
            </div>

            <button type="submit" class="yc-btn-cta self-start">Cari pesanan</button>
        </form>

        @if (! empty($searched))
            @if ($order)
                <section class="flex flex-col gap-4 rounded-card border border-charcoal bg-surface p-5 lg:p-6" aria-live="polite">
                    <div>
                        <p class="yc-mono text-muted">Nomor pesanan</p>
                        <p class="mt-1 font-display text-[32px] leading-9 text-brand">{{ $order->order_number }}</p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="rounded-brand bg-sage-soft p-4">
                            <p class="yc-mono text-muted">Pembayaran</p>
                            <p class="mt-1 text-lg font-bold text-charcoal">{{ $paymentLabels[$order->payment_status] ?? $order->payment_status }}</p>
                        </div>
                        <div class="rounded-brand bg-sage-soft p-4">
                            <p class="yc-mono text-muted">Status pesanan</p>
                            <p class="mt-1 text-lg font-bold text-charcoal">{{ $statusLabels[$order->order_status] ?? $order->order_status }}</p>
                        </div>
                    </div>

                    @if ($order->order_status === 'cancelled')
                        <div class="rounded-brand bg-oat-deep px-4 py-3 text-sm leading-[22px] text-charcoal" data-cancel-info>
                            <p class="font-bold">Pesanan ini dibatalkan.</p>
                            @if ($order->cancel_reason)
                                <p class="mt-0.5">Alasannya: {{ $order->cancel_reason }}</p>
                            @endif
                            <p class="mt-0.5 text-muted">
                                {{ $order->payment_status === 'paid' ? 'Uang yang sudah kamu transfer aku kembalikan. Kalau belum masuk, kabari aku lewat WhatsApp ya.' : 'Kalau ada pertanyaan, kabari aku lewat WhatsApp ya.' }}
                            </p>
                        </div>
                    @endif

                    <div class="flex flex-col">
                        @foreach ($order->items as $item)
                            <div class="flex items-start justify-between gap-4 border-t border-line py-3">
                                <div>
                                    <p class="font-bold text-charcoal">{{ $item->product->name }}</p>
                                    <p class="text-sm leading-[22px] text-muted">{{ $item->size }} · {{ $item->sweetness }}{{ $item->extra_matcha ? ' · Extra matcha' : '' }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-charcoal">{{ $item->qty }} botol</p>
                                    <p class="text-sm text-muted">@ Rp{{ number_format($item->unit_price, 0, ',', '.') }}</p>
                                </div>
                            </div>
                        @endforeach
                        <div class="flex items-center justify-between border-t border-line pt-4">
                            <span class="font-bold text-charcoal">Total</span>
                            <span class="text-xl font-extrabold leading-5 text-charcoal">Rp{{ number_format($order->total(), 0, ',', '.') }}</span>
                        </div>
                    </div>
                </section>

                {{-- Not paid yet (and not cancelled): where to transfer, then send the proof. --}}
                @if ($order->payment_status !== 'paid' && $order->order_status !== 'cancelled')
                    @php $payment = config('yokancha.payment'); @endphp
                    <section class="flex flex-col gap-4 rounded-card border border-charcoal bg-amber-soft p-5 lg:p-6" data-pay-info>
                        <div>
                            <h2 class="font-display text-[25px] leading-7 text-charcoal">Belum lunas, ini cara bayarnya</h2>
                            <p class="mt-1 text-sm leading-[22px] text-muted">Pesanan diproses setelah pembayarannya aku cek.</p>
                        </div>

                        <dl class="grid grid-cols-1 gap-3 rounded-brand bg-surface p-4 sm:grid-cols-2">
                            <div>
                                <dt class="yc-mono text-muted">Transfer</dt>
                                <dd class="mt-1 text-2xl font-extrabold text-charcoal">Rp{{ number_format($order->total(), 0, ',', '.') }}</dd>
                            </div>
                            <div>
                                <dt class="yc-mono text-muted">Ke {{ $payment['bank'] }}</dt>
                                <dd class="mt-1 flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xl font-bold tracking-wide text-charcoal" data-account>{{ $payment['account_number'] }}</span>
                                    <button type="button" class="rounded-chip border border-charcoal px-2.5 py-1 text-xs font-bold text-charcoal hover:bg-oat" data-copy-account>Salin</button>
                                </dd>
                                <dd class="mt-0.5 text-sm text-muted">a.n. {{ $payment['account_name'] }}</dd>
                            </div>
                        </dl>

                        <ol class="flex flex-col gap-1 text-base leading-[26px] text-charcoal">
                            <li>1. Transfer pas <strong>Rp{{ number_format($order->total(), 0, ',', '.') }}</strong> ke rekening di atas.</li>
                            <li>2. Kirim bukti transfernya ke WhatsApp aku lewat tombol di bawah.</li>
                            <li>3. Setelah aku cek, status di halaman ini berubah jadi <strong>Sudah bayar</strong>.</li>
                        </ol>

                        <div>
                            <a href="{{ \App\Support\OrderWhatsapp::url($order, 'Halo, aku mau kirim bukti transfer pesanan PO YokanCha.') }}" target="_blank" rel="noopener" class="yc-btn-cta">Kirim bukti transfer</a>
                        </div>
                    </section>
                    <script>
                        document.querySelector('[data-copy-account]')?.addEventListener('click', async (e) => {
                            const number = document.querySelector('[data-account]').textContent.replace(/\D/g, '');
                            try {
                                await navigator.clipboard.writeText(number);
                                e.target.textContent = 'Tersalin';
                            } catch {
                                e.target.textContent = 'Salin manual';
                            }
                            setTimeout(() => { e.target.textContent = 'Salin'; }, 2000);
                        });
                    </script>
                @elseif ($order->payment_status === 'paid')
                    <p class="rounded-brand bg-sage-soft px-5 py-4 text-sm text-charcoal">Pembayaran sudah aku terima. Makasih! Tinggal tunggu kabar pesanannya siap diambil di kantor.</p>
                @endif
            @else
                <section class="flex flex-col items-center gap-3 rounded-card border border-charcoal bg-surface px-8 py-10 text-center" aria-live="polite">
                    <p class="font-display text-[25px] leading-7 text-charcoal">Pesanannya nggak ketemu</p>
                    <p class="text-base leading-[26px] text-muted">Cek lagi nomor pesanan dan nomor WhatsApp-nya.</p>
                </section>
            @endif
        @endif
    </main>
@endsection
