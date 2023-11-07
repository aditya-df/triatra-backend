<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorkArea extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_work_areas'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'code',
        'sname',
        'radius',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
