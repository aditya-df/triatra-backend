<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Worktime;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\Presence;
use App\Http\Models\Holiday;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Http\Controllers\GlobalController;

class EmployeeWorktimesController extends BaseController
{
    public $globalController;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

    public function index(){    
        return "Welcome to API 2 Presence TRIATRA by SandiSinbi";
    }

    private function buildCustomWhereClause($filterObj)
    {
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        $conditions = collect($rules)->map(function ($rule) {
            if (isset($rule['rules'])) {
                // Handle nested rules
                $nestedConditions = $this->buildCustomWhereClause($rule);
                return "($nestedConditions)";
            } else {
                $field = $rule['field'];
                $value = $rule['value'];
                $operator = $rule['operator'];
                $condition = '';

                switch ($operator) {
                    case '=':
                        $operatorValue = '=';
                        if ($field == 'position_id') {
                            $condition = "empposition.id = '$value'";
                        }
                        break;
                    case '!=':
                        $operatorValue = '!=';
                        if ($field == 'position_id') {
                            $condition = "empposition.id != '$value'";
                        }
                        break;
                    case '>':
                        $operatorValue = '>';
                        if ($field == 'position_id') {
                            $condition = "empposition.id > '$value'";
                        }
                        break;
                    case '<':
                        $operatorValue = '<';
                        if ($field == 'position_id') {
                            $condition = "empposition.id < '$value'";
                        }
                        break;
                    case '>=':
                        $operatorValue = '>=';
                        if ($field == 'position_id') {
                            $condition = "empposition.id >= '$value'";
                        }
                        break;
                    case '<=':
                        $operatorValue = '<=';
                        if ($field == 'position_id') {
                            $condition = "empposition.id <= '$value'";
                        }
                        break;
                    case 'contains':
                        $operatorValue = 'LIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname LIKE '%$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname LIKE '%$value%'";
                        } elseif ($field == 'nrp') {
                            $condition = "empworktime.nrp LIKE '%$value%'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empworktime.full_name LIKE '%$value%'";
                        } elseif ($field == 'position_name') {
                            $condition = "empposition.sname LIKE '%$value%'";
                        } else { 
                            $condition = "trx_employee_worktimes.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '$value%'";
                        } elseif ($field == 'nrp') {
                            $condition = "empworktime.nrp ILIKE '$value%'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empworktime.full_name ILIKE '$value%'";
                        } elseif ($field == 'position_name') {
                            $condition = "empposition.sname ILIKE '$value%'";
                        } else {
                            $condition = "trx_employee_worktimes.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '%$value'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '%$value'";
                        } elseif ($field == 'nrp') {
                            $condition = "empworktime.nrp ILIKE '%$value'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empworktime.full_name ILIKE '%$value'";
                        } elseif ($field == 'position_name') {
                            $condition = "empposition.sname ILIKE '%$value'";
                        } else {
                            $condition = "trx_employee_worktimes.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NULL";
                        } elseif ($field == 'nrp') {
                            $condition = "empworktime.nrp IS NULL";
                        } elseif ($field == 'employee_name') {
                            $condition = "empworktime.full_name IS NULL";
                        } elseif ($field == 'position_name') {
                            $condition = "empposition.sname IS NULL";
                        } else {
                            $condition = "trx_employee_worktimes.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NOT NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NOT NULL";
                        } elseif ($field == 'nrp') {
                            $condition = "empworktime.nrp IS NOT NULL";
                        } elseif ($field == 'employee_name') {
                            $condition = "empworktime.full_name  NOT NULL";
                        } elseif ($field == 'position_name') {
                            $condition = "empposition.sname NOT NULL";
                        } else {
                            $condition = "trx_employee_worktimes.$field IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'user_create') {
                        return "codeCreate.sname $operatorValue '$value'";
                    } elseif ($field == 'user_update') {
                        return "codeupdate.sname $operatorValue '$value'";
                    } elseif ($field == 'nrp') {
                        return "empworktime.nrp $operatorValue '$value'";
                    } elseif ($field == 'employee_name') {
                        return "empworktime.full_name $operatorValue '$value'";
                    } elseif ($field == 'position_name') {
                        return "empposition.sname $operatorValue '$value'";
                    } else {
                        return "trx_employee_worktimes.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function showAllTable(Request $request)
    {
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        // find nrp
        $findNrp = User::where('id', $userId)->first();

        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $findNrp->username)->first();

        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }

        // Check organization assignments
        $findOra = OrganizationAssignment::where([
            'employee_id' => $findEmployee->id,
            'default_ora' => true
        ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // Find config ato see all data
        $configAllowSeeAll = SystemConfig::where('id', 26)->first();

        if (!$configAllowSeeAll) {
            return response()->json(['status' => 500, 'values' => 'Config allow location is missing. Please contact IT!']);
        }

        $specialWhere = null;
        if ($configAllowSeeAll->value != $findOra->work_location_id) {
            $specialWhere = "`main-db`.empora.work_location_id = " . $findOra->work_location_id;
        }

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'code' => null,
            'valid_from' => null,
            'valid_until' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            'user_create' => null,
            'user_update' => null,
        ];

        $related = [
            [
                'model' => 'users',
                'fields' => ['user_create', 'user_update'],
            ],
            [
                'model' => 'employees',
                'fields' => ['employee_name', 'nrp'],
            ],
            [
                'model' => 'positions',
                'fields' => ['position_name'],
            ],
            // Add more related models and fields as needed
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        // Build the custom SQL query for count
        $countQuery = "
            SELECT
                COUNT(*) AS total
            FROM
                trx_employee_worktimes
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_employee_worktimes.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_employee_worktimes.updated_by = codeupdate.id
            LEFT JOIN
                `main-db`.ms_employees AS empworktime ON trx_employee_worktimes.employee_id = empworktime.id
            LEFT JOIN
                `main-db`.trx_organization_assignments AS empora ON trx_employee_worktimes.ora_id = empora.id
            LEFT JOIN
                `main-db`.ms_positions AS empposition ON empora.position_id = empposition.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition . ($specialWhere ? ' AND ' . $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . ";
        ";

        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('ess')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_employee_worktimes.*, codeCreate.sname AS user_create, codeupdate.sname AS user_update, empworktime.nrp, empworktime.full_name as employee_name, empposition.id as position_id, empposition.sname as position_name
            FROM
                trx_employee_worktimes
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_employee_worktimes.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_employee_worktimes.updated_by = codeupdate.id
            LEFT JOIN
                `main-db`.ms_employees AS empworktime ON trx_employee_worktimes.employee_id = empworktime.id    
            LEFT JOIN
                `main-db`.trx_organization_assignments AS empora ON trx_employee_worktimes.ora_id = empora.id
            LEFT JOIN
                `main-db`.ms_positions AS empposition ON empora.position_id = empposition.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition . ($specialWhere ? ' AND ' . $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        // print_r($dataQuery);
        // return;

        $data = DB::connection('ess')->select($dataQuery);

        $pagination = [
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
            'totalRecord' => $totalCount,
        ];

        if (count($data) > 0) {
            $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        } else {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }
    }

    public function createWorkTime(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('ess');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            // Create a new presence code record
            foreach ($requestData['ora_id'] as $ora_id) {
                $findEmp = OrganizationAssignment::where([
                    'id' => $ora_id,
                ])->orderBy('id', 'desc')->first();

                $lastData = EmployeeWorktime::where('ora_id', $ora_id)->latest('id')->first();
                
                DB::beginTransaction();
                
                $newData = new EmployeeWorktime;
                $newData->employee_id = $findEmp->employee_id;
                $newData->worktime_id = $requestData['worktime_id'];
                $newData->valid_from = $requestData['valid_from'];
                $newData->valid_to = '9999-12-31';
                $newData->ora_id = $ora_id;
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();

                // set yesterday of new record for valid_to last data
                $yesterday = Carbon::createFromFormat('Y-m-d', $requestData['valid_from'])->subDay();

                if ($lastData) {
                    $lastData->update([
                        'valid_to' => $yesterday,
                        'updated_by' => $userId,
                        'updated_at' => $currentDateTime,
                    ]);
                }

                DB::commit();
            }
            return response()->json(['status' => 200, 'values' => 'Success add Data.']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function findOne(Request $request, $id)
    {
        try {
            $result = EmployeeWorktime::select('trx_employee_worktimes.*', 'ewtora.id as ora_id', 'ewtemp.nrp', 'ewtemp.full_name', 'ewtposition.sname as position_name')
                ->where('trx_employee_worktimes.id', $id)
                ->leftJoin('main-db.trx_organization_assignments as ewtora', 'trx_employee_worktimes.ora_id', '=', 'ewtora.id')
                ->leftJoin('main-db.ms_positions as ewtposition', 'ewtora.position_id', '=', 'ewtposition.id')
                ->leftJoin('main-db.ms_employees as ewtemp', 'ewtora.employee_id', '=', 'ewtemp.id')
                ->first();

            if ($result) {
                return response()->json(['status' => 200, 'values' => $result]);
            } else {
                return response()->json(['status' => 404, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function updateWorkTime(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('ess');
        $currentDateTime = date('Y-m-d H:i:s');

        DB::beginTransaction();

        try {
            $findEmp = OrganizationAssignment::where([
                'id' => $requestData['ora_id'],
            ])->orderBy('id', 'desc')->first();

            $secondLastData = EmployeeWorktime::where('ora_id', $requestData['ora_id'])
                ->latest('id')
                ->skip(1) // Skip the latest record (index 0)
                ->take(1) // Fetch one record (the second last)
                ->first();

            $existingData = EmployeeWorktime::findOrFail($requestData['id']);

            // Update the existing presence code record
            $existingData->employee_id = $findEmp->employee_id;
            $existingData->worktime_id = $requestData['worktime_id'];
            $existingData->valid_from = $requestData['valid_from'];
            // $existingData->valid_to = $requestData['valid_to'];
            $existingData->ora_id = $requestData['ora_id']; 
            $existingData->created_by = $userId;
            $existingData->created_at = $currentDateTime;
            $existingData->updated_at = $currentDateTime;
            $existingData->save();

            // set yesterday of new record for valid_to last data
            $yesterday = Carbon::createFromFormat('Y-m-d', $requestData['valid_from'])->subDay();

            if ($secondLastData) {
                $secondLastData->update([
                    'valid_to' => $yesterday,
                    'updated_by' => $userId,
                    'updated_at' => $currentDateTime,
                ]);
            }

            DB::commit();
            return response()->json(['status' => 200, 'values' => 'Success update data!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function deleteWorkTime(Request $request, $id)
    {
        try {
            // If the code is not in use, proceed with deletion
            DB::beginTransaction();

            try {
                // check employee
                $checkEmployee = Presence::where([
                    'employee_worktime_id' => $id
                ])->first();

                if ($checkEmployee) {
                    return response()->json(['status' => 500, 'values' => 'Employee Worktime already used']);
                }
                $deleteData = EmployeeWorktime::where('id', $id)->delete();
                DB::commit();

                if ($deleteData > 0) {
                    return response()->json(['status' => 200, 'values' => 'Employee Worktime deleted successfully']);
                } else {
                    return response()->json(['status' => 500, 'values' => 'Employee Worktime not found']);
                }
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['message' => 'Failed to delete code: ' . $e->getMessage()], 500);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function downloadTemplate(Request $request, $nrpx)
    {
        // Create a new Spreadsheet instance
        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $nrpx)->first();

        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }

        // find ORA
        $findOra = OrganizationAssignment::where([
            'employee_id' => $findEmployee->id,
            'default_ora' => true
            ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No ORA found!']);
        }
                
        // Add data to the worksheet
        $worksheet->fromArray([
            ['ORA ID', 'Employee ID', 'Worktime ID', 'Valid From'],
            ['1', '1', '1', '12/31/2023'],
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:D1')->applyFromArray($headerStyle);

        // Create another worksheet for employee list
        $worksheetExp = $workbook->createSheet();
        $worksheetExp->setTitle('Explanation');
        $worksheetExp->fromArray([
            ['WARNING, this feature only able to maintain new user worktime!'],
        ]);

        // Create another worksheet for employee list
        $worksheet2 = $workbook->createSheet();
        $worksheet2->setTitle('Employee List');

        // Fetch data from the 'employees' table
        $employees = OrganizationAssignment::select('trx_organization_assignments.id as ora_id', 'oraemp.id as employee_id', 'oraemp.nrp', 'oraemp.full_name')
            ->where([
                'work_location_id' => $findOra->work_location_id,
                'default_ora' => true
            ])
            ->leftJoin('ms_employees as oraemp', 'trx_organization_assignments.employee_id', '=', 'oraemp.id')
            ->get()->toArray();

        $employeeData = [];
        foreach ($employees as $employee) {
            $employeeData[] = [
                $employee['ora_id'],
                $employee['employee_id'],
                $employee['nrp'],
                $employee['full_name'],
            ];
        }

        // Add the employee data to the worksheet
        $worksheet2->fromArray([
            ['ORA_ID', 'Employee_ID', 'NRP', 'Full Name'],
            ...$employeeData,
        ]);

        // Create another worksheet for worktime name
        $worksheet2 = $workbook->createSheet();
        $worksheet2->setTitle('Worktime List');

        // Fetch data from the 'employees' table
        $worktimes = Worktime::select('id', 'worktime_name')->where('work_location_id', $findOra->work_location_id)->get()->toArray();

        $worktimeData = [];
        foreach ($worktimes as $wktm) {
            $worktimeData[] = [
                $wktm['id'],
                $wktm['worktime_name'],
            ];
        }

        // Add the employee data to the worksheet
        $worksheet2->fromArray([
            ['ID', 'Worktime Name'],
            ...$worktimeData,
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=Employee Worktime Template.xlsx');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;
        } catch (Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
        return response()->json(['status' => 200, 'values' => 'Excel file generated successfully']);
    }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ??'asc';
            $filters = $pagination['filters'] ?? null;
            
            // find nrp
            $findNrp = User::where('id', $userId)->first();

            if (!$findNrp) {
                return response()->json(['status' => 500, 'values' => 'No User found!']);
            }

            // Find the employee by NRP
            $findEmployee = Employee::where('nrp', $findNrp->username)->first();

            if (!$findEmployee) {
                return response()->json(['status' => 500, 'values' => 'No employee found!']);
            }

            // Check organization assignments
            $findOra = OrganizationAssignment::where([
                'employee_id' => $findEmployee->id,
                'default_ora' => true
            ])->first();

            if (!$findOra) {
                return response()->json(['status' => 500, 'values' => 'No assignment found!']);
            }

            // Find config ato see all data
            $configAllowSeeAll = SystemConfig::where('id', 26)->first();

            if (!$configAllowSeeAll) {
                return response()->json(['status' => 500, 'values' => 'Config allow location is missing. Please contact IT!']);
            }

            $specialWhere = null;
            if ($configAllowSeeAll->value != $findOra->work_location_id) {
                $specialWhere = "`main-db`.empora.work_location_id = " . $findOra->work_location_id;
            }

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');
            // print_r($fieldValues);
            // return response()->json(['status' => 200, 'values' => $fieldValues]);
            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'user_create') {
                    $select .= 'codeCreate.sname as user_create';
                } else if ($fieldValue === 'user_update') {
                    $select .= 'codeupdate.sname as user_update';
                } else if ($fieldValue === 'employee_name') {
                    $select .= 'empworktime.full_name as employee_name';
                } else if ($fieldValue === 'nrp') {
                    $select .= 'empworktime.nrp';
                } else if ($fieldValue === 'position_name') {
                    $select .= 'empposition.sname';
                } else {
                    $select .= 'trx_employee_worktimes.' . $fieldValue;
                }

                if ($key < count($fieldValues) - 1) {
                    $select .= ', '; // Add comma unless it's the last element
                }
            }

             // Construct your query
             $dataQuery = "
                SELECT
                    $select
                FROM
                    trx_employee_worktimes
                LEFT JOIN
                    `main-db`.ms_users AS codeCreate ON trx_employee_worktimes.created_by = codeCreate.id
                LEFT JOIN
                    `main-db`.ms_users AS codeupdate ON trx_employee_worktimes.updated_by = codeupdate.id
                LEFT JOIN
                    `main-db`.ms_employees AS empworktime ON trx_employee_worktimes.employee_id = empworktime.id
                LEFT JOIN
                    `main-db`.trx_organization_assignments AS empora ON trx_employee_worktimes.ora_id = empora.id
                LEFT JOIN
                    `main-db`.ms_positions AS empposition ON empora.position_id = empposition.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition . " AND " . ($specialWhere ? $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . "
                ORDER BY
                    $sortCol $sortVal
            ";

            // Execute your query
            $BackdatesData = DB::connection('ess')->select($dataQuery);

            // Create a new Excel workbook and worksheet
            $workbook = new Spreadsheet();
            $worksheet = $workbook->getActiveSheet();

            // Set headers and populate the Excel file with data similar to your logic
            $headerRow = []; // Array to hold headers

            foreach ($fieldValues as $column) {
                $headerRow[] = $column; // Assuming 'label' represents column headers
            }

            $dataRows = [];
            $dataRows[] = $headerRow;
            // Add data rows to the worksheet
            foreach ($BackdatesData as $data) {
                $rowData = []; // Array to hold row data
                foreach ($fieldValues as $column) {
                    $rowData[] = $data->{$column}; // Assuming 'field' represents column data
                }
                $dataRows[] = $rowData;
            }

            $worksheet->fromArray($dataRows);

            // Apply styles to the first row (header row)
            $headerStyle = [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => 'solid',
                    'startColor' => ['argb' => '87CEEB'], // Sky background color
                ],
            ];
            $worksheet->getStyle('A1:' . $worksheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

            // Generate the Excel file buffer
            ob_start(); // Start output buffering
            $writer = IOFactory::createWriter($workbook, 'Xlsx');
            $writer->save('php://output');
            $excelData = ob_get_clean(); // Get the buffered output and clean the buffer

            // Set the response headers for file download
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename=Employee Worktime Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }

    public function uploadFile(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $date = date('Y-m-d H:i:s');
            $filePath = $request->file('file')->getRealPath();

            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $values = [];

            foreach ($worksheet->getRowIterator() as $row) {
                $rowValues = [];
                foreach ($row->getCellIterator() as $cell) {
                    $rowValues[] = $cell->getValue();
                }
                $values[] = $rowValues;
            }

            $successCount = 0;
            $errorCount = 0;
            $failCount = 0;
            $ifError = [];
            $ifFail = [];

            foreach (array_slice($values, 1) as $row) {
                try {
                    $trimmedValue = trim(strval($row[0]));

                    // Check if the trimmed value is not empty
                    if (!empty($trimmedValue)) {                    
                        // The cell contains some non-empty value, including numbers
                        $mainConnection = DB::connection('ess');
                        $currentDateTime = date('Y-m-d H:i:s');
                        $currentDate = date('Y-m-d');

                        $checkEmployee = EmployeeWorktime::where([
                            'ora_id' => $row[0],
                        ])->whereRaw('DATE(created_at) = ?', [$currentDate])->first();                        

                        if ($checkEmployee) {
                            $failCount++;
                            $ifFail[] = $checkEmployee;
                        } else {
                            $dateValue = $row[3]; // Example Excel serial number for '11/30/2023'

                            // Excel's date starts from January 1, 1900
                            $excelDateBase = Carbon::createFromDate(1900, 1, 1);
                            // Create a new Carbon instance by adding the number of days to the base date
                            $importedDate = $excelDateBase->addDays($dateValue - 2);
                            $formattedDate = $importedDate->format('Y-m-d'); 

                            // get yesterday
                            $yesterday = Carbon::createFromFormat('Y-m-d', $formattedDate)->subDay()->format('Y-m-d');

                            // update last data
                            $existingData = EmployeeWorktime::where('ora_id', $row[0])->first();
                            if ($existingData) {
                                // Update existing data
                                $existingData->valid_to = $yesterday;
                                $existingData->updated_by = $userId;
                                $existingData->updated_at = $currentDateTime;
                                $existingData->save();
                            }

                            // Create a new presence code record
                            $newData = new EmployeeWorktime;
                            $newData->employee_id = $row[1];
                            $newData->worktime_id = $row[2];
                            $newData->valid_from = $formattedDate;
                            $newData->valid_to = '9999-12-31';
                            $newData->ora_id = $row[0]; 
                            $newData->created_by = $userId;
                            $newData->created_at = $currentDateTime;
                            $newData->updated_at = $currentDateTime; 
                            $newData->save();

                            $successCount++;
                        }
                    }
                } catch (\Exception $err) {
                    $errorCount++;
                    // Handle the error, log, or take appropriate action
                    // You can use $err->getMessage() to get the error message
                    $ifError[] = $err->getMessage();
                }
            }

            // Delete the uploaded file
            unlink($filePath);

            if ($errorCount === 0) {
                return response()->json(['status' => 200, 'values' => "{$successCount} Employee work times created successfully, and {$failCount} fail to upload", 'fails' => $ifFail]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} Employee work times created. {$errorCount} data failed.", 'err' => $ifError, 'datas' => $values]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
                return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }

    public function dataEmpWrtMonth(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 6;
        
        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $year = $data['year'];
        $month = $data['month'];

        // Membuat objek Carbon untuk awal bulan
        $startOfMonth = Carbon::createFromDate($year, $month, 1);
        // Mendapatkan akhir bulan dari objek Carbon
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        // Membuat periode dari awal bulan ke akhir bulan
        $period = CarbonPeriod::create($startOfMonth, $endOfMonth);

        // Mengambil tanggal-tanggal dalam periode tersebut
        $dates = [];
        foreach ($period as $date) {
            $date = $date->toDateString();
            $get_holiday = Holiday::where('holiday_date', '=', $date)->where('work_location_id', '=', $data_user['findOra']->work_location_id)->first();
            if ($get_holiday) {
                $dates[] = array(
                    'date' => $date,
                    'worktime' => null,
                    'type' => 'holiday',
                    'detail' => $get_holiday->description
                );
            } else {
                $get_emp_worktime = EmployeeWorktime::where('employee_id', '=', $data_user['findEmp']->id)
                                                    ->where('valid_from', '<=', $date)
                                                    ->where('valid_to', '>=', $date)
                                                    ->first();
                if ($get_emp_worktime) {
                    // Buat instance Carbon dari tanggal tersebut
                    $carbonDate = Carbon::parse($date);

                    // Ambil hari dalam seminggu sebagai angka
                    $dayOfWeek = $carbonDate->dayOfWeek;

                    $get_worktime = Worktime::join('trx_worktime_details', 'ms_worktimes.id', '=', 'trx_worktime_details.worktime_id')
                                            ->where('ms_worktimes.id', '=', $get_emp_worktime->worktime_id)
                                            ->where('trx_worktime_details.day_of_week', '=', $dayOfWeek)
                                            ->first();
                    if ($get_worktime) {
                        $dates[] = array(
                            'date' => $date,
                            'worktime' => $get_worktime->time_in.' - '.$get_worktime->time_out,
                            'type' => $get_worktime->day_type,
                            'detail' => $get_worktime->worktime_name
                        );
                    } else {
                        $dates[] = array(
                            'date' => $date,
                            'worktime' => null,
                            'type' => 'off day',
                            'detail' => null
                        );
                    }
                    
                    
                } else {
                    $dates[] = array(
                        'date' => null,
                        'worktime' => null,
                        'type' => 'not maintenance',
                        'detail' => null
                    );
                }
            }
        }

        return response()->json(['status' => 200, 'values' => $dates, 'message' => 'Successfully processed!']);
    }
}
