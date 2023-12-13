<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use Illuminate\Pagination\LengthAwarePaginator;
use Intervention\Image\ImageManagerStatic as Image;
use App\Http\Models\Presence;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\User;
use App\Http\Models\WorkArea;
use App\Http\Models\PresenceBackdate;
use App\Http\Models\PresenceCode;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Approval;
use App\Http\Models\Flow;

class ApprovalsController extends BaseController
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
                        if ($field == 'id') {
                            $condition = "trx_approvals.id = '$value'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name = '$value'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at = '$value'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name = '$value'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp = '$value'";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level = '$value'";
                        } else {
                            $condition = "trx_approvals.$field = '$value'";
                        }
                        break;
                    case '!=':
                        $operatorValue = '!=';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id != '$value'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name != '$value'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at != '$value'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name != '$value'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp != '$value'";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level != '$value'";
                        } else {
                            $condition = "trx_approvals.$field != '$value'";
                        }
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
                        if ($field == 'id') {
                            $condition = "trx_approvals.id  LIKE '%$value%'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name  LIKE '%$value%'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at  LIKE '%$value%'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name  LIKE '%$value%'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp  LIKE '%$value%'";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level  LIKE '%$value%'";
                        } else {
                            $condition = "trx_approvals.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id  ILIKE '$value%'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name  ILIKE '$value%'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at  ILIKE '$value%'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name  ILIKE '$value%'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp  ILIKE '$value%'";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level  ILIKE '$value%'";
                        } else {
                            $condition = "trx_approvals.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id  LIKE '%$value'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name  LIKE '%$value'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at  LIKE '%$value'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name  LIKE '%$value'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp  LIKE '%$value'";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level  LIKE '%$value'";
                        } else {
                            $condition = "trx_approvals.$field LIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id  IS NULL";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name  IS NULL";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at  IS NULL";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name  IS NULL";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp  IS NULL";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level  IS NULL";
                        } else {
                            $condition = "trx_approvals.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id IS NOT NULL";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_nameIS NOT NULL";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at IS NOT NULL";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name IS NOT NULL";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp IS NOT NULL";
                        } else if ($field == 'level') {
                            $condition = "statusApproval.level IS NOT NULL";
                        } else {
                            $condition = "trx_approvals.$field IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'id') {
                        $condition = "trx_approvals.id  $operatorValue '$value'";
                    } else if ($field == 'flow_name') {
                        $condition = "trx_approvals.flow_name $operatorValue '$value'";
                    } else if ($field == 'create_at') {
                        $condition = "trx_approvals.create_at  $operatorValue '$value'";
                    } else if ($field == 'requester_name') {
                        $condition = "submitterApproval.full_name  $operatorValue '$value'";
                    } else if ($field == 'requester_nrp') {
                        $condition = "submitterApproval.nrp  $operatorValue '$value'";
                    } else if ($field == 'level') {
                        $condition = "statusApproval.level  $operatorValue '$value'";
                    } else {
                        $condition = "trx_approvals.$field  $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function countTotalAllApproval(Request $request)
    {
        $userId = $request->attributes->get('userAuth');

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

        // Build the custom SQL query for count
        $dataResult = [];

        // get all flow data
        $flowDatas = Flow::get();

        // query total data of each flow
        foreach ($flowDatas as $flow) {
            $countQuery = "
                SELECT
                    COUNT(*) AS total
                FROM
                    trx_approvals
                LEFT JOIN
                    trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
                LEFT JOIN
                    ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                WHERE trx_approvals.ora_id = " . $findOra->id . " AND trx_approvals.processed = 'waiting' AND trx_approvals.flow_name = '" . $flow->flow_name . "';
            ";

            // Get the total count of records that match the filter criteria
            $totalCount = DB::connection('main')->select($countQuery)[0]->total;
            
            // place result at array
            $dataResult[] = ['flow' => $flow->flow_name, 'total' => $totalCount];
        }        

        return response()->json(['status' => 200, 'values' => $dataResult]);
    }

    public function showAllTablePresence(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        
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

        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ? $requestData['pageSize'] : 10;
        $sortCol = $requestData['sortCol'] ? $requestData['sortCol'] : 'id';
        $sortVal = $requestData['sortVal'] ? $requestData['sortVal'] : 'asc';
        $filters = $requestData['filters'] ? $requestData['filters'] : null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'flow_name' => null,
            'created_at' => null,
            'requester_name' => null,
            'nrp' => null,
            'level' => null,
        ];

        $related = [];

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
                trx_approvals
            LEFT JOIN
                ms_employees AS employeeApproval ON trx_approvals.employee_id = employeeApproval.id
            LEFT JOIN
                trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
            LEFT JOIN
                ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
            LEFT JOIN
                `ess-db`.trx_presences AS presenceApproval ON trx_approvals.trx_id = presenceApproval.id
            WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " " . ($whereCondition ? 'WHERE ' . $whereCondition : '') .";
        ";

        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('main')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_approvals.id, trx_approvals.flow_name, trx_approvals.created_at, submitterApproval.full_name as requester_name, submitterApproval.nrp as requester_nrp, statusApproval.level
            FROM
                trx_approvals
            LEFT JOIN
                trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
            LEFT JOIN
                ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
            LEFT JOIN
                `ess-db`.trx_presences AS presenceApproval ON trx_approvals.trx_id = presenceApproval.id
            LEFT JOIN
                ms_employees AS submitterApproval ON presenceApproval.employee_id = submitterApproval.id
            WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " " . ($whereCondition ? 'WHERE ' . $whereCondition : '') ."
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('main')->select($dataQuery);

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

    public function detailApprovalPresence(Request $request, $id)
    {
        $dataQuery = "
            SELECT
                presenceApproval.*
            FROM
                trx_approvals
            LEFT JOIN
                trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
            LEFT JOIN
                ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
            LEFT JOIN
                `ess-db`.trx_presences AS presenceApproval ON trx_approvals.trx_id = presenceApproval.id
            LEFT JOIN
                ms_employees AS submitterApproval ON presenceApproval.employee_id = submitterApproval.id
            WHERE trx_approvals.id = " . $id . ";
        ";

        $data = DB::connection('main')->select($dataQuery);

        return response()->json(['status' => 200, 'values' => $data]);
    }
    
}
