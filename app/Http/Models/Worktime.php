<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Worktime extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_worktimes'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'worktime_name',
        'work_area_id',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
