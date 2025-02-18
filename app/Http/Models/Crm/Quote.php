<?php
namespace App\Http\Models\Crm;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Approval;
use App\Http\Models\WorkLocation;
use App\Http\Models\Employee;
use App\Http\Models\Customer;
use App\Http\Models\PriceCalculationRequest;
use App\Http\Models\WorkOrderLetter;
use App\Http\Models\Contracts;

class Quote extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_quotes'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'quote_number_id_crm',
        'quote_id_crm',
        'quote_no_crm',
        'quote_name_crm',
        'quote_description',
        'business_type',
        'transaction_type',
        'transaction_sub_type',
        'service_category',
        'job_type',
        'total_sales_price',
        'total_standard_price',
        'total_discount',
        'total_cogs',
        'total_tax',
        'total_amount',
        'employee_id',
        'customer_id',
        'work_location_id',
        'opportunity_id',
        'topic',
        'approval_process_sales_price',
        'quote_status_crm',
        'quote_status_reason_crm',
        'latest_status',
        'total_gp_margin_sales_price',
        'total_gp_margin_standard_price',
        'total_gp_margin_bottom_price',
        'material_group',
        'approval_id',
        'currency',
        'serial_number',
        'total_bottom_price'
    ];

    protected $connection = 'crm';

    public function approval()
    {
        return $this->belongsTo(Approval::class, 'approval_id', 'id');
    }

    public function workLocation()
    {
        return $this->belongsTo(WorkLocation::class, 'work_location_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function quoteProduct()
    {
        return $this->hasMany(QuoteProduct::class, 'quote_id', 'id');
    }

    public function pcr()
    {
        return $this->hasMany(PriceCalculationRequest::class, 'quote_id', 'id');
    }

    public function spk()
    {
        return $this->hasMany(WorkOrderLetter::class, 'quote_id', 'id');
    }


    public function contract()
    {
        return $this->hasMany(Contracts::class, 'quote_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}