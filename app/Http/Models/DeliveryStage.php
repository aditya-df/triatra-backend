<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class DeliveryStage extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_delivery_stages'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'stage_name',
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
