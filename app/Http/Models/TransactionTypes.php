<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class TransactionTypes extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_transaction_types'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'updated_at',
        'created_by',
        'updated_by',
        'description'
    ];

    // TODO: db connection
    protected $connection = 'crm';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
