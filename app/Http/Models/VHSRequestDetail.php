<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class VHSRequestDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_vhs_request_details'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'vhs_request_id',
        'part_number',
        'part_description',
        'qty_request',
        'item_no'
    ];

    protected $connection = 'vhs';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }

    public function vhsRequest()
    {
        return $this->belongsTo(VHSRequest::class, 'vhs_request_id');
    }
}
