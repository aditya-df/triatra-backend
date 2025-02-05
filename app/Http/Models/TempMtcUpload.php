<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class TempMtcUpload extends Model
{
    // Define your model properties and relationships here.
    //

    protected $table = 'trx_temp_mtc_uploads'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'order_no',
        'site_code',
        'nrp',
        'activity_code',
        'activity_desc',
        'work_date',
        'time_start',
        'time_finish',
        'type',
        'used_token',
        'error_status'
    ];

    protected $connection = 'mtc';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
