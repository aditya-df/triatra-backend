<?php

namespace App\Http\Controllers;
set_time_limit(0);
ini_set('memory_limit', '2G');

use App\Http\Controllers\crm\PurchaseAgreementController;
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use Illuminate\Pagination\LengthAwarePaginator;
use Intervention\Image\ImageManagerStatic as Image;
use App\Http\Models\Presence;
use App\Http\Models\Employee;
use App\Http\Models\Customer;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\Position;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkArea;
use App\Http\Models\PresenceBackdate;
use App\Http\Models\PresenceCode;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Approval;
use App\Http\Models\Flow;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use App\Http\Models\PoGrHistory;
use App\Http\Models\SpbHeader;
use App\Http\Models\SpbDetail;
use App\Http\Models\SpbLog;
use App\Http\Models\OrderNumber;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Models\MtcTechnicalWorkHour;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\EmailQueue;
use App\Http\Controllers\GlobalController;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\PriceCalculationRequest;
use App\Http\Models\WorkLocation;
use App\Http\Models\WorkOrderLetter;
use App\Http\Models\TempApproval;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

use App\Http\Models\Contracts;
use App\Http\Models\ContractProduct;

class ApprovalsController extends BaseController
{
    use TransactionApprovalTrait;

    public function index()
    {
        return "Welcome to API 2 Presence TRIATRA by SandiSinbi";
    }

    public $globalController;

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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status = '$value'";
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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status != '$value'";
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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status LIKE '%$value%'";
                        } else {
                            $condition = "trx_approvals.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'id') {
                            $condition = "trx_approvals.id  LIKE '$value%'";
                        } else if ($field == 'flow_name') {
                            $condition = "trx_approvals.flow_name  LIKE '$value%'";
                        } else if ($field == 'create_at') {
                            $condition = "trx_approvals.create_at  LIKE '$value%'";
                        } else if ($field == 'requester_name') {
                            $condition = "submitterApproval.full_name  LIKE '$value%'";
                        } else if ($field == 'requester_nrp') {
                            $condition = "submitterApproval.nrp  LIKE '$value%'";
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status LIKE '$value%'";
                        } else {
                            $condition = "trx_approvals.$field LIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status LIKE '%$value'";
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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.status IS NULL";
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
                        } else if ($field == 'status') {
                            $condition = "presenceApproval.statusIS NOT NULL";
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
                    } else if ($field == 'status') {
                        $condition = "presenceApproval.status $operatorValue '$value'";
                    } else {
                        $condition = "trx_approvals.$field  $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function countTotalAllApproval(Request $request, $month, $year)
    {
        $userId = $request->attributes->get('userAuth');
        $date_start = date('Y-m-d', strtotime($year . '-' . $month . '-01'));
        $date_end = date('Y-m-d', strtotime($date_start . 'last day of this month'));
        // $userId = 4374;

        // Find nrp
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
            'default_ora' => true,
            'end_date' => null
        ])->first();
        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // Build the custom SQL query for count
        $dataResult = [];

        // Get all flow data
        $flowDatas = Flow::get();

        $pcrController = new PriceCalculationRequestsController($this->globalController);
        $listTypePCR = $pcrController->listTypePCR($request, $month, $year);
        $listTypePCRData = $listTypePCR->getData();

        $contractController = new PriceCalculationRequestsController($this->globalController);
        $listTypeContract = $contractController->listCategoryTransaction($request, $month, $year);
        $listTypeContractData = $listTypeContract->getData();

        $spkController = new WorkOrderLettersController($this->globalController);
        $listTypeSPK = $spkController->listTypeSPK($request, $month, $year);
        $listTypeSPKData = $listTypeSPK->getData();

        $outstandingApprovalPjb = 0;
        if ($findOra->position->sname) {
            $purchaseAgreementController = new PurchaseAgreementController($this->globalController);
            $outstandingApprovalPjb = $purchaseAgreementController->countApprovalOutstanding($findEmployee->id, $findOra->position->sname);
        }

        // Query total data of each flow
        foreach ($flowDatas as $flow) {
            if ($month == 0 && $year == 0) {
                $countQuery = "
                    SELECT COUNT(*) AS total
                    FROM trx_approvals
                    LEFT JOIN trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
                    LEFT JOIN ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                    WHERE trx_approvals.ora_id = " . $findOra->id . " 
                    AND trx_approvals.processed = 'waiting' 
                    AND trx_approvals.flow_name = '" . $flow->flow_name . "';
                ";
            } else {
                $countQuery = "
                    SELECT COUNT(*) AS total
                    FROM trx_approvals
                    LEFT JOIN trx_organization_assignments AS oraApproval ON trx_approvals.ora_id = oraApproval.id
                    LEFT JOIN ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                    WHERE trx_approvals.ora_id = " . $findOra->id . " 
                    AND trx_approvals.processed = 'waiting' 
                    AND trx_approvals.flow_name = '" . $flow->flow_name . "' 
                    AND MONTH(trx_approvals.created_at) = " . $month . " 
                    AND YEAR(trx_approvals.created_at) = " . $year . "";
            }

            // Get the total count of records that match the filter criteria
            $totalCount = DB::connection('main')->select($countQuery)[0]->total;

            if (str_contains($flow->flow_name, 'Price Calculation Request')) {
                foreach ($listTypePCRData->data->result as $typePCR) {
                    if (str_contains($flow->flow_name, $typePCR->label)) {
                        $totalCount = $typePCR->count;
                    }
                }
            }

            if (str_contains($flow->flow_name, 'Contract - Contract Service')) {
                foreach ($listTypeContractData->data->result as $typeContract) {
                    if (str_contains($flow->flow_name, $typeContract->label)) {
                        $totalCount = $typeContract->count;
                    }
                }
            }

            if (str_contains($flow->flow_name, 'Contract - Contract Part')) {
                foreach ($listTypeContractData->data->result as $typeContract) {
                    if (str_contains($flow->flow_name, $typeContract->label)) {
                        $totalCount = $typeContract->count;
                    }
                }
            }

            if ($flow->flow_name == 'Surat Perintah Kerja') {
                $totalCount = $listTypeSPKData->data->total_count;
            }

            if ($flow->flow_name == 'PJB') {
                $totalCount = $outstandingApprovalPjb["totalPjb"] + $outstandingApprovalPjb["totalAddendum"];
            }

            $dataResult[] = ['flow' => $flow->flow_name, 'total' => $totalCount, 'icon' => $flow->icon];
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
            'default_ora' => true,
            'end_date' => null
        ])->first();
        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'flow_name' => null,
            'created_at' => null,
            'requester_name' => null,
            'nrp' => null,
            'check_date' => null,
            'time_in_out' => null,
            'status' => null,
        ];

        $related = [];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $month = $requestData['month'];
        $year = $requestData['year'];

        if ($month == 0 && $year == 0) {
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
                WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " " . ($whereCondition ? 'AND ' . $whereCondition : '') . ";
            ";

            // Build the custom SQL query for data retrieval
            $dataQuery = "
                SELECT
                    trx_approvals.id, trx_approvals.flow_name, trx_approvals.created_at, submitterApproval.full_name as requester_name, submitterApproval.nrp as requester_nrp, presenceApproval.status, presenceApproval.check_date, presenceApproval.time_in_out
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
                WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " " . ($whereCondition ? 'AND ' . $whereCondition : '') . "
                ORDER BY
                    $sortCol $sortVal
                LIMIT
                    $pageSize
                OFFSET
                    $offset;
            ";
        } else {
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
            WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . "  AND MONTH(trx_approvals.created_at) = " . $month . " AND YEAR(trx_approvals.created_at) = " . $year . " " . ($whereCondition ? 'AND ' . $whereCondition : '') . ";
            ";

            // Build the custom SQL query for data retrieval
            $dataQuery = "
            SELECT
                trx_approvals.id, trx_approvals.flow_name, trx_approvals.created_at, submitterApproval.full_name as requester_name, submitterApproval.nrp as requester_nrp, presenceApproval.status, presenceApproval.check_date, presenceApproval.time_in_out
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
            WHERE trx_approvals.flow_name = 'presences' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " AND MONTH(trx_approvals.created_at) = " . $month . " AND YEAR(trx_approvals.created_at) = " . $year . "  " . ($whereCondition ? 'AND ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
            ";
        }


        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('main')->select($countQuery)[0]->total;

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
                presenceApproval.*, submitterApproval.full_name as emloyee_name, submitterApproval.nrp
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

    public function AcceptApproval(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $approvalIdList = $requestData['id'];
        $remarks = $requestData['remarks'] ?? null;
        $result = [];
        for ($s = 0; $s < count($approvalIdList); $s++) {
            $approvalId = $approvalIdList[$s];
            $statusNew = null;

            // approval data
            $approvalData = Approval::select('trx_approvals.*', 'detailData.level')
                ->where('trx_approvals.id', $approvalId)
                ->leftJoin('ms_workflow_details as detailData', 'trx_approvals.workflow_detail_id', '=', 'detailData.id')
                ->first();

            if (!$approvalData) {
                return response()->json(['status' => 500, 'values' => 'no approval data found!']);
            }

            $levelProcess = $approvalData->level + 1;
            /////////////////
            if (strpos($approvalData->flow_name, 'Price Calculation Request') !== false) {
                $trxData = PriceCalculationRequest::where('id', $approvalData->trx_id)->first();

                if (!$trxData) {
                    return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                }
            } else {
                switch ($approvalData->flow_name) {
                    case 'Presences':
                        $trxData = Presence::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }

                        $oraData = OrganizationAssignment::where('id', $trxData->ora_id)->first();

                        if (!$oraData) {
                            return response()->json(['status' => 500, 'values' => 'No ORA data found!']);
                        }

                        $findEmployee = Employee::where('id', $trxData->employee_id)->first();
                        if (!$findEmployee) {
                            return response()->json(['status' => 500, 'values' => 'No employee found!']);
                        }

                        $formattedDate = Carbon::parse($trxData->check_date)->isoFormat('D MMMM YYYY');
                        $bodyMail = "
                            <div " . 'style="margin: 20px"' . ">
                            Dengan hormat,
                            <br>
                            <br>
                            <b> $findEmployee->nrp - $findEmployee->full_name </b> telah mengajukan permintaan persetujuan presensi backdate
                            untuk tanggal $formattedDate pada jenjang ke $levelProcess,
                            Mohon segera melakukan proses pengecekkan.
                            <br>
                            <br>
                            Terima kasih dan Salam Hormat,
                            <br>
                            </div>
                        ";

                        $san = $this->addnewApproval($approvalData->flow_name, $userId, $oraData->id, $oraData->employee_id, $oraData->work_location_id, date('Y-m-d'), $trxData->id, $levelProcess, $bodyMail);

                        if (!$san['status']) {
                            DB::rollback();
                            return response()->json(['status' => 500, 'values' => $san]);
                        }
                        break;
                    case 'E-SPB':
                        $trxData = SpbHeader::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                        break;
                    case 'MTC TECHNICAL':
                        $trxData = MtcTechnicalDetail::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                        break;

                    case 'Surat Perintah Kerja':
                        $trxData = WorkOrderLetter::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                        break;
                }
            }

            // update aproval_id
            $existingData = Approval::findOrFail($approvalId);
            $existingData->processed = 'approved';
            $existingData->updated_by = $userId;
            $existingData->updated_at = Carbon::now();

            $existingData->save();
            DB::commit();

            if (strpos($approvalData->flow_name, 'Price Calculation Request') !== false) {
                $resultPCR = $this->approvePCR($existingData, $userId, $approvalData, $request, $remarks);
                if ($resultPCR) {
                    $result[] = $resultPCR;
                }
            } else {
                switch ($approvalData->flow_name) {
                    case 'Presences':
                        if ($san['finish'] == true) {
                            // update status at trx
                            $statusNew = 'approved';
                            $formattedDate = Carbon::parse($trxData->check_date)->isoFormat('D MMMM YYYY');
                            $bodyMail = "
                                <div " . 'style="margin: 20px"' . ">
                                Dengan hormat,
                                <br>
                                <br>
                                Pengajuan presnsi backdate tipe $trxData->check_type anda pada tanggal $formattedDate telah di setujui
                                <br>
                                <br>
                                Terima kasih dan Salam Hormat,
                                <br>
                                </div>
                            ";

                            $currentDateTime = date('Y-m-d H:i:s');
                            $newMail = new EmailQueue;
                            $newMail->recipient_email = $findEmployee->office_email;
                            $newMail->subject = 'Approval Presence Backdate';
                            $newMail->user_id_target = $findEmployee->user_id;
                            $newMail->email_body_custom = $bodyMail;
                            $newMail->action_from = 'approval';
                            $newMail->status_send = false;
                            $newMail->created_by = $userId;
                            $newMail->created_at = $currentDateTime;
                            $newMail->updated_at = $currentDateTime;

                            $newMail->save();
                        } else {
                            $statusNew = 'pending ' . $levelProcess . ' ' . $san['approverPosition'];
                        }

                        // update aproval_id
                        $existingDataPresence = Presence::findOrFail($approvalData->trx_id);
                        if ($san['values'] != 'Done approve') {
                            $existingDataPresence->approval_id = $san['values']->id;
                        }
                        $existingDataPresence->status = $statusNew;

                        $existingDataPresence->save();
                        DB::commit();

                        break;
                    case 'E-SPB':
                        $existingDataSpb = SpbHeader::findOrFail($approvalData->trx_id);
                        $existingDataSpb->latest_status = "Released";
                        $existingDataSpb->save();
                        DB::commit();

                        $addSpbLog = new SpbLog;
                        $addSpbLog->created_by = $existingDataSpb->created_by;
                        $addSpbLog->spb_header_id = $existingDataSpb->id;
                        $addSpbLog->status = $existingDataSpb->latest_status;
                        $addSpbLog->save();

                        $findEmployee = Employee::where('user_id', $existingDataSpb->created_by)->first();
                        if (!$findEmployee) {
                            return response()->json(['status' => 500, 'values' => 'No employee found!']);
                        }


                        $bodyMail = "
                        <div " . 'style="margin: 20px"' . ">
                        Dengan hormat,
                        <br>
                        <br>
                        Pengajuan Form SPB dengan nomor $existingDataSpb->spb_no telah di setujui
                        <br>
                        <br>
                        Terima kasih dan Salam Hormat,
                        <br>
                        </div>
                    ";

                        $currentDateTime = date('Y-m-d H:i:s');
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->subject = 'Form E-SPB (Approved)';
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'approval';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();
                        break;
                    case 'MTC TECHNICAL':
                        $existingDataMtcTech = MtcTechnicalDetail::findOrFail($approvalData->trx_id);
                        $status_approve = '';
                        if ($existingDataMtcTech->status == "Submitted") {
                            $existingDataMtcTech->status = "Approved";
                            $status_approve = 'Persetujuan';
                        } else {
                            $existingDataMtcTech->status = "Canceled";
                            $status_approve = 'Pembatalan';
                        }

                        $existingDataMtcTech->updated_by = $userId;
                        $existingDataMtcTech->save();
                        DB::commit();

                        $check_mtc_tech = MtcTechnicalDetail::where('mtc_technical_id', '=', $existingDataMtcTech->mtc_technical_id)
                            ->whereIn('status', array('Submitted', 'Request Cancel'))
                            ->first();

                        if (!$check_mtc_tech) {
                            $update_mtch_tech_header = MtcTechnical::findOrFail($existingDataMtcTech->mtc_technical_id);
                            $update_mtch_tech_header->latest_status = 'Fully Approved';
                            $update_mtch_tech_header->updated_by = $userId;
                            $update_mtch_tech_header->latest_status->save();

                            $get_order_no = OrderNumber::where('id', '=', $update_mtch_tech_header->order_number_id)->first();
                        }


                        $findEmployee = Employee::where('user_id', $existingDataMtcTech->created_by)->first();
                        if (!$findEmployee) {
                            return response()->json(['status' => 500, 'values' => 'No employee found!']);
                        }


                        $bodyMail = "
                            <div " . 'style="margin: 20px"' . ">
                            Dengan hormat,
                            <br>
                            <br>
                            Pengajuan $status_approve MTC Technical anda $get_order_no->order_number : $existingDataMtcTech->activity telah di setujui
                            <br>
                            <br>
                            Terima kasih dan Salam Hormat,
                            <br>
                            </div>
                        ";

                        $currentDateTime = date('Y-m-d H:i:s');
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->subject = 'Form E-SPB (' . $status_approve . ')';
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'approval';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();
                        break;

                    case 'Surat Perintah Kerja':
                        $resultSPK = $this->approveSPK($existingData, $userId, $approvalData, $remarks);
                        if ($resultSPK) {
                            $result[] = $resultSPK;
                        }
                        break;

                    case 'Overtimes':
                        // Code for type B
                        return response()->json(['status' => 500, 'values' => 'Not maintain yet!']);
                        break;
                }
            }
        }

        if (count($result) > 0) {
            // Filter elemen dengan status != 200
            $errors = collect($result)->filter(function ($item) {
                return isset($item['status']) && $item['status'] != 200;
            });

            // Hitung jumlah elemen dengan status != 200
            $errorCount = $errors->count();
            $totalCount = count($result);

            // Jika terdapat elemen dengan status != 200, kembalikan response dengan status 500
            if ($errorCount > 0) {
                return response()->json([
                    'status' => 500,
                    'values' => 'Oops! There is an Error.',
                    'message' => "Error approve $errorCount of $totalCount",
                    'result' => $result,
                ]);
            }
        }
        return response()->json(['status' => 200, 'values' => 'Success Approved!', 'result' => $result]);
    }

    public function WorkflowProcess(Request $request)
    {
        // data process
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $approvalIdList = $requestData['flow_name'];
        $currentDateTime = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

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
            'default_ora' => true,
            'end_date' => null
        ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // find approval hierarchy
        $flow = Flow::where('flow_name', $approvalIdList)->first();

        if (!$flow) {
            return ['status' => 500, 'values' => '... contact IT now!'];
        }

        $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $findOra->work_location_id])
            ->where('valid_from', '<=', $today)
            ->whereNull('valid_to')
            ->first();

        if (!$workflowHead) {
            $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $findOra->work_location_id])
                ->where('valid_to', '>=', $today)
                ->first();
            if ($workflowHead === null) {
                return ['status' => 500, 'values' => 'Your location is not yet maintained for workflow!'];
            }
        }

        $workflow = WorkflowDetail::select(
            'ms_workflow_details.*',
            'detailData.id as idworkflow',
            'detailData.valid_from',
            'detailData.valid_to',
            'detailData.work_location_id'
        )
            ->where(['detailData.id' => $workflowHead->id])
            ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
            ->orderBy('ms_workflow_details.level')
            ->get()->toArray();

        $flowPrecess = [];
        foreach ($workflow as $step) {
            $positionListData = $step['position_id_included'];
            $positionList = explode(',', $positionListData);
            $FirstApprover = explode('-', $positionList[0]);
            $approverPosition = null;

            if ($FirstApprover[0] == 'superior') {
                $superiorLevel = $FirstApprover[1];
                $approverPosition = 'superior ' . $superiorLevel;
            } else {
                // Handle non-superior approvers
                $approver = Position::select('*')
                    ->where('id', $positionList[0])
                    ->first();

                if (!$approver) {
                    $levelProcess++; // Move to the next level
                    continue; // Continue to the next iteration of the loop
                }

                $approverPosition = $approver->sname;
                $approverData = $approver;
            }

            $flowPrecess[] = ['level' => $step['level'], 'approver' => $approverPosition];
        }

        return response()->json(['status' => 200, 'values' => $flowPrecess]);
    }

    public function RejectApproval(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $approvalIdList = $requestData['id'];
        $remarks = $requestData['remarks'] ?? null;
        $statusNew = 'rejected';
        $result = [];
        for ($s = 0; $s < count($approvalIdList); $s++) {
            $approvalId = $approvalIdList[$s];

            // approval data
            $approvalData = Approval::select('trx_approvals.*', 'detailData.level')
                ->where('trx_approvals.id', $approvalId)
                ->leftJoin('ms_workflow_details as detailData', 'trx_approvals.workflow_detail_id', '=', 'detailData.id')
                ->first();

            if (!$approvalData) {
                return response()->json(['status' => 500, 'values' => 'no approval data found!']);
            }

            $levelProcess = $approvalData->level + 1;

            if (strpos($approvalData->flow_name, 'Price Calculation Request') !== false) {
                $trxData = PriceCalculationRequest::where('id', $approvalData->trx_id)->first();

                if (!$trxData) {
                    return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                }
            } else {
                switch ($approvalData->flow_name) {
                    case 'Presences':
                        # code...
                        $trxData = Presence::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }

                        $oraData = OrganizationAssignment::where('id', $trxData->ora_id)->first();

                        if (!$oraData) {
                            return response()->json(['status' => 500, 'values' => 'No ORA data found!']);
                        }
                        break;
                    case 'E-SPB':
                        $trxData = SpbHeader::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                        break;
                    case 'Surat Perintah Kerja':
                        $trxData = WorkOrderLetter::where('id', $approvalData->trx_id)->first();

                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                        break;
                    default:
                        # code...
                        break;
                }
            }

            // update aproval_id
            $existingData = Approval::findOrFail($approvalId);
            $existingData->processed = $statusNew;
            $existingData->updated_by = $userId;

            $existingData->save();
            DB::commit();

            if (strpos($approvalData->flow_name, 'Price Calculation Request') !== false) {
                $resultPCR = $this->rejectPCR($existingData, $userId, $approvalData, $remarks);
                if ($resultPCR) {
                    $result[] = $resultPCR;
                }
            } else {
                switch ($approvalData->flow_name) {
                    case 'Presences':
                        $findEmployee = Employee::where('id', $trxData->employee_id)->first();
                        if (!$findEmployee) {
                            return response()->json(['status' => 500, 'values' => 'No employee found!']);
                        }

                        $formattedDate = Carbon::parse($trxData->check_date)->isoFormat('D MMMM YYYY');
                        $bodyMail = "
                        <div " . 'style="margin: 20px"' . ">
                        Dengan hormat,
                        <br>
                        <br>
                        Pengajuan presnsi backdate tipe $trxData->check_type anda pada tanggal $formattedDate telah di tolak, silahkan hubungi pihak terkait.
                        <br>
                        <br>
                        Terima kasih dan Salam Hormat,
                        <br>
                        </div>
                    ";

                        $currentDateTime = date('Y-m-d H:i:s');

                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->subject = 'Rejected Presence Backdate';
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'approval';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();
                        // update aproval_id
                        $existingDataPresence = Presence::findOrFail($approvalData->trx_id);
                        $existingDataPresence->status = $statusNew;

                        $existingDataPresence->save();
                        DB::commit();

                        break;
                    case 'E-SPB':
                        $existingDataSpb = SpbHeader::findOrFail($approvalData->trx_id);

                        $getSpbDetail = SpbDetail::select('ref_gr_id', 'qty_delivery')
                            ->where('spb_header_id', '=', $existingDataSpb->id)
                            ->get();

                        foreach ($getSpbDetail as $dataSpbDetail) {
                            $updatePoHistory = PoGrHistory::find($dataSpbDetail->ref_gr_id);
                            $updatePoHistory->qty_delivery = intval($updatePoHistory->qty_delivery) - intval($dataSpbDetail->qty_delivery);
                            $updatePoHistory->save();
                        }

                        $existingDataSpb->latest_status = "Rejected";
                        $existingDataSpb->save();
                        DB::commit();

                        $addSpbLog = new SpbLog;
                        $addSpbLog->created_by = $existingDataSpb->created_by;
                        $addSpbLog->spb_header_id = $existingDataSpb->id;
                        $addSpbLog->status = $existingDataSpb->latest_status;
                        $addSpbLog->save();

                        $findEmployee = Employee::where('user_id', $existingDataSpb->created_by)->first();
                        if (!$findEmployee) {
                            return response()->json(['status' => 500, 'values' => 'No employee found!']);
                        }

                        $bodyMail = "
                        <div " . 'style="margin: 20px"' . ">
                        Dengan hormat,
                        <br>
                        <br>
                        Pengajuan Form SPB dengan nomor $existingDataSpb->spb_no telah di tolak
                        <br>
                        <br>
                        Terima kasih dan Salam Hormat,
                        <br>
                        </div>
                    ";

                        $currentDateTime = date('Y-m-d H:i:s');
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->subject = 'Form E-SPB (Rejected)';
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'approval';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();

                        break;
                    case 'Surat Perintah Kerja':
                        $resultSPK = $this->rejectSPK($existingData, $userId, $approvalData, $remarks);
                        if ($resultSPK) {
                            $result[] = $resultSPK;
                        }
                        break;
                    case 'Overtimes':
                        // Code for type B
                        return response()->json(['status' => 500, 'values' => 'Not maintain yet!']);
                        break;
                }
            }
        }

        if (count($result) > 0) {
            // Filter elemen dengan status != 200
            $errors = collect($result)->filter(function ($item) {
                return isset($item['status']) && $item['status'] != 200;
            });

            // Hitung jumlah elemen dengan status != 200
            $errorCount = $errors->count();
            $totalCount = count($result);

            // Jika terdapat elemen dengan status != 200, kembalikan response dengan status 500
            if ($errorCount > 0) {
                return response()->json([
                    'status' => 500,
                    'values' => 'Oops! There is an Error.',
                    'message' => "Error reject $errorCount of $totalCount",
                    'result' => $result,
                ]);
            }
        }

        return response()->json(['status' => 200, 'values' => 'Rejected Successfully!', 'result' => $result]);
    }

    public function showAllTableESpb(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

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
            'default_ora' => true,
            'end_date' => null
        ])->first();
        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'flow_name' => null,
            'created_at' => null,
            'spb_no' => null,
            'spb_date' => null,
            'spb_id' => null,
            'latest_status' => null,
        ];

        $related = [];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $month = $requestData['month'];
        $year = $requestData['year'];

        if ($month == 0 && $year == 0) {
            // Build the custom SQL query for count
            $countQuery = "
                SELECT
                    COUNT(*) AS total
                FROM
                    trx_approvals
                LEFT JOIN
                    ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                LEFT JOIN
                    `vicon-db`.trx_spb_headers AS eSpbApproval ON trx_approvals.trx_id = eSpbApproval.id
                WHERE
                    trx_approvals.flow_name = 'E-SPB' AND trx_approvals.processed = 'waiting' AND statusApproval.position_id_included = " . $findOra->position_id . " " . ($whereCondition ? 'AND ' . $whereCondition : '') . ";
            ";

            // Build the custom SQL query for data retrieval
            $dataQuery = "
                SELECT
                    trx_approvals.id, trx_approvals.flow_name, trx_approvals.created_at, eSpbApproval.latest_status, eSpbApproval.id as spb_id, eSpbApproval.spb_no, eSpbApproval.spb_date
                FROM
                    trx_approvals
                LEFT JOIN
                    ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                LEFT JOIN
                    `vicon-db`.trx_spb_headers AS eSpbApproval ON trx_approvals.trx_id = eSpbApproval.id
                WHERE
                    trx_approvals.flow_name = 'E-SPB' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " " . ($whereCondition ? 'AND ' . $whereCondition : '') . "
                ORDER BY
                    $sortCol $sortVal
                LIMIT
                    $pageSize
                OFFSET
                    $offset;
            ";

        } else {
            // Build the custom SQL query for count
            $countQuery = "
                SELECT
                    COUNT(*) AS total
                FROM
                    trx_approvals
                LEFT JOIN
                    ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                LEFT JOIN
                    `vicon-db`.trx_spb_headers AS eSpbApproval ON trx_approvals.trx_id = eSpbApproval.id
                WHERE
                    trx_approvals.flow_name = 'E-SPB' AND trx_approvals.processed = 'waiting' AND statusApproval.position_id_included = " . $findOra->position_id . " AND MONTH(trx_approvals.created_at) = " . $month . " AND YEAR(trx_approvals.created_at) = " . $year . "  " . ($whereCondition ? 'AND ' . $whereCondition : '') . ";
            ";

            // Build the custom SQL query for data retrieval
            $dataQuery = "
                SELECT
                    trx_approvals.id, trx_approvals.flow_name, trx_approvals.created_at, eSpbApproval.latest_status, eSpbApproval.id as spb_id, eSpbApproval.spb_no, eSpbApproval.spb_date
                FROM
                    trx_approvals
                LEFT JOIN
                    ms_workflow_details AS statusApproval ON trx_approvals.workflow_detail_id = statusApproval.id
                LEFT JOIN
                    `vicon-db`.trx_spb_headers AS eSpbApproval ON trx_approvals.trx_id = eSpbApproval.id
                WHERE
                    trx_approvals.flow_name = 'E-SPB' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $findOra->id . " AND MONTH(trx_approvals.created_at) = " . $month . " AND YEAR(trx_approvals.created_at) = " . $year . "  " . ($whereCondition ? 'AND ' . $whereCondition : '') . "
                ORDER BY
                    $sortCol $sortVal
                LIMIT
                    $pageSize
                OFFSET
                    $offset;
            ";
        }


        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('main')->select($countQuery)[0]->total;

        // echo $findOra->id; exit();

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

    public function showRecentTable(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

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
            'default_ora' => true,
            'end_date' => null
        ])->first();
        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        $dataApproval = Approval::select(
            'trx_approvals.id',
            'trx_approvals.flow_name',
            'ms_users.sname as submitter',
            'trx_approvals.created_at',
            'trx_approvals.processed',
        )
            ->join('ms_users', 'trx_approvals.created_by', '=', 'ms_users.id')
            ->where('trx_approvals.ora_id', '=', $findOra->id)
            ->where('trx_approvals.processed', '=', 'waiting')
            ->orderBy('trx_approvals.id', 'desc')
            ->limit(5)
            ->get();

        $values = array();
        foreach ($dataApproval as $data) {
            $result = array();
            $result['id'] = $data->id;
            $result['flow_name'] = $data->flow_name;
            $result['submitter'] = $data->submitter;
            $result['created_date'] = date('d F Y - H:i', strtotime($data->created_at));
            $result['processed'] = $data->processed;

            $values[] = $result;
        }

        return response()->json(['status' => 200, 'values' => $values]);
    }

    public function filterListMtcTech(Request $request)
    {
        $data = $request->all();
        $return_value = array();

        if ($data['type'] == 'header') {
            $return_value = array(
                [
                    'label' => 'ORDER NUMBER',
                    'value' => 'ord_no.order_number'
                ],
                [
                    'label' => 'DESCRIPTION',
                    'value' => 'ord_no.description'
                ],
                [
                    'label' => 'ORDER TYPE',
                    'value' => 'ord_no.order_type'
                ]
            );
        } else {
            $return_value = array(
                [
                    'label' => 'ORDER NUMBER',
                    'value' => 'ord_no.order_number'
                ],
                [
                    'label' => 'DESCRIPTION',
                    'value' => 'ord_no.description'
                ],
                [
                    'label' => 'ACTIVITY',
                    'value' => 'mtc_det.activity'
                ],
                [
                    'label' => 'REQUESTER NRP',
                    'value' => 'emp.nrp'
                ],
                [
                    'label' => 'REQUESTER NAME',
                    'value' => 'emp.full_name'
                ],
                [
                    'label' => 'SUBMITTED TYPE',
                    'value' => 'mtc_det.tagging_process'
                ],
            );
        }

        return response()->json(['status' => 200, 'values' => $return_value]);
    }

    private function customWhereClauseMtcTech($filterObj)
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
                        $condition = $field . ' = ' . "'$value' ";

                        break;
                    case '!=':
                        $operatorValue = '!=';
                        $condition = $field . ' != ' . "'$value' ";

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
                        $condition = $field . " LIKE '%" . $value . "%' ";

                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        $condition = $field . " LIKE '" . $value . "%' ";

                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        $condition = $field . " LIKE '%" . $value . "' ";

                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        $condition = $field . " IS NULL ";

                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        $condition = $field . " IS NOT NULL ";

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
                    } else if ($field == 'status') {
                        $condition = "presenceApproval.status $operatorValue '$value'";
                    } else {
                        $condition = "trx_approvals.$field  $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function showAllTableMtcTechical(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $ora_id = $data_user['findOra']->id;

        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'order_number';
        $sortVal = $requestData['sortVal'] ?? 'desc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'order_number' => null,
            'description' => null,
            'order_type' => null,
            'order_number_id' => null,
            'count_pending' => null,
            'sum_pending' => null,
            'count_posted' => null,
            'sum_posted' => null,
            'count_rejected' => null,
            'sum_rejected' => null,
            'count_canceled' => null,
            'sum_canceled' => null
        ];

        $related = [];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->customWhereClauseMtcTech($filterObj);
        }

        if ($requestData['data_type'] == 'posting') {
            $status_data = 'Submitted';
        } else {
            $status_data = 'Request Cancel';
        }

        $countQuery = "
            SELECT DISTINCT
                ord_no.order_number,
                ord_no.order_type,
                ord_no.description,
                mtc_tech.order_number_id
            FROM
                trx_approvals
            JOIN
                `mtc-db`.trx_mtc_technical_details AS mtc_det ON trx_approvals.id = mtc_det.approval_id
            JOIN
                `mtc-db`.trx_mtc_technicals AS mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
            JOIN
                `mtc-db`.trx_order_numbers AS ord_no ON mtc_tech.order_number_id = ord_no.id
            WHERE 
                mtc_det.status = '" . $status_data . "' AND trx_approvals.flow_name = 'MTC TECHNICAL' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $ora_id . ($whereCondition ? ' AND ' . $whereCondition : '') . "
        ";

        $dataQuery = "
            SELECT DISTINCT
                ord_no.order_number,
                ord_no.order_type,
                ord_no.description,
                mtc_tech.order_number_id
            FROM
                trx_approvals
            JOIN
                `mtc-db`.trx_mtc_technical_details AS mtc_det ON trx_approvals.id = mtc_det.approval_id
            JOIN
                `mtc-db`.trx_mtc_technicals AS mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
            JOIN
                `mtc-db`.trx_order_numbers AS ord_no ON mtc_tech.order_number_id = ord_no.id
            WHERE 
                mtc_det.status = '" . $status_data . "' AND trx_approvals.flow_name = 'MTC TECHNICAL' AND trx_approvals.processed = 'waiting' AND trx_approvals.ora_id = " . $ora_id . ($whereCondition ? ' AND ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";


        // Get the total count of records that match the filter criteria
        $totalCount = count(DB::connection('main')->select($countQuery));

        $data = DB::connection('main')->select($dataQuery);

        $data_mtc_tech = array();
        $return_values = array();
        foreach ($data as $key) {
            $get_data_pending = MtcTechnicalDetail::select('hours_duration')
                ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                ->where('order_number_id', '=', $key->order_number_id)->where('status', '=', $status_data)->get();
            $get_data_posted = MtcTechnicalDetail::select('hours_duration')
                ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                ->where('order_number_id', '=', $key->order_number_id)->where('status', '=', 'Approved')->get();
            $get_data_rejected = MtcTechnicalDetail::select('hours_duration')
                ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                ->where('order_number_id', '=', $key->order_number_id)->where('status', '=', 'Rejected')->get();
            $get_data_canceled = MtcTechnicalDetail::select('hours_duration')
                ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                ->where('order_number_id', '=', $key->order_number_id)->where('status', '=', 'Canceled')->get();

            // return $get_data_pending;
            $get_sum_pending = 0;
            foreach ($get_data_pending as $time) {
                $get_sum_pending = $get_sum_pending + $time->hours_duration;
            }

            $get_sum_posted = 0;
            foreach ($get_data_posted as $time) {
                $get_sum_posted = $get_sum_posted + $time->hours_duration;
            }

            $get_sum_rejected = 0;
            foreach ($get_data_rejected as $time) {
                $get_sum_rejected = $get_sum_rejected + $time->hours_duration;
            }

            $get_sum_canceled = 0;
            foreach ($get_data_canceled as $time) {
                $get_sum_canceled = $get_sum_canceled + $time->hours_duration;
            }

            $data_mtc_tech[$key->order_number][] = array(
                'order_number' => $key->order_number,
                'description' => $key->description,
                'order_type' => $key->order_type,
                'order_number_id' => $key->order_number_id,
                'count_pending' => count($get_data_pending),
                'sum_pending' => $get_sum_pending,
                'count_posted' => count($get_data_posted),
                'sum_posted' => $get_sum_posted,
                'count_rejected' => count($get_data_rejected),
                'sum_rejected' => $get_sum_rejected,
                'count_canceled' => count($get_data_canceled),
                'sum_canceled' => $get_sum_canceled
            );
        }


        $data_mtc_tech = array_values($data_mtc_tech);
        // return $data_mtc_tech;

        for ($i = 0; $i < count($data_mtc_tech); $i++) {
            $return_values[] = array(
                'order_number' => $data_mtc_tech[$i][0]['order_number'],
                'description' => $data_mtc_tech[$i][0]['description'],
                'order_type' => $data_mtc_tech[$i][0]['order_type'],
                'order_number_id' => $data_mtc_tech[$i][0]['order_number_id'],
                'count_pending' => $data_mtc_tech[$i][0]['count_pending'],
                'sum_pending' => $data_mtc_tech[$i][0]['sum_pending'],
                'count_posted' => $data_mtc_tech[$i][0]['count_posted'],
                'sum_posted' => $data_mtc_tech[$i][0]['sum_posted'],
                'count_rejected' => $data_mtc_tech[$i][0]['count_rejected'],
                'sum_rejected' => $data_mtc_tech[$i][0]['sum_rejected'],
                'count_canceled' => $data_mtc_tech[$i][0]['count_canceled'],
                'sum_canceled' => $data_mtc_tech[$i][0]['sum_canceled']
            );
        }

        // print_r($return_values); exit();


        // $totalCount = count($data);


        // $data harus dipecah dan disisipkan Work Start dan Work Stop
        $pagination = [
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
            'totalRecord' => $totalCount,
        ];

        if (count($data) > 0) {
            $connectionRespond = ['data' => $return_values, 'pagination' => $pagination, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        } else {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }
    }

    public function showDetailMtcTechical(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $ora_id = $data_user['findOra']->id;
        // $ora_id = 120;

        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'apv_id' => null,
            'created_at' => null,
            'order_number' => null,
            'description' => null,
            'activity' => null,
            'full_name' => null,
            'nrp' => null,
            'tagging_process' => null,
            'status' => null,
            'mtc_detail_id' => null,
            'get_time_start' => null,
            'get_time_stop' => null,
        ];

        $related = [];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->customWhereClauseMtcTech($filterObj);
        }

        // Build the custom SQL query for data retrieval
        if ($requestData['data_type'] == 'posting') {
            $status_data = 'Submitted';
        } else {
            $status_data = 'Request Cancel';
        }
        $dataQuery = "
            SELECT DISTINCT
                apv.id as apv_id, apv.created_at, ord_no.order_number, ord_no.description, mtc_det.activity, emp.full_name, emp.nrp, mtc_det.tagging_process, mtc_det.status, mtc_det.id as mtc_detail_id
            FROM
                trx_approvals as apv
            JOIN
                `mtc-db`.trx_mtc_technical_details AS mtc_det ON apv.id = mtc_det.approval_id
            JOIN
                `mtc-db`.trx_mtc_technicals AS mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
            JOIN
                `mtc-db`.trx_order_numbers AS ord_no ON mtc_tech.order_number_id = ord_no.id
            JOIN
                `main-db`.ms_employees as emp on mtc_tech.employee_id = emp.id
            JOIN
                `mtc-db`.trx_mtc_technical_work_hours as mtc_tech_hour on mtc_det.id = mtc_tech_hour.mtc_technical_detail_id
            WHERE
                mtc_det.status = '" . $status_data . "' AND mtc_tech.order_number_id IN (" . $requestData['order_number_id'] . ") AND apv.flow_name = 'MTC TECHNICAL' AND apv.processed = 'waiting' AND apv.ora_id = " . $ora_id . ($whereCondition ? ' AND ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal;
        ";

        // return $dataQuery;
        // Get the total count of records that match the filter criteria
        $totalCount = count(DB::connection('main')->select($dataQuery));


        $data = DB::connection('main')->select($dataQuery);

        $return_values = array();
        foreach ($data as $key) {
            $get_time_start = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_start`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = ' . $key->mtc_detail_id . '
                                                            ORDER BY `actual_date`, `time_start` asc
                                                            limit 1'
            );

            $get_time_stop = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_stop`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = ' . $key->mtc_detail_id . '
                                                            ORDER BY `actual_date`, `time_start` desc
                                                            limit 1'
            );

            $return_values[] = array(
                'apv_id' => $key->apv_id,
                'created_at' => $key->created_at,
                'order_number' => $key->order_number,
                'description' => $key->description,
                'activity' => $key->activity,
                'full_name' => $key->full_name,
                'nrp' => $key->nrp,
                'tagging_process' => $key->tagging_process,
                'status' => $key->status,
                'mtc_detail_id' => $key->mtc_detail_id,
                'get_time_start' => $get_time_start,
                'get_time_stop' => $get_time_stop
            );
        }
        // $data harus dipecah dan disisipkan Work Start dan Work Stop
        $pagination = [
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
            'totalRecord' => $totalCount,
        ];

        if (count($data) > 0) {
            $connectionRespond = ['data' => $return_values, 'pagination' => $pagination, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        } else {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }
    }

    public function latestApproval(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $data = $request->all();

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $ora_id = $data_user['findOra']->id;

        $data_approval = Approval::select(
            'trx_approvals.id',
            'trx_approvals.created_at',
            'trx_approvals.flow_name',
            'trx_approvals.processed',
            'ms_users.username',
            'ms_users.sname'
        )
            ->join('ms_users', 'trx_approvals.created_by', '=', 'ms_users.id')
            ->where('trx_approvals.ora_id', '=', $ora_id)
            ->where('trx_approvals.processed', '=', 'waiting')
            ->orderBy('trx_approvals.created_at', 'desc')
            ->limit(5)
            ->get();

        $return_values = array();

        foreach ($data_approval as $key) {
            $return_values[] = array(
                'id' => $key->id,
                'flow_name' => $key->flow_name,
                'status' => $key->processed,
                'submitter' => $key->username . ' - ' . $key->sname,
                'created_at' => date('d M Y - H.i', strtotime($key->created_at)) . ' WIB'
            );
        }

        return response()->json(['status' => 200, 'values' => $return_values, 'message' => 'Successfully processed!']);
    }

    public function listPendingOrderNumber(Request $request)
    {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $ora_id = $data_user['findOra']->id;

        // $ora_id = 120;

        if ($data['type'] == 'posting') {
            $query = "SELECT DISTINCT ord_no.id as ord_no_id, ord_no.order_number, ord_no.description
                        FROM `main-db`.trx_approvals as apv
                        JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                        JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                        JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                        WHERE flow_name = 'MTC TECHNICAL' AND processed = 'waiting' AND mtc_det.status = 'Submitted' AND apv.ora_id = " . $ora_id;
        } else {
            $query = "SELECT DISTINCT ord_no.id as ord_no_id, ord_no.order_number, ord_no.description
                        FROM `main-db`.trx_approvals as apv
                        JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                        JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                        JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                        WHERE flow_name = 'MTC TECHNICAL' AND processed = 'waiting' AND mtc_det.status = 'Request Cancel' AND apv.ora_id = " . $ora_id;
        }

        $data_approvals = DB::connection('main')->select($query);


        return response()->json(['status' => 200, 'values' => $data_approvals]);
    }

    public function listPendingApvMtc(Request $request)
    {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $ora_id = $data_user['findOra']->id;

        // $ora_id = 120;

        $status_approval = strtolower($data['status_approval']);
        $order_number_id = $data['order_number_id'];
        $date_from = $data['year_date'] . '-01 00:00:00';
        $date_to = date('Y-m-t 23:59:59', strtotime($date_from));


        if ($data['type'] == 'posting') {
            switch ($status_approval) {
                case 'waiting':
                    $status_mtc = 'Submitted';
                    break;
                case 'approved':
                    $status_mtc = 'Approved';
                    break;
                default:
                    $status_mtc = 'Rejected';
                    break;
            }

            $query = "SELECT apv.id as approval_id, ord_no.order_number, ord_no.description, mtc_det.activity, emp.full_name, apv.created_at, mtc_det.hours_duration
                        FROM `main-db`.trx_approvals as apv
                        JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                        JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                        JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                        JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                        WHERE flow_name = 'MTC TECHNICAL' AND processed = '" . $status_approval . "' AND mtc_det.status = '" . $status_mtc . "' AND apv.ora_id = " . $ora_id . " AND mtc_tech.order_number_id = " . $order_number_id . "
                        AND apv.created_at >= '" . $date_from . "' AND apv.created_at <= '" . $date_to . "'
                        ORDER BY apv.id DESC";
        } else {
            switch ($status_approval) {
                case 'waiting':
                    $status_mtc = 'Request Cancel';
                    break;
                case 'approved':
                    $status_mtc = 'Canceled';
                    break;
                default:
                    $status_mtc = 'Approved';
                    break;
            }

            $query = "SELECT apv.id as approval_id, ord_no.order_number, ord_no.description, mtc_det.activity, emp.full_name, apv.created_at, mtc_det.hours_duration
                        FROM `main-db`.trx_approvals as apv
                        JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                        JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                        JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                        JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                        WHERE flow_name = 'MTC TECHNICAL' AND processed = '" . $status_approval . "' AND mtc_det.status = '" . $status_mtc . "' AND apv.ora_id = " . $ora_id . " AND mtc_tech.order_number_id = " . $order_number_id . "
                        AND apv.created_at >= '" . $date_from . "' AND apv.created_at <= '" . $date_to . "'
                        ORDER BY apv.id DESC";
        }

        $data_approvals = DB::connection('main')->select($query);


        return response()->json(['status' => 200, 'values' => $data_approvals]);
    }

    function getSummaryMtc($array_approval_id)
    {
        $query = "SELECT
                        ord_no.description,
                        apv.id as approval_id,
                        apv.created_at,
                        mtc_det.hours_duration,
                        work_hour_det.time_start,
                        work_hour_det.time_stop,
                        mtc_work_hour.actual_date,
                        emp.full_name,
                        mtc_det.activity,
                        mtc_det.final_confirmation,
                        mtc_tech.order_number_id,
                        mtc_det.id as mtc_det_id,
                        mtc_det.cancellation_reason
                    FROM `main-db`.trx_approvals as apv
                    JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                    JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                    JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                    JOIN `mtc-db`.trx_mtc_technical_work_hours as mtc_work_hour ON mtc_det.id = mtc_work_hour.mtc_technical_detail_id
                    JOIN `main-db`.trx_work_hour_details as work_hour_det ON mtc_work_hour.work_hour_detail_id = work_hour_det.id
                    JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                    WHERE apv.id IN (" . $array_approval_id . ")
                    ORDER BY approval_id ASC";

        $query_approvals = DB::connection('main')->select($query);
        $count_query_approval = count($query_approvals);

        $return_values = array();
        $submitters = array();
        $list_activity = array();
        $activity = array();
        $cancelation_reason = array();

        $apv_id_to_actv = array();
        $hour_to_actv = array();

        if ($count_query_approval > 0) {

            $data_approvals = array();
            $total_hours = 0;
            $count_data_approval = 0;
            $temp_aproval_id = '';
            $order_number_id = array();
            foreach ($query_approvals as $key) {
                $order_number_id[] = $key->order_number_id;

                $data_approvals[] = array(
                    'description' => $key->description,
                    'approval_id' => $key->approval_id,
                    'created_at' => $key->created_at,
                    'hours_duration' => $key->hours_duration,
                    'time_start' => $key->time_start,
                    'time_stop' => $key->time_stop,
                    'actual_date' => $key->actual_date
                );

                if ($temp_aproval_id == '' || $temp_aproval_id != $key->approval_id) {
                    $total_hours = $total_hours + floatval($key->hours_duration);
                    $count_data_approval++;
                }

                $temp_aproval_id = $key->approval_id;

                if (!isset($submitters[$key->full_name])) {
                    $submitters[$key->full_name] = $key->full_name;
                }

                if (!isset($activity[$key->activity])) {
                    $activity[$key->activity] = $key->activity;
                }

                if (!isset($cancelation_reason[$key->mtc_det_id])) {
                    $cancelation_reason[$key->mtc_det_id] = array(
                        'mtc_id' => 'MTC ID : ' . $key->mtc_det_id,
                        'cancelation_reason' => $key->cancellation_reason
                    );
                }

                if (!isset($apv_id_to_actv[$key->approval_id])) {
                    $apv_id_to_actv[$key->approval_id]['apv_id'] = [$key->approval_id];
                    $apv_id_to_actv[$key->approval_id]['hour_total'] = floatval($key->hours_duration);
                    $apv_id_to_actv[$key->approval_id]['date_start'] = date("Y-m-d", strtotime($key->actual_date));
                    $apv_id_to_actv[$key->approval_id]['date_finish'] = date("Y-m-d", strtotime($key->actual_date));
                } else {
                    if (!in_array($key->approval_id, $apv_id_to_actv[$key->approval_id]['apv_id'])) {
                        $apv_id_to_actv[$key->approval_id]['apv_id'][] = $key->approval_id;
                        $apv_id_to_actv[$key->approval_id]['hour_total'] = $apv_id_to_actv[$key->approval_id]['hour_total'] + floatval($key->hours_duration);

                        if (date("Y-m-d", strtotime($key->actual_date)) < $apv_id_to_actv[$key->approval_id]['date_start']) {
                            $apv_id_to_actv[$key->approval_id]['date_start'] = date("Y-m-d", strtotime($key->actual_date));
                        }

                        if (date("Y-m-d", strtotime($key->actual_date)) > $apv_id_to_actv[$key->approval_id]['date_finish']) {
                            $apv_id_to_actv[$key->approval_id]['date_finish'] = date("Y-m-d", strtotime($key->actual_date));
                        }
                    }
                }
            }

            // return $apv_id_to_actv;
            usort($data_approvals, function ($a, $b) {
                $datetimeA = $a['actual_date'] . ' ' . $a['time_start'];
                $datetimeB = $b['actual_date'] . ' ' . $b['time_start'];
                return strtotime($datetimeA) - strtotime($datetimeB);
            });

            $earliest = $data_approvals[0];
            $latest = $data_approvals[$count_query_approval - 1];

            $submitters = array_values($submitters);
            $activity = array_values($activity);
            $cancelation_reason = array_values($cancelation_reason);

            $approval_id_exp = explode(',', $array_approval_id);

            for ($i = 0; $i < count($activity); $i++) {
                $get_status_final = MtcTechnicalDetail::select('trx_mtc_technical_details.id', 'cancellation_reason')
                    ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                    ->where('order_number_id', '=', $order_number_id[$i])
                    ->where('activity', '=', $activity[$i])
                    ->where('final_confirmation', '=', 'yes')
                    ->get();

                if (count($get_status_final) > 0) {
                    $list_activity[] = array(
                        'activity' => $activity[$i],
                        'status_acv' => 'Finish',
                        'approval_id_actv' => implode(',', $apv_id_to_actv[$approval_id_exp[$i]]['apv_id']),
                        'hour_total_actv' => $apv_id_to_actv[$approval_id_exp[$i]]['hour_total'],
                        'date_start' => $apv_id_to_actv[$approval_id_exp[$i]]['date_start'],
                        'date_finish' => $apv_id_to_actv[$approval_id_exp[$i]]['date_finish']
                    );
                } else {
                    $list_activity[] = array(
                        'activity' => $activity[$i],
                        'status_acv' => 'Not Finish',
                        'approval_id_actv' => implode(',', $apv_id_to_actv[$approval_id_exp[$i]]['apv_id']),
                        'hour_total_actv' => $apv_id_to_actv[$approval_id_exp[$i]]['hour_total'],
                        'date_start' => $apv_id_to_actv[$approval_id_exp[$i]]['date_start'],
                        'date_finish' => $apv_id_to_actv[$approval_id_exp[$i]]['date_finish']
                    );
                }
            }

            $return_values = array(
                'approval_id' => $array_approval_id,
                'description' => $earliest['description'],
                'start' => $earliest['actual_date'] . ' - ' . $earliest['time_start'],
                'stop' => $latest['actual_date'] . ' - ' . $latest['time_start'],
                'mtc_count' => $count_data_approval,
                'duration' => $total_hours,
                'submitters' => $submitters,
                'list_activity' => $list_activity,
                'cancelation_reason' => $cancelation_reason
            );
        }

        return $return_values;
    }

    function getSummaryMtcActivity($array_approval_id) // dipakai ketika proses approval desktop multiple SRO & Activity
    {
        $query = "SELECT
                        ord_no.description,
                        ord_no.order_number,
                        apv.id as approval_id,
                        apv.created_at,
                        mtc_det.hours_duration,
                        work_hour_det.time_start,
                        work_hour_det.time_stop,
                        mtc_work_hour.actual_date,
                        emp.full_name,
                        mtc_det.activity,
                        mtc_det.final_confirmation,
                        mtc_tech.order_number_id,
                        mtc_det.id as mtc_det_id,
                        mtc_det.cancellation_reason
                    FROM `main-db`.trx_approvals as apv
                    JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                    JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                    JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                    JOIN `mtc-db`.trx_mtc_technical_work_hours as mtc_work_hour ON mtc_det.id = mtc_work_hour.mtc_technical_detail_id
                    JOIN `main-db`.trx_work_hour_details as work_hour_det ON mtc_work_hour.work_hour_detail_id = work_hour_det.id
                    JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                    WHERE apv.id IN (" . $array_approval_id . ")
                    ORDER BY approval_id ASC";

        $query_approvals = DB::connection('main')->select($query);
        $count_query_approval = count($query_approvals);

        $return_values = array();
        $submitters = array();
        $list_activity = array();
        $activity = array();
        $cancelation_reason = array();

        $apv_id_to_actv = array();
        $hour_to_actv = array();

        if ($count_query_approval > 0) {

            $data_approvals = array();
            $total_hours = 0;
            $count_data_approval = 0;
            $temp_aproval_id = '';
            $order_number_id = array();
            foreach ($query_approvals as $key) {
                $order_number_id[] = $key->order_number_id;

                $data_approvals[] = array(
                    'description' => $key->description,
                    'approval_id' => $key->approval_id,
                    'created_at' => $key->created_at,
                    'hours_duration' => $key->hours_duration,
                    'time_start' => $key->time_start,
                    'time_stop' => $key->time_stop,
                    'actual_date' => $key->actual_date
                );

                if ($temp_aproval_id == '' || $temp_aproval_id != $key->approval_id) {
                    $total_hours = $total_hours + floatval($key->hours_duration);
                    $count_data_approval++;
                }

                $temp_aproval_id = $key->approval_id;

                if (!isset($submitters[$key->full_name])) {
                    $submitters[$key->full_name] = $key->full_name;
                }

                if (!isset($activity[$key->activity])) {
                    $activity[$key->activity] = $key->activity;
                    $key_checked = $key->activity . $key->order_number;
                }

                if (!isset($cancelation_reason[$key->mtc_det_id])) {
                    $cancelation_reason[$key->mtc_det_id] = array(
                        'mtc_id' => 'MTC ID : ' . $key->mtc_det_id,
                        'cancelation_reason' => $key->cancellation_reason
                    );
                }

                if (!isset($apv_id_to_actv[$key_checked])) {
                    if (isset($apv_id_to_actv[$key_checked]['apv_id'])) {
                        array_push($apv_id_to_actv[$key_checked]['apv_id'], $key->approval_id);
                    } else {
                        $apv_id_to_actv[$key_checked]['apv_id'] = [$key->approval_id];
                    }
                    $apv_id_to_actv[$key_checked]['hour_total'] = floatval($key->hours_duration);
                    $apv_id_to_actv[$key_checked]['date_start'] = date("Y-m-d", strtotime($key->actual_date));
                    $apv_id_to_actv[$key_checked]['date_finish'] = date("Y-m-d", strtotime($key->actual_date));
                } else {
                    if (!in_array($key->approval_id, $apv_id_to_actv[$key_checked]['apv_id'])) {
                        $apv_id_to_actv[$key_checked]['apv_id'][] = $key->approval_id;
                        $apv_id_to_actv[$key_checked]['hour_total'] = $apv_id_to_actv[$key_checked]['hour_total'] + floatval($key->hours_duration);

                        if (date("Y-m-d", strtotime($key->actual_date)) < $apv_id_to_actv[$key_checked]['date_start']) {
                            $apv_id_to_actv[$key_checked]['date_start'] = date("Y-m-d", strtotime($key->actual_date));
                        }

                        if (date("Y-m-d", strtotime($key->actual_date)) > $apv_id_to_actv[$key_checked]['date_finish']) {
                            $apv_id_to_actv[$key_checked]['date_finish'] = date("Y-m-d", strtotime($key->actual_date));
                        }
                    }
                }
            }

            usort($data_approvals, function ($a, $b) {
                $datetimeA = $a['actual_date'] . ' ' . $a['time_start'];
                $datetimeB = $b['actual_date'] . ' ' . $b['time_start'];
                return strtotime($datetimeA) - strtotime($datetimeB);
            });

            $earliest = $data_approvals[0];
            $latest = $data_approvals[$count_query_approval - 1];

            $submitters = array_values($submitters);
            $activity = array_values($activity);
            $cancelation_reason = array_values($cancelation_reason);

            $approval_id_exp = explode(',', $array_approval_id);

            for ($i = 0; $i < count($activity); $i++) {
                $get_status_final = MtcTechnicalDetail::select('trx_mtc_technical_details.id', 'cancellation_reason', 'order_number', 'activity', 'final_confirmation')
                    ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                    ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
                    ->where('order_number_id', '=', $order_number_id[$i])
                    ->where('activity', '=', $activity[$i])
                    // ->where('final_confirmation', '=', 'yes')
                    ->get();

                $var_check = $get_status_final[0]->activity . $get_status_final[0]->order_number;

                if ($get_status_final[0]->final_confirmation == 'yes') {
                    $list_activity[] = array(
                        'activity' => $activity[$i],
                        'status_acv' => 'Finish',
                        'approval_id_actv' => implode(',', $apv_id_to_actv[$var_check]['apv_id']),
                        'hour_total_actv' => $apv_id_to_actv[$var_check]['hour_total'],
                        'date_start' => $apv_id_to_actv[$var_check]['date_start'],
                        'date_finish' => $apv_id_to_actv[$var_check]['date_finish']
                    );
                } else {
                    $list_activity[] = array(
                        'activity' => $activity[$i],
                        'status_acv' => 'Not Finish',
                        'approval_id_actv' => implode(',', $apv_id_to_actv[$var_check]['apv_id']),
                        'hour_total_actv' => $apv_id_to_actv[$var_check]['hour_total'],
                        'date_start' => $apv_id_to_actv[$var_check]['date_start'],
                        'date_finish' => $apv_id_to_actv[$var_check]['date_finish']
                    );
                }
            }

            $return_values = array(
                'approval_id' => $array_approval_id,
                'description' => $earliest['description'],
                'start' => $earliest['actual_date'] . ' - ' . $earliest['time_start'],
                'stop' => $latest['actual_date'] . ' - ' . $latest['time_start'],
                'mtc_count' => $count_data_approval,
                'duration' => $total_hours,
                'submitters' => $submitters,
                'list_activity' => $list_activity,
                'cancelation_reason' => $cancelation_reason
            );
        }

        return $return_values;
    }

    public function listSummaryApprovalMtc(Request $request)
    {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $return_values = $this->getSummaryMtc($data['approval_id']);


        if (count($return_values) > 0) {
            return response()->json(['status' => 200, 'values' => $return_values]);
        } else {
            return response()->json(['status' => 200, 'values' => 'No Data Found!']);
        }
    }

    public function listSummaryActivityMtc(Request $request)
    {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $query = "SELECT apv.id as approval_id, apv.created_at, mtc_det.hours_duration, mtc_det.activity
                    FROM `main-db`.trx_approvals as apv
                    JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                    WHERE apv.id IN (" . $data['approval_id'] . ")
                    ORDER BY mtc_det.activity ASC";

        $query_approvals = DB::connection('main')->select($query);

        $data_array = array();
        $temp_activity = '';

        $result = [];

        foreach ($query_approvals as $entry) {
            $key = $entry->activity;

            if (!isset($result[$key])) {
                $result[$key] = [
                    'approval_id' => $entry->approval_id,
                    'created_at' => $entry->created_at,
                    'hours_duration' => $entry->hours_duration,
                    'activity' => $entry->activity,
                ];
            } else {
                $result[$key]['approval_id'] .= ',' . $entry->approval_id;
            }
        }

        $result_value = array_values($result);

        return response()->json(['status' => 200, 'values' => $result_value]);
    }

    public function approveMtcTechnical(Request $request)
    {
        $data = $request->all();
        $result_values['message'] = 'start_program';
        $data_for_error = array();

        $date_now = intval(date('d'));

        if ($date_now < 4) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => 'Sorry, you cannot approve MTC during closing period')]);
        }

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'])]);
        }
        /*------------------------------------------------------------------*/


        for ($i = 0; $i < count($data); $i++) {
            $exp_approval_id = explode(',', $data[$i]['approval_id']);
            if (count($exp_approval_id) > 1) {
                for ($j = 0; $j < count($exp_approval_id); $j++) {
                    if (($j + 1) == count($exp_approval_id)) {
                        if ($data[$i]['final_confirmation'] == 'yes') {
                            $create_temp_approval = new TempApproval;
                            $create_temp_approval->created_by = $userId;
                            $create_temp_approval->approval_id = $exp_approval_id[$j];
                            $create_temp_approval->type = 'MTC Tech';
                            $create_temp_approval->note = 'final_confirmation:' . $data[$i]['final_confirmation'];
                            $create_temp_approval->save();

                            $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
                        } else {
                            $create_temp_approval = new TempApproval;
                            $create_temp_approval->created_by = $userId;
                            $create_temp_approval->approval_id = $exp_approval_id[$j];
                            $create_temp_approval->type = 'MTC Tech';
                            $create_temp_approval->save();

                            $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
                        }
                    } else {
                        $create_temp_approval = new TempApproval;
                        $create_temp_approval->created_by = $userId;
                        $create_temp_approval->approval_id = $exp_approval_id[$j];
                        $create_temp_approval->type = 'MTC Tech';
                        $create_temp_approval->save();

                        $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
                        $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
                    }
                }
            } else {
                if ($data[$i]['final_confirmation'] == 'yes') {
                    $create_temp_approval = new TempApproval;
                    $create_temp_approval->created_by = $userId;
                    $create_temp_approval->approval_id = $exp_approval_id[0];
                    $create_temp_approval->type = 'MTC Tech';
                    $create_temp_approval->note = 'final_confirmation:' . $data[$i]['final_confirmation'];
                    $create_temp_approval->save();

                    $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
                    $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
                } else {
                    $create_temp_approval = new TempApproval;
                    $create_temp_approval->created_by = $userId;
                    $create_temp_approval->approval_id = $exp_approval_id[0];
                    $create_temp_approval->type = 'MTC Tech';
                    $create_temp_approval->save();

                    $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
                    $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
                }
            }
        }

        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Success. Your approval is in waiting list. Please check gradually')]);
        exit();

        /* OLD Script may be will be delete
            $data_to_save = array();
            for ($i = 0; $i < count($data); $i++) {
                $exp_approval_id = explode(',', $data[$i]['approval_id']);
                if (count($exp_approval_id) > 1) {
                    for ($j = 0; $j < count($exp_approval_id); $j++) {
                        if (($j + 1) == count($exp_approval_id)) {
                            $data_to_save[] = [
                                'approval_id' => $exp_approval_id[$j],
                                'final_confirmation' => $data[$i]['final_confirmation']
                            ];
                        } else {
                            $data_to_save[] = [
                                'approval_id' => $exp_approval_id[$j],
                                'final_confirmation' => 'no'
                            ];

                        }
                    }
                } else {
                    $data_to_save[] = [
                        'approval_id' => $exp_approval_id[0],
                        'final_confirmation' => $data[$i]['final_confirmation']
                    ];
                }
            }


            if (count($data_to_save) > 0) {
                $data_nrp_sap = SystemConfig::where('id', '=', 52)->first();

                $exp_data_nrp_sap = explode('|', $data_nrp_sap->value);

                $array_nrp_sap = array();
                for ($k = 0; $k < count($exp_data_nrp_sap); $k++) {
                    $exp_nrp_sap = explode(':', $exp_data_nrp_sap[$k]);
                    $array_nrp_sap[$exp_nrp_sap[0]] = $exp_nrp_sap[1];
                }

                $apv_id_to_summary = '';

                for ($k = 0; $k < count($data_to_save); $k++) {
                    $query = "SELECT ord_no.order_number, mtc_det.activity, mtc_det.confirmation_number, apv.created_at, mtc_det.hours_duration, mtc_det.mtc_technical_id, mtc_work_hour.actual_date, emp.nrp, ord_no.work_location_id
                            FROM `main-db`.trx_approvals as apv
                            JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                            JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                            JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                            JOIN `mtc-db`.trx_mtc_technical_work_hours as mtc_work_hour ON mtc_det.id = mtc_work_hour.mtc_technical_detail_id
                            JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                            WHERE apv.id = " . $data_to_save[$k]['approval_id'] . "
                            LIMIT 1";

                            
                            
                    $query_approvals = DB::connection('main')->select($query);

                    $result = $query_approvals[0];
                    $exp_activity = explode(' - ', $result->activity);

                    if ($result->confirmation_number == 0) {
                        $work_order = str_pad($result->order_number, 12, "0", STR_PAD_LEFT);
                        $operation_no = $exp_activity[0];
                        $created_at = date("Ymd", strtotime($result->actual_date));

                        if (isset($array_nrp_sap[$result->work_location_id])) {
                            $personnel_number = $array_nrp_sap[$result->work_location_id];
                        } else {
                            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => 'Somethings error in NRP for SAP')]);
                        }

                        $operation = $exp_activity[1];
                        $hours_duration = $result->hours_duration;
                        $final_confirmation = "";
                        if ($data_to_save[$k]['final_confirmation'] == "yes") {
                            $final_confirmation = "X";
                        }

                        try {
                            
                            $message = $this->approvalToSAP($result->nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation);

                            $count_process = 0;
                            // return $message;
                            while ($message['status'] == 'already' && $count_process <= 10) {
                                $message = $this->approvalToSAP($result->nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation);
                                $count_process++;
                            }
                            
                            if ($message['status'] == 'failed' || $message['status'] == 'already') {
                                return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => $message['message'])]);
                            } else {
                                $get_data_final_conf = MtcTechnicalDetail::where('activity', '=', $result->activity)
                                    ->where('mtc_technical_id', '=', $result->mtc_technical_id)
                                    ->where('final_confirmation', '=', 'yes')
                                    ->get();

                                $confirmation_number = $message['message']['confirm'];
                                $counter = $message['message']['counter'];

                                if (count($get_data_final_conf) == 0) {
                                    

                                    $update_approval = Approval::find($data_to_save[$k]['approval_id']);
                                    $update_approval->processed = 'approved';
                                    $update_approval->updated_by = $userId;
                                    if ($update_approval->save()) {
                                        $update_mtc_det = MtcTechnicalDetail::find($update_approval->trx_id);
                                        $update_mtc_det->status = 'Approved';
                                        $update_mtc_det->final_confirmation = $data_to_save[$k]['final_confirmation'];
                                        $update_mtc_det->confirmation_number = $confirmation_number;
                                        $update_mtc_det->counter = $counter;
                                        $update_mtc_det->updated_by = $userId;
                                        if ($update_mtc_det->save()) {
                                            if ($apv_id_to_summary == '') {
                                                $apv_id_to_summary .= $update_mtc_det->approval_id;
                                            } else {
                                                $apv_id_to_summary .= ',' . $update_mtc_det->approval_id;
                                            }

                                            $result_values['message'] = "Successfully processed!";
                                            $result_values['status_process'] = "success";
                                        } else {
                                            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Error to Save MTC')]);
                                        }
                                    } else {
                                        return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Error to Save Approval')]);
                                    }
                                } else {
                                    $data_for_error[] = $result->activity;
                                }

                            }

                        } catch (\Throwable $th) {
                            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Error process data : '.$th)]);
                            print_r($th);
                            exit();

                        }
                    }
                }
            }

            if (count($data_for_error) > 0) {
                if (count($data_for_error) == count($data_to_save)) {
                    $result_values['message'] = "Data can't to process";
                } else {
                    $result_values['message'] = "Successfully processed with error data!";
                }

                $result_values['status_process'] = "warning";
                $result_values['warning_data'] = $data_for_error;
                return response()->json(['status' => 200, 'values' => $result_values]);
            } else {
                if ($apv_id_to_summary == '') {
                    return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Error process data : '.$th)]);
                } else {
                    $summary_values = $this->getSummaryMtc($apv_id_to_summary);
                    $result_values['summary_values'] = $summary_values;
        
                    return response()->json(['status' => 200, 'values' => $result_values]);
                }
            }
        */
    }

    function approvalToSAP($nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation)
    {
        $config = [
            'ashost' => env('SAP_AHOST'),
            'sysnr' => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user' => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace' => SapConnection::TRACE_LEVEL_OFF,
        ];

        $options = [
            'use_function_desc_cache' => false,
        ];
        $c = new SapConnection($config, $options);
        $f = $c->getFunction('BAPI_ALM_CONF_CREATE');

        if (substr($nrp, 0, 1) === "1") {
            $hours_duration_labor = $hours_duration;
            $hours_duration_subcont = 0;
        } else {
            $hours_duration_labor = 0;
            $hours_duration_subcont = $hours_duration;
        }

        $time_ticket = array(
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1001", // labor
                "ACT_WORK" => round($hours_duration_labor, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1002", // subcont
                "ACT_WORK" => round($hours_duration_subcont, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1003", // DEPRE & AMORT
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1004", // INDIRECT CONSUMABLE
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1005", // OVERHEAD
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ]
        );

        $result_query = $f->invoke([
            'TESTRUN' => '',
            'POST_WRONG_ENTRIES' => '0',
            'TIMETICKETS' => $time_ticket
        ]);

        $message = $result_query['DETAIL_RETURN'][0]['MESSAGE'];
        // return $message;
        if (strpos($message, 'already') !== false) {
            return array('status' => "already", 'message' => $message);
        } else {
            if (strpos($message, 'saved') !== false) {
                $counter = '';
                $confirmation_number = '';

                if (substr($nrp, 0, 4) != 'PWST') {
                    $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                    $f_commit->invoke();

                    $confirmation_number = $result_query['DETAIL_RETURN'][0]['CONF_NO'];
                    for ($l = 0; $l < count($result_query['DETAIL_RETURN']); $l++) {
                        if (intval($result_query['DETAIL_RETURN'][$l]['CONF_NO'] != 0)) {
                            if ($counter == '') {
                                $counter .= $result_query['DETAIL_RETURN'][$l]['CONF_CNT'];
                            } else {
                                $counter .= ',' . $result_query['DETAIL_RETURN'][$l]['CONF_CNT'];
                            }
                        }
                    }
                }

                return array('status' => "success", 'message' => array('counter' => $counter, 'confirm' => $confirmation_number));
            } else {
                return array('status' => "failed", 'message' => $message);
            }
        }

    }

    public function rejectMtcTechnical(Request $request)
    {
        $data = $request->all();
        $data_to_save = explode(',', $data['approval_id']);
        $reject_reason = $data['reject_reason'];

        $result_values['message'] = 'start_program';
        $data_for_error = array();

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'])]);
        }
        /*------------------------------------------------------------------*/

        // print_r($data_to_save); exit();
        if (count($data_to_save) > 0) {
            for ($k = 0; $k < count($data_to_save); $k++) {
                try {
                    $get_mtc_detail_id = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k])->first();

                    $update_mtc_det = MtcTechnicalDetail::find($get_mtc_detail_id->id);
                    $update_mtc_det->status = 'Rejected';
                    $update_mtc_det->reject_reason = $reject_reason;
                    $update_mtc_det->updated_by = $userId;
                    $update_mtc_det->save();

                    $updated_apv = Approval::find($get_mtc_detail_id->approval_id);
                    $updated_apv->processed = 'rejected';
                    $updated_apv->updated_by = $userId;
                    $updated_apv->save();

                    $result_values['message'] = "Successfully processed!";
                    $result_values['status_process'] = "success";
                } catch (\Exception $error) {
                    return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => $error)]);

                }
            }
        } else {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => "No Data to Process")]);
        }

        $summary_values = $this->getSummaryMtc($data['approval_id']);
        $result_values['summary_values'] = $summary_values;

        return response()->json(['status' => 200, 'values' => $result_values]);
    }

    public function cancelMtcTechnical(Request $request)
    {
        $data = $request->all();
        $data_to_save = explode(',', $data['approval_id']);

        $date_now = intval(date('d'));

        if ($date_now < 4) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => 'Sorry, you cannot approve MTC during closing period')]);
        }

        $result_values['message'] = 'start_program';
        $data_for_error = array();

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'])]);
        }
        /*------------------------------------------------------------------*/

        for ($i = 0; $i < count($data_to_save); $i++) {
            $create_temp_approval = new TempApproval;
            $create_temp_approval->created_by = $userId;
            $create_temp_approval->approval_id = $data_to_save[$i];
            $create_temp_approval->type = 'MTC Tech Cancel';
            $create_temp_approval->save();

            $update_approval = Approval::where('id', '=', $create_temp_approval->approval_id)->update(['processed' => 'cronjob_process']);
            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $create_temp_approval->approval_id)->update(['status_reason' => 'onprogress']);
        }

        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Success. Your approval is in waiting list. Please check gradually')]);
        exit();

        /* OLD Script may be will be delete
            if (count($data_to_save) > 0) {
                for ($k = 0; $k < count($data_to_save); $k++) {
                    try {
                        $get_mtc_detail_id = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k])->first();
                        $data_counter = explode(',', $get_mtc_detail_id->counter);

                        for ($i = 0; $i < count($data_counter); $i++) {
                            if (intval($data_counter[$i]) != 0) {
                                $config = [
                                    'ashost' => env('SAP_AHOST'),
                                    'sysnr' => env('SAP_SYSNR'),
                                    'client' => env('SAP_CLIENT'),
                                    'user' => env('SAP_USER'),
                                    'passwd' => env('SAP_PASSWORD'),
                                    'trace' => SapConnection::TRACE_LEVEL_OFF,
                                ];

                                try {
                                    $temp_status = 'on_process';

                                    while ($temp_status == 'on_process') {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                                        $f = $c->getFunction('BAPI_ALM_CONF_CANCEL');

                                        $result_query = $f->invoke([
                                            'CONFIRMATION' => $get_mtc_detail_id->confirmation_number,
                                            'CONFIRMATIONCOUNTER' => $data_counter[$i],
                                            'POSTGDATE' => date('Ymd'),
                                            'CONFTEXT' => $get_mtc_detail_id->cancellation_reason
                                        ]);


                                        if (trim($result_query['RETURN']['NUMBER']) != 000) {
                                            $c->close();
                                            // return response()->json(['status' => 500, 'values' => array('message' => $result_query['RETURN']['NUMBER'].' | '.$result_query['RETURN']['MESSAGE'])]);
                                        } else {
                                            $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                                            $f_commit->invoke();

                                            $c->close();

                                            $temp_status = 'success';

                                        }
                                    }
                                } catch (\Exception $error) {
                                    return $error;
                                }
                            }
                        }

                        // print_r($get_mtc_detail_id->counter); exit();


                        $update_mtc_det = MtcTechnicalDetail::find($get_mtc_detail_id->id);
                        $update_mtc_det->status = 'Canceled';
                        $update_mtc_det->updated_by = $userId;
                        $update_mtc_det->save();

                        $updated_apv = Approval::find($get_mtc_detail_id->approval_id);
                        $updated_apv->processed = 'approved';
                        $updated_apv->updated_by = $userId;
                        $updated_apv->save();

                        $result_values['message'] = "Successfully processed!";
                        $result_values['status_process'] = "success";
                    } catch (\Exception $error) {
                        // print_r($error);
                        return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Error Process Saving : ' . $error)]);

                    }
                }
            } else {
                return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => "No Data to Process", 'summary_values' => $summary_values)]);
            }

            $summary_values = $this->getSummaryMtc($data['approval_id']);
            $result_values['summary_values'] = $summary_values;

            return response()->json(['status' => 200, 'values' => $result_values]);
        */
    }

    public function rejectCancelMtcTechnical(Request $request)
    {
        $data = $request->all();
        $data_to_save = explode(',', $data['approval_id']);

        $result_values['message'] = 'start_program';
        $data_for_error = array();

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'])]);
        }
        /*------------------------------------------------------------------*/

        // print_r($data_to_save); exit();
        if (count($data_to_save) > 0) {
            for ($k = 0; $k < count($data_to_save); $k++) {
                try {
                    $get_mtc_detail_id = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k])->first();

                    $update_mtc_det = MtcTechnicalDetail::find($get_mtc_detail_id->id);
                    $update_mtc_det->status = 'Approved';
                    $update_mtc_det->updated_by = $userId;
                    $update_mtc_det->save();

                    $updated_apv = Approval::find($get_mtc_detail_id->approval_id);
                    $updated_apv->processed = 'rejected';
                    $updated_apv->updated_by = $userId;
                    $updated_apv->save();

                    $result_values['message'] = "Successfully processed!";
                    $result_values['status_process'] = "success";
                } catch (\Exception $error) {
                    return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => $error)]);

                }
            }
        } else {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => "No Data to Process")]);
        }

        $summary_values = $this->getSummaryMtc($data['approval_id']);
        $result_values['summary_values'] = $summary_values;

        return response()->json(['status' => 200, 'values' => $result_values]);
    }

    public function summaryMtcTechDesktopApproval(Request $request)
    {
        $data = $request->all();

        $data_mtc_tech = MtcTechnicalDetail::join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
            ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
            ->whereIn('approval_id', explode(',', $data['approval_id']))->get();

        $get_data_approval_id = array();

        foreach ($data_mtc_tech as $data) {
            if (isset($get_data_approval_id[$data->order_number])) {
                $get_data_approval_id[$data->order_number] = array(
                    'order_number' => $data->order_number,
                    'approval_id' => $get_data_approval_id[$data->order_number]['approval_id'] . ',' . $data->approval_id
                );
            } else {
                $get_data_approval_id[$data->order_number] = array(
                    'order_number' => $data->order_number,
                    'approval_id' => $data->approval_id
                );
            }
        }

        $return_values = array();
        if (count($get_data_approval_id) > 0) {
            $get_data_approval_id = array_values($get_data_approval_id);
            for ($i = 0; $i < count($get_data_approval_id); $i++) {
                $return_values[] = array(
                    'order_number' => $get_data_approval_id[$i]['order_number'],
                    'data_item' => $this->getSummaryMtcActivity($get_data_approval_id[$i]['approval_id'])
                );
            }
        }

        return $return_values;
    }

    /* function for Approval Sales Price CRM */

    public function approveSalesPrice(Request $request)
    {
        $data = $request->all();
        $result_values['message'] = 'start_program';

        $data_result = array();
        $data_result['error_process'] = array();
        $data_result['success_process'] = array();
        $count_error = 0;

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }

        $approval_id = explode(",", $data['approval_id']);

        for ($i = 0; $i < count($approval_id); $i++) {
            $data_sales_price = Quote::where('approval_id', '=', $approval_id[$i])->first();

            $exp_apv_process = explode(',', $data_sales_price->approval_process_sales_price);
            $check_apv_process = count($exp_apv_process);

            $message = 'Request Approval';
            $user = User::find($userId);
            $fcm_token = $user->fcm_token;
            if ($check_apv_process > 1) {
                switch ($data_sales_price->latest_status) {
                    case 'Submitted':
                        $count_for_apv = 1;
                        $next_status = 'Approved Site Mng';
                        $next_status_for_crm = 'Approved by Site Manager';
                        // $position = $exp_apv_process[1];

                        $level_apv_ho = 1;

                        // Set notification message
                        $message = 'Sales Price approval needed at Site Manager level.';
                        $this->sendFCMNotification($fcm_token, $message);

                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[1];
                        }

                        break;

                    case 'Approved Site Mng': // proses approval di Sales Manager HO
                        $count_for_apv = 2;
                        $next_status = 'Approved Sales Mng';
                        $next_status_for_crm = 'Approved by Sales Manager';

                        $level_apv_ho = 2;

                        // Set notification message
                        $message = 'Sales Price approval needed at Sales Manager level.';
                        $this->sendFCMNotification($fcm_token, $message);

                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[2];
                        }
                        break;

                    case 'Approved Sales Mng': // proses approval di Mkt Manager HO
                        $count_for_apv = 3;
                        $next_status = 'Approved Mkt Mng';
                        $next_status_for_crm = 'Approved by Markting Manager';

                        $level_apv_ho = 3;

                        $message = 'Sales Price approval needed at Marketing Division Head level.';
                        $this->sendFCMNotification($fcm_token, $message);
                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[3];
                        }
                        break;

                    case 'Approved Mkt Mng': // proses approval di Mkt Div Head HO
                        $count_for_apv = 4;
                        $next_status = 'Approved Mkt Div';
                        $next_status_for_crm = 'Approved by Marketing Division';

                        $level_apv_ho = 4;

                        // Set notification message
                        $message = 'Sales Price approval needed at Marketing Director level.';
                        $this->sendFCMNotification($fcm_token, $message);
                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[4];
                        }
                        break;

                    case 'Approved Mkt Div':
                        $count_for_apv = 5;
                        $next_status = 'Fully Approved';
                        $next_status = 'Approved by Marketing Director';

                        $level_apv_ho = 5;

                        // Set notification message
                        $message = 'Sales Price has been fully approved.';
                        $this->sendFCMNotification($fcm_token, $message);
                        break;

                    default:
                        $count_for_apv = $check_apv_process;
                        $next_status = 'Fully Approved';

                        // Set default notification message
                        $message = 'Sales Price has been fully approved.';
                        $this->sendFCMNotification($fcm_token, $message);
                        break;
                }
            } else {
                $count_for_apv = 1;
                $next_status = 'Fully Approved';
                $next_status_for_crm = 'Approved by Site Manager';
            }

            if (!is_null($fcm_token) && !empty($fcm_token) && is_string($fcm_token)) {
                try {
                    $this->sendFCMNotification($fcm_token, $message);
                } catch (\Exception $e) {
                    //
                }
            }

            if ($check_apv_process == $count_for_apv) {
                $next_status = 'Fully Approved';
            } else {
                $bodyMail = "
                                  <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p>Dear " . $position . ",</p>
                                                    <p>Please review and approve the sales price for the following quote, as the sales price is below the standard:</p>

                                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                                        <img src='https://ui-avatars.com/api/?name=" . $data_sales_price->employee->full_name . "&background=A0A2CE&color=fff'
                                                            alt='" . $data_sales_price->employee->full_name . "'
                                                            style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                                        <div>
                                                            <strong style='display: block;'>" . $data_sales_price->employee->full_name . "</strong>
                                                            <span style='color: #888;'>Requester</span>
                                                        </div>
                                                    </div>

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Request Detail:</h3>
                                                        <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Quote</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->quote_no_crm . "</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Requester</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->employee->full_name . "</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->created_at . "</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Transaction Type</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->transaction_type . "</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Opportunity Topic</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->topic . "</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Sold to Party</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->customer->company_name . "</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Site Triatra</th>
                                                                <td style='padding: 10px;'>" . $data_sales_price->workLocation->sname . "</td>
                                                            </tr>
                                                        <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Standard Price</th>
                                                            <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_standard_price, 2) . " </td>
                                                        </tr>
                                                        <tr style='background-color: #f0f0f0;'>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Sales Price</th>
                                                            <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_sales_price, 2) . " </td>
                                                        </tr>
                                                        <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %GP Standard Price</th>
                                                            <td style='padding: 10px;'> " . number_format($data_sales_price->total_gp_margin_standard_price, 2) . " %</td>
                                                        </tr>
                                                        <tr style='background-color: #f0f0f0;'>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %Discount</th>
                                                            <td style='padding: 10px;'> " . number_format($data_sales_price->total_discount, 2) . " %</td>
                                                        </tr>
                                                        <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %GP Sales Price</th>
                                                            <td style='padding: 10px;'> " . number_format($data_sales_price->total_gp_margin_sales_price, 2) . " %</td>
                                                        </tr>
                                                        </table>
                                                    </div>

                                                    <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; text-align: center; '>
                                                        <a href='" . env('URL_MOBILE') . "/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                            Click here to access
                                                        </a>
                                                    </div>


                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div>
                ";

                $san = $this->addnewApproval('Sales Price ' . $data_sales_price->transaction_type, $data_sales_price->created_by, $data_sales_price->created_by, $data_sales_price->employee_id, 25, date('Y-m-d'), $data_sales_price->id, $level_apv_ho, $bodyMail);

                if (!$san['status']) {
                    return response()->json(['status' => 500, 'values' => $san]);
                }

                $existingData = Quote::findOrFail($data_sales_price->id);
                $existingData->approval_id = $san['values']->id;

                $QuoteNumber = $existingData->quote_number_id_crm;
                $SalesName = $existingData->employee->full_name;
                $nameExplode = explode(' ', $SalesName);
                $SalesName = $nameExplode[0];
                $Type = $existingData->transaction_type;
                $subject = 'RequestApproval-SalesPrice-' . $QuoteNumber . '-' . $SalesName . '-' . $Type;

                $userId = $existingData->approval->employee->user->id;
                $message = $subject;
                $url = '/approval-sales-price';

                $this->addNotification($userId, $message, $url);

                $existingData->save();
            }

            $update_approval = Approval::find($approval_id[$i]);
            $update_approval->processed = 'approved';
            $update_approval->updated_by = $userId;
            $update_approval->status;

            if ($update_approval->save()) {
                $update_quote = Quote::find($data_sales_price->id);
                $update_quote->latest_status = $next_status;
                $update_quote->updated_by = $userId;
                if ($update_quote->save()) {

                    // --------------------------------------------
                    $bodyMail = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <p>Dear " . $data_sales_price->employee->full_name . ",</p>
                        <p>We are pleased to inform you that the sales price for the following quote has been approved:</p>

                        <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Approval Detail:</h3>
                         <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                            <tr style='background-color: #f0f0f0;'>
                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Approver</th>
                                 <td style='padding: 10px;'>" . $data_sales_price->approval->employee->full_name . " - " . $data_sales_price->approval->organization->position->sname . "</td>
                            </tr>
                            <tr>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime Approval</th>
                                <td style='padding: 10px;'>" . $data_sales_price->created_at . "</td>
                            </tr>
                           <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Approval Step</th>
                                <td style='padding: 10px;'>" . $data_sales_price->approval_process_sales_price . "</td>
                            </tr>
                            </table>
                        </div>
                        <br>
                     <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                              <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Request Detail:</h3>
                        <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                             <tr style='background-color: #f0f0f0;'>
                                    <th style='text-align: left; padding: 10px; font-weight: normal;'>Quote</th>
                                    <td style='padding: 10px;'>" . $data_sales_price->quote_no_crm . "</td>
                                </tr>
                                <tr>
                                     <th style='text-align: left; padding: 10px; font-weight: normal;'>Requester</th>
                                    <td style='padding: 10px;'>" . $data_sales_price->employee->full_name . "</td>
                                </tr>
                                <tr style='background-color: #f0f0f0;'>
                                 <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime</th>
                                <td style='padding: 10px;'>" . $data_sales_price->created_at . "</td>
                                </tr>
                                <tr>
                                 <th style='text-align: left; padding: 10px; font-weight: normal;'>Transaction Type</th>
                                <td style='padding: 10px;'>" . $data_sales_price->transaction_type . "</td>
                                </tr>
                                <tr style='background-color: #f0f0f0;'>
                                     <th style='text-align: left; padding: 10px; font-weight: normal;'>Opportunity Topic</th>
                                    <td style='padding: 10px;'>" . $data_sales_price->topic . "</td>
                                </tr>
                                <tr>
                                 <th style='text-align: left; padding: 10px; font-weight: normal;'>Site Triatra</th>
                                <td style='padding: 10px;'>" . $data_sales_price->workLocation->sname . "</td>
                                </tr>
                                <tr style='background-color: #f0f0f0;'>
                                 <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Sales Price</th>
                                <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_sales_price, 2) . " </td>
                                </tr>
                                <tr>
                                     <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Standard Price</th>
                                    <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_standard_price, 2) . "</td>
                               </tr>
                            </table>
                            </div>
                            <br>
                            <p style='margin-top: 20px;'>You can now proceed with the next steps in the process. Thank you!</p>
                            <br>
                            <p>Best regards,<strong><br>Sales Division<br>PT Triatra Sinergia Pratama</p></strong>
                    </div>";

                    $currentDateTime = date('Y-m-d H:i:s');
                    $Quote = $data_sales_price->quote_no_crm;
                    $SalesName = $data_sales_price->employee->full_name;
                    $nameExplode = explode(' ', $SalesName);
                    $name = $nameExplode[0];
                    $type = $data_sales_price->transaction_type;

                    $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Approval-SalesPrice-' . $Quote . '-' . $name . '-' . $type;
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'approval';

                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $subject = 'Approval-SalesPrice-' . $Quote . '-' . $name . '-' . $type;
                    $userId = $data_sales_price->approval->employee->user->id;
                    $message = $subject;
                    $url = '/approval-sales-price';

                    $this->addNotification($userId, $message, $url);

                    $newMail->save();

                    if ($next_status == 'Fully Approved') {

                        $status_token = 'on_process';
                        $limit_loop = 0;
                        while ($status_token == 'on_process' && $limit_loop < 10) {
                            $get_token_crm = $this->globalController->get_token_crm_triatra();
                            if ($get_token_crm != 'failed get token') {
                                $status_token = 'finish';
                            }
                            $limit_loop++;
                        }

                        if ($status_token == 'finish') {
                            // Do something with the response (e.g., display or process it)
                            $token = $get_token_crm;
                            $data = array(
                                "statuscode" => "168500001", // Proposed
                                "statecode" => "1" // Active
                            );

                            $url_update_sales_price_before = SystemConfig::where('id', '72')->first()->value; //dev&prod
                            $url_update_sales_price = str_replace("<quote_crm_id>", $data_sales_price->quote_number_id_crm, $url_update_sales_price_before);
                            $ch = curl_init();
                            $payload = json_encode($data);

                            curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                'Content-type: application/json',
                                'Authorization: Bearer ' . $token
                            ));

                            $response3 = curl_exec($ch);

                            if (curl_errno($ch)) {
                                return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                            }

                            curl_close($ch);

                        }
                    }

                    $status_token = 'on_process';
                    $limit_loop = 0;
                    while ($status_token == 'on_process' && $limit_loop < 10) {
                        $get_token_crm = $this->globalController->get_token_crm_triatra();
                        if ($get_token_crm != 'failed get token') {
                            $status_token = 'finish';
                        }
                        $limit_loop++;
                    }

                    if ($status_token == 'finish') {
                        // Do something with the response (e.g., display or process it)
                        $token = $get_token_crm;
                        $data = array(
                            "subject" => $next_status_for_crm,
                            "isdocument" => false,
                            "notetext" => "Quote Approval Process for " . $data_sales_price->quote_no_crm . " has been " . $next_status_for_crm,
                            "objectid_quote@odata.bind" => "/quotes(kre_quote_id='" . $data_sales_price->quote_number_id_crm . "')",
                            "objecttypecode" => "quote"
                        );

                        $url_update_sales_price = SystemConfig::where('id', '73')->first()->value; //dev&prod
                        $ch = curl_init();
                        $payload = json_encode($data);

                        curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            'Content-type: application/json',
                            'Authorization: Bearer ' . $token
                        ));

                        $response3 = curl_exec($ch);
                        if (curl_errno($ch)) {
                            return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                        }

                        curl_close($ch);

                        $data_result['success_process'][] = array('message' => "Success Update Data $data_sales_price->quote_no_crm on CRM");
                    }
                } else {
                    $data_result['error_process'][] = array('message' => "Error to Update Quote");
                    $count_error++;
                }
            } else {
                $data_result['error_process'][] = array('message' => "Error to Update Approval");
                $count_error++;
            }
        }

        if ($count_error > 0) {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['error_process']]);
        } else {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['success_process']]);
        }
    }

    public function addNotification($userId, $message, $url)
    {
        // URL API untuk mengirim notifikasi
        $notificationApiUrl = env('API1') . '/notifications';
        // Body request
        $dataNotification = [
            'userId' => $userId,
            'message' => $message,
            'url' => $url,
        ];

        // Kirim data dengan cURL
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $notificationApiUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($dataNotification));

        $responseNotification = curl_exec($ch);

        if (curl_errno($ch)) {
            Log::error('cURL error (notification): ' . curl_error($ch));
            curl_close($ch);
            return response()->json(['error' => 'Failed to send notification'], 500);
        }

        curl_close($ch);

        // Kembalikan respons dari API
        return response()->json(['message' => 'Notification sent successfully', 'response' => json_decode($responseNotification)], 200);
    }


    // Fungsi untuk mengirim notifikasi FCM
    private function sendFCMNotification($token, $message, $title = 'Approval Request', $data = [])
    {
        if (is_null($token) || empty($token) || !is_string($token)) {
            return false;
        }

        try {
            $firebase = (new Factory)
                ->withServiceAccount(base_path('firebase_credentials.json'))
                ->createMessaging();

            $cloudMessage = CloudMessage::withTarget('token', $token)
                ->withData([
                    'title' => 'Approval Request',
                    'body' => strip_tags($message),
                    'click_action' => 'NOTIFICATION_CLICK',
                    'link' => 'https://dikantor-mobile.triatra.co.id/'
                ]);

            $response = $firebase->send($cloudMessage);

            return $response;

        } catch (\Exception $e) {
            Log::error('Notification Error: ' . $e->getMessage());
            return false;
        }
    }

    public function listPendingApvSalesPrice(Request $request)
    {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */

        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $ora_id = $data_user['findOra']->id;

        // $ora_id = 3546;


        $query = "SELECT e.nrp, e.full_name, q.*
                    FROM `crm-db`.trx_quotes as q
                    JOIN `main-db`.trx_approvals as a on q.approval_id = a.id
                    JOIN `main-db`.ms_employees as e on q.employee_id = e.id
                    WHERE a.processed = 'waiting' AND a.ora_id = $ora_id AND lower(q.transaction_type) = '" . strtolower($data['transaction_type']) . "'";

        if (isset($data['search'])) {
            $query = $query . " AND (lower(q.quote_no_crm) LIKE '%" . $data['search'] . "%' OR lower(q.transaction_type) LIKE '%" . $data['search'] . "%' OR lower(e.full_name) LIKE '%" . $data['search'] . "%' OR lower(q.topic) LIKE '%" . $data['search'] . "%')";
        }

        if (isset($data['filter'])) {
            if ($data['filter'] != 0) {
                $filter_start = date("Y-m-d", strtotime($data['filter'] . "-01 00:00:00"));
                $filter_stop = date('Y-m-d', strtotime($filter_start . 'last day of this month'));

                $query = $query . " AND q.created_at >= '" . $filter_start . "' AND q.created_at <= '" . $filter_stop . " 23:59:59'";
            }
        }

        $query = $query . " ORDER BY a.id DESC";

        $data_approvals = DB::connection('main')->select($query);


        return response()->json(['status' => 200, 'values' => $data_approvals]);
    }

    public function rejectSalesPrice(Request $request)
    {
        $data = $request->all();
        $result_values['message'] = 'start_program';

        $data_result = array();
        $data_result['error_process'] = array();
        $data_result['success_process'] = array();
        $count_error = 0;

        $userId = $request->attributes->get('userAuth');
        // $userId = 2965;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        $user = User::find($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }

        $approval_id = explode(",", $data['approval_id']);

        for ($i = 0; $i < count($approval_id); $i++) {
            $data_sales_price = Quote::where('approval_id', '=', $approval_id[$i])->first();
            $SalesName = $data_sales_price->employee->full_name;
            $nameExplode = explode(' ', $SalesName);

            switch ($data_sales_price->latest_status) {
                case 'Submitted':  // proses rejected di Site Manager
                    $next_status = 'Reject Site Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Site Mng': // proses rejected di Sales Manager HO
                    $next_status = 'Reject Sales Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Sales Mng': // proses rejected di Mkt Manager HO
                    $next_status = 'Rejected Mkt Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Mkt Mng': // proses rejected di Mkt Div Head HO
                    $next_status = 'Rejected Mkt Div';
                    $name = $nameExplode[0];
                    break;
                default:
                    $next_status = 'Rejected';
                    break;
            }


            $fcm_token = $user->fcm_token;

            if (!is_null($fcm_token) && !empty($fcm_token) && is_string($fcm_token)) {
                try {
                    $this->sendFCMNotification($fcm_token, $message);
                } catch (\Exception $e) {
                    //
                }
            }

            $message = 'Sales Price has been rejected.';
            $this->sendFCMNotification($fcm_token, $message);

            $bodyMail = "
                        <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <p>Dear " . $data_sales_price->employee->full_name . "</p>
                        <p>We regret to inform you that the sales price for the following quote has been rejected:</p>

                        <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                <img src='https://ui-avatars.com/api/?name=" . $data_sales_price->approval->employee->full_name . "'
                                    alt='" . $data_sales_price->approval->employee->full_name . "'
                                    style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                <div>
                                <strong style='display: block;'>" . $data_sales_price->approval->employee->full_name . "</strong>
                                <span style='color: #888;'>Requester</span>
                            </div>
                        </div>


                        <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Approval Detail:</h3>
                         <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                          <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Approver</th>
                                <td style='padding: 10px;'>" . $data_sales_price->approval->employee->full_name . "</td>
                            </tr>
                            <tr>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime Approval</th>
                                <td style='padding: 10px;'>" . $data_sales_price->created_at . "</td>
                            </tr>
                             <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Approval Step</th>
                                <td style='padding: 10px;'>" . $data_sales_price->approval_process_sales_price . "</td>
                            </tr>
                        </table>
                        </div>

                        <br>
                          <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                <img src='https://ui-avatars.com/api/?name=" . $data_sales_price->employee->full_name . "'
                                    alt='" . $data_sales_price->employee->full_name . "'
                                    style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                <div>
                                <strong style='display: block;'>" . $data_sales_price->employee->full_name . "</strong>
                                <span style='color: #888;'>Requester</span>
                            </div>
                        </div>


                         <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Request Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                             <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Quote</th>
                                <td style='padding: 10px;'>" . $data_sales_price->quote_no_crm . "</td>
                            </tr>
                            <tr>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Requester</th>
                                <td style='padding: 10px;'>" . $data_sales_price->employee->full_name . "</td>
                            </tr>
                             <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime</th>
                                <td style='padding: 10px;'>" . $data_sales_price->created_at . "</td>
                            </tr>
                            <tr>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Transaction Type</th>
                                <td style='padding: 10px;'>" . $data_sales_price->transaction_type . "</td>
                            </tr>
                             <tr style='background-color: #f0f0f0;'>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Opportunity Topic</th>
                                <td style='padding: 10px;'>" . $data_sales_price->topic . "</td>
                            </tr>
                            <tr>
                               <th style='text-align: left; padding: 10px; font-weight: normal;'>Site Triatra</th>
                                <td style='padding: 10px;'>" . $data_sales_price->workLocation->sname . "</td>
                            </tr>
                            <tr style='background-color: #f0f0f0;'>
                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Sales Price</th>
                                <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_sales_price, 2) . " </td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Standard Price</th>
                                <td style='padding: 10px;'> " . $data_sales_price->currency . " " . number_format($data_sales_price->total_standard_price, 2) . "</td>
                            </tr>

                        </table>
                        <div>
                        <br>
                        <p>Please review the feedback and revise the sales price accordingly. Thank you for your prompt attention to this matter. Thank you!</p>
                        <br>
                        <br>
                        <p>Best regards,<strong><br>Sales Division<br>PT Triatra Sinergia Pratama</p></strong>
                    </div>
            ";


            $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();

            $currentDateTime = date('Y-m-d H:i:s');
            $Quote = $data_sales_price->quote_no_crm;
            $type = $data_sales_price->transaction_type;

            $newMail = new EmailQueue;
            $newMail->recipient_email = $findEmployee->office_email;
            $newMail->subject = 'Rejected-SalesPrice-' . $Quote . '-' . $name . '-' . $type;
            $newMail->user_id_target = $findEmployee->user_id;
            $newMail->email_body_custom = $bodyMail;
            $newMail->action_from = 'approval';
            $newMail->status_send = false;
            $newMail->created_by = $userId;
            $newMail->created_at = $currentDateTime;
            $newMail->updated_at = $currentDateTime;

            $subject = 'Rejected-SalesPrice-' . $Quote . '-' . $name . '-' . $type;
            $userId = $data_sales_price->approval->employee->user->id;
            $message = $subject;
            $url = '/approval-sales-price';

            $this->addNotification($userId, $message, $url);

            $newMail->save();


            $update_approval = Approval::find($approval_id[$i]);
            $update_approval->processed = 'rejected';
            $update_approval->updated_by = $userId;

            if ($update_approval->save()) {
                $update_quote = Quote::find($data_sales_price->id);
                $update_quote->latest_status = $next_status;
                $update_quote->updated_by = $userId;
                if ($update_quote->save()) {

                    $status_token = 'on_process';
                    $limit_loop = 0;
                    while ($status_token == 'on_process' && $limit_loop < 10) {
                        $get_token_crm = $this->globalController->get_token_crm_triatra();
                        if ($get_token_crm != 'failed get token') {
                            $status_token = 'finish';
                            // break;
                        }
                        $limit_loop++;
                    }

                    // return $get_token_crm;
                    // exit();

                    if ($status_token == 'finish') {
                        // Do something with the response (e.g., display or process it)
                        $token = $get_token_crm;
                        $data = array(
                            "statuscode" => "168500003", // Rejected
                            "statecode" => "0" // Draft
                        );

                        $url_update_sales_price_before = SystemConfig::where('id', '72')->first()->value; //dev&prod
                        $url_update_sales_price = str_replace("<quote_crm_id>", $data_sales_price->quote_number_id_crm, $url_update_sales_price_before);
                        $ch = curl_init();
                        $payload = json_encode($data);

                        curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            'Content-type: application/json',
                            'Authorization: Bearer ' . $token
                        ));

                        $response3 = curl_exec($ch);
                        if (curl_errno($ch)) {
                            return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                        }

                        curl_close($ch);
                        $decode3 = json_decode($response3);

                        // if (isset($decode3->error)) {
                        //     // Handle the case where the cURL request failed
                        //     // echo "Failed to send the request (Update SRO Status - Oppty)".$decode2->value[$i]->kre_sronosap.").\r\n";
                        //     // print_r($decode3->error);
                        //     $data_result['error_process'][] = array('message' => "error quote crm : " . $decode3->error);
                        //     $count_error++;
                        // } else {
                        // }
                        $status_token = 'on_process';
                        $limit_loop = 0;
                        while ($status_token == 'on_process' && $limit_loop < 10) {
                            $get_token_crm = $this->globalController->get_token_crm_triatra();
                            if ($get_token_crm != 'failed get token') {
                                $status_token = 'finish';
                                // break;
                            }
                            $limit_loop++;
                        }

                        // return $get_token_crm;
                        // exit();

                        if ($status_token == 'finish') {
                            // Do something with the response (e.g., display or process it)
                            $token = $get_token_crm;
                            $data = array(
                                "subject" => $next_status,
                                "isdocument" => false,
                                "notetext" => "Quote Approval Process for " . $data_sales_price->quote_no_crm . " has been " . $next_status,
                                "objectid_quote@odata.bind" => "/quotes(kre_quote_id='" . $data_sales_price->quote_number_id_crm . "')",
                                "objecttypecode" => "quote"
                            );

                            $url_update_sales_price = SystemConfig::where('id', '73')->first()->value; //dev&prod
                            $ch = curl_init();
                            $payload = json_encode($data);

                            curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                'Content-type: application/json',
                                'Authorization: Bearer ' . $token
                            ));

                            $response3 = curl_exec($ch);
                            if (curl_errno($ch)) {
                                return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                            }

                            curl_close($ch);
                            // $decode3 = json_decode($response3);

                            // if (isset($decode3->error)) {
                            //     // Handle the case where the cURL request failed
                            //     // echo "Failed to send the request (Update SRO Status - Oppty)".$decode2->value[$i]->kre_sronosap.").\r\n";
                            //     // print_r($decode3->error);
                            //     $data_result['error_process'][] = array('message' => "error log crm : " . $decode3->error);
                            //     $count_error++;
                            // } else {
                            // }
                            $data_result['success_process'][] = array('message' => "Success Update Data $data_sales_price->quote_no_crm on CRM");
                        }
                    }
                } else {
                    $data_result['error_process'][] = array('message' => "Error to Update Quote");
                    $count_error++;
                }
            } else {
                $data_result['error_process'][] = array('message' => "Error to Update Approval");
                $count_error++;
            }
        }

        if ($count_error > 0) {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['error_process']]);
        } else {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['success_process']]);
        }

    }

    private function approvePCR($existingData, $userId, $approvalData, Request $request, $remarks)
    {
        $resultError = "Oops! There is an Error.";
        $errorMessage = 'Error Description: ';
        $existingData->updated_by = $userId;
        $existingDataPCR = PriceCalculationRequest::with(['approval.organization.position', 'quote.employee', 'contract'])
            ->findOrFail($approvalData->trx_id);

        $resultError = "Oops! There is an Error.";
        $errorMessage = 'Error Description: PCR ID ' . $existingDataPCR->pcr_header_id_crm . ' ';

        if ($existingDataPCR->latest_status != "Submitted by Sales") {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'PCR is not in the correct status!';
            return $data;
        }

        // Update to crm
        $status_token = 'on_process';
        $limit_loop = 0;
        while ($status_token == 'on_process' && $limit_loop < 10) {
            $get_token_crm = $this->globalController->get_token_crm_triatra();
            if ($get_token_crm != 'failed get token') {
                $status_token = 'finish';
            }
            $limit_loop++;
        }

        if ($status_token != 'finish') {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'Failed to get crm token!';
            return $data;
        }

        $token = $get_token_crm;

        $payload = array(
            'kre_validity_to' => null,
            'kre_pricing_date' => null,
            'kre_pcr_status' => 2, // Confirmed
            'kre_lead_time' => null,
            'kre_delivery_term' => null,
            'kre_waranty' => null,
            'kre_url_attachment' => null,
        );
        $payload = json_encode($payload);

        // Update PCR
        $url = SystemConfig::where('id', '84')->first()->value; //dev&prod
        $url = str_replace('<pcr_header_id_crm>', $existingDataPCR->pcr_header_id_crm, $url);
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL CRM Update PCR error: ' . curl_error($ch);
            return $data;

        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
        $position = $existingDataPCR->approval->organization->position->sname;

        $latest_status = "Approved by ";

        $positionMappings = [];
        foreach (explode('|', $systemConfigPosition) as $mapping) {
            list($code, $name) = explode(':', $mapping);
            $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
        }

        if (isset($positionMappings[$position])) {
            $latest_status .= $positionMappings[$position];
        } else {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'You are not allowed to approve this data';
            return $data;
        }

        $existingDataPCR->latest_status = $latest_status;
        $existingDataPCR->pcr_approval_remarks = $remarks;
        $existingDataPCR->updated_by = $userId;
        $existingDataPCR->save();

        // Create Annotation
        $payload = array(
            'subject' => $latest_status,
            'isdocument' => false,
            'notetext' => "PCR Approval Process for " . $existingDataPCR->pcr_header_id_crm . " has been approved by " . $existingDataPCR->quote->approval->organization->position->sname,
            'objectid_kre_price_calculation_request_header@odata.bind' => "/kre_price_calculation_request_headers(kre_pcr_header_id='" . $existingDataPCR->pcr_header_id_crm . "')",
            'objecttypecode' => "kre_price_calculation_request_header"
        );
        $payload = json_encode($payload);

        $url = SystemConfig::where('id', '73')->first()->value; //dev&prod
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL Create Annotation error: ' . curl_error($ch);
            return $data;
        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingDataPCR->update([
                'updated_at' => Carbon::now(),
                'updated_by' => $userId,
                'integration_status' => 'fail to crm',
            ]);

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $quote = Quote::where('id', $existingDataPCR->quote_id)->first();
        $quote->latest_status = $latest_status;
        $quote->save();

        DB::commit();

        $findEmployee = Employee::where('user_id', $existingDataPCR->created_by)->first();
        if (!$findEmployee) {
            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'No employee found!';
            return $data;
        }

        $approver = Employee::where('user_id', $existingDataPCR->approval->updated_by)->first();

        $bodyMail = "
                        <div style='margin: 20px; font-family: Arial, sans-serif;'>
                            <p>Dear " . $existingDataPCR->quote->employee->full_name . ",</p>
                            <p>We are pleased to inform you that your price calculation request for the following product/service has been confirmed as a valid request.</p>
                            <p>The price calculation process will now proceed.</p>
                            <h3>Approval Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Approver</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $existingDataPCR->quote->approval->organization->position->sname . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->approval->updated_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Status</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->latest_status . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Remarks</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_approval_remarks . "</td>
                                </tr>
                            </table>

                            <br>
                            <br>

                            <h3>Request Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Quote ID</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->quote_id_crm . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Quote No</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->quote_no_crm . "</td>
                                </tr>" .
                                ($existingDataPCR->contract_id != null ?
                                ("<tr>
                                    <th style='text-align: left; padding: 8px;'>Contract ID</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->contract->contract_number_header_crm_id . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Name</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->contract->contract_name . "</td>
                                </tr>") : "")
                                . "<tr>
                                    <th style='text-align: left; padding: 8px;'>PCR ID</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_header_id_crm . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>PCR Description</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_description . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Requester</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->employee->full_name . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->created_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Business Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->business_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->transaction_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->topic . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->workLocation->sname . "</td>
                                </tr>
                            </table>
                            <br>
                            <p>Thank you for ensuring the completeness of the request.</p>
                            <br>
                            <p>Thank you!</p>
                            <strong><p>Best regards,<br>Marketing Division<br>PT Triatra Sinergia Pratama</p></strong>
                        </div>
                    ";

        $currentDateTime = date('Y-m-d H:i:s');
        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->subject = "Confirmed-Price Calculation Request-" . $existingDataPCR->quote->transaction_type . "-" . $existingDataPCR->pcr_header_id_crm . "-" . $existingDataPCR->quote->employee->full_name;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();

        $data['status'] = 200;
        $data['result'] = "Price Calculation Request Successfully Approved";
        $data['message'] = '';
        return $data;
    }

    private function rejectPCR($existingData, $userId, $approvalData, $remarks)
    {
        $existingData->updated_by = $userId;
        $existingDataPCR = PriceCalculationRequest::with(['approval.organization.position', 'quote.employee', 'contract'])
            ->findOrFail($approvalData->trx_id);

        $resultError = "Oops! There is an Error.";
        $errorMessage = 'Error Description: PCR ID ' . $existingDataPCR->pcr_header_id_crm . ' ';

        if ($existingDataPCR->latest_status != "Submitted by Sales") {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'PCR is not in the correct status!';
            return $data;
        }

        // Update to crm
        $status_token = 'on_process';
        $limit_loop = 0;
        while ($status_token == 'on_process' && $limit_loop < 10) {
            $get_token_crm = $this->globalController->get_token_crm_triatra();
            if ($get_token_crm != 'failed get token') {
                $status_token = 'finish';
            }
            $limit_loop++;
        }

        if ($status_token != 'finish') {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'Failed to get crm token!';
            return $data;
        }
        $token = $get_token_crm;

        $payload = array(
            'kre_validity_to' => null,
            'kre_pricing_date' => null,
            'kre_pcr_status' => 5,
            'kre_lead_time' => null,
            'kre_delivery_term' => null,
            'kre_waranty' => null,
            'kre_url_attachment' => null,
        );
        $payload = json_encode($payload);

        // Update PCR Detail
        $url = SystemConfig::where('id', '84')->first()->value; //dev&prod
        $url = str_replace('<pcr_header_id_crm>', $existingDataPCR->pcr_header_id_crm, $url);
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL CRM Update PCR error: ' . curl_error($ch);
            return $data;
        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
        $position = $existingDataPCR->approval->organization->position->sname;

        $latest_status = "Rejected by ";

        $positionMappings = [];
        foreach (explode('|', $systemConfigPosition) as $mapping) {
            list($code, $name) = explode(':', $mapping);
            $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
        }

        if (isset($positionMappings[$position])) {
            $latest_status .= $positionMappings[$position];
        } else {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'You are not allowed to approve this data';
            return $data;
        }

        $existingDataPCR->latest_status = $latest_status;
        $existingDataPCR->pcr_approval_remarks = $remarks;
        $existingDataPCR->updated_by = $userId;
        $existingDataPCR->save();

        // Create Annotation
        $payload = array(
            'subject' => $latest_status,
            'isdocument' => false,
            'notetext' => "PCR Approval Process for " . $existingDataPCR->pcr_header_id_crm . " has been rejected by " . $existingDataPCR->quote->approval->organization->position->sname,
            'objectid_kre_price_calculation_request_header@odata.bind' => "/kre_price_calculation_request_headers(kre_pcr_header_id='" . $existingDataPCR->pcr_header_id_crm . "')",
            'objecttypecode' => "kre_price_calculation_request_header"
        );
        $payload = json_encode($payload);

        $url = SystemConfig::where('id', '73')->first()->value; //dev&prod
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL Create Annotation error: ' . curl_error($ch);
            return $data;
        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $quote = Quote::where('id', $existingDataPCR->quote_id)->first();
        $quote->latest_status = $latest_status;
        $quote->save();

        DB::commit();

        $findEmployee = Employee::where('user_id', $existingDataPCR->created_by)->first();
        if (!$findEmployee) {
            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'No employee found!';
            return $data;
        }

        $approver = Employee::where('user_id', $existingDataPCR->approval->updated_by)->first();

        $bodyMail = "
                        <div style='margin: 20px; font-family: Arial, sans-serif;'>
                        <p>Dear " . $existingDataPCR->quote->employee->full_name . "</p>
                        <p>We regret to inform you that your price calculation request for the following product/service has been rejected due to incomplete information in your submission.</p>

                        <h3>Approval Detail:</h3>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <th style=' text-align: left; padding: 8px;'>Approver</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $existingDataPCR->quote->approval->organization->position->sname . "</td>
                            </tr>
                            <tr>
                                <th style=' text-align: left; padding: 8px;'>Datetime Approval</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->approval->updated_at . "</td>
                            </tr>
                            <tr>
                                <th style=' text-align: left; padding: 8px;'>Status</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->latest_status . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Remarks</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_approval_remarks . "</td>
                            </tr>
                        </table>
                        <br><br>
                        <h3>Request Detail:</h3>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Quote ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->quote_id_crm . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Quote No</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->quote_no_crm . "</td>
                            </tr>" .
                            ($existingDataPCR->contract_id != null ?
                            ("<tr>
                                <th style='text-align: left; padding: 8px;'>Contract ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->contract->contract_number_header_crm_id . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Contract Name</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->contract->contract_name . "</td>
                            </tr>") : "")
                            . "<tr>
                                <th style='text-align: left; padding: 8px;'>PCR ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_header_id_crm . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>PCR Description</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->pcr_description . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Requester</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->employee->full_name . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Datetime</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->created_at . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Business Type</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->business_type . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->transaction_type . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->topic . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataPCR->quote->workLocation->sname . "</td>
                            </tr>
                        </table>
                        <br>
                        <p>Please provide the necessary information and submit a new request for price calculation.</p>
                        <br>
                        <p>Thank you!</p>
                        <br>
                        <strong><p>Best regards,<br>Marketing Division<br>PT Triatra Sinergia Pratama</p></strong>
                    </div>
            ";

        $findEmployee = Employee::where('id', $existingDataPCR->quote->employee_id)->first();

        $currentDateTime = date('Y-m-d H:i:s');

        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->subject = 'Rejected-Price Calculation Request-' . $existingDataPCR->quote->transaction_type . "-" . $existingDataPCR->pcr_header_id_crm . "-" . $existingDataPCR->quote->employee->full_name;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();

        $data['status'] = 200;
        $data['result'] = "Price Calculation Request Successfully Rejected";
        $data['message'] = '';
        return $data;
    }

    public function approveSPK($existingData, $userId, $approvalData, $remarks)
    {
        $existingData->updated_by = $userId;
        $existingDataSPK = WorkOrderLetter::with(['approval.organization.position', 'quote.quoteProduct', 'quote.employee'])
            ->findOrFail($approvalData->trx_id);

        $resultError = "Oops! There is an Error.";
        $errorMessage = 'Error Description: SPK ID ' . $existingDataSPK->spk_header_id_crm . ' ';

        if ($existingDataSPK->latest_status != "Submitted by Sales") {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'SPK is not in the correct status!';
            return $data;
        }

        // Get CRM Token
        $status_token = 'on_process';
        $limit_loop = 0;
        while ($status_token == 'on_process' && $limit_loop < 10) {
            $get_token_crm = $this->globalController->get_token_crm_triatra();
            if ($get_token_crm != 'failed get token') {
                $status_token = 'finish';
            }
            $limit_loop++;
        }

        if ($status_token != 'finish') {
            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'Failed to get crm token!';
            return $data;
        }

        $token = $get_token_crm;

        // Get Dikantor token untuk akses API create SRO
        $payload = array(
            'nrp' => "EKT7A5XZ",
            'source' => "EXT - CRM - MII"
        );
        $payload = json_encode($payload);

        $url = env('API1') . '/auth/ext-login';
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-type: application/json'));

        $response3 = curl_exec($ch);
        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        if (!$response3 && $decode3->status != '200') {
            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL Ext login error: ' . curl_error($ch);
            return $data;
        }

        // Create SRO
        $workLocation = WorkLocation::where('id', $existingDataSPK->quote->work_location_id)->first();
        $orderType = "";
        $pmactivityType = "";

        $createSROConfig = SystemConfig::where('id', 91)->first();
        $planGroup = SystemConfig::where('id', 92)->first();
        $requiredSerialNumberTransactionType = SystemConfig::where('id', 90)->first();

        // Parsing $createSROConfig ke dalam array
        $configArray = [];
        $configItems = explode('|', $createSROConfig->value);
        foreach ($configItems as $item) {
            list($type, $values) = explode(':', $item);
            list($orderTypeValue, $pmActivityTypeValue) = explode(',', $values);
            $configArray[$type] = [
                'orderType' => $orderTypeValue,
                'pmActivityType' => $pmActivityTypeValue,
            ];
        }

        $transactionType = $existingDataSPK->quote->transaction_type ?? null;

        if (array_key_exists($transactionType, $configArray)) {
            $orderType = $configArray[$transactionType]['orderType'];
            $pmactivityType = $configArray[$transactionType]['pmActivityType'];
        } else {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'SRO system config for the current transaction type is not found!';
        }

        if ($transactionType == $requiredSerialNumberTransactionType->value && !$existingDataSPK->quote->quoteProduct[0]->serial_number_product) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $existingDataSPK->integration_status = "fail to sap";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL Create SRO error: No data serial number product!';
            return $data;
        }

        $customer = Customer::where("id", $existingDataSPK->quote->customer_id)->first();

        $payload = array(
            "order_type" => $orderType,
            "planning_plant" => explode(" - ", $workLocation->sname)[0],
            "main_work_center" => "SERVICE",
            "plant" => explode(" - ", $workLocation->sname)[0],
            "pm_activity_type" => $pmactivityType,
            "plan_group" => $planGroup->value,
            "start_date" => date("Ymd"),
            "finish_date" => date("Ymd"),
            "equipment" => $existingDataSPK->quote->quoteProduct[0]->serial_number_product,
            "serial_no" => $existingDataSPK->quote->quoteProduct[0]->serial_number_product,
            "device_data" => $existingDataSPK->work_reference,
            "sales_price_from_crm" => $existingDataSPK->total_sales_price,
            "cogs_from_crm" => $existingDataSPK->total_cogs,
            "crm_order" => $existingDataSPK->spk_header_id_crm,
            "inquiry_number" => $existingDataSPK->quote->opportunity_id_crm,
            "cust_ref" => $existingDataSPK->work_reference,
            "sro_description" => $existingDataSPK->quote->topic,
            "cust_code" => $customer->code
        );
        $payload = json_encode($payload);

        $url = env('API2') . '/serviceorders/create';
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $decode3->values->accessToken,
        ));

        $response3 = curl_exec($ch);
        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $existingDataSPK->integration_status = "fail to sap";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error sap : " . $decode3->error->message;
            return $data;
        }

        if ($decode3 && isset($decode3->data->result) && is_string($decode3->data->result)) {
            $resultPrefix = explode(":", $decode3->data->result)[0] ?? null;
            $messagePrefix = explode(":", $decode3->data->message)[0] ?? null;

            if ($resultPrefix == "error" || $messagePrefix == "error") {
                $existingData->processed = 'waiting';
                $existingData->save();

                $existingDataSPK->integration_status = "fail to sap";
                $existingDataSPK->updated_by = $userId;
                $existingDataSPK->save();

                $data['status'] = 500;
                $data['result'] = $resultError;
                $data['message'] = $errorMessage . "error sap : "
                    . ($resultPrefix == "error" ? $decode3->data->message : $decode3->data->result);
                return $data;
            }
        }

        if (!$response3 && $decode3->status != '200') {
            $existingDataSPK->integration_status = "fail to sap";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL Create SRO error: ' . curl_error($ch);
            return $data;
        }

        // Update SPK
        $sroNumber = $decode3->data->result->sro_number_sap;
        $sroStatus = $decode3->data->result->sro_status_sap;

        if ($sroStatus != "CRTD") {
            $existingDataSPK->integration_status = "fail to sap";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'Create SRO error: SRO number is not created';
            return $data;
        }

        $payload = array(
            'kre_sro_status@odata.bind' => "/kre_sro_statuses(kre_sro_status_code='$sroStatus')",
            'kre_sro_number' => $sroNumber,
            'statecode' => 0, // Active
        );
        $payload = json_encode($payload);

        $url = SystemConfig::where('id', '86')->first()->value; //dev&prod
        $url = str_replace('<spk_header_id_crm>', $existingDataSPK->spk_header_id_crm, $url);
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL CRM Update SPK error: ' . curl_error($ch);
            return $data;
        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
        $position = $existingDataSPK->approval->organization->position->sname;

        $latest_status = "Approved by ";

        if ($existingDataSPK->quote->transaction_type == "Ordinary") {
            $latest_status .= "system";
        } else {
            $positionMappings = [];
            foreach (explode('|', $systemConfigPosition) as $mapping) {
                list($code, $name) = explode(':', $mapping);
                $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
            }

            if (isset($positionMappings[$position])) {
                $latest_status .= $positionMappings[$position];
            } else {
                $existingData->processed = 'waiting';
                $existingData->save();

                $data['status'] = 400;
                $data['result'] = $resultError;
                $data['message'] = $errorMessage . 'You are not allowed to approve this data';
                return $data;
            }
        }

        $existingDataSPK->latest_status = $latest_status;
        $existingDataSPK->spk_approval_remarks = $remarks;
        $existingDataSPK->updated_by = $userId;
        $existingDataSPK->sro_number_sap = $sroNumber;
        $existingDataSPK->sro_status_sap = $sroStatus;
        $existingDataSPK->integration_status = "success to crm";
        $existingDataSPK->save();

        $quote = Quote::where('id', $existingDataSPK->quote_id)->first();
        $quote->latest_status = $latest_status;
        $quote->save();
        DB::commit();

        $findEmployee = Employee::where('user_id', $existingDataSPK->created_by)->first();
        if (!$findEmployee) {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'No employee found!';
            return $data;
        }

        $bodyMail = '';

        if ($existingDataSPK->quote->transaction_type == 'Ordinary') {
            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                    <p>Dear " . $existingDataSPK->quote->employee->full_name . ",</p>
                    <p>We are pleased to inform you that the service order (SPK) for the following ordinary transaction has been automatically approved by the system. The service order has also been successfully created in SAP.</p>
                    <h3>Approval Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Approver</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->latest_status . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->approval->updated_at . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Status</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->latest_status . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Remarks</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_approval_remarks . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Service Order SAP</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->sro_number_sap . "</td>
                        </tr>
                    </table>

                    <br>
                    <br>

                    <h3>Request Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_header_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK Description</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_description . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->quote_no_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Requester</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->employee->full_name . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Datetime</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->created_at . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Business Type</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->business_type . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->transaction_type . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->topic . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->workLocation->sname . "</td>
                        </tr>
                    </table>
                    <br>
                    <p>You can now proceed with the next steps in the process.</p>
                    <br>
                    <p>Thank you!</p>
                    <strong><p>Best regards,<br>Product Support Department<br>PT Triatra Sinergia Pratama</p></strong>
                </div>
            ";
        } else {
            $approver = Employee::where('user_id', $existingDataSPK->approval->updated_by)->first();
            $data_user = $this->globalController->get_info_user($existingDataSPK->approval->updated_by);
            $positionId = $data_user['findOra']->position_id;
            $approverPosition = Position::where('id', $positionId)->first();

            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                    <p>Dear " . $existingDataSPK->quote->employee->full_name . ",</p>
                    <p>We are pleased to inform you that the service order (SPK) for the following transaction has been approved. The service order has also been successfully created in SAP.</p>
                    <h3>Approval Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Approver</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $approverPosition->sname . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->approval->updated_at . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Status</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->latest_status . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Remarks</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_approval_remarks . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Service Order SAP</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->sro_number_sap . "</td>
                        </tr>
                    </table>

                    <br>
                    <br>

                    <h3>Request Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->quote_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote No</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->quote_no_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_header_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK Description</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_description . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Requester</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->employee->full_name . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Datetime</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->created_at . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Business Type</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->business_type . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->transaction_type . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->topic . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->workLocation->sname . "</td>
                        </tr>
                    </table>
                    <br>
                    <p>Thank you for ensuring the completeness of the request.</p>
                    <br>
                    <p>Thank you!</p>
                    <strong><p>Best regards,<br>Product Support Department<br>PT Triatra Sinergia Pratama</p></strong>
                </div>
            ";
        }

        $currentDateTime = date('Y-m-d H:i:s');
        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->subject = "Approved-SPK-" . $existingDataSPK->quote->transaction_type . "-" . $existingDataSPK->spk_header_id_crm . "-" . $existingDataSPK->quote->employee->full_name;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();

        $data['status'] = 200;
        $data['result'] = "SPK Successfully Approved\nSRO NUMBER: $sroNumber";
        $data['message'] = "";
        return $data;
    }

    private function rejectSPK($existingData, $userId, $approvalData, $remarks)
    {
        $existingData->updated_by = $userId;
        $existingDataSPK = WorkOrderLetter::with(['approval.organization.position', 'quote.employee'])
            ->findOrFail($approvalData->trx_id);

        $resultError = "Oops! There is an Error.";
        $errorMessage = 'Error Description: SPK ID ' . $existingDataSPK->spk_header_id_crm . ' ';

        if (is_string($existingDataSPK->integration_status) && str_contains($existingDataSPK->integration_status, "fail to")) {
            $existingDataSPK->integration_status = "rejected after approval failed";
        }

        if ($existingDataSPK->latest_status != "Submitted by Sales") {
            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'SPK is not in the correct status!';
            return $data;
        }

        // Update to crm
        $status_token = 'on_process';
        $limit_loop = 0;
        while ($status_token == 'on_process' && $limit_loop < 10) {
            $get_token_crm = $this->globalController->get_token_crm_triatra();
            if ($get_token_crm != 'failed get token') {
                $status_token = 'finish';
            }
            $limit_loop++;
        }

        if ($status_token != 'finish') {
            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'Failed to get crm token!';
            return $data;
        }
        $token = $get_token_crm;

        $payload = array(
            'kre_sro_status@odata.bind' => null,
            'kre_sro_number' => null,
            'statecode' => 1, // Inactive
        );
        $payload = json_encode($payload);

        // Update SPK Detail
        $url = SystemConfig::where('id', '86')->first()->value; //dev&prod
        $url = str_replace('<spk_header_id_crm>', $existingDataSPK->spk_header_id_crm, $url);
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer ' . $token
        ));

        $response3 = curl_exec($ch);
        if (curl_errno($ch)) {
            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'cURL CRM Update SPK error: ' . curl_error($ch);
            return $data;
        }

        curl_close($ch);
        $decode3 = json_decode($response3);

        if (isset($decode3->error)) {
            // Handle the case where the cURL request failed
            $existingData->processed = 'waiting';
            $existingData->save();

            $existingDataSPK->integration_status = "fail to crm";
            $existingDataSPK->updated_by = $userId;
            $existingDataSPK->save();

            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
            return $data;
        }

        $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
        $position = $existingDataSPK->approval->organization->position->sname;

        $latest_status = "Rejected by ";
        $positionMappings = [];
        foreach (explode('|', $systemConfigPosition) as $mapping) {
            list($code, $name) = explode(':', $mapping);
            $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
        }

        if (isset($positionMappings[$position])) {
            $latest_status .= $positionMappings[$position];
        } else {
            $existingData->processed = 'waiting';
            $existingData->save();

            $data['status'] = 400;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'You are not allowed to reject this data';
            return $data;
        }

        $existingDataSPK->latest_status = $latest_status;
        $existingDataSPK->spk_approval_remarks = $remarks;
        $existingDataSPK->updated_by = $userId;
        $existingDataSPK->save();

        $quote = Quote::where('id', $existingDataSPK->quote_id)->first();
        $quote->latest_status = $latest_status;
        $quote->save();

        DB::commit();

        $findEmployee = Employee::where('user_id', $existingDataSPK->created_by)->first();
        if (!$findEmployee) {
            $data['status'] = 500;
            $data['result'] = $resultError;
            $data['message'] = $errorMessage . 'No employee found!';
            return $data;
        }

        $approver = Employee::where('user_id', $existingDataSPK->approval->updated_by)->first();
        $data_user = $this->globalController->get_info_user($existingDataSPK->approval->updated_by);
        $positionId = $data_user['findOra']->position_id;
        $approverPosition = Position::where('id', $positionId)->first();

        $bodyMail = "
                        <div style='margin: 20px; font-family: Arial, sans-serif;'>
                            <p>Dear " . $existingDataSPK->quote->employee->full_name . ",</p>
                            <p>We regret to inform you that the service order (SPK) for the following transaction has been rejected. Please review the details below and address any issues before resubmitting.</p>
                            <h3>Approval Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Approver</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $approverPosition->sname . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->approval->updated_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Status</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->latest_status . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Remarks</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_approval_remarks . "</td>
                                </tr>
                            </table>

                            <br>
                            <br>

                            <h3>Request Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Quote ID</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->quote_id_crm . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Quote No</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->quote_no_crm . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>SPK ID</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->spk_header_id_crm . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Requester</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->employee->full_name . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->created_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Business Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->business_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->transaction_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->topic . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataSPK->quote->workLocation->sname . "</td>
                                </tr>
                            </table>
                            <br>
                            <p>Please make the necessary adjustments and resubmit the SPK for approval.</p>
                            <br>
                            <p>Thank you for your understanding.</p>
                            <strong><p>Best regards,<br>Product Support Department<br>PT Triatra Sinergia Pratama</p></strong>
                        </div>
                        ";

        $currentDateTime = date('Y-m-d H:i:s');
        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->subject = "Rejected-SPK-" . $existingDataSPK->quote->transaction_type . '-' . $existingDataSPK->spk_header_id_crm . "-" . $existingDataSPK->quote->employee->full_name;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();

        $data['status'] = 200;
        $data['result'] = "SPK Successfully Rejected";
        $data['message'] = '';
        return $data;
    }

    public function addContracts(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'owner' => 'required|string',
            'sold_to_party' => 'required|string',
            'site_triatra' => 'required|string',
            'quote_number_id_crm' => 'required|string',
            'contract_number_header_crm_id' => 'required|string',
            'contract_name' => 'required|string',
            'business_type' => 'required|string',
            'transaction_type' => 'required|string',
            'transaction_sub_type' => 'required|string',
            'service_category' => 'nullable|string',
            'currency' => 'required|string',
            'start_date' => 'required|date_format:Ymd',
            'expired_date' => 'required|date_format:Ymd',
            'contract_period' => 'required|integer',
            'last_billing_period' => 'required|date_format:Ymd',
            'contract_status' => 'required|string',
            'attachment_draft_contract' => 'nullable|url',
            'items' => 'required|array',
            'items.*.contract_product_number_crm_id' => 'required|string',
            'items.*.product_type' => 'nullable|string',
            'items.*.material_type' => 'required|string',
            'items.*.material_group' => 'required|string',
            'items.*.part_number' => 'required|string',
            'items.*.product_name' => 'required|string',
            'items.*.customer_material_number' => 'required|string',
            'items.*.unit' => 'required|string',
            'items.*.product_description' => 'nullable|string',
            'items.*.storage_location' => 'nullable|string',
            'items.*.quantity' => 'required|integer',
            'items.*.quantity_min' => 'required|integer',
            'items.*.quantity_max' => 'required|integer',
            'items.*.working_hours' => 'nullable|integer',
            'items.*.working_period_per_month' => 'nullable|integer',
            'items.*.manpower_resource' => 'nullable|integer',
            'items.*.cogs' => 'required|numeric',
            'items.*.bottom_price' => 'required|numeric',
            'items.*.standard_price' => 'required|numeric',
            'items.*.sales_price' => 'required|numeric',
            'items.*.amount_bottom_price' => 'required|numeric',
            'items.*.amount_standard_price' => 'required|numeric',
            'items.*.amount_sales_price' => 'required|numeric',
            'items.*.tax' => 'required|numeric',
            'items.*.extended_amount' => 'required|numeric',
            'items.*.gp_margin_standard_price' => 'required|numeric',
            'items.*.gp_margin_bottom_price' => 'required|numeric',
            'items.*.gp_margin_sales_price' => 'required|numeric',
            'items.*.discount' => 'required|numeric',
            'items.*.pricing_date' => 'required|date_format:Y-m-d H:i:s',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $get_emp = Employee::where('nrp', '=', $request->owner)->first();

        if (!$get_emp) {
            return response()->json([
                'result' => 'error',
                'message' => "Employee with NRP " . $request->owner . " not found! Please check the owner input."
            ], 200);
        }

        $employee_id = $get_emp->id;
        $created_by = $get_emp->id;

        $quote = Quote::where('quote_number_id_crm', $request->quote_number_id_crm)->first();

        if (!$quote) {
            $quote = Quote::create([
                'quote_number_id_crm' => $request->quote_number_id_crm,
                'quote_name_crm' => $request->contract_name,
                'quote_description' => 'Auto-created from Contract',
                'currency' => $request->currency,
                'total_sales_price' => 0,
                'total_standard_price' => 0,
                'total_discount' => 0,
                'total_cogs' => 0,
                'total_tax' => 0,
                'total_amount' => 0,
            ]);
        }

        DB::connection('crm')->beginTransaction();

        try {
            $contract = Contracts::create([
                'created_by' => $created_by,
                'updated_by' => $created_by,
                'employee_id' => $employee_id,
                'quote_id' => $quote->id,
                'contract_number_header_crm_id' => $request->contract_number_header_crm_id,
                'contract_name' => $request->contract_name,
                'business_type' => $request->business_type,
                'transaction_type' => $request->transaction_type,
                'transaction_sub_type' => $request->transaction_sub_type,
                'service_category' => $request->service_category,
                'currency' => $request->currency,
                'site_triatra' => $request->site_triatra,
                'latest_status' => $request->contract_status,
                'contract_status' => $request->contract_status,
                'start_date' => $request->start_date,
                'expired_date' => $request->expired_date,
                'contract_period' => $request->contract_period,
                'last_billing_period' => $request->last_billing_period,
                'attachment_draft_contract' => $request->attachment_draft_contract,
            ]);

            foreach ($request->items as $item) {
                ContractProduct::create([
                    'created_by' => $get_emp->user_id,
                    'updated_by' => $get_emp->user_id,
                    'contract_id' => $contract->id,
                    'quote_product_id' => $item['contract_product_number_crm_id'],
                    'contract_product_number_crm_id' => $item['contract_product_number_crm_id'],
                    'product_type' => $item['product_type'],
                    'material_type' => $item['material_type'],
                    'material_group' => $item['material_group'],
                    'part_number' => $item['part_number'],
                    'product_name' => $item['product_name'],
                    'customer_material_number' => $item['customer_material_number'],
                    'unit' => $item['unit'],
                    'product_description' => $item['product_description'] ?? '',
                    'storage_location' => $item['storage_location'] ?? '',
                    'quantity' => $item['quantity'],
                    'quantity_min' => $item['quantity_min'],
                    'quantity_max' => $item['quantity_max'],
                    'working_hours' => $item['working_hours'] ?? 0,
                    'working_period_per_month' => $item['working_period_per_month'] ?? 0,
                    'manpower_resource' => $item['manpower_resource'] ?? 0,
                    'cogs' => $item['cogs'],
                    'bottom_price' => $item['bottom_price'],
                    'standard_price' => $item['standard_price'],
                    'sales_price' => $item['sales_price'],
                    'amount_bottom_price' => $item['amount_bottom_price'],
                    'amount_standard_price' => $item['amount_standard_price'],
                    'amount_sales_price' => $item['amount_sales_price'],
                    'tax' => $item['tax'],
                    'extended_amount' => $item['extended_amount'],
                    'gp_margin_standard_price' => $item['gp_margin_standard_price'],
                    'gp_margin_bottom_price' => $item['gp_margin_bottom_price'],
                    'gp_margin_sales_price' => $item['gp_margin_sales_price'],
                    'discount' => $item['discount'],
                    'pricing_date' => $item['pricing_date'],
                ]);
            }

            DB::connection('crm')->commit();

            return response()->json(['message' => 'Contract successfully created'], 201);
        } catch (\Exception $e) {
            DB::connection('crm')->rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }


    // public function RejectForContractSalahhhhhhhh(Request $request)
    // {
    //     $userId = $request->attributes->get('userAuth');
    //     $requestData = $request->all();
    //     $contractIdList = $requestData['id'];
    //     $statusNew = 'rejected';
    //     $result = [];

    //     DB::beginTransaction();

    //     try {
    //         for ($s = 0; $s < count($contractIdList); $s++) {
    //             $contractId = $contractIdList[$s];

    //             $contractData = Contracts::select('approval_id')->Where('approval_id', $contractId)
    //                 ->first();

    //             if (!$contractData) {
    //                 return response()->json(['status' => 500, 'values' => 'No contract data found!']);
    //             }

    //             $approvalId = $contractData->approval_id;

    //             $approvalData = Approval::select('trx_approvals.*', 'detailData.level')
    //                 ->where('trx_approvals.id', $approvalId)
    //                 ->leftJoin('ms_workflow_details as detailData', 'trx_approvals.workflow_detail_id', '=', 'detailData.id')
    //                 ->first();

    //             if (!$approvalData) {
    //                 return response()->json(['status' => 500, 'values' => 'No approval data found!']);
    //             }

    //             if ($approvalData->processed === 'approved') {
    //                 return response()->json(['status' => 400, 'values' => 'Contract is already approved and cannot be rejected.']);
    //             }

    //             switch ($approvalData->flow_name) {
    //                 case 'Contract - Contract Service':
    //                     $trxData = Contracts::where('approval_id', $approvalData->id)->first();
    //                     if (!$trxData) {
    //                         return response()->json(['status' => 500, 'values' => 'No contract data found!']);
    //                     }

    //                     $findEmployee = Employee::where('id', $trxData->employee_id)->first();
    //                     if (!$findEmployee) {
    //                         return response()->json(['status' => 500, 'values' => 'No employee found!']);
    //                     }

    //                     $existingData = Approval::findOrFail($approvalId);

    //                     $resultContract = $this->rejectContract($existingData, $userId, $approvalData);
    //                     if ($resultContract) {
    //                         $result[] = $resultContract;
    //                     }
    //                     $existingData->processed = $statusNew;
    //                     $existingData->updated_by = $userId;
    //                     $existingData->updated_at = Carbon::now();
    //                     $existingData->save();
    //                     DB::commit();
    //                     $result[] = [
    //                         'status' => 200,
    //                         'values' => 'Contract Rejected Successfully!',
    //                         'trx_id' => $trxData->id,
    //                     ];

    //                     break;
    //                 case 'Contract - Contract Part':
    //                     $trxData = Contracts::where('approval_id', $approvalData->id)->first();
    //                     if (!$trxData) {
    //                         return response()->json(['status' => 500, 'values' => 'No contract data found!']);
    //                     }

    //                     $findEmployee = Employee::where('id', $trxData->employee_id)->first();
    //                     if (!$findEmployee) {
    //                         return response()->json(['status' => 500, 'values' => 'No employee found!']);
    //                     }

    //                     $existingData = Approval::findOrFail($approvalId);

    //                     $resultContract = $this->rejectContract($existingData, $userId, $approvalData);
    //                     if ($resultContract) {
    //                         $result[] = $resultContract;
    //                     }
    //                     $existingData->processed = $statusNew;
    //                     $existingData->updated_by = $userId;
    //                     $existingData->updated_at = Carbon::now();
    //                     $existingData->save();
    //                     DB::commit();
    //                     $result[] = [
    //                         'status' => 200,
    //                         'values' => 'Contract Rejected Successfully!',
    //                         'trx_id' => $trxData->id,
    //                     ];

    //                     break;
    //                 default:
    //                     break;
    //             }
    //         }

    //         DB::commit();

    //         return response()->json(['status' => 200, 'values' => 'Rejected Successfully!']);
    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         return response()->json(['status' => 500, 'values' => 'Error: ' . $e->getMessage()]);
    //     }
    // }

    public function RejectForContract(Request $request)
    {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if (isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ], 401);
        }

        $userId = $auth->userId;

        $data = $request->all();
        $result_values['message'] = 'start_program';

        $data_result = array();
        $data_result['error_process'] = array();
        $data_result['success_process'] = array();
        $count_error = 0;

        $userId = $request->attributes->get('userAuth');
        // $userId = 4352;

        /*------------------------------------------------------------------*/
        /* get info user login in Global
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        $user = User::find($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }

        if (is_array($data['id'])) {
            $approval_id = $data['id'];
        } else {
            $approval_id = explode(",", $data['id']);
        }

        for ($i = 0; $i < count($approval_id); $i++) {
            $existingDataContract = Contracts::where('approval_id', '=', $approval_id[$i])->first();
            $SalesName = $existingDataContract->employee->full_name;
            $nameExplode = explode(' ', $SalesName);

            switch ($existingDataContract->latest_status) {
                case 'Submitted by Sales':  // proses rejected di Site Manager
                    $next_status = 'Reject Sales Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Sales Mng': // proses rejected di Sales Manager HO
                    $next_status = 'Reject Mkt Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Mkt Mng': // proses rejected di Mkt Manager HO
                    $next_status = 'Rejected Fin Mng';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Fin Mng': // proses rejected di Mkt Div Head HO
                    $next_status = 'Rejected Act Mng';
                    $name = $nameExplode[0];
                    break;

                case 'Approved Act Mng': // proses rejected di Mkt Div Head HO
                    $next_status = 'Rejected Lgl Asc';
                    $name = $nameExplode[0];
                    break;
                case 'Approved Lgl Asc': // proses rejected di Mkt Div Head HO
                    $next_status = 'Rejected Lgl Mng';
                    $name = $nameExplode[0];
                    break;
                default:
                    $next_status = 'Rejected';
                    break;
            }


            $fcm_token = $user->fcm_token;

            if (!is_null($fcm_token) && !empty($fcm_token) && is_string($fcm_token)) {
                try {
                    $this->sendFCMNotification($fcm_token, $message);
                } catch (\Exception $e) {
                    //
                }
            }

            $findEmployee = Employee::where('user_id', $existingDataContract->created_by)->first();
            if (!$findEmployee) {
                $data['status'] = 500;
                $data['result'] = $resultError;
                $data['message'] = $errorMessage . 'No employee found!';
                return $data;
            }
            $message = 'Contract has been rejected.';
            $this->sendFCMNotification($fcm_token, $message);

            $bodyMail = "
                        <div style='margin: 20px; font-family: Arial, sans-serif;'>
                                <p>Dear " . $existingDataContract->quote->employee->full_name . ",</p>
                                <p>We are pleased to inform you that the contract has been rejected.</p>
                                <p>The contract process will now proceed.</p>
                                <h3>Approval Detail:</h3>
                                <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Approver</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $findEmployee->full_name . " - " . $existingDataContract->quote->approval->organization->position->sname . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Status</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->latest_status . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->approval->updated_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Approval Step</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->approval_process_contract . "</td>
                                </tr>
                            </table>

                            <br>

                            <h3>Request Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Number CRM</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_number_header_crm_id . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Requester</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->employee->full_name . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Datetime</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->created_at . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Business Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->business_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->transaction_type . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Service Category</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->service_category . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Sold to Party</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->customer->company_name . "</td>
                                </tr>

                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->workLocation->sname . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Start Date</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->start_date . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Expired Date </th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->expired_date . "</td>
                                </tr>
                                    <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Period</th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_period . "</td>
                                </tr>
                                <tr>
                                    <th style='text-align: left; padding: 8px;'>Contract Target </th>
                                    <td style='border: 1px solid #ddd; padding: 8px;'> " . $existingDataContract->currency . " " . number_format($existingDataContract->contract_target, 2) . " </td>
                                </tr>
                            </table>
                            <br>
                            <p>Please provide the necessary information and submit a new request for contract.</p>
                            <br>
                            <p>Thank you!</p>
                            <p>Best regards,<br><strong>PT Triatra Sinergia Pratama</p></strong>
                            </div>
            ";

            $findEmployee = Employee::where('id', $existingDataContract->employee_id)->first();

            $currentDateTime = date('Y-m-d H:i:s');
            $Quote = $existingDataContract->quote_no_crm;
            $type = $existingDataContract->transaction_type;

            $newMail = new EmailQueue;
            $newMail->recipient_email = $findEmployee->office_email;
            $newMail->subject = 'Reject – Contract – ' . $existingDataContract->contract_number_header_crm_id . '_' . $existingDataContract->quote->employee->full_name . '_' . $existingDataContract->transaction_type;
            $newMail->user_id_target = $findEmployee->user_id;
            $newMail->email_body_custom = $bodyMail;
            $newMail->action_from = 'Reject – Contract';
            $newMail->status_send = false;
            $newMail->created_by = $userId;
            $newMail->created_at = $currentDateTime;
            $newMail->updated_at = $currentDateTime;

            $subject = 'Reject – Contract-' . $existingDataContract->contract_number_header_crm_id . '-' . $existingDataContract->quote->employee->full_name . '-' . $existingDataContract->transaction_type;
            $userId = $existingDataContract->approval->employee->user->id;
            $message = $subject;
            $url = '/approval-sales-price';

            $this->addNotification($userId, $message, $url);

            $newMail->save();

            $update_approval = Approval::find($approval_id[$i]);
            $update_approval->processed = 'rejected';
            $update_approval->updated_by = $userId;

            if ($update_approval->save()) {
                $update_quote = Quote::find($existingDataContract->id);
                $update_quote->latest_status = $next_status;
                $update_quote->updated_by = $userId;
                $update_contract = $existingDataContract;
                $update_contract->latest_status = $next_status;
                $update_contract->updated_by = $userId;
                $update_contract->save();

                if ($update_quote->save()) {

                    $status_token = 'on_process';
                    $limit_loop = 0;
                    while ($status_token == 'on_process' && $limit_loop < 10) {
                        $get_token_crm = $this->globalController->get_token_crm_triatra();
                        if ($get_token_crm != 'failed get token') {
                            $status_token = 'finish';
                            // break;
                        }
                        $limit_loop++;
                    }

                    // return $get_token_crm;
                    // exit();

                    if ($status_token == 'finish') {
                        // Do something with the response (e.g., display or process it)
                        $token = $get_token_crm;
                        $data = array(
                            'kre_validity_to' => null,
                            'kre_pricing_date' => null,
                            'kre_approval_status' => 5,
                            'kre_triatra_contract_number' => null,
                            'kre_url_attachment' => null,
                        );

                        $url_update_sales_price_before = SystemConfig::where('id', '72')->first()->value; //dev&prod
                        $url_update_sales_price = str_replace("<quote_crm_id>", $existingDataContract->quote_number_id_crm, $url_update_sales_price_before);
                        $ch = curl_init();
                        $payload = json_encode($data);

                        curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            'Content-type: application/json',
                            'Authorization: Bearer ' . $token
                        ));

                        $response3 = curl_exec($ch);
                        if (curl_errno($ch)) {
                            return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                        }

                        curl_close($ch);
                        $decode3 = json_decode($response3);

                        // if (isset($decode3->error)) {
                        //     // Handle the case where the cURL request failed
                        //     // echo "Failed to send the request (Update SRO Status - Oppty)".$decode2->value[$i]->kre_sronosap.").\r\n";
                        //     // print_r($decode3->error);
                        //     $data_result['error_process'][] = array('message' => "error quote crm : " . $decode3->error);
                        //     $count_error++;
                        // } else {
                        // }
                        $status_token = 'on_process';
                        $limit_loop = 0;
                        while ($status_token == 'on_process' && $limit_loop < 10) {
                            $get_token_crm = $this->globalController->get_token_crm_triatra();
                            if ($get_token_crm != 'failed get token') {
                                $status_token = 'finish';
                                // break;
                            }
                            $limit_loop++;
                        }

                        // return $get_token_crm;
                        // exit();

                        if ($status_token == 'finish') {
                            // Do something with the response (e.g., display or process it)
                            $token = $get_token_crm;
                            $data = array(
                                "subject" => $next_status,
                                "isdocument" => false,
                                "notetext" => "Contract Approval Status for " . $existingDataContract->contract_number_header_crm_id . " has been " . $next_status,
                                "objectid_kre_contract@odata.bind" => "/kre_contracts(kre_contract_number='" . $existingDataContract->contract_number_header_crm_id . "')",
                                "objecttypecode" => "kre_contract"
                            );

                            $url_update_sales_price = SystemConfig::where('id', '73')->first()->value; //dev&prod
                            $ch = curl_init();
                            $payload = json_encode($data);

                            curl_setopt($ch, CURLOPT_URL, $url_update_sales_price);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                'Content-type: application/json',
                                'Authorization: Bearer ' . $token
                            ));

                            $response3 = curl_exec($ch);
                            if (curl_errno($ch)) {
                                return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                            }

                            curl_close($ch);
                            // $decode3 = json_decode($response3);

                            // if (isset($decode3->error)) {
                            //     // Handle the case where the cURL request failed
                            //     // echo "Failed to send the request (Update SRO Status - Oppty)".$decode2->value[$i]->kre_sronosap.").\r\n";
                            //     // print_r($decode3->error);
                            //     $data_result['error_process'][] = array('message' => "error log crm : " . $decode3->error);
                            //     $count_error++;
                            // } else {
                            // }
                            $data_result['success_process'][] = array('message' => "Success Update Data $existingDataContract->quote_no_crm on CRM");
                        }
                    }
                } else {
                    $data_result['error_process'][] = array('message' => "Error to Update Quote");
                    $count_error++;
                }
            } else {
                $data_result['error_process'][] = array('message' => "Error to Update Approval");
                $count_error++;
            }
        }

        if ($count_error > 0) {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['error_process']]);
        } else {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['success_process']]);
        }

    }

    public function AcceptApprovalForContracts(Request $request)
    {   
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if (isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ], 401);
        }
        $userId = $auth->userId;

        $data = $request->all();
        $result_values['message'] = 'start_program';

        $data_result = array();
        $data_result['error_process'] = array();
        $data_result['success_process'] = array();
        $count_error = 0;

        $userId = $request->attributes->get('userAuth');
        // $userId = 4352;

        /*------------------------------------------------------------------*/
        /* get info user login in Global */

        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }

        if (is_array($data['id'])) {
            $approval_id = $data['id'];
        } else {
            $approval_id = explode(",", $data['id']);
        }


        for ($i = 0; $i < count($approval_id); $i++) {
            $data_contract = Contracts::where('approval_id', $approval_id[$i])->first();
            $exp_apv_process = explode(',', $data_contract->approval_process_contract);

            $check_apv_process = count($exp_apv_process);

            $message = 'Request Approval';
            $user = User::find($userId);
            $fcm_token = $user->fcm_token;

            if ($check_apv_process > 1) {
                switch ($data_contract->latest_status) {
                    case 'Submitted by Sales':
                        $count_for_apv = 1;
                        $next_status = 'Approved Sales Mng';
                        $next_status_for_crm = 'Approved by Sales Manager';
                        $level_apv_ho = 1;
                        
                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[1];
                        }
                        break;
                        
                        case 'Approved Sales Mng':
                        $count_for_apv = 2;
                        $next_status = 'Approved Mkt Mng';
                        $next_status_for_crm = 'Approved by Markerting Manager';

                        $level_apv_ho = 2;

                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[2];
                        }
                        break;

                    case 'Approved Mkt Mng':
                        $count_for_apv = 3;
                        $next_status = 'Approved Fin Mng';
                        $next_status_for_crm = 'Approved by Finance Manager';

                        $level_apv_ho = 3;

                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[3];
                        }
                        break;

                    case 'Approved Fin Mng':
                        $count_for_apv = 4;
                        $next_status = 'Approved Act Mng';
                        $next_status_for_crm = 'Approved by Accounting Manager';

                        $level_apv_ho = 4;

                        // Set notification message

                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[4];
                        }
                        break;

                    case 'Approved Act Mng':
                        $count_for_apv = 5;
                        $next_status = 'Approved Lgl Asc';
                        $next_status_for_crm = 'Approved by Legal Associate';

                        $level_apv_ho = 5;
                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[5];
                        }
                        break;

                    case 'Approved Lgl Asc':
                        $count_for_apv = 6;
                        $next_status = 'Approved Lgl Mng';
                        $next_status_for_crm = 'Approved by Legal Manager';

                        $level_apv_ho = 6;
                        if ($check_apv_process > $count_for_apv) {
                            $position = $exp_apv_process[6];
                        }
                        break;

                    case 'Approved Lgl Mng':
                        $count_for_apv = 7;
                        $next_status = 'Fully Approved';
                        $next_status_for_crm = 'Approved by Legal Manager';
                        $level_apv_ho = 7;

                        break;

                    default:
                        $count_for_apv = $check_apv_process;
                        $next_status = 'Fully Approved';

                        // Set default notification message

                        break;
                }
            } else {
                $count_for_apv = 1;
                $next_status = 'Approved Lgl Mng';
                $next_status_for_crm = 'Approved by Site Manager';
            }

            if ($check_apv_process == $count_for_apv) {
                $next_status = 'Fully Approved';
                $next_status_for_crm = 'Approved by Site Manager';
            } else {
                $bodyMail = "
                     <div style='margin: 20px; font-family: Arial, sans-serif;'>
                            <p>Dear " . $data_contract->quote->employee->full_name . ",</p>
                            <p>Please review the provided contract thoroughly and kindly provide your approval.</p>
                            <h3>Request Detail:</h3>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr><th style='text-align: left; padding: 8px;'>Contract Number CRM</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->contract_number_header_crm_id . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Requester</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->quote->employee->full_name . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Datetime</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->contract_name . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Business Type</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->business_type . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Transaction Type </th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->transaction_type . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Service Category</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->service_category . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Sold to Party</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->quote->customer_id . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Site Triatra </th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->site_triatra . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Contract Start Date</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->start_date . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Contract Expired Date</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->expired_date . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Contract Period</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->contract_period . "</td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Contract Target</th><td style='border: 1px solid #ddd; padding: 8px;'> " . $data_contract->currency . " " . number_format($data_contract->contract_target, 2) . " </td></tr>
                                <tr><th style='text-align: left; padding: 8px;'>Draft Contract Attachment</th><td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->attachment_draft_contract . "</td></tr>
                            </table>
                            <br>
                            <p>Approval is required before processing. Thank you for your prompt attention to this matter.</p>
                            <br>
                            <p>Thank you!</p>
                            <strong><p>Best regards,<br>Marketing Division<br>PT Triatra Sinergia Pratama</p></strong>
                    </div>
                ";

                $san = $this->addnewApproval('Contract - ' . $data_contract->transaction_type, $data_contract->created_by, $data_contract->created_by, $data_contract->employee_id, 25, date('Y-m-d'), $data_contract->id, $level_apv_ho, $bodyMail);
                $existingData = Contracts::findOrFail($data_contract->id);
                if (!$san['status']) {
                    return response()->json(['status' => 500, 'values' => $san]);
                    
                }
                
                $existingData->approval_id = $san['values']->id;

                $ContractNumber = $existingData->contract_number_header_crm_id;
                $ContractName = $existingData->employee->full_name;
                $nameExplode = explode(' ', $ContractName);
                $ContractName = $nameExplode[0];
                $Type = $existingData->transaction_type;
                $subject = 'Request Approval – Contract –' . $ContractNumber . '-' . $ContractName . '-' . $Type;

                $userId = $existingData->approval->employee->user->id;
                $message = $subject;
                $url = '/approval-sales-price';

                $this->addNotification($userId, $message, $url);

                $existingData->save();
                
            }

            $update_approval = Approval::find($approval_id[$i]);
            $update_approval->processed = 'approved';
            $update_approval->updated_by = $userId;
            $update_approval->status;

            $approver = Employee::where('user_id', $data_contract->approval->updated_by)->first();

            if ($update_approval->save()) {
                $update_contract = Contracts::find($data_contract->id);
                $update_contract->latest_status = $next_status;
                $update_contract->updated_by = $userId;
                if ($update_contract->save()) {

                    // --------------------------------------------
                    $bodyMail = "
                               <div style='margin: 20px; font-family: Arial, sans-serif;'>
                                <p>Dear " . $data_contract->quote->employee->full_name . ",</p>
                                <p>We are pleased to inform you that the contract has been approved.</p>
                                <p>The contract process will now proceed.</p>
                                <h3>Approval Detail:</h3>
                                <table style='width: 100%; border-collapse: collapse;'>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Approver</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $data_contract->quote->approval->organization->position->sname . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Status</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->latest_status . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->approval->updated_at . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Approval Step</th>
                                         <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->approval_process_contract . "</td>
                                    </tr>
                                </table>

                                <br><br>

                                <h3>Request Detail:</h3>
                                <table style='width: 100%; border-collapse: collapse;'>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Contract Number CRM</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->contract_number_header_crm_id . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Requester</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->quote->employee->full_name . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Datetime</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->created_at . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Business Type</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->business_type . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->transaction_type . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Service Category</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->service_category . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Sold to Party</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->quote->customer->company_name . "</td>
                                    </tr>

                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->quote->workLocation->sname . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Contract Start Date</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->start_date . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Contract Expired Date </th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->expired_date . "</td>
                                    </tr>
                                        <tr>
                                        <th style='text-align: left; padding: 8px;'>Contract Period</th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'>" . $data_contract->contract_period . "</td>
                                    </tr>
                                    <tr>
                                        <th style='text-align: left; padding: 8px;'>Contract Target </th>
                                        <td style='border: 1px solid #ddd; padding: 8px;'> " . $data_contract->currency . " " . number_format($data_contract->contract_target, 2) . " </td>
                                    </tr>
                                </table>
                                <br>
                                <p>Thank you for ensuring the completeness of the request.</p>
                                <br>
                                <p>Thank you!</p>
                                <strong><p>Best regards,<br>PT Triatra Sinergia Pratama</p></strong>
                            </div>
                    ";

                    $currentDateTime = date('Y-m-d H:i:s');
                    $Contract = $data_contract->contract_number_header_crm_id;
                    $ContractName = $data_contract->employee->full_name;
                    $nameExplode = explode(' ', $ContractName);
                    $name = $nameExplode[0];
                    $type = $data_contract->transaction_type;

                    $findEmployee = Employee::where('id', $data_contract->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Approval-Contract-' . $Contract . '-' . $name . '-' . $type;
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'approval';

                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $subject = 'Approval-Contract-' . $Contract . '-' . $name . '-' . $type;
                    $userId = $data_contract->approval->employee->user->id;
                    $message = $subject;
                    $url = '/approval-contract';

                    $this->addNotification($userId, $message, $url);

                    $newMail->save();

                    if ($next_status == 'Fully Approved') {

                        $status_token = 'on_process';
                        $limit_loop = 0;
                        while ($status_token == 'on_process' && $limit_loop < 10) {
                            $get_token_crm = $this->globalController->get_token_crm_triatra();
                            if ($get_token_crm != 'failed get token') {
                                $status_token = 'finish';
                            }
                            $limit_loop++;
                        }

                        if ($status_token == 'finish') {
                            $token = $get_token_crm;
                            $data = array(
                                'kre_validity_to' => null,
                                'kre_pricing_date' => null,
                                'kre_approval_status' => 2, // Confirmed
                                'kre_url_attachment' => null,
                                'kre_triatra_contract_number' => null,
                            );

                            $url_update_contract_before = SystemConfig::where('id', '72')->first()->value; //dev&prod
                            $url_update_contract = str_replace("<contract_crm_id>", $data_contract->contract_number_id_crm, $url_update_contract_before);
                            $ch = curl_init();
                            $payload = json_encode($data);

                            curl_setopt($ch, CURLOPT_URL, $url_update_contract);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                'Content-type: application/json',
                                'Authorization: Bearer ' . $token
                            ));

                            $response3 = curl_exec($ch);

                            if (curl_errno($ch)) {
                                return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                            }

                            curl_close($ch);

                        }
                    }

                    $status_token = 'on_process';
                    $limit_loop = 0;
                    while ($status_token == 'on_process' && $limit_loop < 10) {
                        $get_token_crm = $this->globalController->get_token_crm_triatra();
                        if ($get_token_crm != 'failed get token') {
                            $status_token = 'finish';
                        }
                        $limit_loop++;
                    }

                    if ($status_token == 'finish') {
                        // Do something with the response (e.g., display or process it)
                        $token = $get_token_crm;
                        $data = array(
                            "subject" => $next_status_for_crm,
                            "isdocument" => false,
                            "notetext" => "Contract Approval Process for " . $data_contract->contract_number_header_crm_id . " has been " . $next_status_for_crm,
                            "objectid_kre_contract@odata.bind" => "/kre_contracts (kre_contract_number='" . $data_contract->contract_number_id_crm . "')",
                            "objecttypecode" => "kre_contract"
                        );

                        $url_update_contract = SystemConfig::where('id', '73')->first()->value; //dev&prod
                        $ch = curl_init();
                        $payload = json_encode($data);

                        curl_setopt($ch, CURLOPT_URL, $url_update_contract);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            'Content-type: application/json',
                            'Authorization: Bearer ' . $token
                        ));

                        $response3 = curl_exec($ch);
                        if (curl_errno($ch)) {
                            return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                        }

                        curl_close($ch);

                        $data_result['success_process'][] = array('message' => "Success Update Data $data_contract->contract_number_header_crm_id on CRM");
                    }
                } else {
                    $data_result['error_process'][] = array('message' => "Error to Update Contract");
                    $count_error++;
                }
            } else {
                $data_result['error_process'][] = array('message' => "Error to Update Approval");
                $count_error++;
            }
        }

        if ($count_error > 0) {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['error_process']]);
        } else {
            return response()->json(['status' => 200, 'count_error' => $count_error, 'values' => $data_result['success_process']]);
        }
    }

    // private function rejectContract($existingData, $userId, $approvalData)
    // {
    //     $existingData->updated_by = $userId;
    //     $existingDataContract = Contracts::with(['approval.organization.position', 'quote.employee'])
    //         ->findOrFail($approvalData->trx_id);

    //         $resultError = "Oops! There is an Error.";
    //         $errorMessage = 'Error Description: Contract ID ' . $existingDataContract->contract_number_header_crm_id . ' ';

    //         if ($existingDataContract->latest_status != "Submitted by Sales") {

    //             $existingData->processed = 'waiting';
    //             $existingData->save();

    //             $data['status'] = 400;
    //             $data['result'] = $resultError;
    //             $data['message'] = $errorMessage . 'Contract is not in the correct status!';
    //             return $data;
    //         }

    //     // Update to crm
    //     $status_token = 'on_process';
    //     $limit_loop = 0;
    //     while ($status_token == 'on_process' && $limit_loop < 10) {
    //         $get_token_crm = $this->globalController->get_token_crm_triatra();
    //         if ($get_token_crm != 'failed get token') {
    //             $status_token = 'finish';
    //         }
    //         $limit_loop++;
    //     }

    //     if ($status_token != 'finish') {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'Failed to get crm token!';
    //         return $data;
    //     }
    //     $token = $get_token_crm;

    //     $payload = array(
    //         'kre_validity_to' => null,
    //         'kre_pricing_date' => null,
    //         'kre_approval_status' => 5,
    //         'kre_triatra_contract_number' => null,
    //         'kre_url_attachment' => null,
    //     );
    //     $payload = json_encode($payload);

    //     // Update Contract Detail
    //     $url = SystemConfig::where('id', '94')->first()->value; //dev&prod
    //     $url = str_replace('<contract_number_header_crm_id>', $existingDataContract->contract_number_header_crm_id, $url);
    //     $ch = curl_init();

    //     curl_setopt($ch, CURLOPT_URL, $url);
    //     curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    //     curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    //     curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    //     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    //     curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    //         'Content-type: application/json',
    //         'Authorization: Bearer ' . $token
    //     ));

    //     $response3 = curl_exec($ch);
    //     if (curl_errno($ch)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'cURL CRM Update Contract error: ' . curl_error($ch);
    //         return $data;
    //     }

    //     curl_close($ch);
    //     $decode3 = json_decode($response3);

    //     if (isset($decode3->error)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
    //         return $data;
    //     }

    //     $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
    //     $position = $existingDataContract->approval->organization->position->sname;

    //     $latest_status = "Rejected by ";                

    //     $positionMappings = [];
    //     foreach (explode('|', $systemConfigPosition) as $mapping) {
    //         list($code, $name) = explode(':', $mapping);
    //         $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
    //     }

    //     if (isset($positionMappings[$position])) {
    //         $latest_status .= $positionMappings[$position];
    //     } else {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 400;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'You are not allowed to approve this data';
    //         return $data;
    //     }

    //     $existingDataContract->latest_status = $latest_status;
    //     $existingDataContract->updated_by = $userId;
    //     $existingDataContract->save();

    //     $findEmployee = Employee::where('user_id', $existingDataContract->created_by)->first();
    //     if (!$findEmployee) {
    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'No employee found!';
    //         return $data;
    //     }

    //     $bodyMail = "
    //     <div style='margin: 20px; font-family: Arial, sans-serif;'>
    //         <p>Dear " . $existingDataContract->quote->employee->full_name . ",</p>
    //         <p>We are pleased to inform you that the contract has been rejected.</p>
    //         <p>The contract process will now proceed.</p>
    //         <h3>Approval Detail:</h3>
    //         <table style='width: 100%; border-collapse: collapse;'>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Approver</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $findEmployee->full_name . " - " . $existingDataContract->quote->approval->organization->position->sname . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Status</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->latest_status . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->approval->updated_at . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Approval Step</th>
    //             <td sstyle='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->approval_process_contract . "</td>
    //         </tr>
    //     </table>

    //     <br><br>

    //     <h3>Request Detail:</h3>
    //     <table style='width: 100%; border-collapse: collapse;'>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Contract Number CRM</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_number_header_crm_id . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Requester</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->employee->full_name . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Datetime</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->created_at . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Business Type</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->business_type . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Transaction Type</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->transaction_type . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Service Category</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->service_category . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Sold to Party</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->customer->company_name . "</td>
    //         </tr>

    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Site Triatra</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->workLocation->sname . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Contract Start Date</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->start_date . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Contract Expired Date </th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->expired_date . "</td>
    //         </tr>
    //             <tr>
    //             <th style='text-align: left; padding: 8px;'>Contract Period</th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_period . "</td>
    //         </tr>
    //         <tr>
    //             <th style='text-align: left; padding: 8px;'>Contract Target </th>
    //             <td style='border: 1px solid #ddd; padding: 8px;'> " . $existingDataContract->currency . " " . number_format($existingDataContract->contract_target, 2) . " </td>
    //         </tr>
    //     </table>
    //     <br>
    //     <p>Please provide the necessary information and submit a new request for contract.</p>
    //     <br>
    //     <p>Thank you!</p>
    //     <p>Best regards,<br><strong>PT Triatra Sinergia Pratama</p></strong>
    //     </div>
    //     ";

    //     $currentDateTime = date('Y-m-d H:i:s');
    //     $newMail = new EmailQueue;
    //     $newMail->recipient_email = $findEmployee->office_email;
    //     $newMail->subject = 'Reject – Contract – ' .$existingDataContract->contract_number_header_crm_id. '_' .$existingDataContract->quote->employee->full_name. '_' .$existingDataContract->transaction_type;
    //     $newMail->user_id_target = $findEmployee->user_id;
    //     $newMail->email_body_custom = $bodyMail;
    //     $newMail->action_from = 'Reject – Contract';
    //     $newMail->status_send = false;
    //     $newMail->created_by = $userId;
    //     $newMail->created_at = $currentDateTime;
    //     $newMail->updated_at = $currentDateTime;
    //     $newMail->save();

    //     // Create Annotation
    //     $payload = array(
    //         'subject' => $latest_status,
    //         'isdocument' => false,
    //         'notetext' => "Contract Approval Status for " . $existingDataContract->contract_number_header_crm_id . " has been rejected by " . $existingDataContract->quote->approval->organization->position->sname,
    //         'objectid_kre_contract@odata.bind' => "/kre_contracts (kre_contract_number='" . $existingDataContract->contract_number_header_crm_id . "')",
    //         'objecttypecode' => "kre_contract"
    //     );

    //     $payload = json_encode($payload);

    //     $url = SystemConfig::where('id', '73')->first()->value; //dev&prod
    //     $ch = curl_init();

    //     curl_setopt($ch, CURLOPT_URL, $url);
    //     curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    //     curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
    //     curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    //     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    //     curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    //         'Content-type: application/json',
    //         'Authorization: Bearer ' . $token
    //     ));

    //     $response3 = curl_exec($ch);
    //     if (curl_errno($ch)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'cURL Create Annotation error: ' . curl_error($ch);
    //         return $data;
    //     }

    //     curl_close($ch);
    //     $decode3 = json_decode($response3);

    //     if (isset($decode3->error)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
    //         return $data;
    //     }

    //     $quote = Quote::where('id', $existingDataContract->quote_id)->first();
    //     $quote->latest_status = $latest_status;
    //     $quote->save();
    //     DB::commit();


    //     $update_approval = Approval::find($approval_id[$i]);
    //     $update_approval->processed = 'rejected';
    //     $update_approval->updated_by = $userId;


    //     $data['status'] = 200;
    //     $data['result'] = "Contract Successfully Rejected";
    //     $data['message'] = '';
    //     return $data;
    // }

    // private function approveContract($existingData, $userId, $approvalData)
    // {
    //     $resultError = "Oops! There is an Error.";
    //     $errorMessage = 'Error Description: ';
    //     $existingData->updated_by = $userId;
    //     $existingDataContract = Contracts::with(['approval.organization.position', 'quote.employee'])
    //         ->findOrFail($approvalData->trx_id);

    //     $resultError = "Oops! There is an Error.";
    //     $errorMessage = 'Error Description: Contract ID ' . $existingDataContract->contract_number_header_crm_id . ' ';

    //     if ($existingDataContract->latest_status != "Submitted by Sales") {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 400;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'Contract is not in the correct status!';
    //         return $data;
    //     }

    //     // Update to crm
    //     $status_token = 'on_process';
    //     $limit_loop = 0;
    //     while ($status_token == 'on_process' && $limit_loop < 10) {
    //         $get_token_crm = $this->globalController->get_token_crm_triatra();
    //         if ($get_token_crm != 'failed get token') {
    //             $status_token = 'finish';
    //         }
    //         $limit_loop++;
    //     }

    //     if ($status_token != 'finish') {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'Failed to get crm token!';
    //         return $data;
    //     }

    //     $token = $get_token_crm;

    //     $payload = array(
    //         'kre_validity_to' => null,
    //         'kre_pricing_date' => null,
    //         'kre_approval_status' => 2, // Confirmed
    //         'kre_url_attachment' => null,
    //         'kre_triatra_contract_number' => null,
    //     );
    //     $payload = json_encode($payload);

    //     // Update Contract
    //     $url = SystemConfig::where('id', '84')->first()->value; //dev&prod
    //     $url = str_replace('<contract_number_header_crm_id>', $existingDataContract->contract_number_header_crm_id, $url);
    //     $ch = curl_init();

    //     curl_setopt($ch, CURLOPT_URL, $url);
    //     curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    //     curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    //     curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    //     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    //     curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    //         'Content-type: application/json',
    //         'Authorization: Bearer ' . $token
    //     ));

    //     $response3 = curl_exec($ch);
    //     if (curl_errno($ch)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'cURL CRM Update Contract error: ' . curl_error($ch);
    //         return $data;
    //     }

    //     curl_close($ch);
    //     $decode3 = json_decode($response3);

    //     if (isset($decode3->error)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
    //         return $data;
    //     }

    //     $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
    //     $position = $existingDataContract->approval->organization->position->sname;

    //     $latest_status = "Approved by ";

    //     $positionMappings = [];
    //     foreach (explode('|', $systemConfigPosition) as $mapping) {
    //         list($code, $name) = explode(':', $mapping);
    //         $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
    //     }

    //     if (isset($positionMappings[$position])) {
    //         $latest_status .= $positionMappings[$position];
    //     } else {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 400;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'You are not allowed to approve this data';
    //         return $data;
    //     }

    //     $existingDataContract->latest_status = $latest_status;
    //     $existingDataContract->updated_by = $userId;
    //     $existingDataContract->save();

    //     // Create Annotation
    //     $payload = array(
    //         'subject' => $latest_status,
    //         'isdocument' => false,
    //         'notetext' => "Contract Approval Stattus for " . $existingDataContract->contract_number_header_crm_id . " has been approved by " . $existingDataContract->quote->approval->organization->position->sname,
    //         'objectid_kre_contract@odata.bind' => "/kre_contracts (kre_contract_number='" . $existingDataContract->contract_number_header_crm_id . "')",
    //         'objecttypecode' => "kre_contract"
    //     );
    //     $payload = json_encode($payload);

    //     $url = SystemConfig::where('id', '73')->first()->value; //dev&prod
    //     $ch = curl_init();

    //     curl_setopt($ch, CURLOPT_URL, $url);
    //     curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    //     curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
    //     curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    //     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    //     curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    //         'Content-type: application/json',
    //         'Authorization: Bearer ' . $token
    //     ));

    //     $response3 = curl_exec($ch);
    //     if (curl_errno($ch)) {
    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'cURL Create Annotation error: ' . curl_error($ch);
    //         return $data;
    //     }

    //     curl_close($ch);
    //     $decode3 = json_decode($response3);

    //     if (isset($decode3->error)) {
    //         $existingDataContract->update([
    //             'updated_at' => Carbon::now(),
    //             'updated_by' => $userId,
    //             'integration_status' => 'fail to crm',
    //         ]);

    //         $existingData->processed = 'waiting';
    //         $existingData->save();

    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . "error crm : " . $decode3->error->message;
    //         return $data;
    //     }

    //     $quote = Quote::where('id', $existingDataContract->quote_id)->first();
    //     $quote->latest_status = $latest_status;
    //     $quote->save();

    //     DB::commit();

    //     $findEmployee = Employee::where('user_id', $existingDataContract->created_by)->first();
    //     if (!$findEmployee) {
    //         $data['status'] = 500;
    //         $data['result'] = $resultError;
    //         $data['message'] = $errorMessage . 'No employee found!';
    //         return $data;
    //     }

    //     $approver = Employee::where('user_id', $existingDataContract->approval->updated_by)->first();

    //     $bodyMail = "
    //         <div style='margin: 20px; font-family: Arial, sans-serif;'>
    //             <p>Dear " . $existingDataContract->quote->employee->full_name . ",</p>
    //             <p>We are pleased to inform you that the contract has been approved.</p>
    //             <p>The contract process will now proceed.</p>
    //             <h3>Approval Detail:</h3>
    //             <table style='width: 100%; border-collapse: collapse;'>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Approver</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $approver->full_name . " - " . $existingDataContract->quote->approval->organization->position->sname . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Status</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->latest_status . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Datetime Approval</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->approval->updated_at . "</td>
    //                 </tr>
    //                 <tr style='background-color: #f0f0f0;'>
    //                     <th style='text-align: left; padding: 10px; font-weight: normal;'>Approval Step</th>
    //                     <td style='padding: 10px;'>" . $existingDataContract->approval_process_contract . "</td>
    //                 </tr>
    //             </table>

    //             <br><br>

    //             <h3>Request Detail:</h3>
    //             <table style='width: 100%; border-collapse: collapse;'>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Contract Number CRM</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_number_header_crm_id . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Requester</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->employee->full_name . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Datetime</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->created_at . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Business Type</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->business_type . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Transaction Type</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->transaction_type . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Service Category</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->service_category . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Sold to Party</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->customer->company_name . "</td>
    //                 </tr>

    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Site Triatra</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->quote->workLocation->sname . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Contract Start Date</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->start_date . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Contract Expired Date </th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->expired_date . "</td>
    //                 </tr>
    //                       <tr>
    //                     <th style='text-align: left; padding: 8px;'>Contract Period</th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'>" . $existingDataContract->contract_period . "</td>
    //                 </tr>
    //                 <tr>
    //                     <th style='text-align: left; padding: 8px;'>Contract Target </th>
    //                     <td style='border: 1px solid #ddd; padding: 8px;'> " . $existingDataContract->currency . " " . number_format($existingDataContract->contract_target, 2) . " </td>
    //                 </tr>
    //             </table>
    //             <br>
    //             <p>Thank you for ensuring the completeness of the request.</p>
    //             <br>
    //             <p>Thank you!</p>
    //             <strong><p>Best regards,<br>Marketing Division<br>PT Triatra Sinergia Pratama</p></strong>
    //         </div>
    //     ";

    //     $currentDateTime = date('Y-m-d H:i:s');
    //     $newMail = new EmailQueue;
    //     $newMail->recipient_email = $findEmployee->office_email;
    //     $newMail->subject = "Approval – Contract –" . $existingDataContract->contract_number_header_crm_id . "-" . $existingDataContract->quote->employee->full_name . "-" . $existingDataContract->transaction_type;
    //     $newMail->user_id_target = $findEmployee->user_id;
    //     $newMail->email_body_custom = $bodyMail;
    //     $newMail->action_from = 'Approval – Contract';
    //     $newMail->status_send = false;
    //     $newMail->created_by = $userId;
    //     $newMail->created_at = $currentDateTime;
    //     $newMail->updated_at = $currentDateTime;

    //     $newMail->save();

    //     $data['status'] = 200;
    //     $data['result'] = "Contract Successfully Approved";
    //     $data['message'] = '';
    //     return $data;
    // }

}