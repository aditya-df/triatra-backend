<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SpbHeader extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_spb_headers'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'spb_type',
        'spb_no',
        'spb_date',
        'invoice_no',
        'invoice_date',
        'sales_order_no',
        'po_customer_no',
        'po_customer_date',
        'forwarder_id',
        'forwarder_service_id',
        'ordered_by',
        'delivery_from',
        'destination',
        'total_bale',
        'total_weight',
        'uom_weight',
        'total_volume',
        'uom_volume',
        'sender_name',
        'sender_phone_number',
        'recipient_name',
        'recipient_phone_number',
        'latest_status',
        'qr_code_tracking',
        'qr_code_g',
        'approval_id'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
