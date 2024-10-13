<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

use App\Http\Models\Position;
use App\Http\Models\Employee;

class OrganizationAssignment extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_organization_assignments'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'employee_id',
        'unit_id',
        'work_location_id',
        'division_id',
        'department_id',
        'position_id',
        'position_level_id',
        'start_date',
        'end_date',
        'work_area_id',
    ];

    protected $connection = 'main';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }

    public function employee() {
		return $this->belongsTo(Employee::class, 'employee_id');
	}

    public function position()
    {
        return $this->belongsTo(Position::class, 'position_id', 'id');
    }

    public function childrenRecursive(){
        return $this->hasMany(OrganizationAssignment::class, 'superior_id')->with('childrenRecursive');
	}
}
