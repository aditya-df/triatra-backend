<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');
use App\Http\Controllers\GlobalController;

use App\Models\User;
use App\Models\UserToken;
use App\Http\Models\CustomerStorage;
use App\Http\Models\Customer;
use App\Http\Models\WorkLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CustomerStoragesController extends Controller
{
    protected $globalController;

    protected $emojiPattern = '/[\x{1F600}-\x{1F64F}|\x{1F300}-\x{1F5FF}|\x{1F680}-\x{1F6FF}|\x{1F700}-\x{1F77F}|\x{2600}-\x{26FF}|\x{2700}-\x{27BF}]/u';

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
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
                        $operatorValue = '<>';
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
                        if ($field == 'code') {
                            $condition = "customers.sname LIKE '%$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value%'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'code') {
                            $condition = "customers.code LIKE '$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '$value%'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'code') {
                            $condition = "customers.code LIKE '%$value'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'code') {
                            $condition = "customers.code IS NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NULL";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'code') {
                            $condition = "customers.code IS NOT NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NOT NULL";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'code') {
                        return "customers.code $operatorValue '$value'";
                    } elseif ($field == 'sname') {
                        return "work_locations.sname $operatorValue '$value'";
                    } elseif ($field == 'storage_location') {
                        return "ms_customer_storages.storage_location $operatorValue '$value'";
                    } else {
                        return "ms_customer_storages.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $filters = $parameter['filters'] ?? null;

                $specialWhere = null;

                $offset = ($page - 1) * $perPage;

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'created_by' => null,
                    'updated_at' => null,
                    'updated_by' => null,
                    'customer_id' => null,
                    'work_locations_id' => null,
                    'storage_location' => null,
                    'code' => null,
                    'company_name' => null,
                    'sname' => null,
                    'description' => null
                ];

                $related = [
                    [
                        'model' => 'customers',
                        'fields' => ['code', 'company_name'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname', 'description'],
                    ],
                    // Add more related models and fields as needed
                ];

                // Default sorting
                $sortBy = $parameter['sortBy'] ?? 'id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                // Validate sortOrder
                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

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
                        ms_customer_storages
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON ms_customer_storages.customer_id = customers.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_customer_storages.work_locations_id = work_locations.id";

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
                $totalCount = DB::connection('vhs')->select($countQuery)[0]->total;

                // Build the custom SQL query for data retrieval
                $dataQuery = "
                    SELECT
                        ms_customer_storages.*, 
                        customers.code AS code,
                        customers.company_name AS company_name,
                        work_locations.sname,
                        work_locations.description
                    FROM
                        ms_customer_storages
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON ms_customer_storages.customer_id = customers.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_customer_storages.work_locations_id = work_locations.id";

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

                $dataQuery .= " ORDER BY $sortBy $sortOrder LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('vhs')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
                    'totalRecord' => $totalCount,
                ];

                if (count($data) > 0) {
                    $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
                } else {
                    $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function getCustomerByCode(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $code = strtolower($parameter["code"]);
                $data = Customer::whereRaw('code LIKE ?', ["%$code%"])->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No customer found!';
                    return response()->json(['data' => $data], 200);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function getSiteByName(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $name = strtolower($parameter["name"]);
                $data = WorkLocation::whereRaw('LOWER(sname) LIKE ?', ["%$name%"])
                    ->select("id", "code", "sname", "description")
                    ->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No site found!';
                    return response()->json(['data' => $data], 200);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function create(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $customerId = $parameter["customerId"];
                $workLocationId = $parameter["workLocationId"];
                $storageLocation = $parameter["storageLocation"];

                if (preg_match($this->emojiPattern, $storageLocation)) {
                    $data['result'] = NULL;
                    $data['message'] = 'Storage location must not contain emoticons';
                    return response()->json(['data' => $data], 400);
                }

                $customer = Customer::where("id", $customerId)->first();

                if (!$customer) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $data = CustomerStorage::create([
                    "created_by" => $userId,
                    "updated_by" => $userId,
                    "customer_id" => $customerId,
                    "work_locations_id" => $workLocationId,
                    "storage_location" => $storageLocation
                ]);

                if (!isset($data)) {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed to create new data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success creating new data!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function update(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $customerId = $parameter["customerId"];
                $workLocationId = $parameter["workLocationId"];
                $storageLocation = $parameter["storageLocation"];

                $query = CustomerStorage::where("id", $id);

                $customerStorage = $query->first();

                if (!$customerStorage) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer Storage not found!';
                    return response()->json(['data' => $data], 200);
                }

                $customer = Customer::where("id", $customerId)->first();

                if (!$customer) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->update([
                    "updated_by" => $userId,
                    "customer_id" => $customerId,
                    "work_locations_id" => $workLocationId,
                    "storage_location" => $storageLocation
                ]);

                if (!isset($result)) {
                    $data['result'] = NULL;
                    $data['message'] = 'failed to update data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success updating data!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function delete(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $query = CustomerStorage::where("id", $id);

                $customerStorage = $query->first();

                if (!$customerStorage) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer Storage not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->delete();

                if (!$result) {
                    $data['result'] = NULL;
                    $data['message'] = 'failed to delete data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success deleting data!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function downloadTemplate(Request $request)
    {
        // Create a new Spreadsheet instance
        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();
        
        // Add data to the worksheet
        $worksheet->fromArray([
            ['Customer Id', 'Work Location Id', 'Storage Location'],
            ['1', '1', 'TEST'],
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
            ['Customer Id', 'Isikan dengan id customer'],
            ['Work Location Id', 'Isikan dengan id work location'],
            ['Storage Location', 'Isikan dengan storage location'],
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=Customer Storage Template.xlsx');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
        return response()->json(['status' => 200, 'values' => 'Excel file generated successfully']);
    }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $ids = $request->input('ids');
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ??'asc';
            $filters = $pagination['filters'] ?? null;
    
            $specialWhere = null;

            if (!empty($ids)) {
                $specialWhere = "ms_customer_storages.id IN (" . implode(',', array_map('intval', $ids)) . ")";
            }

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');
            // print_r($fieldValues);
            // return response()->json(['status' => 200, 'values' => $fieldValues]);
            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'code') {
                    $select .= 'customers.code as code';
                } else if ($fieldValue === 'company_name') {
                    $select .= 'customers.company_name as company_name';
                } else if ($fieldValue === 'sname') {
                    $select .= 'work_locations.sname as sname';
                } else if ($fieldValue === 'description') {
                    $select .= 'work_locations.description as description';
                } else {
                    $select .= 'ms_customer_storages.' . $fieldValue;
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
                        ms_customer_storages
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON ms_customer_storages.customer_id = customers.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_customer_storages.work_locations_id = work_locations.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition . ($specialWhere ? " AND " . $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . "
                ORDER BY
                    $sortCol $sortVal
            ";
            // print_r($dataQuery); exit();

            // Execute your query
            $BackdatesData = DB::connection('vhs')->select($dataQuery);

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
            header('Content-Disposition: attachment; filename=Customer Storages Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => "Failed to generate Excel file: " . $error->getMessage()]);
        }
    }

    public function uploadFile(Request $request)
    {
        try {
            $bearerToken = $request->bearerToken();
            $auth = (object) $this->globalController->auth($bearerToken);
            $userId = $auth->userId;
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

            $mainConnection = DB::connection('vhs');
            $currentDateTime = date('Y-m-d H:i:s');
            $currentDate = date('Y-m-d');

            foreach (array_slice($values, 1) as $row) {
                try {
                    // Create a new presence code record
                    $newData = new CustomerStorage;
                    $newData->customer_id = $row[0];
                    $newData->work_locations_id = $row[1];
                    $newData->storage_location = $row[2];
                    $newData->created_by = $userId;
                    $newData->updated_by = $userId;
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
                return response()->json(['status' => 200, 'values' => "{$successCount} Customer Storages created successfully."]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} Customer Storages created. {$errorCount} users failed.", 'msg' => $errMsg]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }
}

?>