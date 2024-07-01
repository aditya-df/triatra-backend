<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class MtcTechnicalDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_mtc_technical_details'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'mtc_technical_id',
        'order_number_id',
        'status',
        'final_confirmation',
        'confirmation_number',
        'counter',
        'work_date',
        'tagging_process',
        'hours_duration',
        'cancellation_reason',
        'actual_cost',
        'approval_id'
    ];

    protected $connection = 'mtc';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
