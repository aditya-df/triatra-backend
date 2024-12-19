<?php

namespace App\Http\Models\Crm;

use App\Http\Models\Approval;
use App\Http\Models\Customer;
use App\Http\Models\Employee;
use App\Models\SystemConfig;
use DateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PurchaseAgreement extends Model {
    protected $table = 'trx_purchase_agreements';
    protected $connection = 'crm';

    protected $appends = ['term_condition','warranty','view_payment_terms'];

    protected $fillable = [
        "id",
        "pjb_type",
        "latest_status",
        "agreement_number",
        "request_date",
        "type_payment",
        "type_payment_detail",
        "down_payment",
        "is_down_payment",
        "remark_delivery",
        "penalty",
        "voucher",
        "note",
        "seller_name",
        "seller_address",
        "seller_province",
        "seller_city",
        "seller_district",
        "seller_postal_code",
        "spesification",
        "sign_customer_1",
        "sign_customer_2",
        "customer_position_1",
        "customer_position_2",
        "leadtime_production",
        "reject_reason",
        "term_of_payment",
        "type_warranty",
        "warranty",
        "total_payment",
        "payment_terms",
        "pjb_customer",
        "file_pjb_sign_bod",
        "file_pjb_sign_customer",
        "file_purchase_order",
        "file_prelim",
        "file_quotation",
        "customer_id",
        "quote_id",
        "approval_id",
        "created_by",
        "updated_by"
    ];

    /**
     * Get the customer that owns the PurchaseAgreement
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class,'customer_id','id');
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

    public function addendum(): HasMany
    {
        return $this->hasMany(Addendum::class,'purchase_agreement_id','id');
    }

    /**
     * Get the product that owns the PurchaseAgreement
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function products(): HasMany
    {
        return $this->hasMany(PurchaseAgreementProduct::class,'purchase_agreement_id','id');
    }

    public function getTermConditionAttribute() {
        $totalDays = $this->leadtime_production * 7;
        $workdays = 0;
        $currentDate = new DateTime();

        for ($i = 0; $i < $totalDays; $i++) {
            // Check if the current day is a weekday (Mon-Fri)
            if ($currentDate->format('N') < 6) { // Mon-Fri are 1-5 in ISO-8601
                $workdays++;
            }
            // Move to the next day
            $currentDate->modify('+1 day');
        }
        $term_condition = SystemConfig::where("id", 85)->first();
        return Str::upper($workdays . " " . $term_condition->value);
    }

    public function getWarrantyAttribute() {
        $warranty = $this->attributes['warranty'] ? $this->attributes['warranty'] : SystemConfig::where("id",89)->first();

        $clean_string = str_replace('\n',",",$warranty->value ?? $warranty);

        // Split the string by commas followed by optional spaces
        $terms_array = preg_split("/,\\s*/", $clean_string);

        // Format each term with a dash and trim extra spaces
        $formatted_terms = array_map(function($term) {
            return '- ' . trim($term);
        }, $terms_array);

        // Join the formatted terms with newline characters
        $response_string = implode("\\n", $formatted_terms);

        return $response_string;
    }

    public function getPaymentTermsAttribute() {
        $payment_terms = $this->attributes["payment_terms"] !== null ? $this->attributes["payment_terms"] : SystemConfig::where("id", 93)->first();

        $clean_string = str_replace('\n',",",$payment_terms->value ?? $payment_terms);

        // Split the string by commas followed by optional spaces
        $terms_array = preg_split("/,\\s*/", $clean_string);

        // Format each term with a dash and trim extra spaces
        $formatted_terms = array_map(function($term) {
            return '- ' . trim($term);
        }, $terms_array);

        // Join the formatted terms with newline characters
        $response_string = implode("\\n", $formatted_terms);

        return $response_string;
    }

    public function getViewPaymentTermsAttribute() {
        $payment_terms = $this->attributes["payment_terms"];
        $voucher = $this->attributes["voucher"];
        $penalty = $this->attributes["penalty"];

        $completted_string = $payment_terms;

        if ($voucher !== null && $voucher !== "") {
            $completted_string .= ", Voucher : " . $voucher;
        }

        if ($penalty !== null && $penalty !== "") {
            $completted_string .= ", Penalty : " . $penalty;
        }

        $clean_string = str_replace('\n',",",$completted_string);

        // Split the string by commas followed by optional spaces
        $terms_array = preg_split("/,\\s*/", $clean_string);

        // Format each term with a dash and trim extra spaces
        $formatted_terms = array_map(function($term) {
            return '- ' . trim($term);
        }, $terms_array);

        // Join the formatted terms with newline characters
        $response_string = implode("\\n", $formatted_terms);

        return $response_string;
    }
}
