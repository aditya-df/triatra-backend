<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Fowarder extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_forwarders'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'forwarder_name',
        'address',
        'contact_person_name',
        'contact_person_no',
    ];

    protected $connection = 'vicon';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
