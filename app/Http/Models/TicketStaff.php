<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class TicketStaff extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ost_staff'; // Set the table name if it's different.
    public $timestamps = false;

    protected $fillable = [
        'staff_id',
        'email',
    ];

    protected $connection = 'iserve';
}
