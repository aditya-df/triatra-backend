<?php

namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Models\Approval;
use App\Http\Models\Crm\Addendum;
use App\Http\Models\Crm\AddendumProduct;
use App\Http\Models\Crm\PurchaseAgreement;
use App\Http\Models\Crm\PurchaseAgreementProduct;
use App\Http\Models\Employee;
use App\Http\Models\Flow;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\Position;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Http\Models\EmailQueue;
use App\Http\Models\User;
use App\Models\SystemConfig;
use DateTime;

class AddendumController extends Controller
{
    protected  $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    private function buildCustomWhereClause($filterObj)
    {
        $rules = $filterObj['filters']["rules"];
        $combinator = $filterObj['filters']["combinator"];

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
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '%$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_addendums.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '%$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '%$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_addendums.request_date LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_addendums.latest_status LIKE '$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_addendums.request_date LIKE '$value%'";
                        }
                        break;
//                    case 'endsWith':
//                        $operatorValue = 'LIKE';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number LIKE '%$value'";
//                        }
//                        break;
//                    case 'null':
//                        $operatorValue = 'IS';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number IS NULL";
//                        }
//                        break;
//                    case 'notNull':
//                        $operatorValue = 'IS NOT';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number IS NOT NULL";
//                        }
//                        break;
//                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'quote_id') {
                        return "trx_quotes.quote_number_id_crm $operatorValue '$value'";
                    } elseif ($field == 'latest_status') {
                        return "trx_addendums.latest_status $operatorValue '$value'";
                    } elseif ($field == 'pjb_id') {
                        return "trx_purchase_agreements.agreement_number $operatorValue '$value'";
                    } else if ($field == 'pjb_type') {
                        return "trx_purchase_agreements.pjb_type $operatorValue '$value'";
                    } else if ($field == 'request_date') {
                        return "trx_addendums.request_date $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    function filterDataArray($data, $parameter, $value) {
        return array_filter($data, function($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    function convertWeeksToWorkdays($weeks)
    {
        // Calculate total days (7 days per week)
        $totalDays = $weeks * 7;
        $workdays = 0;
        $currentDate = new DateTime();

        for ($i = 0; $i < $totalDays; $i++) {
            // Check if the current day is a weekday (Mon-Fri)
            if ($currentDate->format('N') < 6) { // Mon-Fri are 1-5 in ISO-8601
                $workdays++;
            }
            // Move to the next day
            $currentDate->modify('+1 day');
        }

        return $workdays;
    }

    public function addnewApproval($type, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId, $levelProcess, $bodyMail) {
        // Find approval hierarchy
        $flow = Flow::where('flow_name', $type)->first();

        if (!$flow) {
            return ['status' => false, 'values' => '... contact IT now!', 'workflow' => $type];
        }

        $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $locationId])
            ->where('valid_from', '<=', $dateProcess)
            ->whereNull('valid_to')
            ->first();


        if (!$workflowHead) {
            $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $locationId])
                ->where('valid_to', '>=', $dateProcess)
                ->first();
            if (!$workflowHead) {
                return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'workflow' => $type];
            }
        }

        $workflowCount = WorkflowDetail::select(
            'ms_workflow_details.*',
            'detailData.id as idworkflow',
            'detailData.valid_from',
            'detailData.valid_to',
            'detailData.flow_id',
            'detailData.work_location_id'
        )
            ->where(['detailData.id' => $workflowHead->id])
            ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
            ->orderBy('ms_workflow_details.level')
            ->get()->toArray();


        // Set the maximum level count
        $maxLevel = count($workflowCount);
        $approverData = null;
        $approverPosition = null;
        $workflowData = null;
        $notes = '';

        while ($levelProcess <= $maxLevel) {
            $workflow = WorkflowDetail::select(
                'ms_workflow_details.*',
                'detailData.id as idworkflow',
                'detailData.valid_from',
                'detailData.valid_to',
                'detailData.flow_id',
                'detailData.work_location_id'
            )
                ->where(['detailData.id' => $workflowHead->id])
                ->where('ms_workflow_details.level', $levelProcess)
                ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
                ->first();

            if (!$workflow) {
                return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $type, 'notes' => 'at select workflow'];
            } else {
                $approverList = explode(',', $workflow->position_id_included);
                $FirstApprover = explode('-', $approverList[0]);

                $workflowData = $workflow;

                if ($FirstApprover[0] == 'superior') {
                    $superiorLevel = $FirstApprover[1];
                    $findSuperior = null;
                    $no = 1;
                    for ($i = 0; $i < $superiorLevel; $i++) {
                        if ($i == 0) {
                            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'oraSpr.id as approver_ora_id')
                                ->where('trx_organization_assignments.id', $oraId)
                                ->where('trx_organization_assignments.end_date', '=', null)
                                ->leftJoin('trx_organization_assignments as oraSpr', 'trx_organization_assignments.superior_id', '=', 'oraSpr.id')
                                ->leftJoin('ms_employees as empSpr', 'oraSpr.employee_id', '=', 'empSpr.id')
                                ->first();

                            $findSuperior = $approver;
                        } else {
                            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'oraSpr.id as approver_ora_id')
                                ->where('trx_organization_assignments.id', $findSuperior->approver_ora_id)
                                ->where('trx_organization_assignments.end_date', '=', null)
                                ->leftJoin('trx_organization_assignments as oraSpr', 'trx_organization_assignments.superior_id', '=', 'oraSpr.id')
                                ->leftJoin('ms_employees as empSpr', 'oraSpr.employee_id', '=', 'empSpr.id')
                                ->first();

                            $findSuperior = $approver;
                        }
                        $no++;
                    }

                    if (!$findSuperior) {
                        $levelProcess++; // Move to the next level
                        $notes = 'tidak ada superior';
                        continue; // Continue to the next iteration of the loop
                    }

                    $approverPosition = $approverList[0];
                    $approverData = $findSuperior;
                    break; // Break the loop if an approver is found for the current level
                } else { // by position ID
                    // if ($type == "E-SPB") {
                    /*
                        Handle non-superior approvers
                        ketika pada workflow yang termaintan terdapat lebih dari satu posisi,
                        maka akan diambil posisi yang paling awal saja
                        diperhatikan proses maintain workflow yang sesuai dengan lapangan
                        digunakan pada : Presence (setelah dari Superior), E-SPB
                    */
                    $data_approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'trx_organization_assignments.id as approver_ora_id', 'positionOra.sname as position_name', 'trx_organization_assignments.work_location_id as work_location')
                        ->where('position_id', $approverList[0])
                        ->where('trx_organization_assignments.end_date', '=', null)
                        ->leftJoin('ms_employees as empSpr', 'trx_organization_assignments.employee_id', '=', 'empSpr.id')
                        ->leftJoin('ms_positions as positionOra', 'trx_organization_assignments.position_id', '=', 'positionOra.id')
                        ->orderBy('trx_organization_assignments.id', 'asc')
                        ->get()->toArray();

                    if (count($data_approver) < 1) {
                        return ['status' => false, 'values' => 'Approver Position '.$approverList[0].' is not maintenanced!'];
                    }

                    $array_data_approver = $this->filterDataArray($data_approver, 'work_location', $locationId);

                    if (count($array_data_approver) < 1) {
                        return ['status' => false, 'values' => 'Position is not maintenance in Work Location '.$locationId.' !'];
                    }

                    // Untuk mengurutkan dari approver_employee_id terkecil
                    usort($array_data_approver, function($a, $b) {
                        return $a['approver_employee_id'] <=> $b['approver_employee_id'];
                    });

                    // Mengubah array menjadi JSON string, ketika terdapat lebih dari 1 approver, maka akan diambil yang paling awal
                    $json = json_encode($array_data_approver[0]);

                    // Mengubah JSON string menjadi stdClass object
                    $approver = json_decode($json);

                    // print_r($approver); exit();
                    // } else {
                    //     $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'trx_organization_assignments.id as approver_ora_id', 'positionOra.sname as position_name')
                    //         ->where('position_id', $approverList[0])
                    //         ->where('work_location_id', $locationId)
                    //         ->leftJoin('ms_employees as empSpr', 'trx_organization_assignments.employee_id', '=', 'empSpr.id')
                    //         ->leftJoin('ms_positions as positionOra', 'trx_organization_assignments.position_id', '=', 'positionOra.id')
                    //         ->first();
                    // }


                    if (!$approver) {
                        $levelProcess++; // Move to the next level
                        $notes = $approverList[0].' - '.$locationId;
                        continue; // Continue to the next iteration of the loop
                    }

                    $approverPosition = $approver->position_name;
                    $approverData = $approver;
                }

                if (!$approverData) {
                    $levelProcess++; // Move to the next level
                    $notes = 'tidak ada approver data';
                    continue; // Continue to the next iteration of the loop
                }
                break; // Break the loop if an approver is found for the current level
            }
        }

        if ($levelProcess > $maxLevel) {
            return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $type, 'notes' => 'at '.$notes];
        }

        $currentDateTime = date('Y-m-d H:i:s');

        $newApproval = new Approval;
        $newApproval->trx_id = $trxId;
        $newApproval->flow_name =  $type;
        $newApproval->workflow_detail_id =  $workflowData->id;
        $newApproval->processed = 'waiting';
        $newApproval->ora_id =  $approverData->approver_ora_id;
        $newApproval->employee_id = $approverData->approver_employee_id;
        $newApproval->created_by = $userId;
        $newApproval->created_at = $currentDateTime;
        $newApproval->updated_at = $currentDateTime;

        DB::beginTransaction();

        try {
            $newApproval->save();
            DB::commit();

            return ['status' => true, 'finish' => false, 'values' => $newApproval, 'approverPosition' => $approverPosition];
        } catch (\Exception $e) {
            // DB::rollback();
            return ['status' => false, 'values' => 'An error occurred when creating approval, please contact IT!', 'e' => $e, 'workflow' => $workflowData, 'approver' => $approverData, 'bodyMail' => $bodyMail];
        }
    }

    function addendumList(Request $request): JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);
        $position_name = $data_user["findOra"]->position->sname;
        if ($position_name != 'BUSINESS CONSULTANT') {
            return response()->json([
                'message' => 'You are not authorized to access this page, please contact your administrator!'
            ], 503);
        }
        $userId = $auth->userId;
        $get_emp = Employee::where('user_id', $userId)->first();

        $year = $request->year;
        $month = $request->month;
        $status = $request->status;
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'desc';
        $filters = $request->filters;
        $latest_status = $request->latest_status;


        switch ($sort_by) {
            case 'quote_id':
                $sort_by = 'trx_quotes.quote_number_id_crm';
                break;
            case 'latest_status':
                $sort_by = 'trx_addendums.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':   
                $sort_by = 'trx_purchase_agreements.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_addendums.request_date';
                break;
            default:
                $sort_by = 'trx_addendums.created_at';
                break;
        }

        $offset = ($page - 1) * $per_page;
        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $per_page,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];
        $related = [
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "
                SELECT
                    COUNT(*) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id";
        $dataQuery = "
                SELECT DISTINCT
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_addendums.created_at,
                    trx_purchase_agreements.pjb_type,
                    GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name,
                    trx_addendums.file_pjb_sign_customer,
                    trx_addendums.reject_reason
                FROM
                    trx_addendums
                LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                LEFT JOIN trx_quote_products ON trx_addendum_products.quote_product_id = trx_quote_products.id
            ";

        if ($status == 'active') {
            if (!$latest_status) {
                $specialWhere = "((trx_addendums.latest_status = 'Fully Approved' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_addendums.latest_status = 'Completed' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_addendums.latest_status = 'Waiting to upload' AND trx_quotes.employee_id = $get_emp->id ))";
            } else {
                $specialWhere = "(trx_addendums.latest_status LIKE '%$latest_status%')";
            }
           
            if ($whereCondition || $specialWhere) {
                $countQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }

                $countQuery .= implode(' AND ', $conditions);
            }
            $countQuery .= ";";
            $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

            if ($whereCondition || $specialWhere) {
                $dataQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }

                $dataQuery .= implode(" AND ", $conditions);
            }

            $dataQuery .= "
                GROUP BY
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_purchase_agreements.pjb_type,
                    trx_addendums.file_pjb_sign_customer,
                    trx_addendums.reject_reason
                ORDER BY
                    CASE
                        WHEN trx_addendums.latest_status = 'Fully Approved' THEN 1
                        WHEN trx_addendums.latest_status = 'Waiting to upload' THEN 2
                        ELSE 3
                    END,
                    $sort_by $sort_type
                LIMIT $per_page OFFSET $offset;
            ";
            $purchaseAgreement = DB::connection('crm')->select($dataQuery);

            $pagination = [
                'currentPage' => $page,
                'pageSize' => $per_page,
                'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                'totalRecord' => $totalCount,
            ];

            if ($totalCount > 0) {
                return response()->json([
                    'data' => $purchaseAgreement,
                    'pagination' => $pagination,
                    'related' => $related,
                ]);
            } else {
                return response()->json([
                    'data' => null,
                    'pagination' => $paginationEmpty,
                    'related' => $related,
                ]);
            }

            if ($status == 'outstanding') {
                if (!$latest_status) {
                    $specialWhere = "((trx_addendums.latest_status LIKE 'In Progress%' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_addendums.latest_status LIKE 'Pending%' AND trx_quotes.employee_id = $get_emp->id) OR (trx_addendums.latest_status LIKE 'Rejected%' AND trx_quotes.employee_id = $get_emp->id))";
                } else {
                    $specialWhere = "(trx_addendums.latest_status LIKE '%$latest_status%')";
                }
               
                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }
    
                    $countQuery .= implode(' AND ', $conditions);
                }
                $countQuery .= ";";
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;
    
                if ($whereCondition || $specialWhere) {
                    $dataQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }

                    $dataQuery .= implode(" AND ", $conditions);
                }
    
                $dataQuery .= "
                    GROUP BY
                        trx_addendums.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_addendums.request_date,
                        trx_addendums.latest_status,
                        trx_purchase_agreements.pjb_type,
                        trx_addendums.file_pjb_sign_customer,
                        trx_addendums.reject_reason
                    ORDER BY
                        CASE
                            WHEN trx_addendums.latest_status = 'Fully Approved' THEN 1
                            WHEN trx_addendums.latest_status = 'Waiting to upload' THEN 2
                            ELSE 3
                        END,
                        $sort_by $sort_type
                    LIMIT $per_page OFFSET $offset;
                ";
                $purchaseAgreement = DB::connection('crm')->select($dataQuery);
    
                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $per_page,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                    'totalRecord' => $totalCount,
                ];
    
                if ($totalCount > 0) {
                    return response()->json([
                        'data' => $purchaseAgreement,
                        'pagination' => $pagination,
                        'related' => $related,
                    ]);
                } else {
                    return response()->json([
                        'data' => null,
                        'pagination' => $paginationEmpty,
                        'related' => $related,
                    ]);
                }
            }
                
        } else {
            if ($position_name === "BUSINESS CONSULTANT") {
                if (!$latest_status) {
                    $specialWhere = "((trx_addendums.latest_status = 'Fully Approved' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_addendums.latest_status = 'Completed' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_addendums.latest_status = 'Waiting to upload' AND trx_quotes.employee_id = $get_emp->id ))";
                } else {
                    $specialWhere = "(trx_addendums.latest_status LIKE '%$latest_status%')";
                }
                
                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }

                    $countQuery .= implode(' AND ', $conditions);
                }
                $countQuery .= ";";
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;
                if ($whereCondition || $specialWhere) {
                    $dataQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }

                    $dataQuery .= implode(" AND ", $conditions);
                }

                $dataQuery .= "
                    GROUP BY
                        trx_addendums.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_addendums.request_date,
                        trx_addendums.latest_status,
                        trx_purchase_agreements.pjb_type,
                        trx_addendums.file_pjb_sign_customer,
                        trx_addendums.reject_reason
                    ORDER BY
                        CASE
                            WHEN trx_addendums.latest_status LIKE 'rejected%' THEN 1
                            WHEN trx_addendums.latest_status = 'In Progress' THEN 2
                            ELSE 3
                        END,
                        $sort_by $sort_type
                    LIMIT $per_page OFFSET $offset;
                ";
                $purchaseAgreement = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $per_page,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                    'totalRecord' => $totalCount,
                ];

                if ($totalCount > 0) {
                    return response()->json([
                        'data' => $purchaseAgreement,
                        'pagination' => $pagination,
                        'related' => $related,
                    ]);
                } else {
                    return response()->json([
                        'data' => null,
                        'pagination' => $paginationEmpty,
                        'related' => $related,
                    ]);
                }
            } else {
                if ($position_name === "LEGAL ASSOCIATE") {
                    $specialWhere = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_addendums.latest_status = 'Pending approval by BOD')";
                } else {
                    $specialWhere = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
                }
                $countQuery = "
                SELECT COUNT(DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_purchase_agreements.pjb_type) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }

                    $countQuery .= implode(' AND ', $conditions);
                }
                $countQuery .= ";";
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                SELECT DISTINCT  trx_addendums.id,
                                trx_quotes.quote_number_id_crm,
                                trx_purchase_agreements.agreement_number,
                                trx_addendums.request_date,
                                trx_addendums.latest_status,
                                trx_purchase_agreements.pjb_type,
                                trx_quote_products.product_name,
                                trx_addendums.file_pjb_sign_customer,
                                trx_addendums.reject_reason
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

                if ($whereCondition || $specialWhere) {
                    $dataQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    if ($year || $month) {
                        $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                    }
                    
                    $dataQuery .= implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;";
                $purchaseAgreement = DB::connection('crm')->select($dataQuery);


                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $per_page,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                    'totalRecord' => $totalCount,
                ];

                if ($totalCount > 0) {
                    return response()->json([
                        'data' => $purchaseAgreement,
                        'pagination' => $pagination,
                        'related' => $related,
                    ]);
                } else {
                    return response()->json([
                        'data' => null,
                        'pagination' => $paginationEmpty,
                        'related' => $related,
                    ]);
                }
            }
        }
    }

    function addendumDetail(Request $request,$id): JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }

        $addendumData = Addendum::with("revAddm.purchaseAgreement.quote.employee.organizationAssignments.position","purchaseAgreement.quote.employee.organizationAssignments.position",'addendumProduct.quoteProduct','purchaseAgreement.products.quoteProduct','customer','revAddm.customer','purchaseAgreement.customer','revAddm.addendumProduct.quoteProduct')->where("id",$id)->first();
        return response()->json([
            'message' => 'Purchase Agreement Detail',
            'data' => $addendumData
        ]);
    }

    function requestAddendum(Request $request, $id) : JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);

        $userId = $auth->userId;
        $get_emp = Employee::where('user_id',$userId)->first();

        $this->validate($request, [
            "customer_id" => "required",
            "request_date" => "required",
            "type_payment" => "required",
            "down_payment" => "required",
            "pjb_type" => "required",
            "seller_name" => "required",
            "seller_address" => "required",
            "seller_province" => "required",
            "seller_city" => "required",
            "seller_district" => "required",
            "seller_postal_code" => "required",
            "addendum_product" => "required",
            'addendum_product.*.quote_product_id' => 'required',
            'addendum_product.*.quantity' => 'required',
            'addendum_product.*.estimate_delivery' => 'required',
            'addendum_product.*.location_delivery' => 'required',
            'addendum_product.*.incoterm' => 'required',
            "leadtime_production" => "required",
            "addm_type" => "required",
            'type_payment' => 'required',
            'down_payment' => 'required',
            'term_of_payment' => 'required',
            'warranty' => 'required',
            'total_payment' => 'required',
            // 'payment_terms' => 'required',
            'is_down_payment' => 'required',
            'type_warranty' => 'required',
        ]);

        DB::beginTransaction();
        try {
            $newAddendum = new Addendum();
            $newAddendum->customer_id = $request->customer_id;
            $newAddendum->agreement_number = $request->agreement_number;
            $newAddendum->request_date = $request->request_date;
            $newAddendum->type_payment = $request->type_payment;
            $newAddendum->down_payment = $request->down_payment;
            $newAddendum->remark_delivery = $request->remark_delivery;
            $newAddendum->penalty = $request->penalty;
            $newAddendum->voucher = $request->voucher;
            $newAddendum->note = $request->note;
            $newAddendum->seller_name = $request->seller_name;
            $newAddendum->seller_address = $request->seller_address;
            $newAddendum->seller_province = $request->seller_province;
            $newAddendum->seller_city = $request->seller_city;
            $newAddendum->seller_district = $request->seller_district;
            $newAddendum->seller_postal_code = $request->seller_postal_code;
            $newAddendum->created_by = $userId;
            $newAddendum->leadtime_production = $request->leadtime_production;
            $newAddendum->term_of_payment = $request->term_of_payment;
            $newAddendum->total_quantity = $request->total_quantity;
            $newAddendum->latest_status = "In Progress";
            $newAddendum->spesification = $request->spesification;
            $newAddendum->sign_customer_1 = $request->sign_customer_1;
            $newAddendum->sign_customer_2 = $request->sign_customer_2;
            $newAddendum->customer_position_1 = $request->customer_position_1;
            $newAddendum->customer_position_2 = $request->customer_position_2;
            $newAddendum->warranty = str_replace("\n", ",", $request->warranty);
            $newAddendum->total_payment = $request->total_payment;
            $newAddendum->type_payment_detail = $request->type_payment_detail;
            $newAddendum->payment_terms = str_replace("\n", ",", $request->payment_terms);
            $newAddendum->is_down_payment = $request->is_down_payment;
            $newAddendum->type_warranty = $request->type_warranty;

            if ($request->addm_type === "from_pjb") {
                $purchaseAgreement = PurchaseAgreement::where("id",$id)->first();
                $newAddendum->purchase_agreement_id = $purchaseAgreement->id;
                $newAddendum->queue = 1;
            } else {
                $addendum = Addendum::where("id",$id)->first();
                $newAddendum->rev_addm_id = $addendum->id;
                $newAddendum->queue = $addendum->queue + 1;
                $newAddendum->purchase_agreement_id = $addendum->purchase_agreement_id;
            }
            $newAddendum->save();

            foreach ($request->addendum_product as $product) {
                try {
                    $newAddendumProduct = new AddendumProduct();
                    $newAddendumProduct->addendum_id = $newAddendum->id;
                    $newAddendumProduct->quote_product_id = $product['quote_product_id'];
                    $newAddendumProduct->quantity = $product["quantity"];
                    $newAddendumProduct->incoterm = $product["incoterm"];
                    $newAddendumProduct->location_delivery = $product["location_delivery"];
                    $newAddendumProduct->estimate_delivery = $product["estimate_delivery"];
                    $newAddendumProduct->start_production = $product["start_production"];
                    $newAddendumProduct->address_postal_code = $product["address_postal_code"];
                    $newAddendumProduct->created_by = $userId;
                    $newAddendumProduct->save();
                } catch (\Exception $e) {
                    DB::rollBack();
                    return response()->json([
                        "message" => "Failed to request Addendum"
                    ],500);
                }
            }


            $approval = $this->addNewApproval("PJB", $get_emp->user_id, $data_user['findOra']->id,$get_emp->id,25, date("Y-m-d"),$newAddendum->id,1, "");

            if (!$approval['status']) {
                AddendumProduct::where("addendum_id",$newAddendum->id)->delete();
                Addendum::where("id",$newAddendum->id)->delete();
                DB::rollBack();
                return response()->json([
                    'message' => 'Failed to request Purchase Agreement'
                ], 500);
            }

            $newAddendum->approval_id =  $approval['values']->id;
            $newAddendum->latest_status = "Pending approval by Sales Manager";
            $newAddendum->save();

            // Email Create addendum

            $recipients = explode(',', env('EMAIL_APPROVAL'));

            foreach ($recipients as $recipient) {
                [$email, $name] = explode(':', $recipient);                                                                                                     

            $number_pjb_addendum = $newAddendum->agreement_number;
            $pjb_id_addendum = $newAddendum;
            $transaction_type_addendum = "addendum";
            $bc_name = $addendum->purchaseAgreement->quote->employee->full_name;

            $bodyMailAddendum = "
            <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                    <p><strong>Dear ".$bc_name.",</strong></p>
                    <p>We’re pleased to inform you that your PJB has been successfully updated to an addendum.</p>
                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>". $number_pjb_addendum ."</h3>
                    <!-- Approval Button -->
                    <div style=' margin-top: 20px; align-item: center;'>
                        <a href='" . env('URL_DESKTOP') . " /#/hc/employee-management/approval-monitoring/203?id=".$pjb_id_addendum."&type=".$transaction_type_addendum."' target='_blank'
                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                            Click here to access
                        </a>
                    </div>

                    </div>
                    <!-- Footer -->
                    <p style='margin-top: 20px;'>Please review the latest document in our system for more information.Thank you!</p>
                        <p>Best regards,
                    <strong>
                        <br>Dikantor Team<br>PT Triatra Sinergia Pratama</p>
                    </strong>
                </div>
            </div>
            ";

            $currentDateTime = date('Y-m-d H:i:s');
            
            // send mail
            $newMailAddendum = new EmailQueue;
            $newMailAddendum->recipient_email = $email; 
            $newMailAddendum->user_id_target = $newAddendum->approval->employee->user_id;
            $newMailAddendum->subject = 'Success Create Addendum' . $number_pjb_addendum;
            $newMailAddendum->email_type = 'dikantor';
            $newMailAddendum->email_body_custom = $bodyMailAddendum;
            $newMailAddendum->action_from = 'approval';
            $newMailAddendum->status_send = false;
            $newMailAddendum->created_by = $userId;
            $newMailAddendum->created_at = $currentDateTime;
            $newMailAddendum->updated_at = $currentDateTime;
            $newMailAddendum->save();
            
            }

            // Email Addendum req approval
            $number_pjb = $newAddendum->agreement_number;
            $pjb_id = $newAddendum;
            $transaction_type = "addendum";
            $get_user = User::where('id', $userId)->first();

            $bodyMail = "

            <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                    <strong><p>Dear ".$newAddendum->approval->employee->full_name.",</p></strong>
                    <p>Please review and approve the Perjanjian Jual Beli Addendum. Please ensure all data is accurate and correct.</p>

                       <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                          <img src='https://ui-avatars.com/api/?name=" . $get_user->sname . "&background=A0A2CE&color=fff'
                            alt='" . $get_user->sname . "'
                            style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                            <div>
                            <strong style='display: block;'>" . $get_user->sname . "</strong>
                            <span style='color: #888;'>Requester</span>
                        </div>
                    </div>

                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                      <p>Is sending you a request to approve this PJB Addendum</p>
                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>".$number_pjb."</h3>
                    <!-- Approval Button -->
                    <div style=' margin-top: 20px; align-item: center;'>
                         <a href='" . env('URL_DESKTOP') . " /#/hc/employee-management/approval-monitoring/203?id=".$pjb_id."&type=".$transaction_type."' target='_blank'
                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                            Review & Approve
                        </a>
                    </div>

                    </div>

                    <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                        <p>Best regards,
                    <strong>
                        <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                    </strong>
                </div>
            </div>
        ";

            $currentDateTime = date('Y-m-d H:i:s');

            // send mail
            $newMail = new EmailQueue;
            $newMail->recipient_email = $newAddendum->approval->employee->office_email;
            $newMail->user_id_target = $newAddendum->approval->employee->user_id;
            $newMail->subject = 'Request Approval PJB Addendum '. $number_pjb ;
            $newMail->email_type = 'dikantor';
            $newMail->email_body_custom = $bodyMail;
            $newMail->action_from = 'Request Approval PJB Addendum';
            $newMail->status_send = false;
            $newMail->created_by = $userId;
            $newMail->created_at = $currentDateTime;
            $newMail->updated_at = $currentDateTime;

            $newMail->save(); 


            DB::commit();
            return response()->json([
                'message' => 'Request PJB Addendum Successfully!',
                'data' => $newAddendum
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Failed to request addendum',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    function editAddendum(Request $request, $id) : JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;

        $addendum = Addendum::with("purchaseAgreement.quote")->where('id', $id)->first();
        if (!$addendum) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request, [
            "customer_id" => "required",
            "request_date" => "required",
            "type_payment" => "required",
            "down_payment" => "required",
            "term_of_payment" => "required",
            "seller_name" => "required",
            "seller_address" => "required",
            "seller_province" => "required",
            "seller_city" => "required",
            "seller_district" => "required",
            "seller_postal_code" => "required",
            "addendum_product" => "required",
            'addendum_product.*.quote_product_id' => 'required',
            'addendum_product.*.quantity' => 'required',
            'addendum_product.*.estimate_delivery' => 'required',
            'addendum_product.*.location_delivery' => 'required',
            'addendum_product.*.incoterm' => 'required',
        ]);

        $get_emp = Employee::where('id', $addendum->purchaseAgreement->quote->employee_id)->first();
        DB::beginTransaction();

        try {
            $addendum->request_date = $request->request_date;
            $addendum->agreement_number = $request->agreement_number;
            $addendum->seller_name = $request->seller_name;
            $addendum->seller_address = $request->seller_address;
            $addendum->seller_province = $request->seller_province;
            $addendum->seller_city = $request->seller_city;
            $addendum->seller_district = $request->seller_district;
            $addendum->seller_postal_code = $request->seller_postal_code;
            $addendum->customer_id = $request->customer_id;
            $addendum->type_payment = $request->type_payment;
            $addendum->down_payment = $request->down_payment;
            $addendum->term_of_payment = $request->term_of_payment;
            $addendum->note = $request->note;
            $addendum->voucher = $request->voucher;
            $addendum->penalty = $request->penalty;
            $addendum->updated_by = $userId;
            $addendum->spesification = $request->spesification;
            $addendum->sign_customer_1 = $request->sign_customer_1;
            $addendum->sign_customer_2 = $request->sign_customer_2;
            $addendum->customer_position_1 = $request->customer_position_1;
            $addendum->customer_position_2 = $request->customer_position_2;
            $addendum->warranty = $request->warranty;
            $addendum->total_payment = $request->total_payment;
            $addendum->type_payment_detail = $request->type_payment_detail;
            $addendum->payment_terms = $request->payment_terms;
            $addendum->is_down_payment = $request->is_down_payment;
            $addendum->type_warranty = $request->type_warranty;

            foreach ($request->addendum_product as $product) {
                try {
                    AddendumProduct::where("id",$product['id'])->update([
                        "quote_product_id" => $product['quote_product_id'],
                        "quantity" => $product['quantity'],
                        "location_delivery" => $product['location_delivery'],
                        "estimate_delivery" => $product['estimate_delivery'],
                        "incoterm" => $product['incoterm'],
                        "address_postal_code" => $product['address_postal_code'],
                        "updated_by" => $userId,
                        "created_by" => $userId,
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    return response()->json([
                        'message' => $e->getMessage()
                    ], 500);
                }
            }

            if (Str::contains($addendum->latest_status, "rejected") || Str::contains($addendum->latest_status,"Rejected")) {
                $approval = $this->addNewApproval("PJB", $get_emp->user_id, $data_user['findOra']->id,$get_emp->id,25, date("Y-m-d"),$id,1, "");

                if (!$approval['status']) {
                    DB::rollBack();
                    return response()->json([
                        'message' => 'Failed to update Purchase Agreement'
                    ], 500);
                }

                $addendum->approval_id = $approval['values']->id;
                $addendum->latest_status = "Pending approval by Sales Manager";
                $addendum->reject_reason = "";

                // Email Req Approval for reject addendum
                $number_pjb = $addendum->agreement_number;
                $pjb_id = $addendum->id;
                $transaction_type = "pjb";

                $get_user = User::where('id', $userId)->first();

                $bodyMail = "

                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <strong><p>Dear ".$addendum->approval->employee->full_name.",</p></strong>
                        <p>Please review and approve the Perjanjian Jual Beli Addendum. Please ensure all data is accurate and correct.</p>

                           <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                              <img src='https://ui-avatars.com/api/?name=" . $get_user->sname . "&background=A0A2CE&color=fff'
                                alt='" . $get_user->sname . "'
                                style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                <div>
                                <strong style='display: block;'>" . $get_user->sname . "</strong>
                                <span style='color: #888;'>Requester</span>
                            </div>
                        </div>

                        <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                          <p>Is sending you a request to approve this PJB Addendum</p>
                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>".$number_pjb."</h3>
                        <!-- Approval Button -->
                        <div style=' margin-top: 20px; align-item: center;'>
                           <a href='" . env('URL_DESKTOP') . " /#/hc/employee-management/approval-monitoring/203?id=".$pjb_id."&type=".$transaction_type."' target='_blank'
                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                Review & Approve
                            </a>
                        </div>

                        </div>

                        <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                            <p>Best regards,
                        <strong>
                            <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                        </strong>
                    </div>
                </div>
            ";

                $currentDateTime = date('Y-m-d H:i:s');

                // send mail
                $newMail = new EmailQueue;
                $newMail->recipient_email = $addendum->approval->employee->office_email;
                $newMail->user_id_target = $addendum->approval->employee->user_id;
                $newMail->subject = 'Request Approval PJB Addendum '. $number_pjb;
                $newMail->email_type = 'dikantor';
                $newMail->email_body_custom = $bodyMail;
                $newMail->action_from = 'Request Approval PJB Addendum';
                $newMail->status_send = false;
                $newMail->created_by = $userId;
                $newMail->created_at = $currentDateTime;
                $newMail->updated_at = $currentDateTime;

                $newMail->save();
            }

            $addendum->save();
            DB::commit();

            return response()->json([
                'message' => 'Request Addendum Successfully!'
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                "message" => "Failed to edit addendum"
            ],500);
        }
    }

    function getAttachment(Request  $request, $id) {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }

        $addendum = Addendum::where('id', $id)->first();
        if (!$addendum) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $file_type = $request->type;

        if ($file_type === "pjb_addendum"){
            $path = app()->basePath("public/uploads/purchase_agreement/pjb_addendum/".str_replace("/", "_", $addendum->agreement_number).".pdf");
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "purchase_order") {
            $path = app()->basePath("public/uploads/addendum/" . $addendum->file_purchase_order);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "prelim") {
            $path = app()->basePath("public/uploads/addendum/" . $addendum->file_prelim);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "quotation") {
            $path = app()->basePath("public/uploads/addendum/" . $addendum->file_quotation);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else {
            if ($addendum->latest_status === "Fully Approved" || $addendum->latest_status === "Waiting to upload") {
                $path = app()->basePath("public/uploads/addendum/".$addendum->file_pjb_sign_bod);
                $file = file_get_contents($path);
                $type = mime_content_type($path);
                return response($file)->header('Content-Type', $type);
            } else if ($addendum->latest_status === "Completed") {
                $path = app()->basePath("public/uploads/addendum/".$addendum->file_pjb_sign_customer);
                $file = file_get_contents($path);
                $type = mime_content_type($path);
                return response($file)->header('Content-Type', $type);
            }
        }
    }

    function previewAttachment(Request $request, $id) {
        $addendum = Addendum::where('id', $id)->first();
        $filename = $request->filename;
        $type = $request->type;

        if ($type === "pjb_addendum"){
            $path = app()->basePath("public/uploads/purchase_agreement/pjb_addendum/".str_replace("/", "_", $addendum->agreement_number).".pdf");
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        }

        if ($filename) {
            $path = app()->basePath("public/uploads/addendum/".$filename);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        }

        return response()->json([
            "message" => "no file preview!"
        ]);
    }

    function uploadAttachment(Request $request, $id) {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $userId = $auth->userId;

        $addendum = Addendum::findOrFail($id);
        if (!$addendum) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $filename = "";
        $isReupload = $request->is_reupload;
        $type = $request->type;
        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/addendum"),$filename);
            $request['attachment_pjb_by_customer'] = $filename;
        }

        if (!$type) {
            if ($isReupload) {
                $path = app()->basePath("public/uploads/addendum/".$addendum->file_pjb_sign_customer);
                unlink($path);
                $addendum->file_pjb_sign_customer = $filename;
            } else {
                if ($addendum->latest_status === "Pending approval by BOD") {
                    $addendum->file_pjb_sign_bod = $filename;
                    $addendum->latest_status = "Fully Approved";

                    // Email notif approve addendum (bc)

                    $emailApprovalList = explode(',', env('EMAIL_APPROVAL', ''));

                    $bodNames = [];
                    foreach ($emailApprovalList as $approval) {
                        list(, $name) = explode(':', $approval); 
                        $bodNames[] = $name; 
                    }
                     
                    $bodNameString = implode(', ', $bodNames);

                    $bc_name = $addendum->purchaseAgreement->quote->employee->full_name;
                    $number_pjb = $addendum->agreement_number;
                    $nameApproverData = Employee::where('user_id', $userId)->first();
                    $name_approver = $nameApproverData->full_name;
        
                    $bodyMailBC = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <p>Dear " . $bc_name . ",</p>
                        <p>The Addendum has been approved by ". $name_approver ." </p>
                        <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                            <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Approved.png?updatedAt=1732509011955' alt='Dikantor' width='50'>
                            <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                            <p> Has Been Approved - by <strong>".$bodNameString."</strong></p>
                            <!-- Approval Button -->
                            <div style=' margin-top: 20px; align-item: center;'>
                            <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259' target='_blank'
                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                View PJB
                            </a>
                            </div>
                        </div>
                        <!-- Footer -->
                        <p style='margin-top: 20px;'>The Addendum will proceed to the next stage of the process. Thank you!</p>
                        <p>Best regards,
                            <strong>
                            <br>".$bodNameString."<br>PT Triatra Sinergia Pratama
                            </strong>
                        </p>
                    </div>
                    ";
        
                    $currentDateTime = date('Y-m-d H:i:s');
                    $findEmployee = Employee::where('id', $addendum->purchaseAgreement->quote->employee_id)->first();
        
                    // send mail                        
                    $newMailBC = new EmailQueue;
                    $newMailBC->recipient_email = $findEmployee->office_email;
                    $newMailBC->user_id_target = $findEmployee->user_id;
                    $newMailBC->subject = 'Yeay! Your Addendum ' . $number_pjb . ' Has Been Approved';
                    $newMailBC->email_type = 'dikantor';
                    $newMailBC->email_body_custom = $bodyMailBC;
                    $newMailBC->action_from = 'PJB Approved Addendum';
                    $newMailBC->status_send = false;
                    $newMailBC->created_by = $userId;
                    $newMailBC->created_at = $currentDateTime;
                    $newMailBC->updated_at = $currentDateTime;
                    
                    $newMailBC->save();


                    // Email full approve addendum

                    $pjb_id = $addendum->id;
                    $transaction_type = "addendum";
                    $bc_name = $addendum->purchaseAgreement->quote->employee->full_name;
                    $number_pjb = $addendum->agreement_number;

                    $bodyMail = "

                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p><strong>Dear ".$bc_name.",</strong></p>
                                                <p>The PJB Addendum has been fully approved, please complete it by obtaining the customer's signature as soon as possible.</p>
                                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                            <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/signing.png?updatedAt=1732509011819' alt='Dikantor' width='50'>
                                                <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                                <p>
                                                Has Been Fully Approved!
                                                </p>

                                            <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                            <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259?id=".$pjb_id."&status=active&type=".$transaction_type."' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                        View Document & Upload
                                        </a>
                                    </div>

                                    </div>

                                    <!-- Footer -->
                                    <p style='margin-top: 20px;'>After the customer signs, please upload the document to proceed with the PJB Addendum process. Thank you!</p>
                                    <p>Best regards,
                                    <strong>
                                            <br>Legal<br>PT Triatra Sinergia Pratama</p>
                                </strong>
                                    </div>
                    </div>
                    ";
                    $currentDateTime = date('Y-m-d H:i:s');

                    $findEmployee = Employee::where('id', $addendum->purchaseAgreement->quote->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Good News! Your PJB Addendum ' . $number_pjb . ' has been fully approved!';
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'full approved pjb (addendum)';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();

                } else if ($addendum->latest_status === "Waiting to upload") {
                    $addendum->file_pjb_sign_customer = $filename;
                    $addendum->latest_status = "Completed";

                    // Email Complated addendum to bc

                        $file_pjb = $addendum->file_pjb_sign_customer;
                        $number_pjb = $addendum->agreement_number;
                        $bc_name = $addendum->purchaseAgreement->quote->employee->full_name;
                        $pjb_id = $addendum->id;
                        $transaction_type = "addendum";

                        $bodyMail = "

                        <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                            <p><strong>Dear ".$bc_name.",</strong></p>
                                                <p>The PJB Addendum has been completed, you can review the document below.</p>

                                                <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                            <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/signed.png?updatedAt=1732509011572' alt='Dikantor' width='50'>
                                                            <h3 style='margin-top: 0; font-size: 18px; padding-top: 10px;'>".$number_pjb."</h3>
                                                            <p>Has Been Completed!</p>

                                                        <!-- Approval Button -->
                                                            <div style=' margin-top: 20px; align-item: center;'>
                                                                    <a href='". env('URL_DESKTOP') ."/#/sales/business-consultant/pjb/259?id=".$pjb_id."&status=active&type=".$transaction_type."' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                            View Document
                                                                    </a>
                                                                </div>

                                                            </div>

                                                        <!-- Footer -->
                                                    <p style='margin-top: 20px;'>The PJB Addendum process has reached this point. Thank you!</p>
                                                    <p>Best regards,
                                            <strong>
                                            <br>Sales  Division<br>PT Triatra Sinergia Pratama</p>
                                        </strong>
                                    </div>
                            </div>
                        ";

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $addendum->purchaseAgreement->quote->employee_id)->first();
                        // send mail
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = 'Awesome! Your PJB ' . $number_pjb . 'has been Completed!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Complated PJB (Addendum)';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();

                        //    Email TO Legal
                        $file_pjb = $addendum->file_pjb_sign_customer;
                        $number_pjb = $addendum->agreement_number;
                        $bc_name = $addendum->purchaseAgreement->quote->employee->full_name;
                        $pjb_id = $addendum->id;
                        $transaction_type = "addendum";

                        $bodyMail = "

                        <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                        <p><strong>Dear ".$bc_name.",</strong></p>
                                            <p>The PJB Addendum has been completed, you can review the document below.</p>

                                                <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                        <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/signed.png?updatedAt=1732509011572' alt='Dikantor' width='50'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding-top: 10px;'>".$number_pjb."</h3>
                                                        <p>Has Been Completed!</p>

                                                    <!-- Approval Button -->
                                                        <div style=' margin-top: 20px; align-item: center;'>
                                                                <a href='". env('URL_DESKTOP') ."/#/sales/business-consultant/pjb/259?id=".$pjb_id."&status=active&type=".$transaction_type."' target='_blank'
                                                        style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                        View Document
                                                                </a>
                                                            </div>

                                                        </div>

                                                 <!-- Footer -->
                                             <p style='margin-top: 20px;'>The PJB Addendum process has reached this point. Thank you!</p>
                                              <p>Best regards,
                                       <strong>
                                      <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                                 </strong>
                              </div>
                      </div>
                    ";

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $addendum->purchaseAgreement->quote->employee_id)->first();
                        // send mail
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = 'Awesome! Your PJB ' . $number_pjb . ' has been Completed!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Complated PJB Legal (Addendum)';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();
                }
            }
        } else {
            if ($type === "purchase_order") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/addendum/" . $addendum->file_purchase_order);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $addendum->file_purchase_order = $filename;
            } else if($type === "prelim") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/addendum/" . $addendum->file_prelim);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $addendum->file_prelim = $filename;
            } else if ($type === "quotation") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/addendum/" . $addendum->file_quotation);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $addendum->file_quotation = $filename;
            }
        }
        $addendum->save();
        return response()->json([
            "message" => "Successfully upload attachment",
            "data" => $filename,
        ]);
    }

    function approvalMonitoringSummary(Request $request) : JsonResponse {
        $year = $request->year;
        $month = $request->month;

        $query = "
            SELECT COUNT(*) as total FROM trx_addendums WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month
        ";

        $whereOutstanding = $query . " AND (
            latest_status REGEXP '(^|[^a-zA-Z])progress([^a-zA-Z]|$)' 
            OR latest_status REGEXP '(^|[^a-zA-Z])rejected([^a-zA-Z]|$)' 
            OR latest_status REGEXP '(^|[^a-zA-Z])pending([^a-zA-Z]|$)'
        ) 
        AND latest_status NOT REGEXP 'approved by'
        AND latest_status NOT REGEXP 'fully approved'";

        $whereCompleted = $query . " AND trx_addendums.latest_status = 'Completed'";
        $whereBySales = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])sales([^a-zA-Z]|$)'";
        $whereByFinance = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])finance([^a-zA-Z]|$)'";
        $whereByLegal = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])legal([^a-zA-Z]|$)'";
        $whereByBod = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])bod([^a-zA-Z]|$)'";
        $whereByMarketing = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])marketing([^a-zA-Z]|$)'";
        $whereByRejected = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])rejected([^a-zA-Z]|$)'";
        $whereByFullApprove = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])fully([^a-zA-Z]|$)'";
        $whereByProgress = $query . " AND latest_status REGEXP '(^|[^a-zA-Z])progress([^a-zA-Z]|$)'";

        $data = [
            "outstanding" => DB::connection("crm")->select($whereOutstanding)[0]->total ?? 0,
            "completed" => DB::connection("crm")->select($whereCompleted)[0]->total ?? 0,
            "sales" => DB::connection("crm")->select($whereBySales)[0]->total ?? 0,
            "finance" => DB::connection("crm")->select($whereByFinance)[0]->total ?? 0,
            "legal" => DB::connection("crm")->select($whereByLegal)[0]->total ?? 0,
            "bod" => DB::connection("crm")->select($whereByBod)[0]->total ?? 0,
            "marketing" => DB::connection("crm")->select($whereByMarketing)[0]->total ?? 0,
            "rejected" => DB::connection("crm")->select($whereByRejected)[0]->total ?? 0,
            "approved" => DB::connection("crm")->select($whereByFullApprove)[0]->total ?? 0,
            "inprogress" => DB::connection("crm")->select($whereByProgress)[0]->total ?? 0
        ];

        return response()->json([
            "data" => $data
        ]);
    }


    public function DashboardAddendum(Request $request): JsonResponse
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
    
        $get_emp = Employee::where('user_id', $userId)->first();
        
        if (!$get_emp) {
            return response()->json([
                'message' => 'Employee not found!'
            ], 404);
        }
    
        $year = $request->year;
        $month = $request->month;
    
        $query = "
                      SELECT COUNT(*) as total
                        FROM trx_addendums
                        LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                        LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                        WHERE trx_quotes.employee_id = $get_emp->id
                        AND MONTH(trx_addendums.created_at) = $month
                        AND YEAR(trx_addendums.created_at) = $year";
          
        $whereOutstanding = $query . " AND (
                        trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])in([^a-zA-Z]|$)' 
                        OR trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])rejected([^a-zA-Z]|$)' 
                        OR trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])pending([^a-zA-Z]|$)'
                       
                    ) 
                ";
    
        $whereCompleted = $query . " AND ( 
                        trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])fully([^a-zA-Z]|$)' 
                        OR trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])Completed([^a-zA-Z]|$)' 
                        OR trx_addendums.latest_status REGEXP '(^|[^a-zA-Z])Waiting to upload([^a-zA-Z]|$)'
                        ) 
                        ";
    
        $wherePending = $query . " AND trx_addendums.latest_status LIKE 'Pending%'";
    
        $whereRejected = $query . " AND trx_addendums.latest_status LIKE 'Rejected%'";
    
        $whereProgress = $query . " AND trx_addendums.latest_status = 'In Progress%'";
    
        $outstandingCount = DB::connection("crm")->select($whereOutstanding)[0]->total ?? 0;
        $completedCount = DB::connection("crm")->select($whereCompleted)[0]->total ?? 0;
        $inprogressCount = DB::connection("crm")->select($whereProgress)[0]->total ?? 0;
        $pendingCount = DB::connection("crm")->select($wherePending)[0]->total ?? 0;
        $rejectedCount = DB::connection("crm")->select($whereRejected)[0]->total ?? 0;
    
        $validOutstanding = ($outstandingCount > 0);
        $validPending = ($pendingCount > 0); 
        $validCompleted = ($completedCount > 0);
        $validRejected = ($rejectedCount > 0);
        $validProgress = ($inprogressCount > 0);
    
        $data = [

            "outstanding" => $validOutstanding ? $outstandingCount : 0,
            "completed" => $validCompleted ? $completedCount : 0,  
            "inprogress" => $validProgress ? $inprogressCount : 0, 
            "pendingapproval" => $validPending ? $pendingCount : 0,
            "rejected" => $validRejected ? $rejectedCount : 0,
        ];
    
        return response()->json([
            'status' => 200,  
            'values' => $data
        ], 200);
    }


    function approvalSummary(Request $request) : JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;
        $get_emp = Employee::where('user_id', $userId)->first();

        $query =  "
            SELECT COUNT(*) as total FROM trx_addendums
                LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
            WHERE `main-db`.trx_approvals.employee_id = $get_emp->id
        ";

        $countApproval = DB::connection("crm")->select($query)[0]->total;
        return response()->json([
            "countApproval" => $countApproval
        ]);
    }

    function listApprovalMonitoring(Request $request) : JsonResponse {
        $status = $request->status;
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'desc';
        $filters = $request->filters;
        $year = $request->year;
        $month = $request->month;

        switch ($sort_by) {
            case 'quote_id':
                $sort_by = 'trx_quotes.quote_number_id_crm';
                break;
            case 'latest_status':
                $sort_by = 'trx_addendums.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':
                $sort_by = 'trx_purchase_agreements.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_addendums.request_date';
                break;
            default:
                $sort_by = 'trx_addendums.created_at';
                break;
        }

        $offset = ($page - 1) * $per_page;
        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $per_page,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];
        $related = [
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "
                SELECT
                    COUNT(*) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id";
        $dataQuery = "
                SELECT DISTINCT
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_purchase_agreements.pjb_type,
                    trx_addendums.created_at,
                    employee_approvals.full_name AS pic,
                    employee_requestor.full_name AS request_by,
                    GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
                FROM
                    trx_addendums
                LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                LEFT JOIN trx_quote_products ON trx_addendum_products.quote_product_id = trx_quote_products.id
                LEFT JOIN `main-db`.trx_approvals ON trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
                LEFT JOIN `main-db`.ms_employees employee_approvals ON  `main-db`.trx_approvals.employee_id = employee_approvals.id
                LEFT JOIN `main-db`.ms_employees employee_requestor ON trx_quotes.employee_id = employee_requestor.id
            ";
        if ($status == 'active') {
            $specialWhere = "(trx_addendums.latest_status = 'Fully Approved' OR trx_addendums.latest_status = 'Completed' OR trx_addendums.latest_status = 'Waiting to upload')";
            if ($whereCondition || $specialWhere) {
                $countQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }

                $countQuery .= implode(' AND ', $conditions);
            }
            $countQuery .= ";";
            $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

            if ($whereCondition || $specialWhere) {
                $dataQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }
                $dataQuery .= implode(" AND ", $conditions);
            }

            $dataQuery .= "
                GROUP BY
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_purchase_agreements.pjb_type
                ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;
            ";
            $purchaseAgreement = DB::connection('crm')->select($dataQuery);

            $pagination = [
                'currentPage' => $page,
                'pageSize' => $per_page,
                'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                'totalRecord' => $totalCount,
            ];

            if ($totalCount > 0) {
                return response()->json([
                    'data' => $purchaseAgreement,
                    'pagination' => $pagination,
                    'related' => $related,
                ]);
            } else {
                return response()->json([
                    'data' => null,
                    'pagination' => $paginationEmpty,
                    'related' => $related,
                ]);
            }
        } else {
            $specialWhere = "(trx_addendums.latest_status != 'Fully Approved' AND trx_addendums.latest_status != 'Completed' AND trx_addendums.latest_status != 'Waiting to upload')";
            $countQuery = "
                SELECT COUNT(DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_addendums.created_at,
                                 trx_purchase_agreements.pjb_type) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

            if ($whereCondition || $specialWhere) {
                $countQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }

                $countQuery .= implode(' AND ', $conditions);
            }
            $countQuery .= ";";
            $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

            $dataQuery = "
                SELECT DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_purchase_agreements.pjb_type,
                                 employee_approvals.full_name AS pic,
                                employee_requestor.full_name AS request_by,
                                trx_addendums.created_at,
                                 GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                    LEFT JOIN `main-db`.ms_employees employee_approvals ON  `main-db`.trx_approvals.employee_id = employee_approvals.id
                    LEFT JOIN `main-db`.ms_employees employee_requestor ON trx_quotes.employee_id = employee_requestor.id
                ";

            if ($whereCondition || $specialWhere) {
                $dataQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }
                if ($year || $month) {
                    $conditions[] = "(YEAR(trx_addendums.created_at) = $year AND MONTH(trx_addendums.created_at) = $month)";
                }
                $dataQuery .= implode(" AND ", $conditions);
            }

            $dataQuery .= "
                GROUP BY
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_purchase_agreements.pjb_type
                ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;
            ";
            $purchaseAgreement = DB::connection('crm')->select($dataQuery);


            $pagination = [
                'currentPage' => $page,
                'pageSize' => $per_page,
                'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                'totalRecord' => $totalCount,
            ];

            if ($totalCount > 0) {
                return response()->json([
                    'data' => $purchaseAgreement,
                    'pagination' => $pagination,
                    'related' => $related,
                ]);
            } else {
                return response()->json([
                    'data' => null,
                    'pagination' => $paginationEmpty,
                    'related' => $related,
                ]);
            }
        }
    }

    function listNeedApproval(Request  $request) : JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;
        $get_emp = Employee::where('user_id', $userId)->first();

        $status = $request->status;
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'asc';
        $filters = $request->filters;

        switch ($sort_by) {
            case 'quote_id':
                $sort_by = 'trx_quotes.quote_number_id_crm';
                break;
            case 'latest_status':
                $sort_by = 'trx_addendums.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':
                $sort_by = 'trx_purchase_agreements.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_addendums.request_date';
                break;
            default:
                $sort_by = 'trx_addendums.created_at';
                break;
        }

        $offset = ($page - 1) * $per_page;
        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $per_page,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];
        $related = [
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $position_name = $data_user["findOra"]->position->sname;
        if ($position_name === "LEGAL ASSOCIATE") {
            $specialWhere = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_addendums.latest_status = 'Pending approval by BOD')";
        } else {
            $specialWhere = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
        }

        $countQuery = "
                SELECT COUNT(DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.created_at,
                                 trx_addendums.latest_status,
                                 trx_purchase_agreements.pjb_type) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

        if ($whereCondition || $specialWhere) {
            $countQuery .= " WHERE ";
            $conditions = [];
            if ($whereCondition) {
                $conditions[] = $whereCondition;
            }
            if ($specialWhere) {
                $conditions[] = $specialWhere;
            }

            $countQuery .= implode(' AND ', $conditions);
        }
        $countQuery .= ";";
        $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

        $dataQuery = "
                SELECT DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_purchase_agreements.pjb_type,
                                 trx_addendums.approval_id,
                                 trx_addendums.created_at,
                                 GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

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

        $dataQuery .= "
            GROUP BY
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_purchase_agreements.pjb_type
            ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;
        ";
        $purchaseAgreement = DB::connection('crm')->select($dataQuery);


        $pagination = [
            'currentPage' => $page,
            'pageSize' => $per_page,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
            'totalRecord' => $totalCount,
        ];

        if ($totalCount > 0) {
            return response()->json([
                'data' => $purchaseAgreement,
                'pagination' => $pagination,
                'related' => $related,
            ]);
        } else {
            return response()->json([
                'data' => null,
                'pagination' => $paginationEmpty,
                'related' => $related,
            ]);
        }
    }

    public function updateStatus(Request $request, $id) {
        $status = $request->status;
        $purchaseAgreement = Addendum::find($id);

        if ($purchaseAgreement->latest_status !== "Completed") {
            $purchaseAgreement->latest_status = $status;
            $purchaseAgreement->save();
            return response()->json([
                "data" => $purchaseAgreement,
            ]);
        } else {
            return response()->json([
                "data" => $purchaseAgreement
            ]);
        }
    }

    public function checkStatusAddendum(Request $request, $id) {
        $addendum = Addendum::where("purchase_agreement_id",$id)->latest()->first();
        if ($addendum) {
            return response()->json([
                "message" => "PJB ID already have addendum",
                "data" => [
                    "addendum_id" => $addendum->id
                ]
            ]);
        } else {
            return response()->json([
                "message" => "PJB ID not have addendum yet",
                "data" => null,
            ]);
        }

    }

    public function getApproverList($id) {
        $addendum = Addendum::find($id);

        $approverList = DB::select(
            "
                SELECT DISTINCT
                    ms_employees.full_name,
                    ms_employees.id
                FROM trx_approvals JOIN `main-db`.ms_employees ON trx_approvals.employee_id = ms_employees.id
                WHERE trx_id = ".$addendum->purchase_agreement_id." AND flow_name = 'PJB' AND (processed = 'approved')
            "
        );

         $legalApproval = (object) [
            "full_name" => $addendum->approval->employee->full_name,
            "id" => $addendum->approval->employee->id
        ];
        $approverList = collect($approverList)->push($legalApproval)->toArray();
        $mktHead = Position::where("sname", "MARKETING DIVISION HEAD")->first();
        $organizationAssignment = OrganizationAssignment::with("employee")->where("position_id", $mktHead->id)->where("work_location_id", 25)->first();
        $data = [];
        if (is_array($approverList)) {
            foreach ($approverList as $index => $item) {
                $position = "";
                switch ($index) {
                    case 0:
                        $position = "SALES";
                        break;
                    case 1:
                        $position = "MARKETING";
                        break;
                    case 2:
                        $position = "FINANCE";
                        break;
                    case 3:
                        $position = "LEGAL";
                        break;
                }
                $data[] = [
                    'employee_id' => $item->id,
                    'employee_name' => $item->full_name,
                    'employee_position' => $position,
                ];
            }
        }

        if (is_array($data)) {
            $data[] = [
                "employee_id" => $organizationAssignment->employee->id,
                "employee_name" => $organizationAssignment->employee->full_name,
                "employee_position" => $mktHead->sname
            ];
        }

        $customer_sign = $addendum->sign_customer_1;
        $customer_position = $addendum->customer_position_1;
        $customer_sign .= $addendum->sign_customer_2 ? " DAN ". $addendum->sign_customer_2 : "";
        $customer_position .= $addendum->customer_position_2 ? " DAN ". $addendum->customer_position_2 : "";
        $data[] = [
            "sign_customer" => $customer_sign,
            "position_customer" => $customer_position
        ];

        return response()->json([
            "approver_list" => $data
        ]);
    }
}
