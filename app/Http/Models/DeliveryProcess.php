<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class DeliveryProcess extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_delivery_processes'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'spb_header_id',
        'forwarder_agent_name',
        'forwarder_agent_phone_no',
        'carried_time',
        'vehicle_reg_no',
        'delivery_stage_id',
        'longitude',
        'latitude',
        'photo'
    ];

    protected $connection = 'vicon-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
