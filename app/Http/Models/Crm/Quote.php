<?php
namespace App\Http\Models\Crm;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Approval;
use App\Http\Models\WorkLocation;
use App\Http\Models\Employee;
use App\Http\Models\Customer;

class Quote extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_quotes'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'quote_number_id',
        'quote_id',
        'quote_number',
        'name',
        'business_type',
        'transaction_type',
        'transaction_sub_type',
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
        'matrix_approval',
        'quote_status',
        'quote_status_reason',
        'latest_status',
        'total_gp_margin',
        'approval_id',
        'total_gp_margin',
        'total_gp_margin_sales_price'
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

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
