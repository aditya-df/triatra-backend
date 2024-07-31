<?php
namespace App\Http\Models\Igr;

use Illuminate\database\Eloquent\Model;

class Status extends Model {
    const open = "open";
    const invalid = "invalid";
    const submit = "submit";

    public $incrementing = false; // note about this later
}