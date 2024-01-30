<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SlaWarranty extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_sla_warranties'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'business_type',
        'trouble_status',
        'sla_hour',
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
