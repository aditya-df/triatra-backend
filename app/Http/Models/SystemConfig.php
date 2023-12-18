<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SystemConfig extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_system_configs'; // Set the table name if it's different.

    protected $fillable = [
        'name_space',
        'value',
        'timestamp',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
