<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Workflow extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_workflows'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'flow_id',
        'work_location_id',
        'flow_istatusd',
        'valid_from',
        'valid_to',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
