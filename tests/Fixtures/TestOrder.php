<?php

namespace GradesCom\Bagisto\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** A stand-in for Webkul\Sales\Models\Order with the attributes the extension reads. */
class TestOrder extends Model
{
    protected $table = 'orders';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['is_guest' => 'boolean'];

    /** Bagisto's order has a billing_address relation with a phone column. */
    public function getBillingAddressAttribute(): ?object
    {
        return $this->billing_phone ? (object) ['phone' => $this->billing_phone] : null;
    }

    public function getShippingAddressAttribute(): ?object
    {
        return null;
    }
}
