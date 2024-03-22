<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class FowarderSerivice extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_forwarder_services'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'forwarder_id',
        'service_name',
        'from_city',
        'to_city',
        'uom_weight',
        'rate_per_uom_weight',
        'uom_volume',
        'rate_per_uom_volume',
        'eta_in_days',
        'max_capacity_kg',
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
