<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class FormEntry extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ost_form_entry'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'form_id',
        'object_id'
    ];

    protected $connection = 'iserve';
}
