<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class CheckInOut extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'webster_checkinout'; // Set the table name if it's different.

    protected $fillable = [
        'userid',
        'checktime',
        'checktype',
        'verifycode',
        'serialno',
        'workcode',
        'reserved',
        'flag'
    ];

    protected $connection = 'webster';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
