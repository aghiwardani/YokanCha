<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ingredient extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'unit',
        'is_sugar',
        'is_matcha',
        'is_water',
        'is_milk',
        'pack_size',
        'pack_price',
    ];

    /**
     * Kinds of ingredient the admin picks from (stored as the is_* flags):
     * key => [label, what it does in recipes].
     */
    public const ROLES = [
        'matcha' => ['Matcha', 'Ditambah saat pembeli pilih Extra matcha.'],
        'susu' => ['Susu', 'Dikurangi saat Extra matcha, supaya isi botol tetap.'],
        'gula' => ['Pemanis', 'Takarannya ikut tingkat manis (Less Sugar = 50%).'],
        'air' => ['Air', 'Ikut bertambah saat Extra matcha.'],
        'biasa' => ['Biasa', 'Takarannya selalu sama seperti di resep.'],
    ];

    /** Flag that each kind sets. */
    public const ROLE_FLAGS = ['matcha' => 'is_matcha', 'susu' => 'is_milk', 'gula' => 'is_sugar', 'air' => 'is_water'];

    public function role(): string
    {
        foreach (self::ROLE_FLAGS as $role => $flag) {
            if ($this->{$flag}) {
                return $role;
            }
        }

        return 'biasa';
    }

    protected $casts = [
        'is_sugar' => 'boolean',
        'is_matcha' => 'boolean',
        'is_water' => 'boolean',
        'is_milk' => 'boolean',
        'pack_size' => 'decimal:2',
        'pack_price' => 'integer',
    ];

    /**
     * Master price per unit (per ml / per g), or null when none is set.
     */
    public function unitPrice(): ?float
    {
        if ($this->pack_price === null || (float) $this->pack_size <= 0) {
            return null;
        }

        return $this->pack_price / (float) $this->pack_size;
    }
}
