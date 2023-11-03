<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class PresenceCode extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_presence_codes'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'code',
        'valid_from',
        'valid_until',
        'path_in',
        'path_out',
    ];

    protected $connection = 'ess';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
