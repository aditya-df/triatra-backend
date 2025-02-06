<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class TempApproval extends Model
{
    // Define your model properties and relationships here.
    //

    protected $table = 'trx_temp_approvals'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'approval_id',
        'type',
        'error_status'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
