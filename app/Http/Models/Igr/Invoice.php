<?php
namespace App\Http\Models\Igr;

use Illuminate\database\Eloquent\Model;

class Invoice extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_po_invoices'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'sharepoint_url',
        'po_no',
        'invoice_no',
        'issued',
        'consignment_no',
        'material_number',
        'description',
        'uom',
        'qty_order',
        'qty_supp',
        'unit_price',
        'sales_type',
        'total_price',
        'filename',
        'trx_po_headers_id'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}