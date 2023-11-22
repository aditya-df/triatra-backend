<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\PresenceBackdates;

class BackdateController extends BaseController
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
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filter'] ?? null;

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
                'model' => 'user',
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
                trx_presence_backdates
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_presence_backdates.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_presence_backdates.updated_by = codeupdate.id
            LEFT JOIN
                `main-db`.ms_employees AS empbackdate ON trx_presence_backdates.employee_id = empbackdate.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";

        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('ess')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_presence_backdates.*, codeCreate.sname AS user_create, codeupdate.sname AS user_update, empbackdate.nrp, empbackdate.full_name as employee_name
            FROM
                trx_presence_backdates
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_presence_backdates.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_presence_backdates.updated_by = codeupdate.id
            LEFT JOIN
                `main-db`.ms_employees AS empbackdate ON trx_presence_backdates.employee_id = empbackdate.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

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
        // Create a new presence code record
        $newData = new PresenceBackdates;
        $newData->employee_id = $requestData['employee_id'];
        $newData->date_start = $requestData['date_start'];
        $newData->date_end = $requestData['date_end'];
        $newData->status = true; 
        $newData->created_by = $userId;
        $newData->created_at = $currentDateTime;
        $newData->updated_at = $currentDateTime;

        DB::beginTransaction();

        try {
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
            $result = PresenceBackdates::where('id', $id)->first();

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
            $existingData = PresenceBackdates::findOrFail($requestData['id']);

            // Update the existing presence code record
            $existingData->employee_id = $requestData['employee_id'];
            $existingData->date_start = $requestData['date_start'];
            $existingData->date_end = $requestData['date_end'];
            $existingData->status = true; 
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
                $deleteBackdateRecord = PresenceBackdates::where('id', $id)->delete();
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

}
