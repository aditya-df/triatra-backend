<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Presence extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_presences'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'employee_id',
        'presence_type',
        'check_type',
        'check_date',
        'time_in_out',
        'photo',
        'longitude',
        'latitude',
        'reason',
        'status',
        'ora_id',
        'employee_worktime_id',
        'approval_id',
    ];

    protected $connection = 'ess';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
