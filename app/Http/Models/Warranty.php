<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Warranty extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_std_warranties'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'period_month',
        'hour_meter',
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
