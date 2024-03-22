<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SpbLog extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_spb_logs'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'spb_header_id',
        'status'
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
