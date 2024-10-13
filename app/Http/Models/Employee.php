<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\User;
use App\Http\Models\Employee;

class Employee extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'ms_employees'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'nrp',
        'full_name',
        'nickname',
        'birth_place',
        'birth_day',
        'gender',
        'profile_picture',
        'user_id',
        'superior_employee_id',
        'office_email',
        'join_date',
        'disjoin_date',
        'employee_status'
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
    
    public function organizationAssignments() {
		return $this->hasMany(OrganizationAssignment::class, 'employee_id');
	}

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

}
