<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class VHSRequest extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_vhs_requests'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'request_reference',
        'customer_id',
        'request_by',
        'vhs_number',
        'request_date',
        'attachment',
        'available_status',
        'latest_status',
        'sales_order',
        'delivery_order',
        'transfer_order',
        'biling_doc',
        'billing_date',
        'ba_number',
        'amount',
        'work_location_id',
        'integration',
        'req_delivery_date',
        'cust_reference_date',
        'sales_employee',
        'sales_employee_2',
        'marketing_representative'
    ];

    protected $connection = 'vhs';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }

    public function details()
    {
        return $this->hasMany(VHSRequestDetail::class, 'vhs_request_id');
    }

    public function logs()
    {
        return $this->hasMany(VHSRequestLog::class, 'vhs_request_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function customerStorage()
    {
        return $this->belongsTo(CustomerStorage::class, 'customer_id', 'customer_id');
    }

}
