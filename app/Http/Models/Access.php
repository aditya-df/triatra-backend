<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Access extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_accesses'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'menu_id',
        'permission_id'    
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
