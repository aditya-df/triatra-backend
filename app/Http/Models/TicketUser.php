<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class TicketUser extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ost_user_email'; // Set the table name if it's different.
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'address'
    ];

    protected $connection = 'iserve';
}
