<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\PresenceBackdate;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BackdatesController extends BaseController
{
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
                        break;
                    case '!=':
                        $operatorValue = '!=';
                        break;
                    case '>':
                        $operatorValue = '>';
                        break;
                    case '<':
                        $operatorValue = '<';
                        break;
                    case '>=':
                        $operatorValue = '>=';
                        break;
                    case '<=':
                        $operatorValue = '<=';
                        break;
                    case 'contains':
                        $operatorValue = 'LIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname LIKE '%$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname LIKE '%$value%'";
                        } elseif ($field == 'nrp') {
                            $condition = "empbackdate.nrp LIKE '%$value%'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empbackdate.full_name LIKE '%$value%'";
                        } else { 
                            $condition = "trx_presence_backdates.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '$value%'";
                        } elseif ($field == 'nrp') {
                            $condition = "empbackdate.nrp ILIKE '$value%'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empbackdate.full_name ILIKE '$value%'";
                        } else {
                            $condition = "trx_presence_backdates.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '%$value'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '%$value'";
                        } elseif ($field == 'nrp') {
                            $condition = "empbackdate.nrp ILIKE '%$value'";
                        } elseif ($field == 'employee_name') {
                            $condition = "empbackdate.full_name ILIKE '%$value'";
                        } else {
                            $condition = "trx_presence_backdates.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NULL";
                        } elseif ($field == 'nrp') {
                            $condition = "empbackdate.nrp IS NULL";
                        } elseif ($field == 'employee_name') {
                            $condition = "empbackdate.full_name IS NULL";
                        } else {
                            $condition = "trx_presence_backdates.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NOT NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NOT NULL";
                        } elseif ($field == 'nrp') {
                            $condition = "empbackdate.nrp IS NOT NULL";
                        } elseif ($field == 'employee_name') {
                            $condition = "empbackdate.full_name  NOT NULL";
                        } else {
                            $condition = "trx_presence_backdates.$field IS NOT NULL";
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
                        return "empbackdate.nrp $operatorValue '$value'";
                    } elseif ($field == 'employee_name') {
                        return "empbackdate.full_name $operatorValue '$value'";
                    } else {
                        return "trx_presence_backdates.$field $operatorValue '$value'";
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
            $specialWhere = " `main-db`.empora.work_location_id = " . $findOra->work_location_id;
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
                trx_presence_backdates
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_presence_backdates.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_presence_backdates.updated_by = codeupdate.id
            LEFT JOIN
                `main-db`.ms_employees AS empbackdate ON trx_presence_backdates.employee_id = empbackdate.id
            LEFT JOIN
                `main-db`.trx_organization_assignments AS empora ON trx_presence_backdates.ora_id = empora.id";
        
        if ($whereCondition || $specialWhere) {
            $countQuery .= " WHERE ";
            $conditions = [];
            if ($whereCondition) {
                $conditions[] = $whereCondition;
            }
            if ($specialWhere) {
                $conditions[] = $specialWhere;
            }
            $countQuery .= implode(" AND ", $conditions);
        }
        
        $countQuery .= ";";    
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('ess')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
        SELECT
            trx_presence_backdates.*, 
            codeCreate.sname AS user_create, 
            codeupdate.sname AS user_update, 
            empbackdate.nrp, 
            empbackdate.full_name as employee_name
        FROM
            trx_presence_backdates
        LEFT JOIN
            `main-db`.ms_users AS codeCreate ON trx_presence_backdates.created_by = codeCreate.id
        LEFT JOIN
            `main-db`.ms_users AS codeupdate ON trx_presence_backdates.updated_by = codeupdate.id
        LEFT JOIN
            `main-db`.ms_employees AS empbackdate ON trx_presence_backdates.employee_id = empbackdate.id
        LEFT JOIN
            `main-db`.trx_organization_assignments AS empora ON trx_presence_backdates.ora_id = empora.id";
    
        if ($whereCondition || $specialWhere) {
            $dataQuery .= " WHERE ";
            $conditions = [];
            if ($whereCondition) {
                $conditions[] = $whereCondition;
            }
            if ($specialWhere) {
                $conditions[] = $specialWhere;
            }
            $dataQuery .= implode(" AND ", $conditions);
        }
        
        $dataQuery .= " ORDER BY $sortCol $sortVal LIMIT $pageSize OFFSET $offset;";    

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

    public function createBackdate(Request $request)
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

                DB::beginTransaction();
                
                $newData = new PresenceBackdate;
                $newData->employee_id = $findEmp->employee_id;
                $newData->date_start = $requestData['date_start'];
                $newData->date_end = $requestData['date_end'];
                $newData->status = true; 
                $newData->ora_id = $ora_id; 
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();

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
            $result = PresenceBackdate::select('trx_presence_backdates.*', 'backora.id as ora_id', 'ewtemp.nrp', 'ewtemp.full_name', 'ewtposition.sname as position_name')
                ->where('trx_presence_backdates.id', $id)
                ->leftJoin('main-db.trx_organization_assignments as backora', 'trx_presence_backdates.ora_id', '=', 'backora.id')
                ->leftJoin('main-db.ms_positions as ewtposition', 'backora.position_id', '=', 'ewtposition.id')
                ->leftJoin('main-db.ms_employees as ewtemp', 'backora.employee_id', '=', 'ewtemp.id')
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

    public function updateBackdate(Request $request)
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

            $existingData = PresenceBackdate::findOrFail($requestData['id']);

            // Update the existing presence code record
            $existingData->employee_id = $findEmp->employee_id;
            $existingData->date_start = $requestData['date_start'];
            $existingData->date_end = $requestData['date_end'];
            $existingData->status = true; 
            $existingData->ora_id = $requestData['ora_id']; 
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;

            $existingData->save();

            DB::commit();
            return response()->json(['status' => 200, 'values' => 'Success update data!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function deleteBackdate(Request $request, $id)
    {
        try {
            // If the code is not in use, proceed with deletion
            DB::beginTransaction();

            try {
                $deleteBackdateRecord = PresenceBackdate::where('id', $id)->delete();
                DB::commit();

                if ($deleteBackdateRecord > 0) {
                    return response()->json(['status' => 200, 'values' => 'Backdate Permission deleted successfully']);
                } else {
                    return response()->json(['status' => 200, 'values' => 'Backdate Permission not found']);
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
            ['ORA ID', 'Employee ID', 'Start Date', 'End Date'],
            ['1', '1', '01/31/2023', '12/31/2023'],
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

        // Create another worksheet for explanation
        $worksheetX = $workbook->createSheet();
        $worksheetX->setTitle('Explanation');
        $worksheetX->fromArray([
            ['ORA ID', 'pilih employee id dari sheet Employee List'],
            ['Employee ID', 'pilih employee id dari sheet Employee List'],
            ['Start Date', 'isikan tanggal mulai dengan format mm/dd/yyyy'],
            ['End Date', 'isikan tanggal berakhir dengan format mm/dd/yyyy'],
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

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=Backdate Permit Template.xlsx');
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
                    $select .= 'empbackdate.full_name as employee_name';
                } else if ($fieldValue === 'nrp') {
                    $select .= 'empbackdate.nrp';
                } else {
                    $select .= 'trx_presence_backdates.' . $fieldValue;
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
                    trx_presence_backdates
                LEFT JOIN
                    `main-db`.ms_users AS codeCreate ON trx_presence_backdates.created_by = codeCreate.id
                LEFT JOIN
                    `main-db`.ms_users AS codeupdate ON trx_presence_backdates.updated_by = codeupdate.id
                LEFT JOIN
                    `main-db`.ms_employees AS empbackdate ON trx_presence_backdates.employee_id = empbackdate.id
                LEFT JOIN
                    `main-db`.trx_organization_assignments AS empora ON trx_presence_backdates.ora_id = empora.id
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
            header('Content-Disposition: attachment; filename=BackdatesData.xlsx');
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
            $errMsg = '';

            $mainConnection = DB::connection('ess');
            $currentDateTime = date('Y-m-d H:i:s');
            $currentDate = date('Y-m-d');

            foreach (array_slice($values, 1) as $row) {
                try {
                    // check employee
                    $checkEmployee = PresenceBackdate::where([
                        'ora_id' => $row[0],
                        'status' => true
                    ])->get();
                    
                    if ($checkEmployee->count() > 0) {
                        // Update status to false for all retrieved records
                        foreach ($checkEmployee as $employee) {
                            $employee->status = false;
                            $employee->updated_by = $userId;
                            $employee->updated_at = $currentDateTime; 
                            $employee->save();
                        }
                    }

                    // Excel's date starts from January 1, 1900
                    $excelDateBase1 = Carbon::createFromDate(1900, 1, 1);
                    $dateValueStart = $row[2]; // Example Excel serial number for '11/30/2023'
                    // Create a new Carbon instance by adding the number of days to the base date
                    $importedDateStart = $excelDateBase1->addDays($dateValueStart - 2);
                    $formattedDateStart = $importedDateStart->format('Y-m-d'); 

                    // Excel's date starts from January 1, 1900
                    $excelDateBase2 = Carbon::createFromDate(1900, 1, 1);
                    $dateValueEnd = $row[3]; // Example Excel serial number for '11/30/2023'
                    // Create a new Carbon instance by adding the number of days to the base date
                    $importedDateEnd = $excelDateBase2->addDays($dateValueEnd - 2);
                    $formattedDateEnd = $importedDateEnd->format('Y-m-d'); 

                    // Create a new presence code record
                    $newData = new PresenceBackdate;
                    $newData->employee_id = $row[1];
                    $newData->date_start = $formattedDateStart;
                    $newData->date_end = $formattedDateEnd;
                    $newData->status = true; 
                    $newData->ora_id = $row[0];
                    $newData->created_by = $userId;
                    $newData->created_at = $currentDateTime;
                    $newData->updated_at = $currentDateTime; 
                    $newData->save();

                    $successCount++;
                } catch (\Exception $err) {
                    $errorCount++;
                    $errMsg = $err->getMessage();
                    // Handle the error, log, or take appropriate action
                    // You can use $err->getMessage() to get the error message
                }
            }

            // Delete the uploaded file
            unlink($filePath);

            if ($errorCount === 0) {
                return response()->json(['status' => 200, 'values' => "{$successCount} Backdate Permit created successfully."]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} Bacdate permit created. {$errorCount} users failed.", 'msg' => $errMsg]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }

}
