<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');

use App\Http\Controllers\GlobalController;

use App\Http\Models\GrossProfitMargins;
use App\Http\Models\TransactionTypes;
use App\Http\Models\WorkLocation;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class GrossProfitStandardPricesController extends Controller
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
                        if ($field == 'description') {
                            $condition = "transaction_types.description LIKE '%$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'description') {
                            $condition = "transaction_types.description LIKE '$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'description') {
                            $condition = "transaction_types.description LIKE '%$value'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'description') {
                            $condition = "transaction_types.description IS NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'description') {
                            $condition = "transaction_types.description IS NOT NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'description') {
                        return "transaction_types.description $operatorValue '$value'";
                    } elseif ($field == 'sname') {
                        return "work_locations.sname $operatorValue '$value'";
                    } else {
                        return "ms_gp_margins.$field $operatorValue '$value'";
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
                    'work_location_id' => null,
                    'transaction_type_id' => null,
                    'gp_margin_standard_price' => null,
                    'valid_from' => null,
                    'valid_to' => null,
                    'status' => null
                ];

                $related = [
                    [
                        'model' => 'transaction_types',
                        'fields' => ['description'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname'],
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
                    $whereCondition = $this->buildCustomWhereClause($filterObj, $related);
                }

                // Build the custom SQL query for count
                $countQuery = "
                    SELECT
                        COUNT(*) AS total
                    FROM
                        ms_gp_margins
                    LEFT JOIN
                        ms_transaction_types AS transaction_types ON ms_gp_margins.transaction_type_id = transaction_types.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_gp_margins.work_location_id = work_locations.id";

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
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                // Build the custom SQL query for data retrieval
                $dataQuery = "
                    SELECT
                        ms_gp_margins.*,
                        transaction_types.description,
                        work_locations.sname
                    FROM
                        ms_gp_margins
                    LEFT JOIN
                        ms_transaction_types AS transaction_types ON ms_gp_margins.transaction_type_id = transaction_types.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_gp_margins.work_location_id = work_locations.id";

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

                $data = DB::connection('crm')->select($dataQuery);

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

    public function getTransactionTypes(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $description = $parameter["description"] ? strtolower($parameter["description"]) : null;
                $query = TransactionTypes::query();

                if ($description) {
                    $query->whereRaw('description LIKE ?', ["%$description%"]);
                }

                $data = $query->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No transaction type found!';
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
                $name = $parameter["name"] ? strtolower($parameter["name"]) : null;
                $query = WorkLocation::query();

                if ($name) {
                    $query->whereRaw('LOWER(sname) LIKE ?', ["%$name%"])
                        ->select("id", "code", "sname", "description");
                }

                $data = $query->get();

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
                $transactionTypeId = $parameter["transactionTypeId"];
                $workLocationId = $parameter["workLocationId"];
                $gpMarginStandardPrice = $parameter["gpMarginStandardPrice"];
                $validFrom = $parameter["validFrom"];
                $validTo = $parameter["validTo"];
                $status = $parameter["status"];

                if (!is_numeric($gpMarginStandardPrice) || intval($gpMarginStandardPrice) != $gpMarginStandardPrice || $gpMarginStandardPrice <= 0) {
                    $data['message'] = 'gpMarginStandardPrice must be a positive integer';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $transactionType = TransactionTypes::where("id", $transactionTypeId)->first();

                if (!$transactionType) {
                    $data['result'] = NULL;
                    $data['message'] = 'Transaction Type not found!';
                    return response()->json(['data' => $data], 200);
                }

                $data = GrossProfitMargins::create([
                    "created_by" => $userId,
                    "updated_by" => $userId,
                    "work_location_id" => $workLocationId,
                    "transaction_type_id" => $transactionTypeId,
                    "gp_margin_standard_price" => $gpMarginStandardPrice,
                    "valid_from" => $validFrom,
                    "valid_to" => $validTo,
                    "status" => $status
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
                $transactionTypeId = $parameter["transactionTypeId"];
                $workLocationId = $parameter["workLocationId"];
                $gpMarginStandardPrice = $parameter["gpMarginStandardPrice"];
                $validFrom = $parameter["validFrom"];
                $validTo = $parameter["validTo"];
                $status = $parameter["status"];

                $query = GrossProfitMargins::where("id", $id);

                $gpMargin = $query->first();

                if (!$gpMargin) {
                    $data['result'] = NULL;
                    $data['message'] = 'GP Margin not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $transactionType = TransactionTypes::where("id", $transactionTypeId)->first();

                if (!$transactionType) {
                    $data['result'] = NULL;
                    $data['message'] = 'Transaction Type not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->update([
                    "updated_by" => $userId,
                    "work_location_id" => $workLocationId,
                    "transaction_type_id" => $transactionTypeId,
                    "gp_margin_standard_price" => $gpMarginStandardPrice,
                    "valid_from" => $validFrom,
                    "valid_to" => $validTo,
                    "status" => $status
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
                $query = GrossProfitMargins::where("id", $id);

                $gpMargin = $query->first();

                if (!$gpMargin) {
                    $data['result'] = NULL;
                    $data['message'] = 'GP Margin not found!';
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
            ['Transaction Type Id', 'Work Location Id', 'GP Margin Standard Price', 'Valid From', 'Valid To', 'Status'],
            ['1', '1', 18, '2024-10-01', '2024-10-31', 'Active'],
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:F1')->applyFromArray($headerStyle);

        // Set format for 'Valid From' and 'Valid To' columns to text
        $worksheet->getStyle('D2:D100')->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
        $worksheet->getStyle('E2:E100')->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);

        // Create another worksheet for explanation
        $worksheetX = $workbook->createSheet();
        $worksheetX->setTitle('Explanation');
        $worksheetX->fromArray([
            ['Transaction Type Id', 'Isikan dengan id transaction type'],
            ['Work Location Id', 'Isikan dengan id work location'],
            ['GP Margin Standard Price', 'Isikan dengan gp margin standard price'],
            ['Valid From', 'Isikan dengan valid from'],
            ['Valid To', 'Isikan dengan valid to'],
            ['Status', 'Isikan dengan status'],
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=GP Margin Template.xlsx');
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
            $sortVal = $pagination['sortVal'] ?? 'asc';
            $filters = $pagination['filters'] ?? null;

            $specialWhere = null;

            if (!empty($ids)) {
                $specialWhere = "ms_gp_margins.id IN (" . implode(',', array_map('intval', $ids)) . ")";
            }

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');

            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'description') {
                    $select .= 'transaction_types.description as description';
                } else if ($fieldValue === 'sname') {
                    $select .= 'work_locations.sname as sname';
                } else {
                    $select .= 'ms_gp_margins.' . $fieldValue;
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
                        ms_gp_margins
                    LEFT JOIN
                        ms_transaction_types AS transaction_types ON ms_gp_margins.transaction_type_id = transaction_types.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_gp_margins.work_location_id = work_locations.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition . ($specialWhere ? " AND " . $specialWhere : '') : ($specialWhere ? 'WHERE ' . $specialWhere : '')) . "
                ORDER BY
                    $sortCol $sortVal
            ";

            // Execute your query
            $BackdatesData = DB::connection('crm')->select($dataQuery);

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
            header('Content-Disposition: attachment; filename=GP Margins Data.xlsx');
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
            $filePath = $request->file('file')->getRealPath();

            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $values = [];

            foreach ($worksheet->getRowIterator() as $row) {
                $rowValues = [];

                foreach ($row->getCellIterator() as $cell) {
                    // Use getFormattedValue() for better compatibility
                    $rowValues[] = $cell->getFormattedValue();
                }

                // Periksa apakah semua nilai dalam baris kosong
                if (empty(array_filter($rowValues))) {
                    break;
                }

                $values[] = $rowValues;
            }

            $successCount = 0;
            $errorCount = 0;
            $errMsg = '';

            $currentDateTime = date('Y-m-d H:i:s');

            foreach (array_slice($values, 1) as $row) {
                try {
                    $newData = new GrossProfitMargin();
                    $newData->transaction_type_id = $row[0];
                    $newData->work_location_id = $row[1];
                    $newData->gp_margin_standard_price = $row[2];
                    $newData->valid_from = $row[3];
                    $newData->valid_to = $row[4];
                    $newData->status = $row[5];
                    $newData->created_at = $currentDateTime;
                    $newData->updated_at = $currentDateTime;
                    $newData->created_by = $userId;
                    $newData->updated_by = $userId;
                    $newData->save();

                    $successCount++;
                } catch (\Exception $err) {
                    $errorCount++;
                    $errMsg = $err->getMessage();
                }
            }

            // Delete the uploaded file
            unlink($filePath);

            if ($errorCount === 0) {
                return response()->json(['status' => 200, 'values' => "{$successCount} GP Margins created successfully."]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} GP Margins created. {$errorCount} data failed.", 'msg' => $errMsg]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }
}