<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class EmployeeWorktime extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_employee_worktimes'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'employee_id',
        'worktime_id',
        'valid_from',
        'valid_to',
        'status',
        'ora_id',
    ];

    protected $connection = 'ess';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
