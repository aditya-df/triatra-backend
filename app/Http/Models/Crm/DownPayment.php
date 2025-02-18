<?php

namespace App\Http\Models\Crm;

use App\Http\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DownPayment extends Model {
    protected $table = 'trx_down_payments';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "quote_id",
        "po_no",
        "po_date",
        "dp",
        "vat",
        "dp_amount_total",
        "cust_group",
        "latest_status",
        "ship_to_party",
        "file_proforma_invoice",
        "file_advance_invoice"
    ];

    /**
     * Get the quote that owns the DownPayment
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class,'quote_id','id');
    }

    /**
     * Get the customer that owns the DownPayment
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class,'ship_to_party','id');
    }

    /**
     * Get all of the product for the DownPayment
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function product(): HasMany
    {
        return $this->hasMany(DownPaymentProduct::class, 'down_payment_id', 'id');
    }
}
