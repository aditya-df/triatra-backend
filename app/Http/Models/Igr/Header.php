<?php
namespace App\Http\Models\Igr;

use Illuminate\database\Eloquent\Model;

class Header extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_po_headers'; // Set the table name if it's different.
    protected $connection = 'vicon';

    protected $fillable = [
        'id',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'no_po',
        'vendor_id',
        'po_date',
        'invoice_date', 
        'received_date', 
        'movement_type',
        'status',
        'tagging_process'
    ];


    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
