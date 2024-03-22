<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Ticket extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ost_ticket'; // Set the table name if it's different.
    public $timestamps = false;

    protected $fillable = [
        'ticket_id',
        'number',
        'topic_id',
        'sla_id',
        'staff_id',
        'user_id'
    ];

    protected $connection = 'iserve';
}
