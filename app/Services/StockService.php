<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemIngredient;
use App\Models\PoPeriodIngredient;
use App\Models\PoPeriodProduct;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\SweetnessLevel;
use Illuminate\Support\Facades\DB;

class StockService
{
    /** @var array<string, int>|null sweetness name => percent, loaded once per service */
    private ?array $sweetnessPercents = null;

    /** @var array<string, int>|null size name => extra matcha percent, loaded once per service */
    private ?array $extraPercents = null;

    /**
     * While remembering(): recipes per product (grouped by size) and what is
     * left per period are read once. Working out the menu asks for every
     * size × sweetness of every product, which was hundreds of queries per
     * click. Outside that block every call reads fresh data (this service can
     * live longer than one request, e.g. inside a cached controller).
     */
    private bool $remember = false;

    /** @var array<int, \Illuminate\Support\Collection> */
    private array $recipeCache = [];

    /** @var array<int, array<int, float>> */
    private array $remainingCache = [];

    /**
     * Run $work with recipes and stock read once, then forget them.
     *
     * @template T
     * @param  callable(): T  $work
     * @return T
     */
    public function remembering(callable $work): mixed
    {
        $outer = $this->remember;
        $this->remember = true;
        try {
            return $work();
        } finally {
            $this->remember = $outer;
            if (! $outer) {
                $this->recipeCache = [];
                $this->remainingCache = [];
            }
        }
    }

    /**
     * Extra matcha for this size as a percent of the recipe's matcha (50 = +50%).
     */
    public function extraMatchaPercent(string $size): int
    {
        $this->extraPercents ??= \App\Models\Size::where('extra_matcha_price', '>', 0)
            ->pluck('extra_matcha_percent', 'name')->map(fn ($percent) => (int) $percent)->all();

        return $this->extraPercents[$size] ?? 0;
    }

    /**
     * Percent of the Normal sugar amount used at this sweetness level.
     */
    public function sugarPercent(string $sweetness): int
    {
        $this->sweetnessPercents ??= SweetnessLevel::percentMap();

        return SweetnessLevel::percentFor($sweetness, $this->sweetnessPercents);
    }

    /**
     * Amount of each ingredient in one bottle. Recipes hold the Normal amount;
     * sugar ingredients are scaled by the sweetness level's percent. Extra
     * matcha raises matcha and water by the size's percent (e.g. +50%), and
     * takes the water added off the milk so the bottle holds the same amount.
     *
     * @return array<int,float> ingredient_id => amount per bottle (empty = no recipe)
     */
    public function perBottle(Product $product, string $size, string $sweetness, bool $extraMatcha = false): array
    {
        $percent = $this->sugarPercent($sweetness);
        $result = [];

        $bySize = $this->recipeCache[$product->id] ?? ProductRecipe::query()
            ->where('product_id', $product->id)
            ->with('ingredient')
            ->get()
            ->groupBy('size');
        if ($this->remember) {
            $this->recipeCache[$product->id] = $bySize;
        }
        $recipes = $bySize->get($size, collect());

        foreach ($recipes as $recipe) {
            $amount = (float) $recipe->amount;
            if ($recipe->ingredient?->is_sugar) {
                $amount = round($amount * $percent / 100, 2);
            }
            // "Tanpa gula" needs none of that sweetener at all.
            if ($amount > 0) {
                $result[$recipe->ingredient_id] = $amount;
            }
        }

        $extraPercent = $extraMatcha ? $this->extraMatchaPercent($size) : 0;
        if ($extraPercent > 0) {
            $waterAdded = 0.0;
            $milk = [];
            foreach ($recipes as $recipe) {
                $id = $recipe->ingredient_id;
                if (! isset($result[$id]) || ! $recipe->ingredient) {
                    continue;
                }
                if ($recipe->ingredient->is_matcha || $recipe->ingredient->is_water) {
                    $more = round($result[$id] * $extraPercent / 100, 2);
                    $result[$id] = round($result[$id] + $more, 2);
                    if ($recipe->ingredient->is_water && ! $recipe->ingredient->is_matcha) {
                        $waterAdded += $more;
                    }
                } elseif ($recipe->ingredient->is_milk) {
                    $milk[$id] = $result[$id];
                }
            }

            // Several milks share the cut by their share of the milk.
            $milkTotal = array_sum($milk);
            if ($waterAdded > 0 && $milkTotal > 0) {
                foreach ($milk as $id => $amount) {
                    $left = round($amount - $waterAdded * $amount / $milkTotal, 2);
                    if ($left > 0) {
                        $result[$id] = $left;
                    } else {
                        unset($result[$id]);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @return array<int,float> ingredient_id => stock - used
     */
    public function remainingFor(int $poPeriodId): array
    {
        if ($this->remember && isset($this->remainingCache[$poPeriodId])) {
            return $this->remainingCache[$poPeriodId];
        }

        $result = [];

        PoPeriodIngredient::query()->where('po_period_id', $poPeriodId)->get()
            ->each(function (PoPeriodIngredient $row) use (&$result) {
                $result[$row->ingredient_id] = $row->remaining();
            });

        if ($this->remember) {
            $this->remainingCache[$poPeriodId] = $result;
        }

        return $result;
    }

    /**
     * @param array<int,float> $alreadyNeeded ingredient_id => amount
     */
    public function available(PoPeriodProduct $ppp, string $size, string $sweetness, array $alreadyNeeded = [], bool $extraMatcha = false): int
    {
        $perBottle = $this->perBottle($ppp->product, $size, $sweetness, $extraMatcha);
        if ($perBottle === []) {
            return 0;
        }

        $remaining = $this->remainingFor($ppp->po_period_id);
        $best = null;

        foreach ($perBottle as $ingredientId => $amount) {
            if (! array_key_exists($ingredientId, $remaining)) {
                return 0;
            }
            $per = $this->hundredths($amount);
            if ($per <= 0) {
                continue;
            }
            $left = $this->hundredths($remaining[$ingredientId])
                - $this->hundredths($alreadyNeeded[$ingredientId] ?? 0);
            $count = $left <= 0 ? 0 : intdiv($left, $per);
            $best = $best === null ? $count : min($best, $count);
        }

        return $best ?? 0;
    }

    public function maxAvailable(PoPeriodProduct $ppp): int
    {
        $sizes = $ppp->product->size_options;
        $sweets = $ppp->product->sweetness_options;
        $sizes = empty($sizes) ? ['-'] : array_values($sizes);
        $sweets = empty($sweets) ? ['-'] : array_values($sweets);

        $max = 0;
        foreach ($sizes as $size) {
            foreach ($sweets as $sweet) {
                $max = max($max, $this->available($ppp, (string) $size, (string) $sweet));
            }
        }

        return $max;
    }

    /**
     * @param array<int,array{po_period_product:PoPeriodProduct,size:string,sweetness:string,qty:int}> $lines
     * @return array<int,float>
     */
    public function need(array $lines): array
    {
        $need = [];
        foreach ($lines as $line) {
            foreach ($this->lineUsage($line) as $ingredientId => $amount) {
                $need[$ingredientId] = ($need[$ingredientId] ?? 0) + $amount;
            }
        }

        return $need;
    }

    /**
     * Must run inside the caller's transaction.
     *
     * @return array<int,array<int,float>> line index => (ingredient_id => usage)
     */
    public function reserve(int $poPeriodId, array $lines, bool $allowShort = false): array
    {
        // $allowShort: an order the admin enters by hand may go over the stock
        // (the bottles are already made); "used" then simply ends up above stock.
        unset($this->remainingCache[$poPeriodId]);

        return DB::transaction(function () use ($poPeriodId, $lines, $allowShort) {
            $rows = PoPeriodIngredient::query()
                ->where('po_period_id', $poPeriodId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('ingredient_id');

            $usages = [];
            $running = []; // ingredient_id => hundredths
            foreach ($lines as $index => $line) {
                $usage = $this->lineUsage($line);
                if ($usage === [] && ! $allowShort) {
                    throw new InsufficientStockException($line['po_period_product']->product->name);
                }
                foreach ($usage as $ingredientId => $amount) {
                    $running[$ingredientId] = ($running[$ingredientId] ?? 0) + $this->hundredths($amount);
                    $row = $rows->get($ingredientId);
                    $short = $row === null || $running[$ingredientId] > $this->hundredths($row->remaining());
                    if ($short && ! $allowShort) {
                        throw new InsufficientStockException($line['po_period_product']->product->name);
                    }
                }
                $usages[$index] = $usage;
            }

            foreach ($running as $ingredientId => $hundredths) {
                // Over-stock admin orders may use an ingredient the period has no row for.
                $row = $rows->get($ingredientId) ?? PoPeriodIngredient::create([
                    'po_period_id' => $poPeriodId, 'ingredient_id' => $ingredientId, 'stock' => 0, 'used' => 0,
                ]);
                $row->used = ($this->hundredths($row->used) + $hundredths) / 100;
                $row->save();
            }

            return $usages;
        });
    }

    public function release(Order $order): bool
    {
        unset($this->remainingCache[$order->po_period_id]);

        return DB::transaction(function () use ($order) {
            $totals = OrderItemIngredient::query()
                ->whereIn('order_item_id', $order->items()->select('id'))
                ->get()
                ->groupBy('ingredient_id')
                ->map(fn ($g) => $g->sum(fn ($u) => $this->hundredths($u->amount)));

            if ($totals->isEmpty()) {
                return false;
            }

            $rows = PoPeriodIngredient::query()
                ->where('po_period_id', $order->po_period_id)
                ->whereIn('ingredient_id', $totals->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $new = max(0, $this->hundredths($row->used) - $totals[$row->ingredient_id]);
                $row->used = $new / 100;
                $row->save();
            }

            return true;
        });
    }

    /**
     * Give back the ingredients of $qty bottles of one order line (its share
     * of what was reserved) and shrink that line's recorded usage to match.
     * Must run inside the caller's transaction. False if nothing was recorded.
     */
    public function releaseItem(OrderItem $item, int $qty): bool
    {
        $poPeriodId = $item->order->po_period_id;
        unset($this->remainingCache[$poPeriodId]);

        $usages = OrderItemIngredient::query()->where('order_item_id', $item->id)->get();
        if ($usages->isEmpty() || $item->qty < 1) {
            return false;
        }

        $rows = PoPeriodIngredient::query()
            ->where('po_period_id', $poPeriodId)
            ->whereIn('ingredient_id', $usages->pluck('ingredient_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('ingredient_id');

        foreach ($usages as $usage) {
            $total = $this->hundredths($usage->amount);
            $part = $qty >= $item->qty ? $total : (int) round($total * $qty / $item->qty);

            if ($row = $rows->get($usage->ingredient_id)) {
                $row->used = max(0, $this->hundredths($row->used) - $part) / 100;
                $row->save();
            }

            $usage->amount = ($total - $part) / 100;
            $usage->save();
        }

        return true;
    }

    /** @return array<int,float> */
    private function lineUsage(array $line): array
    {
        $per = $this->perBottle($line['po_period_product']->product, $line['size'], $line['sweetness'], (bool) ($line['extra'] ?? false));
        $usage = [];
        foreach ($per as $ingredientId => $amount) {
            $usage[$ingredientId] = $this->hundredths($amount) * (int) $line['qty'] / 100;
        }

        return $usage;
    }

    private function hundredths(float|int|string $x): int
    {
        return (int) round(((float) $x) * 100);
    }
}
