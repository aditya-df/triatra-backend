<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorkHourDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_work_hour_details'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'work_hour_id',
        'time_start',
        'time_stop'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
