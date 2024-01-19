<?php

namespace App\Http\Controllers\customerPortal;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\Warranty;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class WarrantiesController extends BaseController
{
    public function index(){    
        return "Welcome to API 2 Master Data Warranty TRIATRA by SandiSinbi";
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
                            $condition = "warrantyCreate.sname LIKE '%$value%'";
                        } else if ($field == 'user_update') {
                            $condition = "warrantyUpdate.sname LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "warrantyCreate.sname ILIKE '$value%'";
                        } else if ($field == 'user_update') {
                            $condition = "warrantyUpdate.sname ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "warrantyCreate.sname ILIKE '%$value'";
                        } else if ($field == 'user_update') {
                            $condition = "warrantyUpdate.sname ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "warrantyCreate.sname IS NULL";
                        } else if ($field == 'user_update') {
                            $condition = "warrantyUpdate.sname IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "warrantyCreate.sname IS NOT NULL";
                        } else if ($field == 'user_update') {
                            $condition = "warrantyUpdate.sname IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'user_create') {
                        return "warrantyCreate.sname $operatorValue '$value'";
                    } else if ($field == 'user_update') {
                        return "warrantyUpdate.sname $operatorValue '$value'";
                    } else {
                        return "ms_ut_sites.$field $operatorValue '$value'";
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

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'period_month' => null,
            'hour_meter' => null,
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
                ms_std_warranties
            LEFT JOIN
                `main-db`.ms_users AS warrantyCreate ON ms_std_warranties.created_by = warrantyCreate.id
            LEFT JOIN
                `main-db`.ms_users AS warrantyUpdate ON ms_std_warranties.updated_by = warrantyUpdate.id"
            . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
        SELECT
            ms_std_warranties.*, 
            warrantyCreate.sname AS user_create, 
            warrantyUpdate.sname AS user_update
        FROM
            ms_std_warranties
        LEFT JOIN
            `main-db`.ms_users AS warrantyCreate ON ms_std_warranties.created_by = warrantyCreate.id
        LEFT JOIN
            `main-db`.ms_users AS warrantyUpdate ON ms_std_warranties.updated_by = warrantyUpdate.id" 
            . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";  

        $data = DB::connection('core')->select($dataQuery);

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

    public function createWarranty(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            // Create a new presence code record
            DB::beginTransaction();
            
            $newData = new Warranty;
            $newData->period_month = $requestData['period_month'];
            $newData->hour_meter = $requestData['hour_meter'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();

            DB::commit();
            return response()->json(['status' => 200, 'values' => 'Success add Data.']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function findOne(Request $request, $id)
    {
        try {
            $result = Warranty::select('ms_std_warranties.*')
                ->where('ms_std_warranties.id', $id)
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

    public function updateWarranty(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core');
        $currentDateTime = date('Y-m-d H:i:s');

        DB::beginTransaction();

        try {

            $existingData = Warranty::findOrFail($requestData['id']);

            // Update the existing presence code record
            $existingData->period_month = $requestData['period_month'];
            $existingData->hour_meter = $requestData['hour_meter'];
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

    public function deleteWarranty(Request $request, $id)
    {
        try {
            // If the code is not in use, proceed with deletion
            DB::beginTransaction();

            try {
                $deleteWarranty = Warranty::where('id', $id)->delete();
                DB::commit();

                if ($deleteWarranty > 0) {
                    return response()->json(['status' => 200, 'values' => 'Warranty deleted successfully']);
                } else {
                    return response()->json(['status' => 200, 'values' => 'Warranty not found']);
                }
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['message' => 'Failed to delete Warranty: ' . $e->getMessage()], 500);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function downloadTemplate(Request $request)
    {
        // Create a new Spreadsheet instance
        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();
        
        // Add data to the worksheet
        $worksheet->fromArray([
            ['Period Month', 'Hour Meter'],
            ['2', '24'],
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:B1')->applyFromArray($headerStyle);

        // Create another worksheet for explanation
        $worksheetX = $workbook->createSheet();
        $worksheetX->setTitle('Explanation');
        $worksheetX->fromArray([
            ['Period Month', 'Periode bulan, isi hanya angka.'],
            ['Hour Meter', 'Isi hanya angka'],
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=Warranty Template.xlsx');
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
        // try {
            $userId = $request->attributes->get('userAuth');
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ??'asc';
            $filters = $pagination['filters'] ?? null;

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');
            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'user_create') {
                    $select .= 'warrantyCreate.sname as user_create';
                } else if ($fieldValue === 'user_update') {
                    $select .= 'warrantyUpdate.sname as user_update';
                } else {
                    $select .= 'ms_std_warranties.' . $fieldValue;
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
                ms_std_warranties
            LEFT JOIN
                `main-db`.ms_users AS warrantyCreate ON ms_std_warranties.created_by = warrantyCreate.id
            LEFT JOIN
                `main-db`.ms_users AS warrantyUpdate ON ms_std_warranties.updated_by = warrantyUpdate.id"
            . ($whereCondition ? ' WHERE ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            ;";

            // Execute your query
            $WarrantiesData = DB::connection('core')->select($dataQuery);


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
            foreach ($WarrantiesData as $data) {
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
            header('Content-Disposition: attachment; filename=Warranty Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        // } catch (\Exception $error) {
        //     // Handle any errors that might occur during export
        //     return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        // }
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

            $mainConnection = DB::connection('core');
            $currentDateTime = date('Y-m-d H:i:s');
            $currentDate = date('Y-m-d');

            foreach (array_slice($values, 1) as $row) {
                try {
                    // Create a new presence code record
                    $newData = new Warranty;
                    $newData->period_month = $row[0];
                    $newData->hour_meter = $row[1];
                    $newData->created_by = $userId;
                    $newData->created_at = $currentDateTime;
                    $newData->updated_at = $currentDateTime; 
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
                return response()->json(['status' => 200, 'values' => "{$successCount} Warranty created successfully."]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} Warranty created. {$errorCount} users failed.", 'msg' => $errMsg]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }

}
