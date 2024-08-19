<?php
namespace App\Http\Models\Vin;

use Illuminate\database\Eloquent\Model;

class VinHeader extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_vin_headers'; // Set the table name if it's different. 
    protected $connection = 'vicon';

    protected $fillable = [
        'id',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'no_po',
        'nama_vendor',
        'po_date',
        'invoice_date', 
        'received_date', 
        'no_invoice',
        'bus_area',
        'status',
        'tax',
        'no_document',
        'vendor_id',
        'trx_po_headers_id',
        'currency',
        'posting_date'
    ];


    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
