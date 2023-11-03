<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\PresenceCode;

class PresenceCodesController extends BaseController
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
                        } else {
                            $condition = "trx_presence_codes.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '$value%'";
                        } else {
                            $condition = "trx_presence_codes.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname ILIKE '%$value'";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname ILIKE '%$value'";
                        } else {
                            $condition = "trx_presence_codes.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NULL";
                        } else {
                            $condition = "trx_presence_codes.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "codeCreate.sname IS NOT NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "codeupdate.sname IS NOT NULL";
                        } else {
                            $condition = "trx_presence_codes.$field IS NOT NULL";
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
                    } else {
                        return "trx_presence_codes.$field $operatorValue '$value'";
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
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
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
                trx_presence_codes
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_presence_codes.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_presence_codes.updated_by = codeupdate.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";

        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('ess')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_presence_codes.*, codeCreate.sname AS user_create, codeupdate.sname AS user_update
            FROM
                trx_presence_codes
            LEFT JOIN
                `main-db`.ms_users AS codeCreate ON trx_presence_codes.created_by = codeCreate.id
            LEFT JOIN
                `main-db`.ms_users AS codeupdate ON trx_presence_codes.updated_by = codeupdate.id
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

    public function createCode(Request $request)
    {
        $userId = $request->attributes->get('userAuth');

        // Generate a unique 6-digit code
        $code = random_int(100000, 999999);

        // Get the last record's ID
        $lastId = PresenceCode::max('id');

        $mainConnection = DB::connection('ess');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');
        // Create a new presence code record
        $newCode = new PresenceCode;
        $newCode->code = $code;
        $newCode->valid_from = $currentDate;
        $newCode->path_in = 'ess/check-in/' . $code;
        $newCode->path_out = 'ess/check-out/' . $code;
        $newCode->created_by = $userId;
        $newCode->created_at = $currentDateTime;

        DB::beginTransaction();

        try {
            $newCode->save();

            // Update the valid_until field of the last record
            if ($lastId) {
                PresenceCode::where('id', $lastId)->update(['valid_until' => $currentDate]);
            }

            DB::commit();
            return response()->json(['status' => 200, 'values' => $newCode]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function findOne(Request $request, $id)
    {
        try {
            $result = PresenceCode::where('id', $id)->first();

            if ($result) {
                return response()->json(['status' => 200, 'values' => $result]);
            } else {
                return response()->json(['status' => 404, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed: ' . $e->getMessage()], 500);
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function deleteCode(Request $request, $id)
    {
        try {
            $isused = PresenceCode::where('path_out', '=', null)->first();

            if ($isused) {
                return response()->json(['message' => 'Code is used now, cannot delete'], 400);
            }

            // If the code is not in use, proceed with deletion
            DB::beginTransaction();

            try {
                $deletedCodeCount = PresenceCode::where('id', $id)->delete();
                DB::commit();

                if ($deletedCodeCount > 0) {
                    return response()->json(['status' => 200, 'values' => 'Code deleted successfully']);
                } else {
                    return response()->json(['status' => 200, 'values' => 'Code not found']);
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
