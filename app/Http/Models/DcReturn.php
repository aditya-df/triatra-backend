<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class DcReturn extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_dc_returns'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'delivered_good_id',
        'sent_at',
        'dcr_sn',
        'doc_gr_no',
        'lifetime_comp',
        'kpp_doc',
        'historical_data',
        'remark'
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
