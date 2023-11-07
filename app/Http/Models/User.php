<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class User extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_users'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'username',
        'sname',
        'active',
        'timezone',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
