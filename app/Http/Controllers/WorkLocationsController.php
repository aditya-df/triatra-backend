<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\WorkLocation;
use App\Http\Models\WorkTerritory;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class WorkLocationsController extends BaseController
{
    public function index(){    
        return "Welcome to API 2";
    }

    private function buildCustomWhereClause($filterObj) { // not used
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

    public function showAllTable(Request $request) { // not used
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
        $totalCount = DB::connection('vicon')->select($countQuery)[0]->total;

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

        $data = DB::connection('vicon')->select($dataQuery);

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

    public function getAll(Request $request) {
        $data = array();

        try {
            // Create a new presence code record
            $data = WorkLocation::orderBy('sname', 'asc')->get()->toArray();

            DB::commit();
            return response()->json(['status' => 200, 'values' =>$data]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function getSunfish(Request $request) {
        $data = array();
        $userId = $request->attributes->get('userAuth');
        // $userId = 1;
        $findNrp = user::where('id', $userId)->first();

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
            return response()->json(['status' => 500, 'values' => 'No assignment found. Please contact HC!']);
        }

        try {
            $configSpecialUser = SystemConfig::where('id', 46)->first();
            if (!$configSpecialUser) {
                return response()->json(['status' => 500, 'values' => 'Config (Position Allow to get Presences Sunfish) is missing. Please contact IT!']);
            }

            $specialUserArray = explode('|', $configSpecialUser->value);
            // Check if $empId exists in the array
            $hoSpecialUser = $specialUserArray[0];
            $siteSpecialUser = $specialUserArray[1];

            $convToArrayHo = explode(',', str_replace('HO:', '', $hoSpecialUser));
            $convToArraySite = explode(',', str_replace('SITE:', '', $siteSpecialUser));
            if (in_array($findOra->position_id, $convToArrayHo)) {
                // Create a new presence code record
                $data = WorkLocation::orderBy('sname', 'asc')->get()->toArray();
                
            } else {
                if (in_array($findOra->position_id, $convToArraySite)) {
                    $data = WorkLocation::orderBy('sname', 'asc')->where('id', '=', $findOra->work_location_id)->get()->toArray();
                } else {
                    return response()->json(['status' => 200, 'values' => null]);
                }
            }

            DB::commit();
            return response()->json(['status' => 200, 'values' =>$data]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function getDepo(Request $request) {
        $data = array();

        try {
            // Create a new presence code record
            $data = WorkLocation::select('ms_work_locations.*')
                                ->join('ms_work_territories', 'work_territory_id', '=', 'ms_work_territories.id')
                                ->where('ms_work_territories.code', '=', 'DEPO')
                                ->get()->toArray();

            DB::commit();
            return response()->json(['status' => 200, 'values' =>$data]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }
    
}
