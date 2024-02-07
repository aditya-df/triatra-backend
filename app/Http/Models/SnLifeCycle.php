<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class SnLifeCycle extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'vw_comp_life_cycles'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'etr_form_id',
        'comp_sn',
        'cycle_time',
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
