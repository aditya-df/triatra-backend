<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Employee;
use App\Http\Models\Contracts;
use App\Http\Models\OrganizationAssignment;

class Approval extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_approvals'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'id',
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

    public function organization()
    {
        return $this->belongsTo(OrganizationAssignment::class, 'ora_id', 'id');
    }

    public function workflowDetail()
    {
        return $this->belongsTo(WorkflowDetail::class, 'workflow_detail_id', 'id');
    }
    
    public function contract()
    {
        return $this->belongsTo(Contracts::class, 'id', 'approval_id');
    }
    
    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
