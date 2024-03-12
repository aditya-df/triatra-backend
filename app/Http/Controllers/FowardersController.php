<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\Fowarder;
use App\Http\Models\FowarderSerivice;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class FowardersController extends BaseController
{
    public function index(){    
        return "Welcome to API 2 Delivery Stage TRIATRA by SandiSinbi";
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
                            $condition = "fowarderCreate.sname LIKE '%$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "fowarderUpdate.sname LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "fowarderCreate.sname ILIKE '$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "fowarderUpdate.sname ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "fowarderCreate.sname ILIKE '%$value'";
                        } elseif ($field == 'user_update') {
                            $condition = "fowarderUpdate.sname ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "fowarderCreate.sname IS NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "fowarderUpdate.sname IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "fowarderCreate.sname IS NOT NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "fowarderUpdate.sname IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'user_create') {
                        return "fowarderCreate.sname $operatorValue '$value'";
                    } elseif ($field == 'user_update') {
                        return "fowarderUpdate.sname $operatorValue '$value'";
                    } else {
                        return "ms_forwarders.$field $operatorValue '$value'";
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

        $specialWhere = null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'stage_name' => null,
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
                ms_forwarders
            LEFT JOIN
                `main-db`.ms_users AS fowarderCreate ON ms_forwarders.created_by = fowarderCreate.id
            LEFT JOIN
                `main-db`.ms_users AS fowarderUpdate ON ms_forwarders.updated_by = fowarderUpdate.id";
        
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
        $totalCount = DB::connection('vip')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
        SELECT
            ms_forwarders.*, 
            fowarderCreate.sname AS user_create, 
            fowarderUpdate.sname AS user_update
        FROM
            ms_forwarders
        LEFT JOIN
            `main-db`.ms_users AS fowarderCreate ON ms_forwarders.created_by = fowarderCreate.id
        LEFT JOIN
            `main-db`.ms_users AS fowarderUpdate ON ms_forwarders.updated_by = fowarderUpdate.id";
    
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

        $data = DB::connection('vip')->select($dataQuery);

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

    public function createNew(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('vip');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            // Create a new presence code record
            DB::beginTransaction();
            
            $newData = new Fowarder;
            $newData->forwarder_name = $requestData['forwarder_name'];
            $newData->address = $requestData['address'];
            $newData->contact_person_name = $requestData['contact_person_name'];
            $newData->contact_person_no = $requestData['contact_person_no'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();

            foreach ($requestData['detail'] as $each) {
                $newDetail = new FowarderSerivice;
                $newDetail->forwarder_id = $newData->id;
                $newDetail->service_name = $each['service_name'];
                $newDetail->from_city = $each['from_city'];
                $newDetail->to_city = $each['to_city'];
                $newDetail->uom_weight = $each['uom_weight'];
                $newDetail->rate_per_uom_weight = $each['rate_per_uom_weight'];
                $newDetail->uom_volume = $each['uom_volume'];
                $newDetail->rate_per_uom_volume = $each['rate_per_uom_volume'];
                $newDetail->eta_in_days = $each['eta_in_days'];
                $newDetail->max_capacity_kg = $each['max_capacity_kg'];
                $newDetail->created_by = $userId;
                $newDetail->created_at = $currentDateTime;
                $newDetail->updated_at = $currentDateTime;
                $newDetail->save();
            }

            DB::commit();
            return response()->json(['status' => 200, 'values' => 'Success add New Fowarder Data.']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function findOne(Request $request, $id)
    {
        try {
            $result = Fowarder::where('id', $id)->first();
            $resultDetail = FowarderSerivice::where('forwarder_id', $id)->get();

            if ($result) {
                return response()->json(['status' => 200, 'values' => ['forwarder' => $result, 'service' => $resultDetail]]);
            } else {
                return response()->json(['status' => 404, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function updateData(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('vip');
        $currentDateTime = date('Y-m-d H:i:s');

        DB::beginTransaction();

        // try {
            $existingData = Fowarder::findOrFail($requestData['id']);
            $existingData->forwarder_name = $requestData['forwarder_name'];
            $existingData->address = $requestData['address'];
            $existingData->contact_person_name = $requestData['contact_person_name'];
            $existingData->contact_person_no = $requestData['contact_person_no'];
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;

            $existingData->save();

            foreach ($requestData['detail'] as $each) {
                if (isset($each['id'])) {
                    if (isset($each['delete']) && $each['delete']) {
                        $deleteData = FowarderSerivice::where('id', $each['id'])->delete();
                    } else {
                        $existingService = FowarderSerivice::findOrFail($each['id']);
                        $existingService->service_name = $each['service_name'];
                        $existingService->from_city = $each['from_city'];
                        $existingService->to_city = $each['to_city'];
                        $existingService->uom_weight = $each['uom_weight'];
                        $existingService->rate_per_uom_weight = $each['rate_per_uom_weight'];
                        $existingService->uom_volume = $each['uom_volume'];
                        $existingService->rate_per_uom_volume = $each['rate_per_uom_volume'];
                        $existingService->eta_in_days = $each['eta_in_days'];
                        $existingService->max_capacity_kg = $each['max_capacity_kg'];
                        $existingService->updated_by = $userId;
                        $existingService->updated_at = $currentDateTime;
                        $existingService->save();
                    }
                } else {
                    $newDetail = new FowarderSerivice;
                    $newDetail->forwarder_id = $requestData['id'];
                    $newDetail->service_name = $each['service_name'];
                    $newDetail->from_city = $each['from_city'];
                    $newDetail->to_city = $each['to_city'];
                    $newDetail->uom_weight = $each['uom_weight'];
                    $newDetail->rate_per_uom_weight = $each['rate_per_uom_weight'];
                    $newDetail->uom_volume = $each['uom_volume'];
                    $newDetail->rate_per_uom_volume = $each['rate_per_uom_volume'];
                    $newDetail->eta_in_days = $each['eta_in_days'];
                    $newDetail->max_capacity_kg = $each['max_capacity_kg'];
                    $newDetail->created_by = $userId;
                    $newDetail->created_at = $currentDateTime;
                    $newDetail->updated_at = $currentDateTime;
                    $newDetail->save();
                }
            }

            DB::commit();
            return response()->json(['status' => 200, 'values' => 'Success update data!']);
        // } catch (\Exception $e) {
        //     DB::rollback();
        //     return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        // }
    }

    public function deleteData(Request $request, $id)
    {
        try {
            // If the code is not in use, proceed with deletion
            DB::beginTransaction();

            try {
                $deleteRecord = Fowarder::where('id', $id)->delete();
                DB::commit();

                if ($deleteRecord > 0) {
                    return response()->json(['status' => 200, 'values' => 'Data successfully Delete!']);
                } else {
                    return response()->json(['status' => 200, 'values' => 'Data not found']);
                }
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['message' => 'Failed to delete code: ' . $e->getMessage()], 500);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    // public function downloadTemplate(Request $request)
    // {
    //     // Create a new Spreadsheet instance
    //     $workbook = new Spreadsheet();
    //     $worksheet = $workbook->getActiveSheet();
        
    //     // Add data to the worksheet
    //     $worksheet->fromArray([
    //         ['Stage Name'],
    //         ['Sending'],
    //     ]);

    //     // Apply styles to the first row (header row)
    //     $headerStyle = [
    //         'font' => ['bold' => true],
    //         'fill' => [
    //             'fillType' => 'solid',
    //             'startColor' => ['argb' => '87CEEB'], // Sky background color
    //         ],
    //     ];
    //     $worksheet->getStyle('A1:D1')->applyFromArray($headerStyle);

    //     // Create another worksheet for explanation
    //     $worksheetX = $workbook->createSheet();
    //     $worksheetX->setTitle('Explanation');
    //     $worksheetX->fromArray([
    //         ['Stage Name', 'Isikan dengan nama stage untuk proses Delivery'],
    //     ]);

    //     try {
    //         $writer = new Xlsx($workbook);

    //         // Set headers to force download the Excel file
    //         header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    //         header('Content-Disposition: attachment;filename=Delivery Stage Template.xlsx');
    //         header('Cache-Control: max-age=0');

    //         $writer->save('php://output');
    //         exit;
    //     } catch (Exception $e) {
    //         return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
    //     }
    //     return response()->json(['status' => 200, 'values' => 'Excel file generated successfully']);
    // }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ??'asc';
            $filters = $pagination['filters'] ?? null;
    
            $specialWhere = null;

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
                    $select .= 'fowarderCreate.sname as user_create';
                } else if ($fieldValue === 'user_update') {
                    $select .= 'fowarderUpdate.sname as user_update';
                } else {
                    $select .= 'ms_forwarders.' . $fieldValue;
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
                    ms_forwarders
                LEFT JOIN
                    `main-db`.ms_users AS fowarderCreate ON ms_forwarders.created_by = fowarderCreate.id
                LEFT JOIN
                    `main-db`.ms_users AS fowarderUpdate ON ms_forwarders.updated_by = fowarderUpdate.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition . " AND " . ($specialWhere ? $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . "
                ORDER BY
                    $sortCol $sortVal
            ";

            // Execute your query
            $BackdatesData = DB::connection('vip')->select($dataQuery);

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
            header('Content-Disposition: attachment; filename=Fowarders Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }

    // public function uploadFile(Request $request)
    // {
    //     try {
    //         $userId = $request->attributes->get('userAuth');
    //         $date = date('Y-m-d H:i:s');
    //         $filePath = $request->file('file')->getRealPath();

    //         $spreadsheet = IOFactory::load($filePath);
    //         $worksheet = $spreadsheet->getActiveSheet();
    //         $values = [];

    //         foreach ($worksheet->getRowIterator() as $row) {
    //             $rowValues = [];
    //             foreach ($row->getCellIterator() as $cell) {
    //                 $rowValues[] = $cell->getValue();
    //             }
    //             $values[] = $rowValues;
    //         }

    //         $successCount = 0;
    //         $errorCount = 0;
    //         $errMsg = '';

    //         $mainConnection = DB::connection('vip');
    //         $currentDateTime = date('Y-m-d H:i:s');
    //         $currentDate = date('Y-m-d');

    //         foreach (array_slice($values, 1) as $row) {
    //             try {
    //                 // Create a new presence code record
    //                 $newData = new Fowarder;
    //                 $newData->stage_name = $row[1];
    //                 $newData->created_by = $userId;
    //                 $newData->created_at = $currentDateTime;
    //                 $newData->updated_at = $currentDateTime; 
    //                 $newData->save();

    //                 $successCount++;
    //             } catch (\Exception $err) {
    //                 $errorCount++;
    //                 $errMsg = $err->getMessage();
    //                 // Handle the error, log, or take appropriate action
    //                 // You can use $err->getMessage() to get the error message
    //             }
    //         }

    //         // Delete the uploaded file
    //         unlink($filePath);

    //         if ($errorCount === 0) {
    //             return response()->json(['status' => 200, 'values' => "{$successCount} Backdate Permit created successfully."]);
    //         } else {
    //             return response()->json(['status' => 500, 'values' => "{$successCount} Bacdate permit created. {$errorCount} users failed.", 'msg' => $errMsg]);
    //         }
    //     } catch (\Exception $error) {
    //         // Handle any errors that might occur during processing
    //         return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
    //     }
    // }
    
    public function get_fowarder_spb(Request $request) {
        $get_lists = Fowarder::get();
        
        $result = array();

        foreach ($get_lists as $list) {
            $result[] = ([
                'id' => $list->id,
                'forwarder_name' => $list->forwarder_name
            ]);
        }

        if(count($result) > 0){
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Successfully processed!']);
        } else {
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Data not found']);
        }
    }

    public function get_fowarder_service_spb(Request $request) {
        $get_lists = FowarderSerivice::get();
        
        $result = array();

        foreach ($get_lists as $list) {
            $result[] = ([
                'id' => $list->id,
                'forwarder_id' => $list->forwarder_id,
                'service_name' => $list->service_name,
                'uom_weight' => $list->uom_weight,
                'uom_volume' => $list->uom_volume
            ]);
        }

        if(count($result) > 0){
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Successfully processed!']);
        } else {
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Data not found']);
        }
    }

    public function get_uom_service_spb(Request $request, $id) {
        $list = FowarderSerivice::find($id);
        
        $result = array();

            $result[] = ([
                'id' => $list->id,
                'forwarder_id' => $list->forwarder_id,
                'service_name' => $list->service_name,
                'uom_weight' => $list->uom_weight,
                'uom_volume' => $list->uom_volume
            ]);

        if(count($result) > 0){
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Successfully processed!']);
        } else {
            return response()->json(['status' => 200, 'values' => $result, 'message' => 'Data not found']);
        }
    }
    
}
