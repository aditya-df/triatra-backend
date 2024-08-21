<?php
namespace App\Http\Models\Igr;

use Illuminate\database\Eloquent\Model;

class Vendor extends Model
{
    // Define your model properties and relationships here.

    protected $connection = 'vicon';
    protected $table = 'ms_vendors'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'updated_by',
        'vendor_name',
    ];


    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
