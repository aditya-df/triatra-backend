<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class PeriodicalCheck extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_periodical_checks'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'installation_id',
        'hm_checked',
        'count_checked',
        'pc_doc',
        'remark',
    ];

    protected $connection = 'core-master';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
