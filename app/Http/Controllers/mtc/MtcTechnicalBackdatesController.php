<?php

namespace App\Http\Controllers\mtc;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Models\MtcTechnicalBackdate;
use Illuminate\Support\Str;
use App\Http\Controllers\GlobalController;
use App\Http\Middleware\VerifyTokenMiddleware;
use Ramsey\Uuid\Uuid;

class MtcTechnicalBackdatesController extends BaseController
{
    public $globalController;

    public function __construct(GlobalController $globalController) {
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
                            $condition = "trx_mtc_technical_bd_allowances.$field LIKE '%$value%'";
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
                            $condition = "trx_mtc_technical_bd_allowances.$field ILIKE '$value%'";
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
                            $condition = "trx_mtc_technical_bd_allowances.$field ILIKE '%$value'";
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
                            $condition = "trx_mtc_technical_bd_allowances.$field IS NULL";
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
                            $condition = "trx_mtc_technical_bd_allowances.$field IS NOT NULL";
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
                        return "trx_mtc_technical_bd_allowances.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function getAll(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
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
            'work_location_id' => null,
            'start_date' => null,
            'finish_date' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            '_token' => null,
            'status' => null,
        ];
    
        $related = [
            [
                'model' => 'users',
                'fields' => ['user_create', 'user_update'],
            ],
        ];
    
        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }
        // Build the custom SQL query for count
        $countQuery = "
            SELECT COUNT(*) AS total
            FROM trx_mtc_technical_bd_allowances
            LEFT JOIN `main-db`.ms_users AS codeCreate ON trx_mtc_technical_bd_allowances.created_by = codeCreate.id
            LEFT JOIN `main-db`.ms_users AS codeupdate ON trx_mtc_technical_bd_allowances.updated_by = codeupdate.id
        ";
    
        if ($whereCondition) {
            $countQuery .= " WHERE $whereCondition";
        }
    
        $totalCount = DB::connection('mtc')->select($countQuery)[0]->total;
    
        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT trx_mtc_technical_bd_allowances.*, 
                   codeCreate.sname AS user_create, 
                   codeupdate.sname AS user_update
            FROM trx_mtc_technical_bd_allowances
            LEFT JOIN `main-db`.ms_users AS codeCreate ON trx_mtc_technical_bd_allowances.created_by = codeCreate.id
            LEFT JOIN `main-db`.ms_users AS codeupdate ON trx_mtc_technical_bd_allowances.updated_by = codeupdate.id
        ";
    
        if ($whereCondition) {
            $dataQuery .= " WHERE $whereCondition";
        }
    
        $dataQuery .= " ORDER BY $sortCol $sortVal LIMIT $pageSize OFFSET $offset;";
    
        $data = DB::connection('mtc')->select($dataQuery);
    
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
    


    private function generateToken()
    {
        $uuid = Uuid::uuid4()->toString(); 
        $uuid = strtoupper(str_replace('-', '', $uuid)); 
    
       
        $shortUuid = substr($uuid, 0, 16);
    
        return implode('-', str_split($shortUuid, 4));
    }

    public function createBackdate(Request $request)
    {
        $data = $request->all();
        
        $check_data_mtc = MtcTechnicalBackdate::where('work_location_id', '=', $data['work_location_id'])->where('status', '=', 'active')->get();

        if (count($check_data_mtc) > 0) {
            return response()->json([
                'status' => 200,
                'values' => '',
                'message' => 'Token already generated before!',
            ], 200);
        } else {
            $userId = $request->attributes->get('userAuth');
            // $userId = 6;    
        
            try{
                $this->validate($request, [
                    'work_location_id' => 'required|integer',
                    'start_date' => 'required|date',
                    'finish_date' => 'required|date',
                ]);
    
                $data = $request->only(['work_location_id', 'start_date', 'finish_date']);
                $data['created_by'] = $userId; 
                $data['_token'] = $this->generateToken(15);
                $data['status'] = 'active';
                $data['created_at'] = date('Y-m-d H:i:s');
                $data['updated_at'] = date('Y-m-d H:i:s');
    
                $record = MtcTechnicalBackdate::create($data);
    
                return response()->json([
                    'status' => 200,
                    'values' => $record,
                    'message' => 'Data created successfully'
                ], 200);
            } catch (\Exception $e) {
                return response()->json([
                    'status' => 500,
                    'values' => $e->getMessage(),
                    'message' => 'Something went wrong!',
                ], 500);
            }
        }
        
    }

}
