<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseAgreementProduct extends Model {
    protected $table = 'trx_purchase_agreement_products';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "quantity",
        "location_delivery",
        "start_production",
        "estimate_delivery",
        "address_postal_code",
        "incoterm",
        "purchase_agreement_id",
        "quote_product_id",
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
