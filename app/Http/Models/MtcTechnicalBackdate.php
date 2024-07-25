<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class MtcTechnicalBackdate extends Model
{

    protected $table = 'trx_mtc_technical_bd_allowances';

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'work_location_id',
        'start_date',
        'finish_date',
        '_token',
        'status'
    ];

    protected $connection = 'mtc';
}