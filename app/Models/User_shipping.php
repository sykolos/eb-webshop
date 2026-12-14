<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class User_shipping extends Model
{
    use HasFactory;
    protected $guarded=[];
    protected $table = 'user_shippings';
    protected $fillable = [
        'user_id',
        'address',
        'city',
        'zipcode',
        'phone',
        'receiver',
        'comment',
        'is_default',
    ];

    protected $casts = ['is_default' => 'boolean'];
    
    /** Fields an order needs from the address; old rows can be empty shells. */
    public const REQUIRED_FIELDS = ['address', 'city', 'zipcode'];

    public function isComplete(): bool
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return true;
    }

    public function user(){
        return $this->belongsTo(User::class, 'user_id');
    }
    public function orders()
    {
        return $this->hasMany(Order::class, 'shipping_address_id');
    }

    public function setGuarded($guarded): self {
		$this->guarded = $guarded;
		return $this;
	}
}
