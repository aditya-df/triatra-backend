<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DownPaymentProduct extends Model {
    protected $table = 'trx_down_payment_products';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "down_payment_id",
        "quote_product_id",
        "dp_amount"
    ];

    /**
     * Get the downPayment that owns the DownPaymentProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function downPayment(): BelongsTo
    {
        return $this->belongsTo(DownPayment::class,'down_payment_id','id');
    }

    /**
     * Get the quoteProduct that owns the DownPaymentProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function quoteProduct(): BelongsTo
    {
        return $this->belongsTo(QuoteProduct::class,'quote_product_id','id');
    }
}
