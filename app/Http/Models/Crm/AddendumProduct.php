<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;

class AddendumProduct extends Model {
    protected $table = 'trx_addendum_products';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "quote_product_id",
        "addendum_id",
        "estimate_delivery",
        "quantity",
        "incoterm",
        "location_delivery",
        "address_postal_code",
        "start_production",
        "created_by",
        "updated_by",
    ];

    /**
     * Get the addendum that owns the AddendumProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function addendum()
    {
        return $this->belongsTo(Addendum::class, 'addendum_id', 'id');
    }

    /**
     * Get the quoteProduct that owns the AddendumProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function quoteProduct()
    {
        return $this->belongsTo(QuoteProduct::class, 'quote_product_id', 'id');
    }
}
