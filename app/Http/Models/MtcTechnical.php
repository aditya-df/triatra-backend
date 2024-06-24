<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class MtcTechnical extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_mtc_technicals'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'employee_id',
        'ora_id',
        'latest_status'
    ];

    protected $connection = 'mtc';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
