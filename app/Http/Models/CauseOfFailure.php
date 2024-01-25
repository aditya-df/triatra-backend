<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class CauseOfFailure extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_cause_of_failures'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'etr_form_id',
        'failure_name',
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
