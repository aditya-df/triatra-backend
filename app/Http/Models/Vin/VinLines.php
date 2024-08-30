<?php
namespace App\Http\Models\Vin;

use Illuminate\database\Eloquent\Model;

class VinLines extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_vin_lines'; // Set the table name if it's different.
    protected $connection = 'vicon';

    protected $fillable = [
        'id',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'amount',
        'material_no',
        'qty',
        'reference',
        'uom',
        'trx_vin_headers_id',
        'tax',
        'qty_on_hand',
        'ref_doc_item'
    ];


    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
