<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class GoodReceipt extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_goods_receipts'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'delivered_good_id',
        'received_date',
        'doc_gr_no',
        'condition',
        'for_stock',
        'estimate_install_date',
        'remark'
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
