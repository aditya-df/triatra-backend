<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseAgreementProduct extends Model {
    protected $table = 'trx_purchase_agreement_products';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "quote_product_id",
        "quantity",
        "term_of_payment",
        "location_delivery",
        "estimate_delivery",
        "incoterm",
        "purchase_agreement_id",
        "created_by",
        "updated_by",
    ];

    /**
     * Get the purchaseAgreement that owns the PurchaseAgreementProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function purchaseAgreement(): BelongsTo
    {
        return $this->belongsTo(PurchaseAgreement::class,'purchase_agreement_id', 'id');
    }

    /**
     * Get the quoteProduct that owns the PurchaseAgreementProduct
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function quoteProduct(): BelongsTo
    {
        return $this->belongsTo(QuoteProduct::class,'quote_product_id', 'id');
    }
}
