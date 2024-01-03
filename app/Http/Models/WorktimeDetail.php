<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorktimeDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_worktime_details'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'worktime_id',
        'day_of_week',
        'time_in',
        'time_out',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
