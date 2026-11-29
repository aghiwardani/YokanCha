<?php

namespace App\Support;

use App\Models\Order;

/**
 * Link that opens WhatsApp to the seller with the order already written out
 * (Figma "Cara pesan" step 03: "Pesan rapi terisi otomatis. Tinggal tekan
 * kirim."). Used after checkout and on "Cek pesanan" for unpaid orders.
 */
class OrderWhatsapp
{
    public static function url(Order $order, ?string $intro = null): string
    {
        return 'https://wa.me/'.Phone::normalize((string) config('yokancha.whatsapp'))
            .'?text='.rawurlencode(self::message($order, $intro));
    }

    public static function message(Order $order, ?string $intro = null): string
    {
        $rupiah = fn (int $amount) => 'Rp'.number_format($amount, 0, ',', '.');

        $lines = [
            $intro ?? 'Halo, aku mau konfirmasi pesanan PO YokanCha.',
            '',
            "No. pesanan: {$order->order_number}",
            "Nama: {$order->customer_name}",
            "WhatsApp: {$order->customer_whatsapp}",
            '',
        ];

        foreach ($order->items as $item) {
            $options = $item->variantLabel();

            $lines[] = "- {$item->qty}x ".($item->product?->name ?? 'Produk')
                .($options ? " ({$options})" : '')
                .' = '.$rupiah($item->qty * $item->unit_price);
        }

        $lines[] = '';
        $lines[] = 'Total: '.$rupiah($order->total());

        return implode("\n", $lines);
    }
}
