<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Holiday extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_holidays'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'holiday_date',
        'description',
        'work_location_id',
        'religion'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
