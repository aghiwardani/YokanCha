{{--
    Fields of one ingredient, shared by "Tambah bahan" and each row's edit panel.
    $id: unique prefix for input ids; $v: name, unit, role, pack_size, pack_price; $submit: button text.
--}}
@php
    $field = 'w-full rounded-chip border border-line bg-surface px-3 py-2 text-sm text-charcoal focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/30';
    $label = 'mb-1 block text-xs font-bold text-muted';
@endphp

<div class="space-y-4" data-ingredient-fields>
    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
        <div>
            <label for="{{ $id }}_name" class="{{ $label }}">Nama bahan</label>
            <input type="text" id="{{ $id }}_name" name="name" placeholder="Contoh: Matcha Tokyo" value="{{ $v['name'] }}" class="{{ $field }}" />
        </div>
        <div>
            <label for="{{ $id }}_unit" class="{{ $label }}">Satuan di resep</label>
            <select id="{{ $id }}_unit" name="unit" class="{{ $field }}" data-unit>
                <option value="g" @selected($v['unit'] === 'g')>gram (g)</option>
                <option value="ml" @selected($v['unit'] === 'ml')>mililiter (ml)</option>
            </select>
        </div>
    </div>

    <fieldset>
        <legend class="{{ $label }}">Jenis bahan</legend>
        <div class="grid gap-2 sm:grid-cols-5">
            @foreach ($roles as $value => [$text, $hint])
                <label class="flex cursor-pointer gap-2 rounded-chip border border-line bg-surface px-3 py-2 text-sm has-[:checked]:border-brand has-[:checked]:bg-sage-soft">
                    <input type="radio" name="role" value="{{ $value }}" class="mt-0.5 h-4 w-4 border-line text-brand focus:ring-brand" @checked($v['role'] === $value) />
                    <span>
                        <span class="block font-bold text-charcoal">{{ $text }}</span>
                        <span class="block text-xs leading-4 text-muted">{{ $hint }}</span>
                    </span>
                </label>
            @endforeach
        </div>
    </fieldset>

    <div>
        <p class="{{ $label }}">Harga beli <span class="font-normal">(opsional, untuk HPP)</span></p>
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)] sm:items-center">
            <div class="flex items-center gap-2">
                <input type="text" inputmode="decimal" data-number data-pack-size id="{{ $id }}_pack_size" name="pack_size" placeholder="1.000" value="{{ $v['pack_size'] }}" class="{{ $field }}" aria-label="Isi sekali beli" />
                <span class="shrink-0 text-sm text-muted" data-unit-text>{{ $v['unit'] }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="shrink-0 text-sm text-muted">seharga Rp</span>
                <input type="text" inputmode="numeric" data-number="int" data-pack-price id="{{ $id }}_pack_price" name="pack_price" placeholder="38.000" value="{{ $v['pack_price'] }}" class="{{ $field }}" aria-label="Harga sekali beli" />
            </div>
            <p class="text-sm text-charcoal" data-unit-price aria-live="polite"></p>
        </div>
        <p class="mt-1 text-xs text-muted">Contoh: 1 kemasan Oatside 1.000 ml seharga Rp38.000. Jadi harga awal belanja di tiap periode, dan masih bisa diubah di periodenya.</p>
    </div>

    <button type="submit" class="rounded-brand {{ $primary ?? false ? 'bg-cta' : 'bg-brand' }} px-4 py-2 text-sm font-bold text-surface transition hover:bg-opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">
        {{ $submit }}
    </button>
</div>
