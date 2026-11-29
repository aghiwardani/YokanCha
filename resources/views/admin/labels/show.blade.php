@extends('layouts.admin')

@section('title', 'Label '.$period->name.' - YokanCha')

@php
    $orders = collect($labels)->groupBy('order_id');
    $btn = 'inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed';
@endphp

@section('admin-content')
<div class="min-h-screen bg-oat py-10 px-4 print:hidden">
    <div class="max-w-5xl mx-auto space-y-6">
        <div>
            <a href="{{ route('admin.periods.production', $period) }}" class="text-sm font-semibold text-brand underline">Kembali ke produksi</a>
            <h1 class="mt-2 text-3xl font-bold text-charcoal">Label botol {{ $period->name }}</h1>
            <p class="mt-1 text-sm text-muted">
                <span data-label-count>{{ count($labels) }}</span> label · 50 × 30 mm · satu label per botol
            </p>
        </div>

        @if ($labels === [])
            <div class="bg-surface rounded-brand border border-line p-8 text-center text-charcoal">Belum ada pesanan di periode ini.</div>
        @else
            {{-- Date and the three ways to print --}}
            <section class="bg-surface rounded-brand border border-line p-5 space-y-4">
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="tanggal" class="block text-xs font-semibold text-muted mb-1">Tanggal produksi</label>
                        <input type="date" id="tanggal" name="tanggal" value="{{ $made->format('Y-m-d') }}"
                               class="px-3 py-2 bg-surface border-2 border-brand rounded-brand text-sm focus:outline-none focus:ring-2 focus:ring-cta">
                    </div>
                    <button type="submit" class="{{ $btn }} border border-brand bg-surface text-brand hover:bg-sage-soft">Pakai tanggal ini</button>
                    <p class="text-xs text-muted basis-full">Best before = tanggal produksi + "Tahan berapa hari" di tiap produk (Master Data → Produk).</p>
                </form>

                <div class="grid gap-3 border-t border-line pt-4 sm:grid-cols-3">
                    <div class="space-y-2">
                        <button type="button" class="{{ $btn }} bg-brand text-surface hover:opacity-90" data-print-bluetooth>Cetak via Bluetooth</button>
                        <p class="text-xs text-muted">Langsung ke Niimbot dari Chrome / Edge di laptop. Nyalakan printer, lalu pilih di daftar. <span class="font-semibold">Beta</span>.</p>
                        <label class="flex items-center gap-2 text-xs text-muted">
                            Ketebalan
                            <select class="px-2 py-1 border border-line rounded-chip text-sm text-charcoal" data-density>
                                @foreach ([1, 2, 3, 4, 5] as $d)
                                    <option value="{{ $d }}" @selected($d === 3)>{{ $d }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="space-y-2">
                        <a href="{{ route('admin.periods.labels.xlsx', ['period' => $period, 'tanggal' => $made->format('Y-m-d')]) }}"
                           class="{{ $btn }} border border-brand bg-surface text-brand hover:bg-sage-soft">Download Excel</a>
                        <p class="text-xs text-muted">Untuk aplikasi NIIMBOT di laptop: Excel import / cetak massal. Semua pesanan, abaikan centang di bawah.</p>
                    </div>
                    <div class="space-y-2">
                        <button type="button" class="{{ $btn }} border border-brand bg-surface text-brand hover:bg-sage-soft" data-print-browser>Cetak lewat printer</button>
                        <p class="text-xs text-muted">Kalau driver Niimbot sudah terpasang di Windows. Pilih printer Niimbot dan kertas 50 × 30 mm.</p>
                    </div>
                </div>

                <p class="hidden rounded-brand bg-sage-soft px-4 py-3 text-sm text-charcoal" role="status" aria-live="polite" data-print-status></p>
            </section>

            {{-- Which orders to print --}}
            <section class="bg-surface rounded-brand border border-line p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold text-charcoal">Pesanan</h2>
                    <div class="flex gap-3 text-sm font-semibold text-brand">
                        <button type="button" class="underline" data-pick="all">Semua</button>
                        <button type="button" class="underline" data-pick="paid">Yang sudah bayar</button>
                        <button type="button" class="underline" data-pick="none">Kosongkan</button>
                    </div>
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($orders as $orderId => $bottles)
                        @php $first = $bottles->first(); @endphp
                        <label class="flex items-center gap-3 rounded-chip border border-line px-3 py-2 text-sm text-charcoal">
                            <input type="checkbox" class="h-4 w-4 rounded border-line text-brand" checked data-order-pick="{{ $orderId }}" data-paid="{{ $first['paid'] ? '1' : '0' }}">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">{{ $first['name'] }}</span>
                                <span class="block font-mono text-xs text-muted">{{ $first['order'] }} · {{ $bottles->count() }} botol</span>
                            </span>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold {{ $first['paid'] ? 'bg-sage-soft text-brand' : 'bg-amber-soft text-amber-text' }}">{{ $first['paid'] ? 'Lunas' : 'Belum' }}</span>
                        </label>
                    @endforeach
                </div>
            </section>

            {{-- Preview: exactly what the printer gets (black and white) --}}
            <section class="space-y-3">
                <h2 class="text-lg font-bold text-charcoal">Pratinjau</h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4" data-label-grid></div>
            </section>

            <details class="bg-surface rounded-brand border border-line p-5 text-sm text-charcoal">
                <summary class="cursor-pointer font-bold">Cara pakai Excel di aplikasi NIIMBOT</summary>
                <ol class="mt-3 list-decimal space-y-1 pl-5">
                    <li>Buka NIIMBOT di laptop, buat label baru 50 × 30 mm.</li>
                    <li>Tambahkan logo YokanCha sebagai gambar (<a href="{{ asset('images/brand/label-logo.png') }}" download class="font-semibold text-brand underline">download logo</a>).</li>
                    <li>Pilih Excel import, buka file dari tombol Download Excel.</li>
                    <li>Tambahkan teks dan sambungkan ke kolom: Nama, Menu, Varian, Dibuat, Best before, No pesanan, Botol.</li>
                    <li>Simpan sebagai template, lalu cetak semua baris. Template bisa dipakai lagi tiap periode.</li>
                </ol>
            </details>
        @endif
    </div>
</div>

{{-- Filled right before "Cetak lewat printer": one 50 × 30 mm page per label. --}}
<div class="hidden print:block" data-print-sheet></div>

<style>
    @media print {
        @page { size: 50mm 30mm; margin: 0; }
        html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        [data-print-sheet] img { display: block; width: 50mm; height: 30mm; break-after: page; page-break-after: always; }
    }
</style>

@if ($labels !== [])
<script>
(() => {
    const LABELS = @json($labels);
    // Same-origin paths: a logo from another host would make the canvas unreadable.
    const LOGO = @json(parse_url(asset('images/brand/label-logo.png'), PHP_URL_PATH));
    const LIB = @json(parse_url(asset('vendor/niimbluelib-0.49.1/niimbluelib.min.js'), PHP_URL_PATH));
    const MM_W = 50, MM_H = 30;

    const grid = document.querySelector('[data-label-grid]');
    const status = document.querySelector('[data-print-status]');
    const say = (text, tone = 'ok') => {
        status.textContent = text;
        status.classList.remove('hidden', 'bg-sage-soft', 'bg-amber-soft', 'text-amber-text');
        status.classList.add(...(tone === 'ok' ? ['bg-sage-soft'] : ['bg-amber-soft', 'text-amber-text']));
    };

    const logo = new Image();
    const ready = Promise.all([
        new Promise((resolve) => { logo.onload = resolve; logo.onerror = resolve; logo.src = LOGO; }),
        document.fonts.load('800 20px "Plus Jakarta Sans"'),
        document.fonts.load('700 20px "Plus Jakarta Sans"'),
        document.fonts.load('400 20px "Plus Jakarta Sans"'),
        document.fonts.load('20px Gloock'),
        document.fonts.load('500 20px "DM Mono"'),
    ].map((p) => p.catch(() => null)));

    // Text that shrinks until it fits, then ends with "…" if still too long.
    const fitText = (ctx, text, x, y, maxW, size, weight, family, align = 'left', min = 0.65) => {
        let s = size;
        const font = () => `${weight} ${s}px ${family}`;
        ctx.font = font();
        while (ctx.measureText(text).width > maxW && s > size * min) {
            s -= size * 0.04;
            ctx.font = font();
        }
        let t = text;
        while (ctx.measureText(t).width > maxW && t.length > 1) {
            t = t.slice(0, -2) + '…';
        }
        ctx.textAlign = align;
        ctx.fillText(t, x, y);
    };

    /**
     * One label, drawn in millimetres on a canvas of w × h pixels (the 50 mm
     * side is w). Ends in pure black and white: the printer prints every
     * non-white pixel, and the preview should look the same.
     */
    function drawLabel(label, w, h) {
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        const k = Math.min(w / MM_W, h / MM_H); // px per mm
        const ox = (w - MM_W * k) / 2;
        const oy = (h - MM_H * k) / 2;
        const mm = (v) => v * k;

        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, w, h);
        ctx.save();
        ctx.translate(ox, oy);
        ctx.fillStyle = '#000';
        ctx.textBaseline = 'alphabetic';

        const sans = '"Plus Jakarta Sans", Arial, sans-serif';
        const pad = 2;

        // Head: logo, wordmark, order number; bottle count on the right.
        if (logo.naturalWidth) ctx.drawImage(logo, mm(pad), mm(1.6), mm(7.2), mm(7.2));
        ctx.font = `${mm(3.1)}px Gloock, Georgia, serif`;
        ctx.textAlign = 'left';
        ctx.fillText('YOKANCHA', mm(10.2), mm(4.9));
        fitText(ctx, label.order, mm(10.2), mm(8.1), mm(25), mm(2.1), 500, '"DM Mono", monospace');
        fitText(ctx, label.bottle, mm(MM_W - pad), mm(5.6), mm(12), mm(3.6), 800, sans, 'right');
        ctx.font = `400 ${mm(1.7)}px ${sans}`;
        ctx.textAlign = 'right';
        ctx.fillText('botol', mm(MM_W - pad), mm(8.1));

        ctx.fillRect(mm(pad), mm(9.6), mm(MM_W - pad * 2), Math.max(1, mm(0.25)));

        // Body: who, what, which variant.
        const inner = mm(MM_W - pad * 2);
        fitText(ctx, label.name, mm(pad), mm(15), inner, mm(4.6), 800, sans);
        fitText(ctx, label.menu, mm(pad), mm(19.3), inner, mm(3.2), 700, sans);
        if (label.variant) fitText(ctx, label.variant, mm(pad), mm(22.9), inner, mm(2.55), 400, sans);

        // Foot: dates.
        ctx.fillRect(mm(pad), mm(24.6), mm(MM_W - pad * 2), Math.max(1, mm(0.2)));
        fitText(ctx, 'Dibuat ' + label.made, mm(pad), mm(27.8), mm(21), mm(2.2), 400, sans);
        fitText(ctx, 'Best before ' + label.best, mm(MM_W - pad), mm(27.8), mm(25), mm(2.3), 800, sans, 'right');
        ctx.restore();

        // Pure black / white (antialiasing would print as black anyway).
        const img = ctx.getImageData(0, 0, w, h);
        const d = img.data;
        for (let i = 0; i < d.length; i += 4) {
            const v = (0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]) < 140 ? 0 : 255;
            d[i] = d[i + 1] = d[i + 2] = v;
            d[i + 3] = 255;
        }
        ctx.putImageData(img, 0, 0);

        return canvas;
    }

    const picked = () => {
        const on = new Set([...document.querySelectorAll('[data-order-pick]:checked')].map((c) => Number(c.dataset.orderPick)));
        return LABELS.filter((l) => on.has(l.order_id));
    };

    // Preview at the B1 Pro's 300 dpi.
    const PREVIEW_W = Math.round(MM_W / 25.4 * 300), PREVIEW_H = Math.round(MM_H / 25.4 * 300);
    function renderPreview() {
        const list = picked();
        document.querySelector('[data-label-count]').textContent = list.length;
        grid.innerHTML = '';
        list.forEach((label) => {
            const c = drawLabel(label, PREVIEW_W, PREVIEW_H);
            c.className = 'w-full h-auto rounded-md border border-line bg-white shadow-sm';
            c.setAttribute('role', 'img');
            c.setAttribute('aria-label', `${label.name}, ${label.menu}, botol ${label.bottle}`);
            grid.appendChild(c);
        });
        if (!list.length) grid.innerHTML = '<p class="col-span-full text-sm text-muted">Tidak ada pesanan yang dicentang.</p>';
    }

    document.addEventListener('change', (e) => { if (e.target.matches('[data-order-pick]')) renderPreview(); });
    document.querySelectorAll('[data-pick]').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('[data-order-pick]').forEach((c) => {
            c.checked = b.dataset.pick === 'all' || (b.dataset.pick === 'paid' && c.dataset.paid === '1');
        });
        renderPreview();
    }));

    // Browser print: one image per page, sized 50 × 30 mm.
    document.querySelector('[data-print-browser]').addEventListener('click', async () => {
        await ready;
        const list = picked();
        if (!list.length) return say('Centang minimal satu pesanan dulu.', 'warn');
        const sheet = document.querySelector('[data-print-sheet]');
        sheet.innerHTML = '';
        list.forEach((label) => {
            const img = new Image();
            img.src = drawLabel(label, PREVIEW_W, PREVIEW_H).toDataURL('image/png');
            sheet.appendChild(img);
        });
        window.print();
    });

    // Bluetooth: NiimBlueLib (unofficial, MIT) talks to the printer from Chrome / Edge.
    let lib;
    const loadLib = () => lib ? Promise.resolve(lib) : new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = LIB;
        s.onload = () => (lib = window.niimbluelib) ? resolve(lib) : reject(new Error('Library tidak termuat.'));
        s.onerror = () => reject(new Error('Library tidak termuat.'));
        document.head.appendChild(s);
    });

    const btButton = document.querySelector('[data-print-bluetooth]');
    btButton.addEventListener('click', async () => {
        if (!navigator.bluetooth) {
            return say('Browser ini belum bisa Bluetooth. Pakai Chrome atau Edge di laptop, dan buka lewat https.', 'warn');
        }
        const list = picked();
        if (!list.length) return say('Centang minimal satu pesanan dulu.', 'warn');

        btButton.disabled = true;
        let client;
        let task;
        try {
            await ready;
            const nb = await loadLib();
            say('Pilih printer Niimbot di jendela yang muncul…');
            client = new nb.NiimbotBluetoothClient();
            await client.connect();

            const meta = client.getModelMetadata();
            const dpmm = (meta?.dpi ?? 203) / 25.4;
            const direction = meta?.printDirection ?? 'top';
            // The 50 mm side runs across the print head; it is a bit narrower (48 mm).
            let w = Math.round(MM_W * dpmm);
            if (meta?.printheadPixels) w = Math.min(w, meta.printheadPixels);
            const h = Math.round(MM_H * dpmm);

            task = client.protocol.newPrintTask(client.getPrintTaskType() ?? 'B1', {
                totalPages: list.length,
                density: Number(document.querySelector('[data-density]').value) || 3,
                labelType: nb.LabelType.WithGaps,
            });
            await task.printInit();
            for (let i = 0; i < list.length; i++) {
                say(`Mencetak label ${i + 1} dari ${list.length}…`);
                const encoded = nb.ImageEncoder.encodeCanvas(drawLabel(list[i], w, h), nb.PageColorType.SingleColor, direction);
                await task.printPage(encoded, 1);
                await task.waitForPageFinished();
            }
            await task.waitForFinished();
            say(`Selesai, ${list.length} label tercetak.`);
        } catch (e) {
            const msg = String(e?.message || e);
            say(/cancel|chosen|User/i.test(msg) ? 'Batal memilih printer.' : 'Gagal mencetak: ' + msg, 'warn');
        } finally {
            try { if (task) await client.protocol.printEnd(); } catch {}
            try { if (client) await client.disconnect(); } catch {}
            btButton.disabled = false;
        }
    });

    ready.then(renderPreview);
})();
</script>
@endif
@endsection
