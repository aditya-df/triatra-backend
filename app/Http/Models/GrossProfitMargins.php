<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class GrossProfitMargins extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_gp_margins'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'updated_at',
        'created_by',
        'updated_by',
        'work_location_id',
        'transaction_type_id',
        'gp_margin_standard_price',
        'valid_from',
        'valid_to',
        'status'
    ];

    protected $connection = 'crm';

    public function workLocation()
    {
        return $this->belongsTo(WorkLocation::class, 'work_locations_id', 'id');
    }

    public function transactionTypes()
    {
        return $this->belongsTo(TransactionTypes::class, 'transaction_type_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
