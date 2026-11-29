<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Size;
use App\Models\SweetnessLevel;
use App\Support\Number;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{

    public function create(): View
    {
        return $this->form(new Product());
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProduct($request);

        DB::transaction(function () use ($request, $validated) {
            $product = Product::create($validated);
            $this->syncRecipes($request, $product);
        });

        return redirect()->to(route('admin.master').'#produk')->with('status', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    private function form(Product $product): View
    {
        $recipes = [];
        foreach ($product->recipes as $row) {
            $recipes[$row->size][$row->ingredient_id] = $row;
        }

        $sizes = Size::smallestFirst()->get();
        $sweetnessLevels = SweetnessLevel::leastSweetFirst()->get();

        return view('admin.products.form', [
            'product' => $product,
            'ingredients' => Ingredient::orderBy('name')->get(),
            'sizes' => $sizes,
            // Sizes this product sells that the master doesn't know: kept as they are.
            'extraSizes' => array_values(array_diff($product->size_options ?? [], $sizes->pluck('name')->all())),
            'sweetnessLevels' => $sweetnessLevels,
            'extraSweetness' => array_values(array_diff($product->sweetness_options ?? [], $sweetnessLevels->pluck('name')->all())),
            'recipes' => $recipes,
            'recipeDefaults' => $this->scaledRecipeDefaults($recipes, $sizes),
        ]);
    }

    /**
     * Suggested recipe for every master size that has no saved recipe yet:
     * the smallest saved size's amounts scaled by volume (250 ml → 500 ml
     * doubles each amount). Only shown in the form; saved when submitted.
     *
     * @param  array<string, array<int, \App\Models\ProductRecipe>>  $recipes
     * @return array<string, array{amounts: array<int, float>}>
     */
    private function scaledRecipeDefaults(array $recipes, $sizes): array
    {
        $base = $sizes->first(fn (Size $size) => $size->volume_ml > 0 && isset($recipes[$size->name]));

        if (! $base) {
            return [];
        }

        $defaults = [];

        foreach ($sizes as $size) {
            if (isset($recipes[$size->name]) || $size->volume_ml <= 0) {
                continue;
            }

            $factor = $size->volume_ml / $base->volume_ml;
            $amounts = [];

            foreach ($recipes[$base->name] as $ingredientId => $row) {
                $amounts[$ingredientId] = round((float) $row->amount * $factor, 2);
            }

            $defaults[$size->name] = ['amounts' => $amounts];
        }

        return $defaults;
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $this->validateProduct($request, $product);

        DB::transaction(function () use ($request, $validated, $product) {
            $product->update($validated);
            $this->syncRecipes($request, $product);
        });

        return redirect()->to(route('admin.master').'#produk')->with('status', 'Produk berhasil diubah.');
    }

    /**
     * Turn a product off (hidden from the menu, can't be ordered) or back on.
     * Its recipes, batch entries and order history stay as they are.
     */
    public function setActive(Request $request, Product $product): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $product->update(['is_active' => $active]);

        $message = $active
            ? "{$product->name} diaktifkan lagi."
            : "{$product->name} dinonaktifkan. Produk ini tidak tampil di menu dan tidak bisa dipesan.";

        return redirect()->to(route('admin.master').'#produk')->with('status', $message);
    }

    public function destroy(Product $product): RedirectResponse
    {
        // order_items cascade on product delete; keep order history intact.
        if (OrderItem::where('product_id', $product->id)->exists()) {
            return redirect()->to(route('admin.master').'#produk')
                ->with('error', "{$product->name} sudah pernah dipesan, jadi tidak bisa dihapus supaya riwayat pesanan tetap utuh.");
        }

        // Recipes and batch entries (po_period_products) go with it.
        $product->delete();

        return redirect()->to(route('admin.master').'#produk')->with('status', 'Produk berhasil dihapus.');
    }

    private function validateProduct(Request $request, ?Product $existing = null): array
    {
        // Amounts may arrive typed the Indonesian way ("32.000", "2,5").
        $sizesInput = $request->input('sizes');
        if (is_array($sizesInput)) {
            foreach ($sizesInput as $id => $row) {
                if (is_array($row) && isset($row['price'])) {
                    $sizesInput[$id]['price'] = Number::normalize($row['price']);
                }
            }
            $request->merge(['sizes' => $sizesInput]);
        }
        foreach (['base_price', 'recipe'] as $key) {
            if ($request->has($key)) {
                $request->merge([$key => Number::normalizeAll($request->input($key))]);
            }
        }

        // Size names may contain dots ("1.5 liter"), which break wildcard rules,
        // so every leaf amount is checked here instead of with recipe.*.*.
        $amountsRule = function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_array($value)) {
                $fail('Takaran resep tidak valid.');

                return;
            }

            $leaves = [];
            array_walk_recursive($value, function ($amount) use (&$leaves) {
                $leaves[] = $amount;
            });

            foreach ($leaves as $amount) {
                if ($amount !== null && $amount !== '' && (! is_numeric($amount) || $amount < 0 || $amount > 99999999)) {
                    $fail('Takaran resep harus berupa angka antara 0 dan 99999999.');

                    return;
                }
            }
        };

        $validated = $request->validate([
            'category' => ['nullable', 'in:'.implode(',', array_keys(Product::CATEGORIES))],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'base_price' => ['required', 'integer', 'min:0'],
            'sizes' => ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail) {
                $ids = array_map('intval', array_keys((array) $value));
                if (Size::whereIn('id', $ids)->count() !== count(array_unique($ids))) {
                    $fail('Ada ukuran yang tidak dikenal. Muat ulang halaman, lalu coba lagi.');
                }
            }],
            'sizes.*.on' => ['nullable'],
            'sizes.*.price' => ['nullable', 'integer', 'min:0'],
            'sweetness' => ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail) {
                $ids = array_map('intval', array_keys((array) $value));
                if (SweetnessLevel::whereIn('id', $ids)->count() !== count(array_unique($ids))) {
                    $fail('Ada tingkat manis yang tidak dikenal. Muat ulang halaman, lalu coba lagi.');
                }
            }],
            'sweetness.*' => ['nullable'],
            'tag' => ['nullable', 'string', 'max:40'],
            'tone' => ['nullable', 'in:'.implode(',', Product::TONES)],
            'bottle_style' => ['nullable', 'in:'.implode(',', Product::BOTTLE_STYLES)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'recipe' => ['nullable', 'array', $amountsRule],
        ], [
            'sizes.*.price.integer' => 'Harga ukuran harus berupa angka.',
            'sizes.*.price.min' => 'Harga ukuran tidak boleh negatif.',
        ]);

        [$sizes, $sizePrices] = $this->tickedSizes($validated['sizes'] ?? [], $existing);

        return [
            'category' => $validated['category'] ?? $existing?->categoryKey() ?? 'matcha',
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'base_price' => $validated['base_price'],
            'size_options' => $sizes,
            'size_prices' => $sizePrices ?: null,
            'sweetness_options' => $this->tickedSweetness($validated['sweetness'] ?? [], $existing),
            'tag' => $validated['tag'] ?? null,
            'tone' => $validated['tone'] ?? null,
            'bottle_style' => $validated['bottle_style'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            // Best before on the bottle label = production day + this many days.
            'shelf_life_days' => (int) ($validated['shelf_life_days'] ?? $existing?->shelf_life_days ?? 3),
            // The form always sends it (hidden 0 + checkbox 1); other posts keep what was there.
            'allow_extra_matcha' => $request->has('allow_extra_matcha')
                ? $request->boolean('allow_extra_matcha')
                : ($existing?->allow_extra_matcha ?? true),
        ];
    }

    /**
     * Replace the product's recipe rows with the submitted grid. Only amounts
     * above zero are kept, only for the saved sizes (or '-' without sizes).
     * Amounts are the Normal (100%) recipe; other sweetness levels scale the
     * sugar ingredients by their percent.
     */
    private function syncRecipes(Request $request, Product $product): void
    {
        $product->recipes()->delete();

        $sizes = $product->size_options ?: ['-'];
        $recipe = (array) $request->input('recipe', []);
        $ingredients = Ingredient::all()->keyBy('id');

        foreach ($sizes as $size) {
            foreach ((array) ($recipe[$size] ?? []) as $ingredientId => $amount) {
                $ingredient = $ingredients->get($ingredientId);

                if (! $ingredient || ! is_numeric($amount) || (float) $amount <= 0) {
                    continue;
                }

                $product->recipes()->create([
                    'size' => $size,
                    'ingredient_id' => $ingredient->id,
                    'amount' => $amount,
                ]);
            }
        }
    }

    /**
     * Turn the size checkboxes (sizes[<size id>][on|price]) into size names,
     * smallest first, and a size => price map. A ticked size without a price
     * is sold at base_price; a price on an unticked size is ignored. Sizes the
     * product already sells that are missing from the master (no checkbox to
     * show) are kept with their prices, so saving never drops them silently.
     *
     * @return array{0: array<int, string>, 1: array<string, int>}
     */
    private function tickedSizes(array $input, ?Product $existing = null): array
    {
        $ticked = array_filter($input, fn ($row) => ! empty($row['on']));

        $prices = [];
        $volumes = [];

        foreach (Size::whereIn('id', array_keys($ticked))->get() as $size) {
            $volumes[$size->name] = $size->volume_ml;

            $price = $ticked[$size->id]['price'] ?? null;
            if ($price !== null && $price !== '') {
                $prices[$size->name] = (int) $price;
            }
        }

        if ($existing) {
            $masterNames = Size::pluck('name')->all();
            foreach ($existing->size_options ?? [] as $name) {
                if (! in_array($name, $masterNames, true)) {
                    $volumes[$name] = Size::volumeFromName($name);
                    if (isset(($existing->size_prices ?? [])[$name])) {
                        $prices[$name] = (int) $existing->size_prices[$name];
                    }
                }
            }
        }

        $sizes = array_keys($volumes);
        usort($sizes, fn ($a, $b) => [Size::sortVolume($volumes[$a]), $a] <=> [Size::sortVolume($volumes[$b]), $b]);

        return [$sizes, $prices];
    }

    /**
     * Turn the sweetness checkboxes (sweetness[<level id>] = 1) into level
     * names, least sweet first. Levels the product already offers that are
     * missing from the master are kept, like sizes.
     *
     * @return array<int, string>
     */
    private function tickedSweetness(array $input, ?Product $existing = null): array
    {
        $tickedIds = array_keys(array_filter($input, fn ($on) => ! empty($on)));

        $percents = SweetnessLevel::whereIn('id', $tickedIds)->pluck('percent', 'name')->all();

        if ($existing) {
            $masterNames = SweetnessLevel::pluck('name')->all();
            foreach ($existing->sweetness_options ?? [] as $name) {
                if (! in_array($name, $masterNames, true)) {
                    $percents[$name] = SweetnessLevel::percentFromName($name);
                }
            }
        }

        $names = array_keys($percents);
        usort($names, fn ($a, $b) => [$percents[$a], $a] <=> [$percents[$b], $b]);

        return $names;
    }
}
