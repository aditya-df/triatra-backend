<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class FormEntryValue extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ost_form_entry_values'; // Set the table name if it's different.

    protected $fillable = [
        'entry_id',
        'field_id'
    ];

    protected $connection = 'iserve';
}
