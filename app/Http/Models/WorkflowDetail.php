<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class WorkflowDetail extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_workflow_details'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'workflow_id',
        'position_id_included',
        'level',
    ];

    protected $connection = 'main';

    public function position()
    {
        return $this->belongsTo(Position::class, 'position_id_included', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
