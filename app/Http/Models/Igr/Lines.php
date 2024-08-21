<?php
namespace App\Http\Models\Igr;

use Illuminate\database\Eloquent\Model;

class Lines extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_po_gr_histories'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'po_no',
        'work_location_id',
        'po_item',
        'material_no',
        'storage_location',
        'qty_po',
        'qty_gr',
        'qty_on_hand',
        'qty_delivery',
        'uom',
        'material_doc_no',
        'material_doc_item',
        'material_doc_year',
        'batch',
        'queue',
        'trx_po_headers_id',
        'delivery_inbound',
        'delivery_inbound_item'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
