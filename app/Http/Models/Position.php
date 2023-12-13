<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Position extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_positions'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'department_id',
        'code',
        'sname'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
