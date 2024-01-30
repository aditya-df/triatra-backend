<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class UTSite extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_ut_sites'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'work_location_id',
        'site_name',
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
