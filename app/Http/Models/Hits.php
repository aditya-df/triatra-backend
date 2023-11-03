<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Hits extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'vw_hits'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'user_id',
        'latitude',
        'longitude',
        'browser_id',
        'api_key',
        'api_key_status',
        'platform',
        'current_status',
        'site',
        'otp_id',
    ];

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
