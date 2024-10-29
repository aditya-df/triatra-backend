<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseAgreementProduct extends Model {
    protected $table = 'trx_purchase_agreement_products';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "estimate_date",
        "purchase_agreement_id"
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
}
