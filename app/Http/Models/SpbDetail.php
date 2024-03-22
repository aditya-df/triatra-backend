<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SpbDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_spb_details'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'spb_header_id',
        'material_no',
        'material_desc',
        'qty_delivery',
        'customer_material_no',
        'remark',
        'ref_gr_id',
        'qty_gr_109',
        'problem_reason'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
