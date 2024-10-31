<?php

namespace App\Http\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Addendum extends Model {
    protected $table = 'trx_addendums';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "pjb_table",
        "field_table",
        "value",
        "queue",
        "adm_pjb_sign_bod",
        "adm_pjb_sign_customer",
        "purchase_agreement_id",
    ];

    /**
     * Get the purchaseAgreement that owns the Addendum
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function purchaseAgreement(): BelongsTo
    {
        return $this->belongsTo(PurchaseAgreement::class,'purchase_agreement_id', 'id');
    }
}
