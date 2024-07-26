<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class MtcTechnicalWorkHour extends Model
{
    // Define your model properties and relationships here.
    //

    protected $table = 'trx_mtc_technical_work_hours'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'mtc_technical_detail_id',
        'work_hour_detail_id',
        'actual_date'
    ];

    protected $connection = 'mtc';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
