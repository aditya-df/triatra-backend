<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorkLocation extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_work_locations'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'work_territory_id',
        'code',
        'sname',
        'description',
        'unit_id',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }

    public function customerStorage()
    {
        return $this->hasMany(CustomerStorage::class, 'work_locations_id', 'id');
    }
}
