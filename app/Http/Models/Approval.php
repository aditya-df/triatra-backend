<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class Approval extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_approvals'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'trx_id',
        'flow_name',
        'workflow_detail_id',
        'processed',
        'ora_id',
        'employee_id'
    ];

    protected $connection = 'main';

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }
    
    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
