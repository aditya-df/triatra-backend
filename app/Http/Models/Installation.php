<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Installation extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_installations'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'delivered_good_id',
        'installation_date',
        'unit_sn',
        'unit_code',
        'hm_installed',
        'km_installed',
        'unit_condition',
        'std_warranty_id',
        'ir_doc',
        'remark',
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
