<?php

namespace App\Http\Models\Crm;

use App\Http\Models\Approval;
use App\Http\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseAgreement extends Model {
    protected $table = 'trx_purchase_agreements';
    protected $connection = 'crm';

    protected $fillable = [
        "id",
        "agreement_number",
        "request_date",
        "customer_id",
        "product",
        "quantity",
        "specification",
        "term_of_payment",
        "term_of_condition",
        "location_delivery",
        "type_payment",
        "down_payment",
        "remark_delivery",
        "pjb_type",
        "penalty",
        "voucher",
        "note",
        "status",
        "seller_name",
        "seller_address",
        "seller_province",
        "seller_city",
        "seller_sub_district",
        "seller_postal_code",
        "attachment_pjb_by_customer",
        "attachment_signed_pjb_bod",
        "attachment_signed_pjb_customer",
        "quote_id",
        "employee_id",
        "approval_id",
        "created_by",
        "updated_by"
    ];

    /**
     * Get the employee that owns the PurchaseAgreement
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class,'employee_id','id');
    }

    /**
     * Get the quote that owns the PurchaseAgreement
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class,'quote_id','id');
    }

    /**
     * Get the approval that owns the PurchaseAgreement
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class,'approval_id','id');
    }
}
