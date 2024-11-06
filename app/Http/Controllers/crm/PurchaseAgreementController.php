<?php
// PJB Controller
namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\Approval;
use App\Http\Models\Crm\Addendum;
use App\Http\Models\Crm\PurchaseAgreement;
use App\Http\Models\Crm\PurchaseAgreementProduct;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\EmailQueue;
use App\Http\Models\Employee;
use App\Http\Models\Flow;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\PoGrHistory;
use App\Http\Models\Presence;
use App\Http\Models\PriceCalculationRequest;
use App\Http\Models\SpbDetail;
use App\Http\Models\SpbHeader;
use App\Http\Models\SpbLog;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use App\Models\SystemConfig;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PurchaseAgreementController extends Controller{
    protected $globalController;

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
                            $condition = "trx_purchase_agreements.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '%$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '%$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_purchase_agreements.request_date LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_purchase_agreements.latest_status LIKE '$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_purchase_agreements.request_date LIKE '$value%'";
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
                        return "trx_purchase_agreements.latest_status $operatorValue '$value'";
                    } elseif ($field == 'pjb_id') {
                        return "trx_purchase_agreements.agreement_number $operatorValue '$value'";
                    } else if ($field == 'pjb_type') {
                        return "trx_purchase_agreements.pjb_type $operatorValue '$value'";
                    } else if ($field == 'request_date') {
                        return "trx_purchase_agreements.request_date $operatorValue '$value'";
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

    function insertFromCrm(Request $request):JsonResponse {
        $data = $request->all();
        if ($data) {
            try {
                $result = SystemConfig::whereIn('id', [77,78,79,80,81,82])->get();
                $seller = [];
                foreach ($result as $item) {
                    switch ($item['name_space']) {
                        case "PJB Seller Name" :
                            $seller['seller_name'] = $item['value'];
                            break;
                        case "PJB Seller Address" :
                            $seller['seller_address'] = $item['value'];
                            break;
                        case "PJB Seller Province" :
                            $seller['seller_province'] = $item['value'];
                            break;
                        case "PJB Seller City" :
                            $seller['seller_city'] = $item['value'];
                            break;
                        case "PJB Seller District" :
                            $seller['seller_district'] = $item['value'];
                            break;
                        case "PJB Seller Postal Code" :
                            $seller["seller_postal_code"] = $item['value'];
                            break;
                    }
                }
                foreach ($data as $value) {
                    $quote_number_id = $value['quote_number_id'];

                    $quote = Quote::where('quote_number_id_crm', $quote_number_id)->first();
                    $quoteProduct = QuoteProduct::where('quote_id', $quote->id)->get();
                    $get_emp = Employee::where('id', $quote->employee_id)->first();
                    if (!$quote || !$quoteProduct) {
                        return response()->json([
                            'message' => 'Quote not found'
                        ], 404);
                    }

                    DB::beginTransaction();

                    //bulk insert into purchase agreement
                    $purchase_agreement = new PurchaseAgreement();
                    $purchase_agreement->request_date = $value['date'];
                    $purchase_agreement->pjb_type = $value['pjb_type'];
                    $purchase_agreement->quote_id = $quote->id;
                    $purchase_agreement->latest_status = "In Progress";
                    $purchase_agreement->customer_id = $quote->customer_id;
                    $purchase_agreement->created_by = $get_emp->user_id;
                    $purchase_agreement->agreement_number = $value['pjb_id'];
                    $purchase_agreement->type_payment = "";
                    $purchase_agreement->down_payment = 0;
                    $purchase_agreement->seller_name = $seller["seller_name"];
                    $purchase_agreement->seller_address = $seller["seller_address"];
                    $purchase_agreement->seller_province = $seller["seller_province"];
                    $purchase_agreement->seller_district = $seller["seller_district"];
                    $purchase_agreement->seller_city = $seller["seller_city"];
                    $purchase_agreement->seller_postal_code = $seller["seller_postal_code"];

                    if ($purchase_agreement->save()) {
                        foreach ($quoteProduct as $product) {
                            $purchase_agreement->products()->create([
                                "quote_product_id" => $product->id,
                                "quantity" => $product->quantity,
                                "term_of_payment" => "",
                                "location_delivery" => "",
                                "estimate_delivery" => 0,
                                "incoterm" => "",
                                "created_by" => $get_emp->user_id,
                            ]);
                        }

                        DB::commit();
                    } else {
                        DB::rollBack();
                        return response()->json([
                            'message' => 'Failed to create Purchase Agreement'
                        ], 500);
                    }
                }

                return response()->json([
                    'message' => 'Purchase Agreement created successfully'
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'message' => $e->getMessage()
                ], 500);
            }
        } else {
            return response()->json([
                'message' => "Data is empty"
            ],500);
        }
    }

    function requestPurchaseAgreement(Request $request, $id): JsonResponse {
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

        $purchaseAgreement = PurchaseAgreement::with("quote","products")->where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request,[
            'agreement_number' => 'required',
            'request_date' => 'required|date',
            'seller_name' => 'required',
            'seller_address' => 'required',
            'seller_province' => 'required',
            'seller_city' => 'required',
            'seller_district' => 'required',
            'seller_postal_code' => 'required',
            'customer_id' => 'required',
            'products' => 'required|array|min:1', // make sure products is an array and has at least 1 item,
            'products.*.id' => 'required',
            'products.*.quote_product_id' => 'required',
            'products.*.quantity' => 'required',
            'products.*.estimate_delivery' => 'required',
            'products.*.term_of_payment' => 'required',
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
        ]);

        $filename = "";
        if ($request->pjb_type === "Customer") {
            if ($request->hasFile("attachment")) {
                $file = $request->file("attachment");
                $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(app()->basePath("public/uploads/purchase_agreement"),$filename);
                $request['attachment_pjb_by_customer'] = $filename;
            }
        }

        $get_emp = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();

        DB::beginTransaction();

        try {
            $purchaseAgreement->request_date = $request->request_date;
            $purchaseAgreement->agreement_number = $request->agreement_number;
            $purchaseAgreement->seller_name = $request->seller_name;
            $purchaseAgreement->seller_address = $request->seller_address;
            $purchaseAgreement->seller_province = $request->seller_province;
            $purchaseAgreement->seller_city = $request->seller_city;
            $purchaseAgreement->seller_district = $request->seller_district;
            $purchaseAgreement->seller_postal_code = $request->seller_postal_code;
            $purchaseAgreement->customer_id = $request->customer_id;
            $purchaseAgreement->type_payment = $request->type_payment;
            $purchaseAgreement->down_payment = $request->down_payment;
            $purchaseAgreement->pjb_customer = $filename;
            $purchaseAgreement->created_by = $userId;
            $purchaseAgreement->updated_by = $userId;
//            $purchaseAgreement = $purchaseAgreement->update([
//                "agreement_number" => $request->agreement_number,
//                "request_date" => $request->request_date,
//                "seller_name" => $request->seller_name,
//                "seller_address" => $request->seller_address,
//                "seller_province" => $request->seller_province,
//                "seller_city" => $request->seller_city,
//                "seller_district" => $request->seller_district,
//                "seller_postal_code" => $request->seller_postal_code,
//                "customer_id" => $request->customer_id,
//                "type_payment" => $request->type_payment,
//                "down_payment" => $request->down_payment,
//                "pjb_customer" => $filename,
//                "created_by" => $userId,
//                "updated_by" => $userId,
//            ]);

            foreach ($request->products as $product) {
                try {
                    PurchaseAgreementProduct::where("id",$product['id'])->update([
                        "quote_product_id" => $product['quote_product_id'],
                        "quantity" => $product['quantity'],
                        "term_of_payment" => $product['term_of_payment'],
                        "location_delivery" => $product['location_delivery'],
                        "estimate_delivery" => $product['estimate_delivery'],
                        "incoterm" => $product['incoterm'],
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

            $approval = $this->addNewApproval("PJB", $get_emp->user_id, $data_user['findOra']->id,$get_emp->id,25, date("Y-m-d"),$id,1, "");

            if (!$approval['status']) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Failed to request Purchase Agreement'
                ], 500);
            }

            $purchaseAgreement->approval_id = $approval['values']->id;
            $purchaseAgreement->latest_status = "Pending approval by Sales Manager";
            $purchaseAgreement->save();

            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!',
                'data' => $purchaseAgreement
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    function purchaseAgreementList(Request $request): JsonResponse {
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
        $sort_by = "";
        $sort_type = $request->sort_type ?? 'asc';
        $filters = $request->filters;

        switch ($sort_by) {
            case 'quote_id':
                $sort_by = 'trx_quotes.quote_number_id_crm';
                break;
            case 'latest_status':
                $sort_by = 'trx_purchase_agreements.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':
                $sort_by = 'trx_purchase_agreements.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_purchase_agreements.request_date';
                break;
            default:
                $sort_by = 'trx_purchase_agreements.id';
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
            [
                'model' => 'trx_quotes',
                'fields' => ['quote_number_id', 'quote_number_id_crm'],
            ],
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'asc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "SELECT COUNT(*) as total FROM trx_purchase_agreements LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id";
        $dataQuery = "
                SELECT DISTINCT
                    trx_purchase_agreements.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_purchase_agreements.request_date,
                    trx_purchase_agreements.latest_status,
                    trx_purchase_agreements.pjb_type,
                    trx_quote_products.product_name
                FROM
                    trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_purchase_agreement_products.quote_product_id = trx_quote_products.id
            ";

        if ($status == 'active') {
            $specialWhere = "(trx_purchase_agreements.latest_status = 'Fully Approved' OR trx_purchase_agreements.latest_status = 'Completed')";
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
        } else {
            $position_name = $data_user["findOra"]->position->sname;
            if ($position_name === "BUSINESS CONSULTANT") {
                $specialWhere = "(trx_purchase_agreements.latest_status != 'Fully Approved' OR trx_purchase_agreements.latest_status != 'Completed') AND (trx_quotes.employee_id = $get_emp->id)";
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
            } else {
                if ($position_name === "LEGAL ASSOCIATE") {
                    $specialWhere = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_purchase_agreements.latest_status = 'Pending approval by BOD')";
                } else {
                    $specialWhere = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
                }
                $countQuery = "
                SELECT COUNT(DISTINCT  trx_purchase_agreements.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_purchase_agreements.request_date,
                                 trx_purchase_agreements.latest_status,
                                 trx_purchase_agreements.pjb_type,
                                 trx_quote_products.product_name) as total
                FROM trx_purchase_agreements
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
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
                SELECT DISTINCT  trx_purchase_agreements.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_purchase_agreements.request_date,
                                 trx_purchase_agreements.latest_status,
                                 trx_purchase_agreements.pjb_type,
                                 trx_quote_products.product_name
                FROM trx_purchase_agreements
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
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

    function purchaseAgreementDetail(Request $request, $id): JsonResponse {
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

        $purchaseAgreement = PurchaseAgreement::with("quote.employee","products.quoteProduct","customer")->where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        return response()->json([
            'message' => 'Purchase Agreement Detail',
            'data' => $purchaseAgreement
        ]);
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

        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        if ($purchaseAgreement->status === "Fully Approved") {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->file_pjb_sign_bod);
            return response()->download($path);
        } else if ($purchaseAgreement->status === "Completed") {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->file_pjb_sign_customer);
            return response()->download($path);
        } else {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->pjb_customer);
            return response()->download($path);
        }

    }

    function editPurchaseAgreement(Request  $request, $id) : JsonResponse {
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

        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request,[
            'agreement_number' => 'required',
            'request_date' => 'required|date',
            'seller_name' => 'required',
            'seller_address' => 'required',
            'seller_province' => 'required',
            'seller_city' => 'required',
            'seller_district' => 'required',
            'seller_postal_code' => 'required',
            'customer_id' => 'required',
            'products' => 'required|array|min:1', // make sure products is an array and has at least 1 item,
            'products.*.id' => 'required',
            'products.*.quote_product_id' => 'required',
            'products.*.quantity' => 'required',
            'products.*.estimate_delivery' => 'required',
            'products.*.term_of_payment' => 'required',
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
        ]);

        $filename = $purchaseAgreement->pjb_customer;
        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/purchase_agreement"),$filename);
            $request['attachment_pjb_by_customer'] = $filename;
        }

        $get_emp = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();
        DB::beginTransaction();

        try {
            $purchaseAgreement->request_date = $request->request_date;
            $purchaseAgreement->agreement_number = $request->agreement_number;
            $purchaseAgreement->seller_name = $request->seller_name;
            $purchaseAgreement->seller_address = $request->seller_address;
            $purchaseAgreement->seller_province = $request->seller_province;
            $purchaseAgreement->seller_city = $request->seller_city;
            $purchaseAgreement->seller_district = $request->seller_district;
            $purchaseAgreement->seller_postal_code = $request->seller_postal_code;
            $purchaseAgreement->customer_id = $request->customer_id;
            $purchaseAgreement->type_payment = $request->type_payment;
            $purchaseAgreement->down_payment = $request->down_payment;
            $purchaseAgreement->pjb_customer = $filename;
            $purchaseAgreement->updated_by = $userId;
//            $purchaseAgreement = $purchaseAgreement->update([
//                "agreement_number" => $request->agreement_number,
//                "request_date" => $request->request_date,
//                "seller_name" => $request->seller_name,
//                "seller_address" => $request->seller_address,
//                "seller_province" => $request->seller_province,
//                "seller_city" => $request->seller_city,
//                "seller_district" => $request->seller_district,
//                "seller_postal_code" => $request->seller_postal_code,
//                "customer_id" => $request->customer_id,
//                "type_payment" => $request->type_payment,
//                "down_payment" => $request->down_payment,
//                "pjb_customer" => $filename,
//                "created_by" => $userId,
//            ]);

            foreach ($request->products as $product) {
                try {
                    PurchaseAgreementProduct::where("id",$product['id'])->update([
                        "quote_product_id" => $product['quote_product_id'],
                        "quantity" => $product['quantity'],
                        "term_of_payment" => $product['term_of_payment'],
                        "location_delivery" => $product['location_delivery'],
                        "estimate_delivery" => $product['estimate_delivery'],
                        "incoterm" => $product['incoterm'],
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

            if (Str::contains($purchaseAgreement->latest_status, "rejected") || Str::contains($purchaseAgreement->latest_status,"Rejected")) {
                $approval = $this->addNewApproval("PJB", $get_emp->user_id, $get_emp->user_id,$get_emp->id,25, date("Y-m-d"),$id,1, "");

                if (!$approval['status']) {
                    DB::rollBack();
                    return response()->json([
                        'message' => 'Failed to update Purchase Agreement'
                    ], 500);
                }

                $purchaseAgreement->approval_id = $approval['values']->id;
                $purchaseAgreement->latest_status = "Pending approval by Sales Manager";
            }

            $purchaseAgreement->save();
            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!'
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    function newAddendum(Request $request) {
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

        $purchase_agreement_id = $request->purchase_agreement_id;
    }

    function getSeller(Request $request)
    {
        $id = $request->system_conf_id;
        $idArray = explode(",", $id);

        $result = SystemConfig::whereIn('id', $idArray)->get();

        $data = [];
        foreach ($result as $item) {
            switch ($item['name_space']) {
                case "PJB Seller Name" :
                    $data['seller_name'] = $item['value'];
                    break;
                case "PJB Seller Address" :
                    $data['seller_address'] = $item['value'];
                    break;
                case "PJB Seller Province" :
                    $data['seller_province'] = $item['value'];
                    break;
                case "PJB Seller City" :
                    $data['seller_city'] = $item['value'];
                    break;
                case "PJB Seller District" :
                    $data['seller_district'] = $item['value'];
                    break;
            }
        }
        return response()->json([
            'data' => $data
        ]);
    }

    public function AcceptApproval(Request $request)
    {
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

        $requestData = $request->all();
        $approvalIdList = $requestData['id'];

        DB::beginTransaction();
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

            if ($approvalData->flow_name == 'PJB') {
                try {
                    $type = $requestData['type'];
                    if ($type == "approval-pjb") {
                        $trxData = PurchaseAgreement::with("quote")->where('id', $approvalData->trx_id)->first();
                        if (!$trxData) {
                            return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                        }
                    } else {
                        $trxData = Addendum::with("purchaseAgreement.quote")->where('id', $approvalData->trx_id)->first();
                    }

                    $oraData = OrganizationAssignment::where('id', $approvalData->ora_id)->first();

                    if (!$oraData) {
                        return response()->json(['status' => 500, 'values' => 'No ORA data found!']);
                    }

                    $findEmployee = Employee::where('id', $trxData->quote->employee_id)->first();
                    if (!$findEmployee) {
                        return response()->json(['status' => 500, 'values' => 'No employee found!']);
                    }

                    $san = $this->addnewApproval($approvalData->flow_name, $userId, $oraData->id, $oraData->employee_id, 25, date('Y-m-d'), $trxData->id, $levelProcess, "");

                    if (!$san['status']) {
                        DB::rollback();
                        return response()->json(['status' => 500, 'values' => $san]);
                    }
                } catch (\Exception $e) {
                    DB::rollback();
                    return response()->json(['status' => 500, 'values' => "Error when running approval process"]);
                }
            }


            // update aproval_id
            $existingData = Approval::findOrFail($approvalId);
            $existingData->processed = 'approved';

            $existingData->save();

            if ($approvalData->flow_name === "PJB") {
                try {
                    $type = $requestData["type"];
                    $status = "";
                    if (!$san['finish']) {
                        switch ($levelProcess) {
                            case 2:
                                $status = "Pending approval by Marketing Manager";
                                break;
                            case 3:
                                $status = "Pending approval by Finance Manager";
                                break;
                            case 4:
                                $status = "Pending approval by Legal";
                                break;

                        }
                    } elseif($san["finish"]) {
                        $status = "Pending approval by BOD";
                    }

                    if ($type == "approval-pjb") {
                        $existingResult = PurchaseAgreement::findOrFail($approvalData->trx_id);
                    } else {
                        $existingResult = Addendum::findOrFail($approvalData->trx_id);
                    }
                    if ($san['values'] != 'Done approve') {
                        $existingResult->approval_id = $san['values']->id;
                    }

                    $existingResult->latest_status = $status;
                    $existingResult->save();
                } catch (\Exception $e) {
                    DB::rollBack();
                    return response()->json(['status' => 500, 'values' => "Error when running approval process"]);
                }
            }

        }
        DB::commit();
        return response()->json(['status' => 200, 'values' => 'Success Approved!']);
    }

    public function RejectApproval(Request $request) {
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

        $requestData = $request->all();
        $approvalIdList = $requestData['id'];
        $type = $requestData['type'];
        $statusNew = 'rejected';

        DB::beginTransaction();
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

            if ($approvalData->flow_name === "PJB") {
                if ($type == "approval-pjb") {
                    $trxData = PurchaseAgreement::with("quote")->where('id', $approvalData->trx_id)->first();
                } else {
                    $trxData = Addendum::with("purchaseAgreement.quote")->where('id', $approvalData->trx_id)->first();
                }

                if (!$trxData) {
                    return response()->json(['status' => 500, 'values' => 'No transaction found!']);
                }
            }


            // update aproval_id
            $existingData = Approval::findOrFail($approvalId);
            $existingData->processed = $statusNew;
            $existingData->save();
            if ($approvalData->flow_name === "PJB") {
                try {
                    $status = "";
                    if ($trxData->latest_status == "Pending approval by BOD") {
                        $status = "Rejected by BOD";
                    } else {
                        switch ($approvalData->level) {
                            case 2 :
                                $status = "Rejected by Sales Manager";
                                break;
                            case 3:
                                $status = "Rejected by Marketing Manager";
                                break;
                            case 4:
                                $status = "Rejected by Finance Manager";
                                break;
                            default:
                                $status = "Rejected by Legal";
                                break;
                        }
                    }

                    if ($type == "approval-pjb") {
                        $existingResult = PurchaseAgreement::findOrFail($approvalData->trx_id);
                    } else {
                        $existingResult = Addendum::findOrFail($approvalData->trx_id);
                    }

                    $existingResult->latest_status = $status;
                    $existingResult->save();
                } catch (\Exception $e) {
                    DB::rollBack();
                    return response()->json(['status' => 500, 'values' => "Error when running approval process"]);
                }
            }
        }

        DB::commit();
        return response()->json(['status' => 200, 'values' => 'Rejected Successfully!']);
    }

    public function approvalMonitoring(Request $request) {
        $year = $request->year;
        $month = $request->month;

        $query = "
            SELECT COUNT(*) as total FROM trx_purchase_agreements WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month
        ";

        $whereOutstanding = $query." AND (latest_status != 'Fully Approved' OR latest_status != 'Completed')";
        $whereCompleted = $query." AND (latest_status = 'Fully Approved' OR latest_status = 'Completed')";
        $whereBySales = $query." AND latest_status REGEXP '(^|[^a-zA-Z])sales([^a-zA-Z]|$)'";
        $whereByFinance = $query." AND latest_status REGEXP '(^|[^a-zA-Z])finance([^a-zA-Z]|$)'";
        $whereByLegal = $query." AND latest_status REGEXP '(^|[^a-zA-Z])legal([^a-zA-Z]|$)'";
        $whereByBod = $query." AND latest_status REGEXP '(^|[^a-zA-Z])bod([^a-zA-Z]|$)'";

        $data["outstanding"] = DB::connection("crm")->select($whereOutstanding)[0]->total;
        $data["completed"] = DB::connection("crm")->select($whereCompleted)[0]->total;
        $data['sales'] = DB::connection("crm")->select($whereBySales)[0]->total;
        $data['finance'] = DB::connection("crm")->select($whereByFinance)[0]->total;
        $data['legal'] = DB::connection("crm")->select($whereByLegal)[0]->total;
        $data['bod'] = DB::connection("crm")->select($whereByBod)[0]->total;

        return response()->json([
            "data" => $data
        ]);
    }

    public function approvalSummary(Request $request) {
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
            SELECT COUNT(*) as total FROM trx_purchase_agreements
                LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
            WHERE `main-db`.trx_approvals.employee_id = $get_emp->id
        ";

        $countApproval = DB::connection("crm")->select($query)[0]->total;
        return response()->json([
            "countApproval" => $countApproval
        ]);
    }
}
