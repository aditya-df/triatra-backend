<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class DcReturnPhotos extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_return_photos'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'dc_return_id',
        'kpp_doc',
        'photo',
        'remark'
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
