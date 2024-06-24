<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class OrderNumber extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_order_numbers'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'order_number',
        'description',
        'order_type',
        'work_location_id',
        'status',
        'order_created_date'
    ];

    protected $connection = 'mtc';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
