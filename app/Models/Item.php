<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use HasFactory;
    protected $guarded =[];

    protected $casts = [
        'quantity' => 'integer',
        'pack_quantity' => 'integer',
    ];

    public function product(){
        return $this->belongsTo(Products::class, 'product_id');
    }
    public function order(){
        return $this->belongsTo(Order::class, 'order_id');
    }
    public function getUnitPriceAttribute($value)
    {
        if (!is_null($value)) {
            return $value;
        }

        // Fallback: ha nincs elmentve az ár, visszaadjuk a jelenlegi árlogika szerint.
        // Régi tételnél a termék már törölve lehet: akkor nincs ismert ár (null), nem hiba.
        return $this->product?->getPriceForUser(optional($this->order)->user_id ?? auth()->id());
    }

    /** Rögzített nettó sorérték, vagy egységár × mennyiség; null, ha az ár nem ismert. */
    public function lineNetValue(): ?float
    {
        if (!is_null($this->line_net)) {
            return (float) $this->line_net;
        }
        $unitPrice = $this->unit_price;

        return is_null($unitPrice) ? null : (float) $unitPrice * (int) $this->quantity;
    }

    /** Ár formázva, vagy „–”, ha a történeti ár nem ismert. */
    public static function formatPrice(?float $value): string
    {
        return is_null($value) ? '–' : number_format($value, 0, ',', ' ').' Ft';
    }
}
