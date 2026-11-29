{{--
    Bahan: a short "Tambah bahan" form, then the ingredients grouped by kind
    (matcha, susu, pemanis, air, lainnya). Each row shows the purchase price,
    the price per g / ml and which products use it; it opens into its edit
    panel. "_form" tells which form a failed submit came from, so old input
    lands only there.
--}}
@php
    $roles = App\Models\Ingredient::ROLES;
    $num = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d, ',', '.'), '0'), ',');
    $plain = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    $addFailed = old('_form') === 'ingredient-new';
    $roleOrder = array_keys($roles);
    $groups = $ingredients->groupBy(fn ($i) => $i->role())->sortKeysUsing(fn ($a, $b) => array_search($a, $roleOrder) <=> array_search($b, $roleOrder));
    $groupTitle = ['matcha' => 'Matcha', 'susu' => 'Susu', 'gula' => 'Pemanis', 'air' => 'Air', 'biasa' => 'Bahan lain'];
    $noPrice = $ingredients->filter(fn ($i) => $i->unitPrice() === null);
@endphp

<section id="bahan" role="tabpanel" aria-labelledby="tab-bahan" class="scroll-mt-8 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-xl">
            <p class="text-sm leading-6 text-muted">Bahan baku untuk resep. Stoknya diisi di tiap periode, harga belinya dipakai untuk menghitung HPP.</p>
            <p class="mt-1 flex flex-wrap gap-x-3 text-sm">
                <span class="font-semibold text-charcoal">{{ $ingredients->count() }} bahan</span>
                @if ($noPrice->isNotEmpty())
                    <span class="text-amber-text">{{ $noPrice->count() }} belum ada harga beli</span>
                @endif
            </p>
        </div>
        @if ($ingredients->count() > 6)
            <input type="search" placeholder="Cari bahan…" aria-label="Cari bahan" data-ingredient-search
                   class="w-full rounded-chip border border-line bg-surface px-3 py-2 text-sm sm:w-56 focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/30" />
        @endif
    </div>

    {{-- Add --}}
    <details class="group rounded-brand border border-line bg-surface" @if ($addFailed || $ingredients->isEmpty()) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3 text-sm font-bold text-charcoal [&::-webkit-details-marker]:hidden">
            <span>+ Tambah bahan</span>
            <svg class="h-4 w-4 text-brand transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.2a.75.75 0 0 1 1.06 0L10 10.94l3.74-3.74a.75.75 0 1 1 1.06 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0L5.2 8.26a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
        </summary>
        <form action="{{ route('admin.ingredients.store') }}" method="POST" class="border-t border-line px-4 py-4">
            @csrf
            <input type="hidden" name="_form" value="ingredient-new" />
            @if ($addFailed && $errors->any())
                <ul class="mb-3 space-y-1 rounded-chip bg-red-50 px-3 py-2 text-sm text-red-700">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @include('admin.master._ingredient_fields', [
                'id' => 'new_ingredient',
                'roles' => $roles,
                'v' => [
                    'name' => $addFailed ? old('name') : '',
                    'unit' => $addFailed ? old('unit', 'ml') : 'ml',
                    'role' => $addFailed ? old('role', 'biasa') : 'biasa',
                    'pack_size' => $addFailed ? old('pack_size') : '',
                    'pack_price' => $addFailed ? old('pack_price') : '',
                ],
                'submit' => 'Tambah bahan',
                'primary' => true,
            ])
        </form>
    </details>

    @if ($ingredients->isEmpty())
        <div class="rounded-brand border border-line bg-surface px-6 py-12 text-center">
            <p class="font-bold text-charcoal">Belum ada bahan.</p>
            <p class="mt-1 text-sm text-muted">Tambahkan bahan di atas, misalnya matcha, susu, dan gula cair.</p>
        </div>
    @endif

    @foreach ($groups as $role => $list)
        <div class="overflow-hidden rounded-brand border border-line bg-surface" data-ingredient-group>
            <div class="flex items-baseline justify-between gap-3 border-b border-line bg-oat px-5 py-2.5">
                <h3 class="text-sm font-bold text-charcoal">{{ $groupTitle[$role] }} <span class="font-normal text-muted">({{ $list->count() }})</span></h3>
                <p class="hidden text-xs text-muted sm:block">{{ $roles[$role][1] }}</p>
            </div>
            <div class="hidden grid-cols-[minmax(0,1.6fr)_minmax(0,1.2fr)_7rem_minmax(0,2fr)_4.5rem] gap-4 px-5 pt-2 text-xs font-bold text-muted sm:grid">
                <span>Bahan</span>
                <span>Harga beli</span>
                <span>Per satuan</span>
                <span>Dipakai di</span>
                <span></span>
            </div>
            <div class="divide-y divide-line">
                @foreach ($list as $ingredient)
                    @php
                        $failed = old('_form') === 'ingredient-row-'.$ingredient->id;
                        $info = $ingredientInfo[$ingredient->id];
                        $unitPrice = $ingredient->unitPrice();
                        $names = $info['product_names'];
                        $usage = collect([
                            $info['products'] ? "resep {$info['products']} produk" : null,
                            $info['periods'] ? "stok {$info['periods']} periode" : null,
                            $info['ordered'] ? 'pesanan' : null,
                        ])->filter();
                    @endphp
                    <details class="group" @if ($failed) open @endif data-ingredient-row data-name="{{ mb_strtolower($ingredient->name) }}">
                        <summary class="grid cursor-pointer list-none grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 px-5 py-3.5 transition hover:bg-oat focus:outline-none focus-visible:bg-oat sm:grid-cols-[minmax(0,1.6fr)_minmax(0,1.2fr)_7rem_minmax(0,2fr)_4.5rem] sm:items-center [&::-webkit-details-marker]:hidden">
                            <span class="min-w-0">
                                <span class="block truncate font-bold text-charcoal">{{ $ingredient->name }}</span>
                                <span class="block text-xs text-muted">dalam {{ $ingredient->unit === 'g' ? 'gram' : 'ml' }}</span>
                            </span>
                            <span class="col-start-1 text-sm sm:col-start-auto">
                                @if ($unitPrice !== null)
                                    <span class="text-charcoal">Rp{{ number_format($ingredient->pack_price, 0, ',', '.') }}</span>
                                    <span class="text-muted">per {{ $num($ingredient->pack_size) }} {{ $ingredient->unit }}</span>
                                @else
                                    <span class="rounded-full bg-amber-soft px-2 py-0.5 text-xs font-bold text-amber-text">Belum ada harga</span>
                                @endif
                            </span>
                            <span class="col-start-1 text-sm font-semibold text-charcoal sm:col-start-auto">
                                @if ($unitPrice !== null)
                                    Rp{{ $num($unitPrice, $unitPrice < 10 ? 2 : 0) }}<span class="font-normal text-muted">/{{ $ingredient->unit }}</span>
                                @else
                                    <span class="font-normal text-muted">–</span>
                                @endif
                            </span>
                            <span class="col-start-1 text-sm sm:col-start-auto">
                                @if ($names !== [])
                                    <span class="text-charcoal">{{ implode(', ', array_slice($names, 0, 3)) }}</span>@if (count($names) > 3)<span class="text-muted"> +{{ count($names) - 3 }} lagi</span>@endif
                                @else
                                    <span class="text-muted">Belum ada di resep</span>
                                @endif
                            </span>
                            <span class="col-start-2 row-span-4 row-start-1 flex items-center justify-end gap-1 text-sm font-bold text-brand sm:col-start-auto sm:row-span-1 sm:row-start-auto">
                                <span class="group-open:hidden">Ubah</span>
                                <span class="hidden group-open:inline">Tutup</span>
                                <svg class="h-4 w-4 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.2a.75.75 0 0 1 1.06 0L10 10.94l3.74-3.74a.75.75 0 1 1 1.06 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0L5.2 8.26a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                            </span>
                        </summary>

                        <div class="border-t border-dashed border-line bg-oat/60 px-5 py-4">
                            <form action="{{ route('admin.ingredients.update', $ingredient) }}" method="POST">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="_form" value="ingredient-row-{{ $ingredient->id }}" />
                                @if ($failed && $errors->any())
                                    <ul class="mb-3 space-y-1 rounded-chip bg-red-50 px-3 py-2 text-sm text-red-700">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                @include('admin.master._ingredient_fields', [
                                    'id' => 'ingredient_'.$ingredient->id,
                                    'roles' => $roles,
                                    'v' => [
                                        'name' => $failed ? old('name') : $ingredient->name,
                                        'unit' => $failed ? old('unit') : $ingredient->unit,
                                        'role' => $failed ? old('role', $ingredient->role()) : $ingredient->role(),
                                        'pack_size' => $failed ? old('pack_size') : $plain($ingredient->pack_size),
                                        'pack_price' => $failed ? old('pack_price') : $ingredient->pack_price,
                                    ],
                                    'submit' => 'Simpan perubahan',
                                ])
                            </form>

                            @if (count($names) > 3)
                                <p class="mt-3 text-xs text-muted">Dipakai di resep: {{ implode(', ', $names) }}.</p>
                            @endif

                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                                @if ($usage->isEmpty())
                                    <p class="text-xs text-muted">Bahan ini belum dipakai di mana pun, jadi aman dihapus.</p>
                                    <form
                                        action="{{ route('admin.ingredients.destroy', $ingredient) }}"
                                        method="POST"
                                        onsubmit="return confirm({{ Illuminate\Support\Js::from('Hapus bahan '.$ingredient->name.'?') }});"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-brand px-3 py-1.5 text-sm font-bold text-red-600 transition hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-400">
                                            Hapus bahan
                                        </button>
                                    </form>
                                @else
                                    <p class="text-xs text-muted">Tidak bisa dihapus karena masih dipakai di {{ $usage->join(', ') }}.</p>
                                @endif
                            </div>
                        </div>
                    </details>
                @endforeach
            </div>
        </div>
    @endforeach

    <p class="hidden rounded-brand border border-line bg-surface px-5 py-6 text-center text-sm text-muted" data-ingredient-empty>Tidak ada bahan dengan nama itu.</p>
</section>

<script>
    (() => {
        const section = document.getElementById('bahan');
        if (!section) return;

        // "1.000" / "2,5" typed the Indonesian way -> number.
        const read = (text) => Number(String(text || '').replace(/\./g, '').replace(',', '.')) || 0;
        const rupiah = (n) => 'Rp' + n.toLocaleString('id-ID', { maximumFractionDigits: n < 10 ? 2 : 0 });

        // Live "= Rp38 per ml" next to the purchase price, and the unit after the amount.
        const update = (box) => {
            const unit = box.querySelector('[data-unit]').value;
            box.querySelector('[data-unit-text]').textContent = unit;
            const size = read(box.querySelector('[data-pack-size]').value);
            const price = read(box.querySelector('[data-pack-price]').value);
            box.querySelector('[data-unit-price]').textContent = size > 0 && price > 0 ? `= ${rupiah(price / size)} per ${unit}` : '';
        };
        // After app.js has put the amounts in the Indonesian format.
        document.addEventListener('DOMContentLoaded', () => section.querySelectorAll('[data-ingredient-fields]').forEach(update));
        section.addEventListener('input', (e) => { const box = e.target.closest('[data-ingredient-fields]'); if (box) update(box); });
        section.addEventListener('change', (e) => { const box = e.target.closest('[data-ingredient-fields]'); if (box) update(box); });

        // Search by name; groups without a match hide.
        const search = section.querySelector('[data-ingredient-search]');
        search?.addEventListener('input', () => {
            const q = search.value.trim().toLowerCase();
            let shown = 0;
            section.querySelectorAll('[data-ingredient-group]').forEach((group) => {
                let any = false;
                group.querySelectorAll('[data-ingredient-row]').forEach((row) => {
                    const hit = !q || row.dataset.name.includes(q);
                    row.classList.toggle('hidden', !hit);
                    any ||= hit;
                    shown += hit ? 1 : 0;
                });
                group.classList.toggle('hidden', !any);
            });
            section.querySelector('[data-ingredient-empty]').classList.toggle('hidden', shown > 0);
        });
    })();
</script>
