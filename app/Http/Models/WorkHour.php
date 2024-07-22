<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorkHour extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_work_hours'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'sname',
        'work_location_id',
        'type'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
