<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class ETR extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_etr_forms'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'installation_id',
        'etr_no',
        'reported_by',
        'job_position',
        'trouble_date',
        'trouble_hm',
        'trouble_km',
        'lifetime_comp',
        'symptom',
        'unit_condition',
        'analysis',
        'part_no_caused',
        'correction_made',
        'conclusion',
        'etr_attachment',
        'resolution',
        'resolution_progress',
        'technical_decision',
        'tfr_attachment',
        'final_decision',
        'latest_status'
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
