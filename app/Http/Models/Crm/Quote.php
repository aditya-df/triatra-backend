<?php
namespace App\Http\Models\Crm;

use Illuminate\database\Eloquent\Model;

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
        'total_gp_margin'
    ];

    protected $connection = 'crm';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
