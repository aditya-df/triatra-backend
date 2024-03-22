<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class PoGrHistory extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_po_gr_histories'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'po_no',
        'work_location_id',
        'po_item',
        'material_no',
        'material_desc',
        'qty_po',
        'qty_gr',
        'qty_on_hand',
        'qty_delivery',
        'uom',
        'material_doc_no',
        'material_doc_year',
        'movement_type',
        'queue'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
