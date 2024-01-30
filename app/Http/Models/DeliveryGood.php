<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class DeliveryGood extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_delivered_goods'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'serial_numbers',
        'unit_model',
        'material_number',
        'material_desc',
        'batch',
        'work_location_id',
        'business_type',
        'transaction_type',
        'rfu_date',
        'po_customer',
        'po_customer_date',
        'delivery_order',
        'gi_date',
        'shipment_no',
        'sold_to_party',
        'ship_to_party',
        'end_customer',
        'latest_stage',
        'ut_site_id',
        'lifetime',
        'status'
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
