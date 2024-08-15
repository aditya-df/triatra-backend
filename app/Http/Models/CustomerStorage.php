<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class CustomerStorage extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_customer_storages'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'customer_id',
        'work_locations_id',
        'storage_location'
    ];

    protected $connection = 'vhs';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }

    public function workLocation()
    {
        return $this->belongsTo(WorkLocation::class, 'work_locations_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }
}
