<?php

namespace App\Http\Controllers;

use App\Http\Models\PriceCalculationRequest;
use DateTime;
use DateTimeZone;

set_time_limit(0);
ini_set('memory_limit', '2G');

use App\Http\Controllers\GlobalController;

use App\Http\Models\GrossProfitMargin;
use App\Http\Models\TransactionType;
use App\Models\SystemConfig;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\Employee;
use App\Http\Models\WorkLocation;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\Customer;
use App\Http\Models\Approval;
use App\Http\Models\Flow;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use App\Http\Models\EmailQueue;
use App\Http\Models\PriceCalculationRequestProduct;
use App\Http\Models\WorkOrderLetter;
use App\Http\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
// use Illuminate\Validation\Validator;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Exception;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

use App\Http\Models\Contracts;
use App\Http\Models\ContractProduct;

class PriceCalculationRequestsController extends Controller
{
    protected $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    public function saveApproval(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();


        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                if (property_exists($auth, 'expiredAt')) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');

                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        if ($date_now < date('Ymd H:i:s', $date)) {
                            $contract_number_header_id_crm = $parameter["contract_number_header_id_crm"] ?? null;

                            $requiredParameters = [
                                "opportunity_id_crm",
                                "quote_number_id_crm",
                                "quote_id_crm",
                                "quote_no_crm",
                                "quote_name_crm",
                                "quote_description",
                                "business_type",
                                "transaction_type",
                                "transaction_sub_type",
                                "service_category",
                                "job_type",
                                "topic",
                                "material_group",
                                "currency",
                                "serial_number",
                                "owner",
                                "sold_to_party",
                                "site",
                                "quote_status_crm",
                                "quote_status_reason_crm",
                                "pcr_header_id_crm",
                                "pcr_description",
                                "attachment_pcr",
                                "need_support_ho",
                                "items"
                            ];

                            if ($contract_number_header_id_crm != null) {
                                array_push(
                                    $requiredParameters,
                                    "contract_name",
                                    "attachment_draft_contract"
                                );
                            }

                            // Parameter yang hilang
                            $missingParameters = "";

                            // Periksa setiap parameter
                            foreach ($requiredParameters as $param) {
                                if (!isset($parameter[$param])) {
                                    $missingParameters .= " $param,";
                                }
                            }

                            $requiredItemParameters = [
                                "product_name",
                                "part_number",
                                "material_type",
                                "storage_location",
                                "part_number_component",
                                "product_description",
                                "quote_product_id_crm",
                                "quote_product_reference",
                                "quantity",
                                "material_group_product",
                                "currency_product",
                                "pcr_product_id_crm",
                                "serial_number_product",
                                "uom"
                            ];

                            if ($contract_number_header_id_crm != null) {
                                array_push(
                                    $requiredItemParameters,
                                    "contract_product_number_id_crm",
                                    "brand",
                                    "part_number_component",
                                    "quantity_min",
                                    "quantity_max",
                                    "product_type",
                                    "working_hours",
                                    "working_period_per_month",
                                    "manpower_resource"
                                );
                            }

                            // Periksa setiap parameter
                            foreach ($parameter["items"] as $index => $item) {
                                foreach ($requiredItemParameters as $param) {
                                    if (!isset($item[$param])) {
                                        $missingParameters .= " items[$index].$param,";
                                    }
                                }
                            }

                            // Jika ada parameter yang hilang, kembalikan pesan error
                            if (!empty($missingParameters)) {
                                $data['result'] = 'error';
                                $data['message'] = "Missing required parameters:$missingParameters";

                                return response()->json(['data' => $data], 200);
                            }

                            $existingQuote = Quote::where("quote_number_id_crm", $parameter["quote_number_id_crm"])->first();

                            $save_quote = $existingQuote ?: new Quote;

                            if (!$existingQuote) {
                                $save_quote->quote_number_id_crm = $parameter["quote_number_id_crm"];
                                $save_quote->quote_id_crm = $parameter["quote_id_crm"];
                                $save_quote->quote_no_crm = $parameter["quote_no_crm"];
                                $save_quote->quote_name_crm = $parameter["quote_name_crm"];
                                $save_quote->quote_description = $parameter["quote_description"];
                                $save_quote->business_type = $parameter["business_type"];
                                $save_quote->transaction_type = $parameter["transaction_type"];
                                $save_quote->transaction_sub_type = $parameter["transaction_sub_type"];
                                $save_quote->job_type = $parameter["job_type"];
                                $save_quote->service_category = $parameter["service_category"];
                                $save_quote->opportunity_id_crm = $parameter["opportunity_id_crm"];
                                $save_quote->topic = $parameter["topic"];
                                $save_quote->quote_status_crm = $parameter["quote_status_crm"];
                                $save_quote->quote_status_reason_crm = $parameter["quote_status_reason_crm"];
                                $save_quote->latest_status = "Submitted by Sales";
                                $save_quote->material_group = $parameter["material_group"];
                                $save_quote->currency = $parameter["currency"];
                                $save_quote->serial_number = $parameter["serial_number"];
                            }

                            $get_emp = Employee::where('nrp', '=', $parameter["owner"])->first();
                            if ($get_emp) {
                                $save_quote->employee_id = $get_emp->id;
                                $save_quote->created_by = $get_emp->user_id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Employee not found!, please check owner input";

                                return response()->json(['data' => $data], 200);
                            }

                            $get_cus = Customer::where('code', '=', $parameter["sold_to_party"])->first();
                            if ($get_cus) {
                                $save_quote->customer_id = $get_cus->id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Customer not found!, please check sold_to_party input";

                                return response()->json(['data' => $data], 200);
                            }

                            $get_work_loc = WorkLocation::where('sname', 'LIKE', $parameter["site"] . '%')->first();
                            if ($get_work_loc) {
                                $save_quote->work_location_id = $get_work_loc->id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Work Location not found!, please check site input";

                                return response()->json(['data' => $data], 200);
                            }

                            // Create PCR
                            $save_pcr = new PriceCalculationRequest();
                            $save_pcr->pcr_header_id_crm = $parameter["pcr_header_id_crm"];
                            $save_pcr->pcr_description = $parameter["pcr_description"];
                            $save_pcr->attachment_pcr = $parameter["attachment_pcr"];
                            $save_pcr->need_support_ho = $parameter["need_support_ho"];
                            $save_pcr->created_by = $save_quote->created_by;
                            $save_pcr->latest_status = "Submitted by Sales";

                            if ($save_quote->save()) {
                                if ($contract_number_header_id_crm != null) {
                                    $save_contract = new Contracts();
                                    $save_contract->created_by = $save_quote->created_by;
                                    $save_contract->quote_id = $save_quote->id;
                                    $save_contract->contract_number_header_crm_id = $parameter["contract_number_header_id_crm"];
                                    $save_contract->contract_name = $parameter["contract_name"];
                                    $save_contract->business_type = $parameter["business_type"];
                                    $save_contract->transaction_type = $parameter["transaction_type"];
                                    $save_contract->transaction_sub_type = $parameter["transaction_sub_type"];
                                    $save_contract->service_category = $parameter["service_category"];
                                    $save_contract->currency = $parameter["currency"];
                                    $save_contract->site_triatra = $get_work_loc->id;
                                    $save_contract->start_date = $parameter["start_date"];
                                    $save_contract->expired_date = $parameter["expired_date"];
                                    $save_contract->contract_period = $parameter["contract_period"];
                                    $save_contract->last_billing_period = $parameter["last_billing_period"];
                                    $save_contract->contract_target = $parameter["contract_target"];
                                    $save_contract->employee_id = $get_emp->id;
                                    $save_contract->latest_status = "Submitted by Sales";
                                    $save_contract->contract_status = "Draft";
                                    $save_contract->attachment_draft_contract = $parameter["attachment_draft_contract"];
                                    $save_contract->save();
                                    $save_pcr->contract_id = $save_contract->id;
                                }

                                $save_pcr->quote_id = $save_quote->id;
                                $save_pcr->save();

                                $san = $this->addnewApproval($save_quote, $save_pcr, $get_emp->user_id, $get_emp->user_id, $get_emp->id, $get_work_loc->id, date('Y-m-d'), $save_pcr->id, 1);
                                if (!$san['status']) {
                                    PriceCalculationRequest::find($save_pcr->id)->delete();
                                    $existingPCR = PriceCalculationRequest::where('quote_id', $save_quote->id)->first();

                                    if (!$existingPCR) {
                                        Quote::find($save_quote->id)->delete();
                                    }

                                    $data['result'] = 'error';
                                    $data['message'] = $san['values'];

                                    return response()->json(['data' => $data], 200);
                                }

                                $existingData = Quote::findOrFail($save_quote->id);
                                $existingData->approval_id = $san['values']->id;
                                $existingPCR = PriceCalculationRequest::findOrFail($save_pcr->id);
                                $existingPCR->approval_id = $san['values']->id;

                                // Kirim notifikasi
                                $this->sendFCMNotification(
                                    $existingData->approval->employee->user->fcm_token,
                                    'Please review and approve the price calculation for id ' . $existingPCR->pcr_header_id_crm
                                );

                                $existingData->save();
                                $existingPCR->save();

                                $item_product = $parameter["items"];
                                for ($i = 0; $i < count($item_product); $i++) {
                                    $product_name = $item_product[$i]["product_name"];
                                    $part_number = $item_product[$i]["part_number"];
                                    $material_type = $item_product[$i]["material_type"];
                                    $storage_location = $item_product[$i]["storage_location"];
                                    $customer_material_number = $item_product[$i]["customer_material_number"];
                                    $product_description = $item_product[$i]["product_description"];
                                    $quote_product_id_crm = $item_product[$i]["quote_product_id_crm"];
                                    $quote_product_reference = $item_product[$i]["quote_product_reference"];
                                    $quantity = $item_product[$i]["quantity"];
                                    $material_group_product = $item_product[$i]["material_group_product"];
                                    $currency_product = $item_product[$i]["currency_product"];
                                    $pcr_product_id_crm = $item_product[$i]["pcr_product_id_crm"];
                                    $serial_number_product = $item_product[$i]["serial_number_product"];
                                    $uom = $item_product[$i]["uom"];
                                    $contract_product_number_id_crm = $item_product[$i]["contract_product_number_id_crm"] ?? null;

                                    $existingQuoteProduct = QuoteProduct::where('quote_product_id_crm', $quote_product_id_crm)->first();
                                    $save_quote_product = $existingQuoteProduct ?: new QuoteProduct;
                                    if (!$existingQuoteProduct) {
                                        $save_quote_product->quote_id = $existingData->id;
                                        $save_quote_product->product_name = $product_name;
                                        $save_quote_product->part_number = $part_number;
                                        $save_quote_product->material_type = $material_type;
                                        $save_quote_product->storage_location = $storage_location;
                                        $save_quote_product->customer_material_number = $customer_material_number;
                                        $save_quote_product->product_description = $product_description;
                                        $save_quote_product->quote_product_id_crm = $quote_product_id_crm;
                                        $save_quote_product->quote_product_reference = $quote_product_reference;
                                        $save_quote_product->quantity = $quantity;
                                        $save_quote_product->material_group_product = $material_group_product;
                                        $save_quote_product->currency_product = $currency_product;
                                        $save_quote_product->serial_number_product = $serial_number_product;
                                        $save_quote_product->uom = $uom;
                                        $save_quote_product->created_by = $existingData->created_by;
                                        $save_quote_product->save();
                                    }

                                    if ($contract_number_header_id_crm != null) {
                                        $save_contract_product = new ContractProduct();
                                        $save_contract_product->created_by = $save_quote->created_by;
                                        $save_contract_product->contract_id = $save_contract->id;
                                        $save_contract_product->quote_product_id = $save_quote_product->id;
                                        $save_contract_product->contract_product_number_crm_id = $item_product[$i]["contract_product_number_id_crm"];
                                        $save_contract_product->storage_location = $storage_location;
                                        $save_contract_product->material_group = $material_group_product;
                                        $save_contract_product->part_number = $part_number;
                                        $save_contract_product->product_name = $product_name;
                                        $save_contract_product->brand = $item_product[$i]["brand"];
                                        $save_contract_product->unit = $uom;
                                        $save_contract_product->customer_material_number = $customer_material_number;
                                        $save_contract_product->part_number_component = $item_product[$i]["part_number_component"];
                                        $save_contract_product->product_description = $product_description;
                                        $save_contract_product->quantity = $quantity;
                                        $save_contract_product->quantity_min = $item_product[$i]["quantity_min"];
                                        $save_contract_product->quantity_max = $item_product[$i]["quantity_max"];
                                        $save_contract_product->product_type = $item_product[$i]["product_type"];
                                        $save_contract_product->material_type = $item_product[$i]["material_type"];
                                        $save_contract_product->working_hours = $item_product[$i]["working_hours"];
                                        $save_contract_product->working_period_per_month = $item_product[$i]["working_period_per_month"];
                                        $save_contract_product->manpower_resource = $item_product[$i]["manpower_resource"];
                                        $save_contract_product->save();
                                    }

                                    $save_pcr_product = new PriceCalculationRequestProduct();
                                    $save_pcr_product->pcr_id = $save_pcr->id;
                                    $save_pcr_product->quote_product_id = $save_quote_product->id;
                                    $save_pcr_product->created_by = $existingData->created_by;
                                    $save_pcr_product->pcr_product_id_crm = $pcr_product_id_crm;
                                    $save_pcr_product->quantity = $quantity;
                                    $save_pcr_product->uom = $uom;

                                    if ($contract_product_number_id_crm != null) {
                                        $get_contract_product = ContractProduct::where('contract_product_number_crm_id', '=', $contract_product_number_id_crm)->first();
                                        $save_pcr_product->contract_product_id = $get_contract_product->id;
                                    }

                                    $save_pcr_product->save();
                                }
                                $data['result'] = $save_pcr->id;
                                $data['message'] = 'Successfully processed!';
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = 'Somethings error to save data!';
                            }
                        } else {
                            $data['result'] = 'error';
                            $data['message'] = 'Token Expired!';
                        }
                    } else {
                        $data['result'] = 'error';
                        $data['message'] = 'Access Denied!';
                    }
                } else {
                    $data['result'] = 'error';
                    $data['message'] = 'Token verification is wrong!';
                }
            } else {
                $data['result'] = 'error';
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = 'error';
            $data['message'] = 'Authorization Required!';
        }

        return response()->json([
            'data' => $data
        ], 200);

    }

    public function addnewApproval($savedQuote, $savedPCR, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId, $levelProcess)
    {
        $flowName = "Price Calculation Request " . $savedQuote->transaction_type;

        $seeAllDataLocation = SystemConfig::where('id', 26)->first();

        // jika need support ho, ubah location jadi HO
        if ($savedPCR->need_support_ho == "Yes") {
            $locationId = $seeAllDataLocation->value;
        }
        // Find approval hierarchy
        $flow = Flow::where('flow_name', $flowName)->first();

        if (!$flow) {
            return ['status' => false, 'values' => '... contact IT now!', 'workflow' => $flowName];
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
                return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'workflow' => $flowName];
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
                return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $flowName, 'notes' => 'at select workflow'];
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
                        continue;
                    }

                    $approverPosition = $approverList[0];
                    $approverData = $findSuperior;
                    break;
                } else { // by position ID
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
                        return ['status' => false, 'values' => 'Approver Position ' . $approverList[0] . ' is not maintenanced!'];
                    }

                    $array_data_approver = $this->filterDataArray($data_approver, 'work_location', $locationId);

                    if (count($array_data_approver) < 1) {
                        return ['status' => false, 'values' => 'Position is not maintenance in Work Location ' . $locationId . ' !'];
                    }

                    // Untuk mengurutkan dari approver_employee_id terkecil
                    usort($array_data_approver, function ($a, $b) {
                        return $a['approver_employee_id'] <=> $b['approver_employee_id'];
                    });

                    $json = json_encode($array_data_approver);

                    $approver = json_decode($json);

                    if (!$approver[0]) {
                        $levelProcess++; // Move to the next level
                        $notes = $approverList[0] . ' - ' . $locationId;
                        continue;
                    }

                    $approverPosition = $approver[0]->position_name;
                    $approverData = $approver;
                }

                if (count($approverData) == 0) {
                    $levelProcess++; // Move to the next level
                    $notes = 'tidak ada approver data';
                    continue;
                }
                break;
            }
        }

        if ($levelProcess > $maxLevel) {
            return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => 'PCR', 'notes' => 'at ' . $notes];
        }

        $currentDateTime = date('Y-m-d H:i:s');

        $newApproval = new Approval;
        $newApproval->trx_id = $trxId;
        $newApproval->flow_name = $flowName;
        $newApproval->workflow_detail_id = $workflowData->id;
        $newApproval->processed = 'waiting';
        $newApproval->ora_id = $approverData[0]->approver_ora_id;
        $newApproval->employee_id = $approverData[0]->approver_employee_id;
        $newApproval->created_by = $userId;
        $newApproval->created_at = $currentDateTime;
        $newApproval->updated_at = $currentDateTime;
        $Quote = Quote::find($savedPCR->quote_id);
        $Contract = Contracts::find($savedPCR->contract_id);
        $SalesName = $Quote->employee->full_name;
        $nameExplode = explode(' ', $SalesName);
        $SalesName = $nameExplode[0];
        $Type = $Quote->transaction_type;

        DB::beginTransaction();

        $urlMobile = SystemConfig::where('id', 8)->first();
        $urlDesktop = env("URL_DIKANTOR_DESKTOP");

        try {
            $newApproval->save();

            $position = $newApproval->workflowDetail->position->sname ?? null;

            $bodyMail = "
                    <div style='margin: 20px; font-family: Arial, sans-serif;'>
                        <p>Dear " . $position . ",</p>
                        <p>Please assist in providing the standard price for the following product or service:</p>

                        <h3>Request Detail:</h3>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Quote ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_id_crm . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Quote No</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_no_crm . "</td>
                            </tr>" .
                ($Contract != null ?
                    ("<tr>
                                <th style='text-align: left; padding: 8px;'>Contract ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $Contract->contract_number_header_crm_id . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Contract Name</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $Contract->contract_name . "</td>
                            </tr>") : "")
                . "<tr>
                                <th style='text-align: left; padding: 8px;'>PCR ID</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedPCR->pcr_header_id_crm . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>PCR Description</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedPCR->pcr_description . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Requester</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->employee->full_name . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Datetime</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->created_at . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Business Type</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->business_type . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->transaction_type . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->topic . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->workLocation->sname . "</td>
                            </tr>
                            <tr>
                                <th style='text-align: left; padding: 8px;'>Attachment PCR</th>
                                <td style='border: 1px solid #ddd; padding: 8px;'><a href='" . $savedPCR->attachment_pcr . "'>Link Attachment PCR</a></td>
                            </tr>
                        </table>
                        <br>
                        <p>We appreciate your prompt response to ensure that we can continue with the necessary calculations and quotations.</p>
                        <br>
                        <p>You can view the detailed request in the <a href='" . $urlMobile->value . "'>Dikantor Mobile</a> & <a href='$urlDesktop'>Dikantor Desktop</a>.</p>
                        <br>
                        <p>Thank you!</p>
                        <strong><p>Best regards,<br>Sales Division<br>PT Triatra Sinergia Pratama</p></strong>
                    </div>
            ";

            if ($position == null) {
                throw new \Exception("Error getting position data");
            }

            DB::commit();

            $processedUserIds = [];

            foreach ($approverData as $approver) {
                // Jika user_id sudah ada dalam array, skip iterasi
                if (in_array($approver->user_id, $processedUserIds)) {
                    continue;
                }

                // Tambahkan user_id ke array
                $processedUserIds[] = $approver->user_id;
                // send mail
                $newMail = new EmailQueue;
                $newMail->recipient_email = $approver->office_email;
                $newMail->subject = 'Request Price Calculation-' . $Type . '-' . $savedPCR->pcr_header_id_crm . '-' . $SalesName;
                $newMail->user_id_target = $approver->user_id;
                $newMail->email_body_custom = $bodyMail;
                $newMail->action_from = 'approval';
                $newMail->status_send = false;
                $newMail->created_by = $userId;
                $newMail->created_at = $currentDateTime;
                $newMail->updated_at = $currentDateTime;
                $newMail->save();
            }

            return ['status' => true, 'finish' => false, 'values' => $newApproval, 'approverPosition' => $approverPosition];
        } catch (\Exception $e) {
            // DB::rollback();
            return ['status' => false, 'values' => 'An error occurred when creating approval, please contact IT!', 'e' => $e, 'workflow' => $workflowData, 'approver' => $approverData, 'bodyMail' => $bodyMail];
        }
    }

    function filterDataArray($data, $parameter, $value)
    {
        return array_filter($data, function ($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    private function sendFCMNotification($token, $message)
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

    public function listTypePCR(Request $request, $month = null, $year = null)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $position = $data_user['findOra']->position_id;
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $get_list = Flow::where('flow_name', 'LIKE', 'Price Calculation Request%')->get();
                $transaction_types = array();
                foreach ($get_list as $flow) {
                    $transaction_types[] = substr($flow->flow_name, 26);
                }

                $get_url = SystemConfig::find(67);
                $exp_datas = explode(',', str_replace("_", " ", $get_url->value));
                $exp_data_map = [];
                foreach ($exp_datas as $exp_data) {
                    [$url, $type] = explode('~', $exp_data);
                    $exp_data_map[trim($type)] = trim($url);
                }

                $return_values = array();
                foreach ($transaction_types as $transaction_type) {
                    $url = $exp_data_map[$transaction_type] ?? '';

                    $query = "SELECT count(*) as total
                        FROM `crm-db`.trx_pcrs as pcrs
                        JOIN `main-db`.trx_approvals as approvals on pcrs.approval_id = approvals.id
                        JOIN `main-db`.ms_workflow_details as workflow_details on approvals.workflow_detail_id = workflow_details.id
                        JOIN `crm-db`.trx_quotes as quotes on pcrs.quote_id = quotes.id
                        WHERE pcrs.latest_status = 'Submitted by Sales' 
                        AND workflow_details.position_id_included = $position 
                        AND quotes.transaction_type = '$transaction_type' " .
                        ($workLocation != $seeAllDataLocation->value ? "AND quotes.work_location_id = $workLocation " : "") .
                        (($month && $year) ?
                            "AND MONTH(approvals.created_at) = " . $month . " AND YEAR(approvals.created_at) = " . $year :
                            "");

                    $count_data = DB::connection('main')->select($query);

                    $return_values[] = array(
                        'label' => $transaction_type,
                        'url' => $url,
                        'count' => $count_data[0]->total ?? 0
                    );
                }

                $data['result'] = $return_values;
                $data['message'] = 'Success';
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    private function buildCustomWhereClause($filterObj, $related)
    {
        $filterObj = is_string($filterObj) ? json_decode($filterObj, true) : $filterObj;
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        $conditions = collect($rules)->map(function ($rule) use ($related) {
            if (isset($rule['rules'])) {
                // Handle nested rules
                $nestedConditions = $this->buildCustomWhereClause($rule, $related);
                return "($nestedConditions)";
            } else {
                $field = $rule['field'];
                $value = $rule['value'];
                $operator = $rule['operator'];
                $condition = '';

                // Cari model dan field yang sesuai dari $related
                $modelField = null;
                foreach ($related as $rel) {
                    if (in_array($field, $rel['fields'])) {
                        $modelField = "{$rel['model']}.$field";
                        break;
                    }
                }

                // Jika tidak ditemukan, gunakan ms_customer_storages sebagai default
                if (!$modelField) {
                    $modelField = "pcrs.$field";
                }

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
                        $condition = "$modelField LIKE '%$value%'";
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        $condition = "$modelField LIKE '$value%'";
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        $condition = "$modelField LIKE '%$value'";
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        $condition = "$modelField IS NULL";
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        $condition = "$modelField IS NOT NULL";
                        break;
                    // Tambahkan kasus lain sesuai kebutuhan
                }

                if ($condition) {
                    return $condition;
                } else {
                    return "$modelField $operatorValue '$value'";
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $position = $data_user['findOra']->position_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $filters = $parameter['filters'] ?? null;
                $transactionType = ucwords(strtolower($parameter['transactionType'] ?? "Job Order")); // JobOrder/General Overhaul/Ordinary
                $isApproval = $parameter['isApproval'] ?? true;

                $transaction_types = Flow::where('flow_name', 'LIKE', 'Price Calculation Request%')
                    ->pluck('flow_name')
                    ->map(function ($flowName) {
                        // Hapus bagian "Price Calculation Request" dari awal string
                        return trim(str_replace('Price Calculation Request', '', $flowName));
                    })
                    ->toArray();

                if (!in_array($transactionType, $transaction_types)) {
                    $data['result'] = NULL;
                    $data['message'] = 'Invalid transaction type!';
                    return response()->json(['data' => $data], 400);
                }

                $specialWhere = null;

                $offset = ($page - 1) * $perPage;

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'updated_at' => null,
                    'created_by' => null,
                    'updated_by' => null,
                    'quote_id' => null,
                    'pcr_header_id_crm' => null,
                    'need_support_ho' => null,
                    'pcr_description' => null,
                    'total_cogs' => null,
                    'total_bottom_price' => null,
                    'total_standard_price' => null,
                    'total_gp_margin_bottom_price' => null,
                    'total_gp_margin_standard_price' => null,
                    'valid_through' => null,
                    'leadtime' => null,
                    'leadtime_detail' => null,
                    'delivery_term' => null,
                    'delivery_term_detail' => null,
                    'warranty' => null,
                    'specification' => null,
                    'specification_detail' => null,
                    'detail_component_data' => null,
                    'scope_reps_company' => null,
                    'scope_reps_customer' => null,
                    'illustration' => null,
                    'calculation_price_file' => null,
                    'stripe_down_report_file' => null,
                    'integration_status' => null,
                    'latest_status' => null,
                    'approval_id' => null,
                    'attachment_pcr' => null,
                    'attachment_quote_lembar_2' => null,
                    'transaction_type' => null,
                    'flow_name' => null,
                    'processed' => null,
                    'sname' => null,
                    'full_name' => null,
                    'approver_name' => null,
                    'approver_position_name' => null,
                ];

                $related = [
                    [
                        'model' => 'approvals',
                        'fields' => ['flow_name', 'processed'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname'],
                    ],
                    [
                        'model' => 'employees',
                        'fields' => ['full_name'],
                    ],
                    [
                        'model' => 'quotes',
                        'fields' => [
                            'employee_id',
                            'customer_id',
                            'work_location_id',
                            'opportunity_id_crm',
                            'quote_number_id_crm',
                            'quote_id_crm',
                            'quote_no_crm',
                            'quote_name_crm',
                            'quote_description',
                            'business_type',
                            'transaction_type',
                            'transaction_sub_type',
                            'service_category',
                            'job_type',
                            'topic',
                            'material_group',
                            'serial_number',
                            'total_cogs',
                            'total_sales_price',
                            'total_tax',
                            'total_extended_amount',
                            'total_discount',
                            'total_gp_margin_sales_price',
                            'approval_process_sales_price',
                            'currency',
                            'quote_status_crm',
                            'quote_status_reason_crm'
                        ],
                    ]
                ];

                $sortBy = $parameter['sortBy'] ?? 'pcrs.id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

                $whereCondition = '';
                if ($filters) {
                    $whereCondition = $this->buildCustomWhereClause($filters, $related);
                }

                $countQuery = "
                    SELECT
                        COUNT(*) AS total
                    FROM
                        trx_pcrs AS pcrs
                    LEFT JOIN
                        trx_quotes AS quotes ON pcrs.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON pcrs.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($isApproval === true) {
                    $conditions[] = "pcrs.latest_status = 'Submitted by Sales'";
                    $conditions[] = "workflow_details.position_id_included = $position";
                }
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }
                $conditions[] = "quotes.transaction_type = '$transactionType'";

                if (count($conditions) > 0) {
                    $countQuery .= " WHERE " . implode(" AND ", $conditions);
                }
                $countQuery .= ";";

                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                SELECT
                    pcrs.*,
                    quotes.employee_id, quotes.customer_id, quotes.work_location_id, quotes.opportunity_id_crm,
                    quotes.quote_number_id_crm, quotes.quote_id_crm, quotes.quote_no_crm, quotes.quote_name_crm,
                    quotes.quote_description, quotes.business_type, quotes.transaction_type, quotes.transaction_sub_type,
                    quotes.service_category, quotes.job_type, quotes.topic, quotes.material_group, quotes.serial_number,
                    quotes.total_sales_price, quotes.total_tax, quotes.total_extended_amount, quotes.total_discount,
                    quotes.total_gp_margin_sales_price, quotes.approval_process_sales_price, quotes.currency,
                    quotes.quote_status_crm, quotes.quote_status_reason_crm,
                    approvals.flow_name, approvals.processed,
                    work_locations.sname,
                    employees.full_name,
                    CASE 
                        WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver.full_name
                        ELSE NULL
                    END AS approver_name,
                    CASE 
                        WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver_positions.sname
                        ELSE NULL
                    END AS approver_position_name
                FROM
                    trx_pcrs AS pcrs
                LEFT JOIN
                    trx_quotes AS quotes ON pcrs.quote_id = quotes.id
                LEFT JOIN
                    `main-db`.trx_approvals AS approvals ON pcrs.approval_id = approvals.id
                LEFT JOIN
                    `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                LEFT JOIN
                    `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                LEFT JOIN
                    `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                LEFT JOIN
                    `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                LEFT JOIN
                    `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                LEFT JOIN
                    `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($isApproval === true) {
                    $conditions[] = "pcrs.latest_status = 'Submitted by Sales'";
                    $conditions[] = "workflow_details.position_id_included = $position";
                }
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }
                $conditions[] = "quotes.transaction_type = '$transactionType'";

                if (count($conditions) > 0) {
                    $dataQuery .= " WHERE " . implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY $sortBy $sortOrder LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
                    'totalRecord' => $totalCount,
                ];

                if (count($data) > 0) {
                    $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
                } else {
                    $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function getByIdApproval(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $pcr = PriceCalculationRequest::with(['quote.employee', 'quote.customer', 'quote.workLocation', 'contract', 'products.quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$pcr) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $pcr], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function getByIdPriceCalculation(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $pcr = PriceCalculationRequest::with(['quote.employee', 'quote.customer', 'quote.workLocation', 'contract', 'products.quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$pcr) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcr->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                $transactionType = TransactionType::where('description', $pcr->quote->transaction_type)->first();

                if (!$transactionType) {
                    $data['result'] = NULL;
                    $data['message'] = 'No Transaction Type data found!';
                    return response()->json(['data' => $data], 404);
                }

                $transactionTypesForMatrixGP = SystemConfig::where('id', 96)->first()->value;
                $transactionTypeMappings = [];
                foreach (explode(',', $transactionTypesForMatrixGP) as $mapping) {
                    $transactionTypeMappings[] = trim(str_replace("\u{00a0}", ' ', $mapping));
                }

                $requiresGpMargin = !in_array($pcr->quote->transaction_type, $transactionTypeMappings) || $pcr->contract_id !== null;

                if ($requiresGpMargin) {
                    $gpMargin = GrossProfitMargin::where('work_location_id', $pcr->quote->work_location_id)
                        ->where('transaction_type_id', $transactionType->id)
                        ->whereDate('valid_from', '<=', Carbon::today())
                        ->whereDate('valid_to', '>=', Carbon::today())
                        ->where('status', 'active')
                        ->first();

                    if (!$gpMargin) {
                        $data['result'] = NULL;
                        $data['message'] = 'No GP Margin data found!';
                        return response()->json(['data' => $data], 404);
                    }

                    $data = ['pcr' => $pcr, 'gpMargin' => $gpMargin];
                } else {
                    $data = ['pcr' => $pcr];
                }

                $quoteLevelPCR = PriceCalculationRequest::with("quote")
                    ->whereHas("quote", function ($query) use ($pcr) {
                        $query->where("quote_number_id_crm", $pcr->quote->quote_number_id_crm);
                    })
                    ->whereNull("contract_id")
                    ->first();
                if ($pcr->contract_id != null && $quoteLevelPCR) {
                    $data["quoteLevelPCRId"] = $quoteLevelPCR->id;
                }

                return response()->json(['data' => $data], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function getProductById(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $pcrProduct = PriceCalculationRequestProduct::with(['quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$pcrProduct) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $pcrProduct], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function getMatrixData(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $matrix = SystemConfig::where('id', 95)->first();

                $matrixMappings = [];
                foreach (explode('|', $matrix->value) as $item) {
                    list($type, $values) = explode(':', $item);
                    list($rangeHPP, $gpEndUser, $gpAffco) = explode(',', $values);

                    $min = 0;
                    $max = PHP_INT_MAX;
                    if (str_contains($rangeHPP, "-")) {
                        list($minim, $maxim) = explode("-", $rangeHPP);
                        $min = intval($minim);
                        $max = intval($maxim);
                    }
                    if (str_starts_with($rangeHPP, ">")) {
                        $min = intval(str_replace(">", "", $rangeHPP)) + 1;
                    }

                    $matrixMappings[] = [
                        'type' => $type,
                        'min' => $min,
                        'max' => $max,
                        'gpEndUser' => intval($gpEndUser),
                        'gpAffco' => intval($gpAffco),
                    ];
                }

                if (!$matrix->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $matrixMappings], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function submitPCRProduct(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $cogs = $parameter["cogs"] ?? null;
                $gp_margin_standard_price = $parameter["gp_margin_standard_price"] ?? null;
                $standard_price = $parameter["standard_price"] ?? null;
                $bottom_price = $parameter["bottom_price"] ?? null;

                if ($cogs == null || $gp_margin_standard_price == null || $standard_price == null) {
                    $data['result'] = NULL;
                    $data['message'] = 'Parameter is missing!';
                    return response()->json(['data' => $data], 404);
                }

                $pcrProduct = PriceCalculationRequestProduct::with(['pcr.quote.spk', 'quoteProduct'])
                    ->where('id', $id)->first();

                if (!$pcrProduct) {
                    $data['result'] = NULL;
                    $data['message'] = 'No PCR Product data found!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcrProduct->pcr->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!str_contains($pcrProduct->pcr->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved PCR!";
                    return response()->json(['data' => $data], 404);
                }

                $spk = WorkOrderLetter::where('quote_id', $pcrProduct->pcr->quote_id)->first();

                if ($pcrProduct->pcr->quote->transaction_type == "Ordinary" && $spk && !str_contains($spk->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved SPK for Ordinary type!";
                    return response()->json(['data' => $data], 404);
                }

                $pcrProduct->update([
                    'cogs' => $cogs,
                    'standard_price' => $standard_price,
                    'amount_standard_price' => $standard_price * $pcrProduct->quantity,
                    'gp_margin_standard_price' => $gp_margin_standard_price,
                    'updated_at' => Carbon::now(),
                    'updated_by' => $auth->userId
                ]);

                $data['result'] = null;
                $data['message'] = 'Success to update PCR Product!';
                return response()->json(['data' => $data], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function uploadAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $file = $request->file('attachment');
                if ($file) {
                    $pcrData = PriceCalculationRequest::with('quote.spk')
                        ->where('id', $id)
                        ->where('latest_status', 'LIKE', 'Approved by%')
                        ->first();

                    if (!$pcrData) {
                        $data['result'] = NULL;
                        $data['message'] = 'Request not found or not in the correct status.';
                        return response()->json(['data' => $data], 404);
                    }

                    if (!str_contains($pcrData->latest_status, 'Approved')) {
                        $data['result'] = NULL;
                        $data['message'] = "You can't edit non-approved PCR!";
                        return response()->json(['data' => $data], 404);
                    }

                    $spk = WorkOrderLetter::where('quote_id', $pcrData->quote_id)->first();

                    if ($pcrData->quote->transaction_type == "Ordinary" && $spk && !str_contains($spk->latest_status, 'Approved')) {
                        $data['result'] = NULL;
                        $data['message'] = "You can't edit non-approved SPK for Ordinary type!";
                        return response()->json(['data' => $data], 404);
                    }

                    $fileName = $pcrData->pcr_header_id_crm . ' - ' . $pcrData->quote->quote_number_id_crm . ' - ' . date("Ymd") . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                    if ($workLocation != $pcrData->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                        $data['result'] = NULL;
                        $data['message'] = 'You are not allowed to access this data';
                        return response()->json(['data' => $data], 403);
                    }

                    switch ($parameter['type']) {
                        case 'calculation_price_file':
                            $fileName = "Calculation Price File - " . $fileName;

                            // Validasi file
                            $validator = app('validator')->make($request->all(), [
                                'attachment' => 'mimes:pdf,doc,docx,xls,xlsx|max:10240', // Validasi hanya menerima file pdf, word, excel
                            ]);

                            if ($validator->fails()) {
                                $data['result'] = NULL;
                                $data['message'] = $validator->errors()->first();
                                return response()->json(['data' => $data], 400);
                            }

                            if ($pcrData->calculation_price_file != null) {
                                $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->calculation_price_file));
                                if (file_exists($oldFilePath)) {
                                    unlink($oldFilePath);
                                }
                            }

                            $file->move(app()->basePath('public/uploads/pcr'), $fileName);

                            $appUrl = env('API2');
                            $fileName = str_replace(' ', '%20', $fileName);

                            $pcrData->update([
                                'calculation_price_file' => $appUrl . "/pcr/attachment/" . $fileName,
                                'updated_at' => Carbon::now(),
                                'updated_by' => $auth->userId
                            ]);
                            break;
                        case 'illustration':
                            $fileName = "Illustration - " . $fileName;

                            // Validasi file
                            $validator = app('validator')->make($request->all(), [
                                'attachment' => 'mimes:jpeg,png,jpg,gif|max:10240', // Validasi hanya menerima file image
                            ]);

                            if ($validator->fails()) {
                                $data['result'] = NULL;
                                $data['message'] = $validator->errors()->first();
                                return response()->json(['data' => $data], 400);
                            }

                            if ($pcrData->illustration != null) {
                                $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->illustration));
                                if (file_exists($oldFilePath)) {
                                    unlink($oldFilePath);
                                }
                            }

                            $file->move(app()->basePath('public/uploads/pcr'), $fileName);

                            $appUrl = env('API2');
                            $fileName = str_replace(' ', '%20', $fileName);

                            $pcrData->update([
                                'illustration' => $appUrl . "/pcr/attachment/" . $fileName,
                                'updated_at' => Carbon::now(),
                                'updated_by' => $auth->userId
                            ]);
                            break;
                        case 'stripe_down_report_file':
                            $fileName = "Stripe Down Report File - " . $fileName;

                            // Validasi file
                            $validator = app('validator')->make($request->all(), [
                                'attachment' => 'mimes:pdf,doc,docx,xls,xlsx|max:10240', // Validasi hanya menerima file pdf, word, excel
                            ]);

                            if ($validator->fails()) {
                                $data['result'] = NULL;
                                $data['message'] = $validator->errors()->first();
                                return response()->json(['data' => $data], 400);
                            }

                            if ($pcrData->stripe_down_report_file != null) {
                                $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->stripe_down_report_file));
                                if (file_exists($oldFilePath)) {
                                    unlink($oldFilePath);
                                }
                            }

                            $file->move(app()->basePath('public/uploads/pcr'), $fileName);

                            $appUrl = env('API2');
                            $fileName = str_replace(' ', '%20', $fileName);

                            $pcrData->update([
                                'stripe_down_report_file' => $appUrl . "/pcr/attachment/" . $fileName,
                                'updated_at' => Carbon::now(),
                                'updated_by' => $auth->userId
                            ]);
                            break;
                        case 'detail_component_data_attachment':
                            $fileName = "Detail Component Data - " . $fileName;

                            // Validasi file
                            $validator = app('validator')->make($request->all(), [
                                'attachment' => 'mimes:pdf,doc,docx,xls,xlsx|max:10240', // Validasi hanya menerima file pdf, word, excel
                            ]);

                            if ($validator->fails()) {
                                $data['result'] = NULL;
                                $data['message'] = $validator->errors()->first();
                                return response()->json(['data' => $data], 400);
                            }

                            if ($pcrData->attachment_quote_lembar_2 != null) {
                                $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->attachment_quote_lembar_2));
                                if (file_exists($oldFilePath)) {
                                    unlink($oldFilePath);
                                }
                            }

                            $file->move(app()->basePath('public/uploads/pcr'), $fileName);

                            $appUrl = env('API2');
                            $fileName = str_replace(' ', '%20', $fileName);

                            $pcrData->update([
                                'attachment_quote_lembar_2' => $appUrl . "/pcr/attachment-lembar-2/" . $fileName,
                                'updated_at' => Carbon::now(),
                                'updated_by' => $auth->userId
                            ]);
                            break;

                        default:
                            $data['result'] = NULL;
                            $data['message'] = "Invalid type of file!";
                            return response()->json(['data' => $data], 200);
                    }

                    $data['result'] = NULL;
                    $data['message'] = 'File uploaded successfully.';
                    return response()->json(['data' => $data], 200);
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No file uploaded!';
                    return response()->json(['data' => $data], 400);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function deleteAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $pcrData = PriceCalculationRequest::with('quote.spk')
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                if (!$pcrData) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 404);
                }

                if (!str_contains($pcrData->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved PCR!";
                    return response()->json(['data' => $data], 404);
                }

                $spk = WorkOrderLetter::where('quote_id', $pcrData->quote_id)->first();

                if ($pcrData->quote->transaction_type == "Ordinary" && $spk && !str_contains($spk->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved SPK for Ordinary type!";
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcrData->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                switch ($parameter['type']) {
                    case 'calculation_price_file':
                        if ($pcrData->calculation_price_file != null) {
                            $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->calculation_price_file));
                            if (file_exists($oldFilePath)) {
                                unlink($oldFilePath);
                            }
                        }

                        $pcrData->update([
                            'calculation_price_file' => null,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        break;
                    case 'illustration':
                        if ($pcrData->illustration != null) {
                            $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->illustration));
                            if (file_exists($oldFilePath)) {
                                unlink($oldFilePath);
                            }
                        }

                        $pcrData->update([
                            'illustration' => null,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        break;
                    case 'stripe_down_report_file':
                        if ($pcrData->stripe_down_report_file != null) {
                            $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->stripe_down_report_file));
                            if (file_exists($oldFilePath)) {
                                unlink($oldFilePath);
                            }
                        }

                        $pcrData->update([
                            'stripe_down_report_file' => null,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        break;
                    case 'attachment_quote_lembar_2':
                        if ($pcrData->attachment_quote_lembar_2 != null) {
                            $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcrData->attachment_quote_lembar_2));

                            if (file_exists($oldFilePath)) {
                                if (unlink($oldFilePath)) {
                                    $pcrData->update([
                                        'attachment_quote_lembar_2' => null,
                                        'updated_at' => Carbon::now(),
                                        'updated_by' => $auth->userId
                                    ]);
                                } else {
                                    $data['result'] = NULL;
                                    $data['message'] = 'Failed to delete the file.';
                                    return response()->json(['data' => $data], 400);
                                }
                            } else {
                                $data['result'] = NULL;
                                $data['message'] = 'File not found in the storage.';
                                return response()->json(['data' => $data], 404);
                            }
                        } else {
                            $data['result'] = NULL;
                            $data['message'] = 'File is not uploaded yet.';
                            return response()->json(['data' => $data], 400);
                        }
                        break;

                    default:
                        $data['result'] = NULL;
                        $data['message'] = "Invalid type of file!";
                        return response()->json(['data' => $data], 200);
                }

                $data['result'] = NULL;
                $data['message'] = 'File deleted successfully.';
                return response()->json(['data' => $data], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function getAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $pcrData = PriceCalculationRequest::with('quote')
                    ->where('id', $id)
                    ->first();

                if (!$pcrData) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcrData->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                $attachment = "";

                switch ($parameter['type']) {
                    case 'calculation_price_file':
                        $attachment = $pcrData->calculation_price_file;
                        $attachment = str_replace("%20", " ", basename($pcrData->calculation_price_file));
                        break;
                    case 'illustration':
                        $attachment = $pcrData->illustration;
                        $attachment = str_replace("%20", " ", basename($pcrData->illustration));
                        break;
                    case 'stripe_down_report_file':
                        $attachment = $pcrData->stripe_down_report_file;
                        $attachment = str_replace("%20", " ", basename($pcrData->stripe_down_report_file));
                        break;
                    case 'attachment_quote_lembar_2':
                        $attachment = str_replace("%20", " ", basename($pcrData->attachment_quote_lembar_2));
                        break;
                    default:
                        $data['result'] = NULL;
                        $data['message'] = "Invalid field!";
                        return response()->json(['data' => $data], 200);
                }

                $filePath = app()->basePath("public/uploads/pcr/$attachment");

                if (file_exists($filePath)) {
                    return response(file_get_contents($filePath), 200)->header('Content-Type', mime_content_type($filePath));
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No attachment in storage found!';
                    return response()->json(['data' => $data], 404);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function getAttachmentExternal(Request $request, $attachment)
    {
        date_default_timezone_set('Asia/Jakarta');

        $attachment = str_replace('%20', ' ', $attachment);
        $filePath = app()->basePath("public/uploads/pcr/$attachment");

        if (file_exists($filePath)) {
            return response(file_get_contents($filePath), 200)->header('Content-Type', mime_content_type($filePath));
        } else {
            $data['result'] = NULL;
            $data['message'] = 'No attachment in storage found!';
            return response()->json(['data' => $data], 404);
        }
    }

    private function createLembar2($pcr, $userId, $parameter)
    {
        try {
            $dompdf = new Dompdf();

            $delivery_term_detail = $parameter['delivery_term_detail'] ?? null;
            $leadtime_detail = $parameter['leadtime_detail'] ?? null;
            $scope_resp_company = $parameter['scope_resp_company'] ?? null;
            $scope_resp_customer = $parameter['scope_resp_customer'] ?? null;
            $specification_detail = $parameter['specification_detail'] ?? null;

            $html = "
                    <style>
                        * {
                            margin: 0;
                            padding: 0;
                            box-sizing: border-box;
                            font-family: aptos, sans-serif;
                        }
                        ul {
                            list-style-position: outside;
                            margin-left: 1rem;
                            font-size: 10;
                        }
                        h4 {
                            font-size: 9;
                        }
                    </style>
                    <div style='display: grid; row-gap: 16px; padding: 2rem 4rem;'>
                        <h1 style='display: block; margin: 0'>Attachment</h1>
                ";

            if ($delivery_term_detail) {
                $html .= "
                        <section style='display: grid; row-gap: 8px; margin: 16px 0; font-size: 9'>
                            <h4 style='text-decoration: underline; margin: 0; padding-bottom: 5px;'>Delivery Term</h4>
                            $delivery_term_detail
                        </section>
                    ";
            }

            if ($leadtime_detail) {
                $html .= "
                        <section style='display: grid; row-gap: 8px; margin: 16px 0; font-size: 9'>
                            <h4 style='text-decoration: underline; margin: 0 padding-bottom: 5px;'>Leadtime</h4>
                            $leadtime_detail
                        </section>
                    ";
            }
            if ($scope_resp_company) {
                $html .= "
                        <section style='display: grid; row-gap: 8px; margin: 16px 0; font-size: 9'>
                            <h4 style='text-decoration: underline; margin: 0 padding-bottom: 5px;'>Scope of Responsibilities PT TRIATRA SINERGIA PRATAMA</h4>
                            $scope_resp_company
                        </section>
                    ";
            }
            if ($scope_resp_customer) {
                $html .= "
                        <section style='display: grid; row-gap: 8px; margin: 16px 0; font-size: 9'>
                            <h4 style='text-decoration: underline; margin: 0 padding-bottom: 5px;'>Scope of Responsibilities " . $pcr->quote->customer->company_name . "</h4>
                            $scope_resp_customer
                        </section>
                    ";
            }
            if ($specification_detail) {
                $html .= "
                        <section style='display: grid; row-gap: 8px; margin: 16px 0; font-size: 9'>
                            <h4 style='text-decoration: underline; margin: 0 padding-bottom: 5px;'>Specification</h4>
                            $specification_detail
                        </section>
                    ";
            }
            if ($pcr->illustration) {
                $filename = str_replace("%20", " ", basename($pcr->illustration));
                $filePath = app()->basePath("public/uploads/pcr/$filename");

                if (file_exists($filePath)) {
                    // Membaca file gambar dan mengonversi ke base64
                    $imageData = base64_encode(file_get_contents($filePath));
                    $mimeType = mime_content_type($filePath); // Mendapatkan tipe MIME gambar

                    $html .= "
                            <section style='display: grid; row-gap: 8px; margin: 16px 0'>
                                <h4 style='text-decoration: underline; margin: 0'>Illustration</h4>
                                <img src='data:$mimeType;base64,$imageData' alt='Illustration' width='250'>
                            </section>
                        ";
                } else {
                    throw new \Exception('No attachment in storage found!');
                }
            }

            $html .= "</div>";

            $dompdf->loadHtml($html);

            $dompdf->render();

            $fileName = 'Attachment Quote Lembar 2 - ' . $pcr->pcr_header_id_crm . ' - ' . $pcr->quote->quote_number_id_crm . ' - ' . date('Ymd') . '_' . uniqid() . '.pdf';
            $filePath = app()->basePath('public/uploads/pcr/' . $fileName);

            $oldFilePath = app()->basePath('public/uploads/pcr/') . str_replace("%20", " ", basename($pcr->attachment_quote_lembar_2)) . '.pdf';
            if ($pcr->attachment_quote_lembar_2 != null && file_exists($oldFilePath)) {
                unlink($oldFilePath);
            }

            file_put_contents($filePath, $dompdf->output());

            $appUrl = env('API2');
            $fileName = str_replace(' ', '%20', $fileName);

            $pcr->update([
                'attachment_quote_lembar_2' => $appUrl . "/pcr/attachment/" . $fileName,
                'updated_at' => Carbon::now(),
                'updated_by' => $userId
            ]);

            $data['result'] = "success";
            $data['message'] = null;
            return $data;
        } catch (Exception $e) {
            $data['result'] = "error";
            $data['message'] = $e->getMessage();
            return $data;
        }
    }

    public function submitPCR(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $total_cogs = $parameter["total_cogs"] ?? null;
                $total_bottom_price = $parameter["total_bottom_price"] ?? null;
                $total_standard_price = $parameter["total_standard_price"] ?? null;
                $total_gp_margin_bottom_price = $parameter["total_gp_margin_bottom_price"] ?? null;
                $total_gp_margin_standard_price = $parameter["total_gp_margin_standard_price"] ?? null;
                $valid_through = $parameter["valid_through"] ?? null;
                $total_tax = $parameter["total_tax"] ?? null;
                $leadtime = $parameter["leadtime"] ?? null;
                $leadtime_detail = $parameter["leadtime_detail"] ?? null;
                $delivery_term = $parameter["delivery_term"] ?? null;
                $delivery_term_detail = $parameter["delivery_term_detail"] ?? null;
                $warranty = $parameter["warranty"] ?? null;
                $specification = $parameter["specification"] ?? null;
                $specification_detail = $parameter["specification_detail"] ?? null;
                $detail_component_data = $parameter["detail_component_data"] ?? null;
                $scope_resp_company = $parameter["scope_resp_company"] ?? null;
                $scope_resp_customer = $parameter["scope_resp_customer"] ?? null;

                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();
                $position = $data_user['findOra']->position_id;

                $pcr = PriceCalculationRequest::with(['quote.customer', 'quote.employee', 'quote.workLocation', 'quote.spk', 'contract', 'products', 'approval.organization.position'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                if (!$pcr || $pcr->integration_status == 'fully_integrated_crm') {
                    $data['result'] = NULL;
                    $data['message'] = 'No PCR data found or not in the correct status!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcr->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!str_contains($pcr->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved PCR!";
                    return response()->json(['data' => $data], 404);
                }

                $spk = WorkOrderLetter::where('quote_id', $pcr->quote_id)->first();

                if ($pcr->quote->transaction_type == "Ordinary" && $spk && !str_contains($spk->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved SPK for Ordinary type!";
                    return response()->json(['data' => $data], 404);
                }

                $dataProduct = [];
                foreach ($pcr->products as $product) {
                    $productData = ['id' => $product->id, 'pcr_product_id_crm' => $product->pcr_product_id_crm];

                    if ($product->cogs == null) {
                        $productData['message'] = 'Product is not calculated yet!';
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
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

                    if ($status_token != 'finish') {
                        $productData['message'] = 'Failed to get CRM token!';
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
                    }

                    $token = $get_token_crm;

                    $payload = array(
                        'kre_cogs' => floatval($product->cogs),
                        'kre_standard_price' => floatval($product->standard_price),
                        'kre_bottom_price' => floatval($product->bottom_price),
                    );
                    $payload = json_encode($payload);

                    // Update PCR Detail
                    $url = SystemConfig::where('id', '83')->first()->value; //dev&prod
                    $url = str_replace('<pcr_product_id_crm>', $product->pcr_product_id_crm, $url);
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
                        $productData['message'] = 'cURL error: ' . curl_error($ch);
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $productData['message'] = "error crm : " . $decode3->error->message;
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    } else {
                        $productData['message'] = "Success to update PCR Product!";
                        $product->update([
                            'integration_status' => 'success to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    }
                    $dataProduct[] = $productData;
                }

                $data['product'] = $dataProduct;

                if ((($pcr->quote->transaction_type == "Job Order" || $pcr->quote->transaction_type == "General Overhaul") && ($delivery_term_detail == null || $leadtime_detail == null || $scope_resp_company == null || $scope_resp_customer == null)) || ($pcr->quote->transaction_type == "Ordinary" && $detail_component_data == null)) {
                    $data['result'] = "Please review your form and complete all required fields before submitting your price calculation. Let's make sure everything is accurate!";
                    $data['message'] = 'Oops! It looks like some fields are missing.';
                    return response()->json(['data' => $data], 400);
                }

                $createLembar2 = $this->createLembar2($pcr, $userId, $parameter);

                if ($createLembar2['result'] == "error") {
                    $data['result'] = NULL;
                    $data['message'] = $createLembar2['message'];
                    return response()->json(['data' => $data], 500);
                }

                $pcr = PriceCalculationRequest::with(['quote.customer', 'quote.employee', 'quote.workLocation', 'quote.spk', 'products', 'approval.organization.position'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                $hasSuccess = $pcr->products->contains(function ($product) {
                    return $product->integration_status === 'success to crm';
                });

                $hasFailed = $pcr->products->contains(function ($product) {
                    return $product->integration_status === 'fail to crm';
                });

                $pcrStatus = '';
                if ($hasSuccess && $hasFailed) {
                    // Jika ada produk "success to crm" dan "fail to crm"
                    $pcrStatus = 'partial_integrated_crm';
                    $pcr->update([
                        'total_cogs' => $total_cogs,
                        'total_bottom_price' => $total_bottom_price,
                        'total_standard_price' => $total_standard_price,
                        'total_gp_margin_bottom_price' => $total_gp_margin_bottom_price,
                        'total_gp_margin_standard_price' => $total_gp_margin_standard_price,
                        'valid_through' => $valid_through,
                        'leadtime' => $leadtime,
                        'leadtime_detail' => $leadtime_detail,
                        'delivery_term' => $delivery_term,
                        'delivery_term_detail' => $delivery_term_detail,
                        'warranty' => $warranty,
                        'specification' => $specification,
                        'specification_detail' => $specification_detail,
                        'detail_component_data' => $detail_component_data,
                        'scope_resp_company' => $scope_resp_company,
                        'scope_resp_customer' => $scope_resp_customer,
                        'updated_by' => $userId,
                        'integration_status' => $pcrStatus,
                        'updated_at' => Carbon::now()
                    ]);

                    $quote = Quote::where('id', $pcr->quote_id)->first();
                    $quote->update([
                        "total_cogs" => $total_cogs,
                        "total_bottom_price" => $total_bottom_price,
                        "total_standard_price" => $total_standard_price,
                        "total_tax" => $total_tax,
                        "total_gp_margin_bottom_price" => $total_gp_margin_bottom_price,
                        "total_gp_margin_standard_price" => $total_gp_margin_standard_price,
                        'updated_at' => Carbon::now(),
                        'updated_by' => $auth->userId
                    ]);

                    foreach ($pcr->products as $product) {
                        $quoteProduct = QuoteProduct::where('id', $product->quote_product_id)->first();
                        $quoteProduct->update([
                            "cogs" => $product->cogs,
                            "bottom_price" => $product->bottom_price,
                            "standard_price" => $product->standard_price,
                            "gp_margin_bottom_price" => $product->gp_margin_bottom_price,
                            "gp_margin_standard_price" => $product->gp_margin_standard_price,
                            "amount_bottom_price" => $product->amount_bottom_price,
                            "amount_standard_price" => $product->amount_standard_price,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);

                        $contractProduct = ContractProduct::where('quote_product_id', $product->quote_product_id)->first();
                        $contractProduct->update([
                            "cogs" => $product->cogs,
                            "bottom_price" => $product->bottom_price,
                            "standard_price" => $product->standard_price,
                            "gp_margin_bottom_price" => $product->gp_margin_bottom_price,
                            "gp_margin_standard_price" => $product->gp_margin_standard_price,
                            "amount_bottom_price" => $product->amount_bottom_price,
                            "amount_standard_price" => $product->amount_standard_price,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    }

                    $data['result'] = null;
                    $data['message'] = "Not all products have the status 'success to crm'.";
                    return response()->json(['data' => $data], 400);
                } elseif ($hasSuccess) {
                    // Jika semua produk "success to crm"
                    $pcrStatus = 'fully_integrated_crm';
                } else {
                    // Jika tidak ada produk "success to crm"
                    $pcrStatus = 'failed';
                    $pcr->update([
                        'total_cogs' => $total_cogs,
                        'total_bottom_price' => $total_bottom_price,
                        'total_standard_price' => $total_standard_price,
                        'total_gp_margin_bottom_price' => $total_gp_margin_bottom_price,
                        'total_gp_margin_standard_price' => $total_gp_margin_standard_price,
                        'valid_through' => $valid_through,
                        'leadtime' => $leadtime,
                        'leadtime_detail' => $leadtime_detail,
                        'delivery_term' => $delivery_term,
                        'delivery_term_detail' => $delivery_term_detail,
                        'warranty' => $warranty,
                        'specification' => $specification,
                        'specification_detail' => $specification_detail,
                        'detail_component_data' => $detail_component_data,
                        'scope_resp_company' => $scope_resp_company,
                        'scope_resp_customer' => $scope_resp_customer,
                        'updated_by' => $userId,
                        'integration_status' => $pcrStatus,
                        'updated_at' => Carbon::now()
                    ]);

                    $quote = Quote::where('id', $pcr->quote_id)->first();
                    $quote->update([
                        "total_cogs" => $total_cogs,
                        "total_bottom_price" => $total_bottom_price,
                        "total_standard_price" => $total_standard_price,
                        "total_tax" => $total_tax,
                        "total_gp_margin_bottom_price" => $total_gp_margin_bottom_price,
                        "total_gp_margin_standard_price" => $total_gp_margin_standard_price,
                        'updated_at' => Carbon::now(),
                        'updated_by' => $auth->userId
                    ]);

                    foreach ($pcr->products as $product) {
                        $quoteProduct = QuoteProduct::where('id', $product->quote_product_id)->first();
                        $quoteProduct->update([
                            "cogs" => $product->cogs,
                            "bottom_price" => $product->bottom_price,
                            "standard_price" => $product->standard_price,
                            "gp_margin_bottom_price" => $product->gp_margin_bottom_price,
                            "gp_margin_standard_price" => $product->gp_margin_standard_price,
                            "amount_bottom_price" => $product->amount_bottom_price,
                            "amount_standard_price" => $product->amount_standard_price,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);

                        $contractProduct = ContractProduct::where('quote_product_id', $product->quote_product_id)->first();
                        $contractProduct->update([
                            "cogs" => $product->cogs,
                            "bottom_price" => $product->bottom_price,
                            "standard_price" => $product->standard_price,
                            "gp_margin_bottom_price" => $product->gp_margin_bottom_price,
                            "gp_margin_standard_price" => $product->gp_margin_standard_price,
                            "amount_bottom_price" => $product->amount_bottom_price,
                            "amount_standard_price" => $product->amount_standard_price,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    }

                    $data['result'] = null;
                    $data['message'] = "All products have the status 'fail to crm'.";
                    return response()->json(['data' => $data], 400);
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
                    $token = $get_token_crm;

                    $dateTimeNow = new DateTime();
                    $dateTimeNow->setTimezone(new DateTimeZone('UTC'));
                    $formattedDateTime = $dateTimeNow->format('Y-m-d\TH:i:s\Z');

                    // Update PCR
                    $payload = array(
                        'kre_validity_to' => $valid_through,
                        'kre_pricing_date' => $formattedDateTime,
                        'kre_pcr_status' => 3, // Approved
                        'kre_lead_time' => $leadtime,
                        'kre_delivery_term' => $delivery_term,
                        'kre_waranty' => $warranty,
                        'kre_url_attachment' => $pcr->attachment_quote_lembar_2,
                        'kre_detail_component_data' => $detail_component_data,
                        'kre_spesification' => $specification,
                    );
                    $payload = json_encode($payload);

                    $url = SystemConfig::where('id', '84')->first()->value;
                    $url = str_replace('<pcr_header_id_crm>', $pcr->pcr_header_id_crm, $url);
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
                        return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $pcr->update([
                            'updated_at' => Carbon::now(),
                            'updated_by' => $userId,
                            'integration_status' => 'fail to crm',
                        ]);

                        $data['result'] = "error crm : " . $decode3->error->message;
                        $data['message'] = 'Failed to update PCR!';
                        return response()->json(['data' => $data], 500);
                    }

                    $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
                    $position = Position::where('id', $position)->first();

                    $latest_status = "Submitted by ";

                    $positionMappings = [];
                    foreach (explode('|', $systemConfigPosition) as $mapping) {
                        list($code, $name) = explode(':', $mapping);
                        $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
                    }

                    if (isset($positionMappings[$position->sname])) {
                        $latest_status .= $positionMappings[$position->sname];
                    }

                    // Create Annotation
                    $payload = array(
                        'subject' => $latest_status,
                        'isdocument' => false,
                        'notetext' => "Standard Price for " . $pcr->pcr_header_id_crm . " has been calculated and submitted to CRM Dynamics365 by " . $pcr->quote->approval->organization->position->sname,
                        'objectid_kre_price_calculation_request_header@odata.bind' => "/kre_price_calculation_request_headers(kre_pcr_header_id='" . $pcr->pcr_header_id_crm . "')",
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
                        return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $pcr->update([
                            'updated_at' => Carbon::now(),
                            'updated_by' => $userId,
                            'integration_status' => 'fail to crm',
                        ]);

                        $data['result'] = "error crm : " . $decode3->error->message;
                        $data['message'] = 'Failed to update PCR!';
                        return response()->json(['data' => $data], 500);
                    }

                    $pcr->update([
                        'total_cogs' => $total_cogs,
                        'total_bottom_price' => $total_bottom_price,
                        'total_standard_price' => $total_standard_price,
                        'total_gp_margin_bottom_price' => $total_gp_margin_bottom_price,
                        'total_gp_margin_standard_price' => $total_gp_margin_standard_price,
                        'valid_through' => $valid_through,
                        'leadtime' => $leadtime,
                        'leadtime_detail' => $leadtime_detail,
                        'delivery_term' => $delivery_term,
                        'delivery_term_detail' => $delivery_term_detail,
                        'warranty' => $warranty,
                        'specification' => $specification,
                        'specification_detail' => $specification_detail,
                        'detail_component_data' => $detail_component_data,
                        'scope_resp_company' => $scope_resp_company,
                        'scope_resp_customer' => $scope_resp_customer,
                        'updated_by' => $userId,
                        'integration_status' => $pcrStatus,
                        'latest_status' => $latest_status,
                        'updated_at' => Carbon::now()
                    ]);

                    $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                                    <p>Dear " . $pcr->quote->employee->full_name . "</p>
                                    <p>We are pleased to inform you that the standard price for the following request has been generated successfully.</p>
                                    <table style='width: 100%; border-collapse: collapse;'>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Quote ID</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->quote_id_crm . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Quote No</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->quote_no_crm . "</td>
                                        </tr>" .
                        ($pcr->contract_id != null ?
                            ("<tr>
                                            <th style='text-align: left; padding: 8px;'>Contract ID</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->contract->contract_number_header_crm_id . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Contract Name</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->contract->contract_name . "</td>
                                        </tr>") : "")
                        . "<tr>
                                                <th style='text-align: left; padding: 8px;'>PCR ID</th>
                                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->pcr_header_id_crm . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Requester</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->employee->full_name . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Datetime</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->created_at . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Business Type</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->business_type . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->transaction_type . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Opportunity Topic</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->topic . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $pcr->quote->workLocation->sname . "</td>
                                        </tr>
                                    </table>
                                    <br>
                                    <br>
                                    <p>The standard price is now available for your reference, and you may proceed with the necessary actions based on this price.</p>
                                    <br>
                                    <p>Thank you for your attention.</p>
                                    <br>
                                    <strong><p>Best regards,<br>Marketing Division<br>PT Triatra Sinergia Pratama</p></strong>
                                </div>
                            ";

                    $findEmployee = Employee::where('id', $pcr->quote->employee_id)->first();
                    $currentDateTime = date('Y-m-d H:i:s');

                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->subject = 'Done Calculated-Standard Price-' . $pcr->quote->transaction_type . "-" . $pcr->pcr_header_id_crm . "-" . $pcr->quote->employee->full_name;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'approval';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();

                    $quote = Quote::where('id', $pcr->quote_id)->first();
                    $quote->update([
                        "total_cogs" => $total_cogs,
                        "total_bottom_price" => $total_bottom_price,
                        "total_standard_price" => $total_standard_price,
                        "total_tax" => $total_tax,
                        "total_gp_margin_bottom_price" => $total_gp_margin_bottom_price,
                        "total_gp_margin_standard_price" => $total_gp_margin_standard_price,
                        'updated_at' => Carbon::now(),
                        'updated_by' => $auth->userId
                    ]);

                    foreach ($pcr->products as $product) {
                        $quoteProduct = QuoteProduct::where('id', $product->quote_product_id)->first();
                        $quoteProduct->update([
                            "cogs" => $product->cogs,
                            "bottom_price" => $product->bottom_price,
                            "standard_price" => $product->standard_price,
                            "gp_margin_bottom_price" => $product->gp_margin_bottom_price,
                            "gp_margin_standard_price" => $product->gp_margin_standard_price,
                            "amount_bottom_price" => $product->amount_bottom_price,
                            "amount_standard_price" => $product->amount_standard_price,
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    }

                    $data['result'] = "Calculated Standard Price will be shown in CRM Dynamic365.";
                    $data['message'] = 'Successfully Sent Calculated Price';
                    return response()->json(['data' => $data], 200);
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed to get crm token!';
                    return response()->json(['data' => $data], 500);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function savePCR(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $total_cogs = $parameter["total_cogs"] ?? null;
                $total_bottom_price = $parameter["total_bottom_price"] ?? null;
                $total_standard_price = $parameter["total_standard_price"] ?? null;
                $total_gp_margin_bottom_price = $parameter["total_gp_margin_bottom_price"] ?? null;
                $total_gp_margin_standard_price = $parameter["total_gp_margin_standard_price"] ?? null;
                $valid_through = $parameter["valid_through"] ?? null;
                $total_tax = $parameter["total_tax"] ?? null;
                $leadtime = $parameter["leadtime"] ?? null;
                $leadtime_detail = $parameter["leadtime_detail"] ?? null;
                $delivery_term = $parameter["delivery_term"] ?? null;
                $delivery_term_detail = $parameter["delivery_term_detail"] ?? null;
                $warranty = $parameter["warranty"] ?? null;
                $specification = $parameter["specification"] ?? null;
                $specification_detail = $parameter["specification_detail"] ?? null;
                $detail_component_data = $parameter["detail_component_data"] ?? null;
                $scope_resp_company = $parameter["scope_resp_company"] ?? null;
                $scope_resp_customer = $parameter["scope_resp_customer"] ?? null;

                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $pcr = PriceCalculationRequest::with(['quote.spk', 'products'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                if (!$pcr) {
                    $data['result'] = NULL;
                    $data['message'] = 'No PCR data found or not in the correct status!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $pcr->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!str_contains($pcr->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved PCR!";
                    return response()->json(['data' => $data], 404);
                }

                $spk = WorkOrderLetter::where('quote_id', $pcr->quote_id)->first();

                if ($pcr->quote->transaction_type == "Ordinary" && $spk && !str_contains($spk->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved SPK for Ordinary type!";
                    return response()->json(['data' => $data], 404);
                }

                $allProductsSuccessToCrm = $pcr->products->every(function ($product) {
                    return $product->integration_status === 'success to crm';
                });

                if (!$allProductsSuccessToCrm) {
                    $pcr->update([
                        'updated_at' => Carbon::now(),
                        'updated_by' => $userId,
                        'integration_status' => 'partial_integrated_crm',
                    ]);
                }

                $createLembar2 = $this->createLembar2($pcr, $userId, $parameter);

                if ($createLembar2['result'] == "error") {
                    $data['result'] = NULL;
                    $data['message'] = $createLembar2['message'];
                    return response()->json(['data' => $data], 500);
                }

                $pcr->update([
                    'total_cogs' => $total_cogs,
                    'total_bottom_price' => $total_bottom_price,
                    'total_standard_price' => $total_standard_price,
                    'total_gp_margin_bottom_price' => $total_gp_margin_bottom_price,
                    'total_gp_margin_standard_price' => $total_gp_margin_standard_price,
                    'valid_through' => $valid_through,
                    'leadtime' => $leadtime,
                    'leadtime_detail' => $leadtime_detail,
                    'delivery_term' => $delivery_term,
                    'delivery_term_detail' => $delivery_term_detail,
                    'warranty' => $warranty,
                    'specification' => $specification,
                    'specification_detail' => $specification_detail,
                    'detail_component_data' => $detail_component_data,
                    'scope_resp_company' => $scope_resp_company,
                    'scope_resp_customer' => $scope_resp_customer,
                    'updated_at' => Carbon::now(),
                    'updated_by' => $userId,
                ]);

                $data['result'] = "The calculated standard price will be saved in the system. You can recalculate it later if needed.";
                $data['message'] = 'Successfully Save as Draft';
                return response()->json(['data' => $data], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function exportData(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();
        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }
                try {
                    $ids = $request->input('ids');
                    $pagination = $request->input('pagination');
                    $columns = $pagination['columns'];
                    $sortCol = $pagination['sortCol'] ?? 'id';
                    $sortVal = $pagination['sortVal'] ?? 'asc';
                    $filters = $pagination['filters'] ?? null;
                    $transactionType = ucwords(strtolower($pagination['transactionType'] ?? "Job Order")); // JobOrder/General Overhaul/Ordinary
                    $isApproval = $pagination['isApproval'] ?? true;

                    $specialWhere = null;

                    $data_user = $this->globalController->get_info_user($auth->userId);

                    // Check organization assignments
                    $workLocation = $data_user['findOra']->work_location_id;
                    $position = $data_user['findOra']->position_id;
                    $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                    if (!empty($ids)) {
                        $specialWhere = "pcrs.id IN (" . implode(',', array_map('intval', $ids)) . ")";
                    }

                    $related = [
                        [
                            'model' => 'approvals',
                            'fields' => ['flow_name', 'processed'],
                        ],
                        [
                            'model' => 'work_locations',
                            'fields' => ['sname'],
                        ],
                        [
                            'model' => 'employees',
                            'fields' => ['full_name'],
                        ],
                        [
                            'model' => 'quotes',
                            'fields' => [
                                'employee_id',
                                'customer_id',
                                'work_location_id',
                                'opportunity_id_crm',
                                'quote_number_id_crm',
                                'quote_id_crm',
                                'quote_no_crm',
                                'quote_name_crm',
                                'quote_description',
                                'business_type',
                                'transaction_type',
                                'transaction_sub_type',
                                'service_category',
                                'job_type',
                                'topic',
                                'material_group',
                                'serial_number',
                                'total_sales_price',
                                'total_tax',
                                'total_extended_amount',
                                'total_discount',
                                'total_gp_margin_sales_price',
                                'approval_process_sales_price',
                                'currency',
                                'quote_status_crm',
                                'quote_status_reason_crm'
                            ],
                        ]
                    ];

                    $whereCondition = '';
                    if ($filters) {
                        $filterObj = json_decode($filters, true);
                        $whereCondition = $this->buildCustomWhereClause($filterObj, $related);
                    }

                    $fieldValues = array_column($columns, 'field');

                    $dataQuery = "
                    SELECT DISTINCT
                        pcrs.*,
                        quotes.employee_id, quotes.customer_id, quotes.work_location_id, quotes.opportunity_id_crm,
                        quotes.quote_number_id_crm, quotes.quote_id_crm, quotes.quote_no_crm, quotes.quote_name_crm,
                        quotes.quote_description, quotes.business_type, quotes.transaction_type, quotes.transaction_sub_type,
                        quotes.service_category, quotes.job_type, quotes.topic, quotes.material_group, quotes.serial_number,
                        quotes.total_sales_price, quotes.total_tax, quotes.total_extended_amount, quotes.total_discount,
                        quotes.total_gp_margin_sales_price, quotes.approval_process_sales_price, quotes.currency,
                        quotes.quote_status_crm, quotes.quote_status_reason_crm,
                        approvals.flow_name, approvals.processed, approvals.updated_at,
                        work_locations.sname,
                        employees.full_name,
                        CASE 
                            WHEN approvals.processed = 'approved' THEN CONCAT(approver.full_name, ' - ', approver_positions.sname)
                            ELSE NULL
                        END AS approved_by,
                        CASE 
                            WHEN approvals.processed = 'rejected' THEN CONCAT(approver.full_name, ' - ', approver_positions.sname)
                            ELSE NULL
                        END AS rejected_by,
                        CASE 
                            WHEN pcrs.integration_status = 'fully_integrated_crm' THEN CONCAT(submitter.full_name, ' - ', pcrs.latest_status)
                            ELSE NULL
                        END AS submitted_by,
                        CASE 
                            WHEN approvals.processed = 'approved' THEN approvals.updated_at
                            ELSE NULL
                        END AS approved_at,
                        CASE 
                            WHEN approvals.processed = 'rejected' THEN approvals.updated_at
                            ELSE NULL
                        END AS rejected_at,
                        CASE 
                            WHEN pcrs.integration_status = 'fully_integrated_crm' THEN pcrs.updated_at
                            ELSE NULL
                        END AS submitted_at
                    FROM
                        trx_pcrs AS pcrs
                    LEFT JOIN
                        trx_quotes AS quotes ON pcrs.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON pcrs.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.ms_employees AS submitter ON pcrs.updated_by = submitter.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS submitter_ora ON submitter_ora.employee_id = submitter.id";

                    $conditions = [];
                    if ($whereCondition)
                        $conditions[] = $whereCondition;
                    if ($specialWhere)
                        $conditions[] = $specialWhere;
                    if ($isApproval === true) {
                        $conditions[] = "pcrs.latest_status = 'Submitted by Sales'";
                        $conditions[] = "workflow_details.position_id_included = $position";
                    } else {
                        if ($workLocation != $seeAllDataLocation->value) {
                            $conditions[] = "quotes.work_location_id = $workLocation";
                        }
                    }
                    $conditions[] = "quotes.transaction_type = '$transactionType'";

                    if (count($conditions) > 0) {
                        $dataQuery .= " WHERE " . implode(" AND ", $conditions);
                    }

                    $dataQuery .= " ORDER BY $sortCol $sortVal";

                    $BackdatesData = DB::connection('crm')->select($dataQuery);

                    // Parse $systemConfigPosition menjadi array asosiatif
                    $positionMap = collect(explode('|', SystemConfig::where('id', '87')->first()->value))
                        ->mapWithKeys(function ($pair) {
                            // Bersihkan setiap pasangan (key dan value)
                            $cleanedPair = array_map(function ($item) {
                                // Hilangkan karakter non-breaking space (\u{00a0}) atau lainnya
                                return str_replace("\u{00a0}", ' ', trim($item));
                            }, explode(':', $pair));

                            return [$cleanedPair[0] => $cleanedPair[1]];
                        })
                        ->toArray();

                    // Lakukan mapping pada $BackdatesData
                    $BackdatesData = array_map(function ($item) use ($positionMap) {
                        if (isset($item->submitted_by)) {
                            // Ubah "Submitted by" dalam submitted_by menjadi format "nama - posisi"
                            $item->submitted_by = preg_replace('/ - Submitted by /', ' - ', $item->submitted_by);

                            // Pecah submitted_by menjadi nama dan posisi
                            if (preg_match('/^(.*?) - (.*)$/', $item->submitted_by, $matches)) {
                                $name = $matches[1];
                                $position = $matches[2];

                                // Ganti posisi jika ditemukan di $positionMap
                                $position = $positionMap[$position] ?? $position;

                                // Gabungkan kembali menjadi format "nama - posisi"
                                $item->submitted_by = "$name - $position";
                            }
                        }
                        return $item;
                    }, $BackdatesData);

                    $workbook = new Spreadsheet();
                    $worksheet = $workbook->getActiveSheet();

                    $headerRow = [];
                    $maskedHeaders = [];

                    // Ambil maskedHeader dari $columns
                    foreach ($columns as $column) {
                        $maskedHeaders[$column['field']] = $column['maskedHeader'];
                    }

                    // Buat headerRow berdasarkan maskedHeader
                    foreach ($fieldValues as $field) {
                        $headerRow[] = $maskedHeaders[$field] ?? $field; // Gunakan maskedHeader jika tersedia, jika tidak gunakan nama field
                    }

                    $dataRows = [];
                    $dataRows[] = $headerRow;

                    foreach ($BackdatesData as $data) {
                        $rowData = [];
                        foreach ($fieldValues as $column) {
                            $rowData[] = $data->{$column};
                        }
                        $dataRows[] = $rowData;
                    }

                    $worksheet->fromArray($dataRows);

                    $headerStyle = [
                        'font' => ['bold' => true],
                        'fill' => [
                            'fillType' => 'solid',
                            'startColor' => ['argb' => '87CEEB'],
                        ],
                    ];
                    $worksheet->getStyle('A1:' . $worksheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

                    ob_start();
                    $writer = IOFactory::createWriter($workbook, 'Xlsx');
                    $writer->save('php://output');
                    $excelData = ob_get_clean();

                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    header('Content-Disposition: attachment; filename=Price Calculation Request ' . $transactionType . ' Data.xlsx');
                    header('Cache-Control: max-age=0');

                    return response($excelData);
                } catch (\Exception $error) {
                    return response()->json(['status' => 500, 'error' => "Failed to generate Excel file: " . $error->getMessage()]);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    private function buildCustomWhereClauseContracts($filterObj, $related)
    {
        $filterObj = is_string($filterObj) ? json_decode($filterObj, true) : $filterObj;
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        $conditions = collect($rules)->map(function ($rule) use ($related) {
            if (isset($rule['rules'])) {
                // Handle nested rules
                $nestedConditions = $this->buildCustomWhereClauseContracts($rule, $related);
                return "($nestedConditions)";
            } else {
                $field = $rule['field'];
                $value = $rule['value'];
                $operator = $rule['operator'];
                $condition = '';

                // Cari model dan field yang sesuai dari $related
                $modelField = null;
                foreach ($related as $rel) {
                    if (in_array($field, $rel['fields'])) {
                        $modelField = "{$rel['model']}.$field";
                        break;
                    }
                }

                // Jika tidak ditemukan, gunakan ms_customer_storages sebagai default
                if (!$modelField) {
                    $modelField = "contracts.$field";
                }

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
                        $condition = "$modelField LIKE '%$value%'";
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        $condition = "$modelField LIKE '$value%'";
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        $condition = "$modelField LIKE '%$value'";
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        $condition = "$modelField IS NULL";
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        $condition = "$modelField IS NOT NULL";
                        break;
                    // Tambahkan kasus lain sesuai kebutuhan
                }

                if ($condition) {
                    return $condition;
                } else {
                    return "$modelField $operatorValue '$value'";
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function getListContractTransaction(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $position = $data_user['findOra']->position_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $filters = $parameter['filters'] ?? null;
                $transactionType = ucwords(strtolower($parameter['transactionType']));
                $isMobile = $parameter['isMobile'] ?? false;

                $transaction_types = Flow::where('flow_name', 'LIKE', 'Price Calculation Request%')
                    ->pluck('flow_name')
                    ->map(function ($flowName) {
                        return trim(str_replace('Price Calculation Request', '', $flowName));
                    })
                    ->toArray();

                if (!in_array($transactionType, $transaction_types)) {
                    $data['result'] = NULL;
                    $data['message'] = 'Invalid transaction type!';
                    return response()->json(['data' => $data], 400);
                }

                $specialWhere = null;
                $offset = ($page - 1) * $perPage;

                if ($isMobile == "true") {
                    $specialWhere = "contracts.latest_status NOT LIKE 'Rejected by%'";
                }

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'updated_at' => null,
                    'updated_by' => null,
                    'quote_id' => null,
                    'contract_header_id_crm' => null,
                    'need_support_ho' => null,
                    'contract_description' => null,
                    'total_price' => null,
                    'valid_through' => null,
                    'leadtime' => null,
                    'warranty' => null,
                    'specification' => null,
                    'attachment_contract' => null,
                    'transaction_type' => null,
                    'flow_name' => null,
                    'processed' => null,
                    'approver_name' => null,
                    'approver_position_name' => null,
                ];

                $related = [
                    [
                        'model' => 'approvals',
                        'fields' => ['flow_name', 'processed'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname'],
                    ],
                    [
                        'model' => 'employees',
                        'fields' => ['full_name'],
                    ],
                    [
                        'model' => 'contracts',
                        'fields' => [
                            'employee_id',
                            'customer_id',
                            'work_location_id',
                            'contract_number_id_crm',
                            'contract_id_crm',
                            'contract_name_crm',
                            'contract_description',
                            'business_type',
                            'transaction_type',
                        ],
                    ]
                ];

                $sortBy = $parameter['sortBy'] ?? 'contracts.id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

                $whereCondition = '';
                if ($filters) {
                    $whereCondition = $this->buildCustomWhereClauseContracts($filters, $related);
                }

                $countQuery = "
                    SELECT COUNT(*) AS total
                    FROM trx_contracts AS contracts
                    LEFT JOIN trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }
                $conditions[] = "LOWER(quotes.transaction_type) = LOWER('$transactionType')";

                $month = $parameter['month'] ?? null;
                $year = $parameter['year'] ?? null;

                if ($month && $year) {
                    $conditions[] = "MONTH(contracts.created_at) = $month";
                    $conditions[] = "YEAR(contracts.created_at) = $year";
                }

                if (count($conditions) > 0) {
                    $countQuery .= " WHERE " . implode(" AND ", $conditions);
                }
                $countQuery .= ";";

                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                    SELECT
                        contracts.*,
                        contracts.id AS contract_id,
                        approvals.flow_name,
                        approvals.processed,
                        work_locations.sname,
                        employees.full_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver.full_name
                            ELSE NULL
                        END AS approver_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver_positions.sname
                            ELSE NULL
                        END AS approver_position_name
                    FROM
                        trx_contracts AS contracts
                    LEFT JOIN
                        trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN
                        trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }
                $conditions[] = "LOWER(quotes.transaction_type) = LOWER('$transactionType')";

                // Add Month and Year Filters to Data Query (optional)
                if ($month && $year) {
                    $conditions[] = "MONTH(contracts.created_at) = $month";
                    $conditions[] = "YEAR(contracts.created_at) = $year";
                }

                if (count($conditions) > 0) {
                    $dataQuery .= " WHERE " . implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY $sortBy $sortOrder LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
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
        }
    }


    public function historyContract(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $position = $data_user['findOra']->position_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = 5;
                $page = 1;

                $specialWhere = null;
                $offset = ($page - 1) * $perPage;

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'updated_at' => null,
                    'updated_by' => null,
                    'quote_id' => null,
                    'contract_header_id_crm' => null,
                    'need_support_ho' => null,
                    'contract_description' => null,
                    'total_price' => null,
                    'valid_through' => null,
                    'leadtime' => null,
                    'warranty' => null,
                    'specification' => null,
                    'attachment_contract' => null,
                    'transaction_type' => null,
                    'flow_name' => null,
                    'processed' => null,
                    'approver_name' => null,
                    'approver_position_name' => null,
                ];

                $related = [
                    [
                        'model' => 'approvals',
                        'fields' => ['flow_name', 'processed'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname'],
                    ],
                    [
                        'model' => 'employees',
                        'fields' => ['full_name'],
                    ],
                    [
                        'model' => 'contracts',
                        'fields' => [
                            'employee_id',
                            'customer_id',
                            'work_location_id',
                            'contract_number_id_crm',
                            'contract_id_crm',
                            'contract_name_crm',
                            'contract_description',
                            'business_type',
                            'transaction_type',
                        ],
                    ]
                ];

                $month = $parameter['month'] ?? null;
                $year = $parameter['year'] ?? null;
                $search = $parameter['search'] ?? null;

                $countQuery = "
                    SELECT COUNT(*) AS total
                    FROM trx_contracts AS contracts
                    LEFT JOIN trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];

                if ($month && $year) {
                    $conditions[] = "MONTH(contracts.start_date) = $month AND YEAR(contracts.start_date) = $year";
                } elseif (!$month && !$year) {
                }

                if ($search) {
                    $conditions[] = "contracts.contract_number_header_crm_id LIKE '%$search%' OR contracts.contract_name LIKE '%$search%'";
                }

                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }

                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }

                if (count($conditions) > 0) {
                    $countQuery .= " WHERE " . implode(" AND ", $conditions);
                }
                $countQuery .= ";";

                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                    SELECT
                        contracts.*,
                        contracts.id AS contract_id,
                        approvals.flow_name,
                        approvals.processed,
                        work_locations.sname,
                        employees.full_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver.full_name
                            ELSE NULL
                        END AS approver_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver_positions.sname
                            ELSE NULL
                        END AS approver_position_name
                    FROM
                        trx_contracts AS contracts
                    LEFT JOIN
                        trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN
                        trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                if (count($conditions) > 0) {
                    $dataQuery .= " WHERE " . implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY contracts.created_at DESC LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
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
        }
    }

    public function listCategoryTransaction(Request $request, $month = null, $year = null)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $position = $data_user['findOra']->position_id;
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $queryContractService = "
                    SELECT count(*) as total
                    FROM `main-db`.trx_approvals as approvals
                    WHERE approvals.flow_name = 'Contract - Contract Service'
                    AND approvals.processed IN ('waiting', 'rejected')
                ";

                $queryContractPart = "
                    SELECT count(*) as total
                    FROM `main-db`.trx_approvals as approvals
                    WHERE approvals.flow_name = 'Contract - Contract Part'
                    AND approvals.processed IN ('waiting', 'rejected')
                ";

                $count_data_contract_service = DB::connection('main')->select($queryContractService);
                $count_data_contract_part = DB::connection('main')->select($queryContractPart);

                $url_map = [
                    'Contract Part' => "https://ik.imagekit.io/5axns476ml/WORK/ICON%20SALES%20PRICE/Part%20Contract.svg?updatedAt=1727229645044",
                    'Contract Service' => "https://ik.imagekit.io/5axns476ml/WORK/ICON%20SALES%20PRICE/Service%20Contract.svg?updatedAt=1727229645018"
                ];

                $return_values = [
                    [
                        'label' => 'Contract Part',
                        'url' => $url_map['Contract Part'],
                        'count' => $count_data_contract_part[0]->total ?? 0
                    ],
                    [
                        'label' => 'Contract Service',
                        'url' => $url_map['Contract Service'],
                        'count' => $count_data_contract_service[0]->total ?? 0
                    ]
                ];


                $data['result'] = $return_values;
                $data['message'] = 'Success';
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    public function detailContractProduct(Request $request, $id)
    {
        $contractProducts = ContractProduct::where('contract_id', $id)
            ->get();

        if ($contractProducts->isEmpty()) {
            return response()->json([
                'status' => 200,
                'values' => [
                    'data' => []
                ]
            ], 200);
        }

        $response = [
            'status' => 200,
            'values' => [
                'data' => $contractProducts
            ]
        ];

        return response()->json($response, 200);
    }

    public function getDetailContract(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $apm = Contracts::with(['quote.employee', 'quote.customer', 'quote.workLocation', 'products.quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$apm) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $apm], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function contractMonitoring(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $position = $data_user['findOra']->position_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $filters = $parameter['filters'] ?? null;

                $transaction_types = Flow::where('flow_name', 'LIKE', 'Price Calculation Request%')
                    ->pluck('flow_name')
                    ->map(function ($flowName) {
                        return trim(str_replace('Price Calculation Request', '', $flowName));
                    })
                    ->toArray();


                $specialWhere = null;
                $offset = ($page - 1) * $perPage;

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'updated_at' => null,
                    'updated_by' => null,
                    'quote_id' => null,
                    'contract_header_id_crm' => null,
                    'need_support_ho' => null,
                    'contract_description' => null,
                    'total_price' => null,
                    'valid_through' => null,
                    'leadtime' => null,
                    'warranty' => null,
                    'specification' => null,
                    'attachment_contract' => null,
                    'transaction_type' => null,
                    'flow_name' => null,
                    'processed' => null,
                    'approver_name' => null,
                    'approver_position_name' => null,
                ];

                $related = [
                    [
                        'model' => 'approvals',
                        'fields' => ['flow_name', 'processed'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname'],
                    ],
                    [
                        'model' => 'employees',
                        'fields' => ['full_name'],
                    ],
                    [
                        'model' => 'contracts',
                        'fields' => [
                            'employee_id',
                            'customer_id',
                            'work_location_id',
                            'contract_number_id_crm',
                            'contract_id_crm',
                            'contract_name_crm',
                            'contract_description',
                            'business_type',
                            'transaction_type',
                        ],
                    ]
                ];

                $sortBy = $parameter['sortBy'] ?? 'contracts.id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

                $whereCondition = '';
                if ($filters) {
                    $whereCondition = $this->buildCustomWhereClause($filters, $related);
                }

                $countQuery = "
                    SELECT COUNT(*) AS total
                    FROM trx_contracts AS contracts
                    LEFT JOIN trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }

                if (count($conditions) > 0) {
                    $countQuery .= " WHERE " . implode(" AND ", $conditions);
                }
                $countQuery .= ";";

                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                    SELECT
                        contracts.*,
                        contracts.id AS contract_id,
                        approvals.flow_name,
                        approvals.processed,
                        work_locations.sname,
                        employees.full_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver.full_name
                            ELSE NULL
                        END AS approver_name,
                        CASE 
                            WHEN approvals.processed = 'approved' OR approvals.processed = 'rejected' THEN approver_positions.sname
                            ELSE NULL
                        END AS approver_position_name
                    FROM
                        trx_contracts AS contracts
                    LEFT JOIN
                        trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN
                        trx_contract_products AS contract_products ON contracts.id = contract_products.contract_id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS approver_ora ON approver_ora.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS approver_positions ON approver_ora.position_id = approver_positions.id";

                $conditions = [];
                if ($whereCondition)
                    $conditions[] = $whereCondition;
                if ($specialWhere)
                    $conditions[] = $specialWhere;
                if ($workLocation != $seeAllDataLocation->value) {
                    $conditions[] = "quotes.work_location_id = $workLocation";
                }

                if (count($conditions) > 0) {
                    $dataQuery .= " WHERE " . implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY $sortBy $sortOrder LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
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
        }
    }

    public function exportDataContract(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                try {
                    $pagination = $request->input('pagination', [
                        'columns' => [],
                        'sortCol' => 'id',
                        'sortVal' => 'asc',
                        'filters' => '{}',
                        'transactionType' => 'Contract'
                    ]);

                    $columns = $pagination['columns'];
                    $sortCol = $pagination['sortCol'] ?? 'id';
                    $sortVal = $pagination['sortVal'] ?? 'asc';
                    $filters = $pagination['filters'] ?? '{}';
                    $transactionType = ucwords(strtolower($pagination['transactionType'] ?? 'Contract'));

                    $filters = json_decode($filters, true);

                    $data_user = $this->globalController->get_info_user($auth->userId);

                    $workLocation = $data_user['findOra']->work_location_id;
                    $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                    $whereCondition = '';
                    if ($filters) {
                        $filterObj = json_decode($filters, true);
                        $whereCondition = $this->buildCustomWhereClause($filterObj, []);
                    }

                    $fieldValues = array_column($columns, 'field');

                    // Query SQL yang sesuai dengan permintaan
                    $dataQuery = "
                    SELECT DISTINCT
                        contracts.id,
                        contracts.contract_name,
                        contracts.contract_number_header_crm_id,
                        contracts.transaction_type,
                        contracts.currency,
                        contracts.contract_number_header_crm_id, 
                        contracts.legal_contract_number,          
                        contracts.contract_name,                  
                        contracts.transaction_sub_type,           
                        contracts.service_category,               
                        quotes.opportunity_id_crm,
                        quotes.quote_number_id_crm,               
                        approvals.flow_name,                      
                        customers.company_name AS customer_name   
                    FROM
                        trx_contracts AS contracts
                    LEFT JOIN
                        trx_quotes AS quotes ON contracts.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON contracts.approval_id = approvals.id
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON quotes.customer_id = customers.id
                    WHERE
                        contracts.transaction_type = '$transactionType'";

                    if ($whereCondition) {
                        $dataQuery .= " AND " . $whereCondition;
                    }

                    $dataQuery .= " ORDER BY $sortCol $sortVal";

                    $ContractsData = DB::connection('crm')->select($dataQuery);

                    $workbook = new Spreadsheet();
                    $worksheet = $workbook->getActiveSheet();

                    $headerRow = [];
                    $maskedHeaders = [];

                    foreach ($columns as $column) {
                        $maskedHeaders[$column['field']] = $column['maskedHeader'];
                    }

                    foreach ($fieldValues as $field) {
                        $headerRow[] = $maskedHeaders[$field] ?? $field;
                    }

                    $dataRows = [];
                    $dataRows[] = $headerRow;

                    foreach ($ContractsData as $data) {
                        $rowData = [];
                        foreach ($fieldValues as $column) {
                            $rowData[] = $data->{$column};
                        }
                        $dataRows[] = $rowData;
                    }

                    $worksheet->fromArray($dataRows);

                    $headerStyle = [
                        'font' => ['bold' => true],
                        'fill' => [
                            'fillType' => 'solid',
                            'startColor' => ['argb' => '87CEEB'],
                        ],
                    ];
                    $worksheet->getStyle('A1:' . $worksheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

                    ob_start();
                    $writer = IOFactory::createWriter($workbook, 'Xlsx');
                    $writer->save('php://output');
                    $excelData = ob_get_clean();

                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    header('Content-Disposition: attachment; filename=Contract ' . $transactionType . ' Data.xlsx');
                    header('Cache-Control: max-age=0');

                    return response($excelData);
                } catch (\Exception $error) {
                    return response()->json(['status' => 500, 'error' => "Failed to generate Excel file: " . $error->getMessage()]);
                }
            } else {
                return response()->json(['status' => 401, 'message' => 'Token verification failed!']);
            }
        } else {
            return response()->json(['status' => 401, 'message' => 'Authorization Required!']);
        }
    }


    public function saveContracts(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $legal_contract_number = $parameter["legal_contract_number"] ?? null;

                if ($request->hasFile('attachment_draft_contract')) {
                    $attachment = $request->file('attachment_draft_contract');
                    $request->validate([
                        'attachment_draft_contract' => 'mimes:pdf,jpeg,png,jpg|max:10240'  // Ukuran maksimal 10MB
                    ]);

                    $attachmentPath = $attachment->store('contract_drafts', 'public');
                } else {
                    $attachmentPath = null;
                }

                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $contract = Contracts::with(['quote.spk', 'products'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                if (!$contract) {
                    $data['result'] = NULL;
                    $data['message'] = 'No contract data found or not in the correct status!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $contract->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!str_contains($contract->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved contract!";
                    return response()->json(['data' => $data], 404);
                }

                $contract->update([
                    'legal_contract_number' => $legal_contract_number,
                    'updated_at' => Carbon::now(),
                    'updated_by' => $userId,
                ]);

                $data['result'] = "The contract has been saved as a draft. You can recalculate it later if needed.";
                $data['message'] = 'Successfully Saved as Draft';
                return response()->json(['data' => $data], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }


    public function getDetailMonitoring(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }


                $apm = Contracts::with(['quote.employee', 'quote.customer', 'quote.workLocation', 'products.quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$apm) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $apm], 200);
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }

    public function submitContracts(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Contracts
                $legal_contract_document = $parameter['legal_contract_document'] ?? null;
                $legal_contract_number = $parameter['legal_contract_number'] ?? null;
                $contract_name = $parameter['contract_name'] ?? null;
                $transaction_type = $parameter['transaction_type'] ?? null;
                $transaction_sub_type = $parameter['transaction_sub_type'] ?? null;
                $service_category = $parameter['service_category'] ?? null;
                $currency = $parameter['currency'] ?? null;
                $site_triatra = $parameter['site_triatra'] ?? null;
                $start_date = $parameter['start_date'] ?? null;
                $expired_date = $parameter['expired_date'] ?? null;
                $contract_period = $parameter['contract_period'] ?? null;
                $last_billing_period = $parameter['last_billing_period'] ?? null;
                $contract_target = $parameter['contract_target'] ?? null;
                $employee_id = $parameter['employee_id'] ?? null;
                $latest_status = $parameter['latest_status'] ?? null;
                $approval_id = $parameter['approval_id'] ?? null;
                $contract_status = $parameter['contract_status'] ?? null;
                $attachment_draft_contract = $parameter['attachment_draft_contract'] ?? null;
                $approval_process_contract = $parameter['approval_process_contract'] ?? null;


                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();
                $position = $data_user['findOra']->position_id;

                $contract = Contracts::with(['quote.customer', 'quote.employee', 'quote.workLocation', 'quote.contract', 'products', 'approval.organization.position'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                if (!$contract || $contract->integration_status == 'fully_integrated_crm') {
                    $data['result'] = NULL;
                    $data['message'] = 'No Contract data found or not in the correct status!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $contract->quote->work_location_id && $workLocation != $seeAllDataLocation->value) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!str_contains($contract->latest_status, 'Approved')) {
                    $data['result'] = NULL;
                    $data['message'] = "You can't edit non-approved Contract!";
                    return response()->json(['data' => $data], 404);
                }

                $dataProduct = [];
                foreach ($contract->products as $product) {
                    $productData = ['id' => $product->id, 'contract_product_id_crm' => $product->contract_product_id_crm];

                    if ($product->cogs == null) {
                        $productData['message'] = 'Product is not calculated yet!';
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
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

                    if ($status_token != 'finish') {
                        $productData['message'] = 'Failed to get CRM token!';
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
                    }

                    $token = $get_token_crm;

                    $payload = array(
                        'kre_cogs' => floatval($product->cogs),
                        'kre_standard_price' => floatval($product->standard_price),
                        'kre_bottom_price' => floatval($product->bottom_price),
                    );
                    $payload = json_encode($payload);

                    // Update Contract Detail
                    $url = SystemConfig::where('id', '83')->first()->value; //dev&prod
                    $url = str_replace('<contract_product_id_crm>', $product->contract_product_id_crm, $url);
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
                        $productData['message'] = 'cURL error: ' . curl_error($ch);
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                        $dataProduct[] = $productData;
                        continue;
                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $productData['message'] = "error crm : " . $decode3->error->message;
                        $product->update([
                            'integration_status' => 'fail to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    } else {
                        $productData['message'] = "Success to update Contract Product!";
                        $product->update([
                            'integration_status' => 'success to crm',
                            'updated_at' => Carbon::now(),
                            'updated_by' => $auth->userId
                        ]);
                    }
                    $dataProduct[] = $productData;
                }

                $data['product'] = $dataProduct;

                if ((($contract->quote->transaction_type == "Contract Service" || $contract->quote->transaction_type == "Contract Part"))) {
                    $data['result'] = "Please review your form and complete all required fields before submitting your price calculation. Let's make sure everything is accurate!";
                    $data['message'] = 'Oops! It looks like some fields are missing.';
                    return response()->json(['data' => $data], 400);
                }

                $createLembar2 = $this->createLembar2($contract, $userId, $parameter);

                if ($createLembar2['result'] == "error") {
                    $data['result'] = NULL;
                    $data['message'] = $createLembar2['message'];
                    return response()->json(['data' => $data], 500);
                }

                $contract = Contracts::with(['quote.customer', 'quote.employee', 'quote.workLocation', 'quote.contract', 'products', 'approval.organization.position'])
                    ->where('id', $id)
                    ->where('latest_status', 'LIKE', 'Approved by%')
                    ->first();

                $hasSuccess = $contract->products->contains(function ($product) {
                    return $product->integration_status === 'success to crm';
                });

                $hasFailed = $contract->products->contains(function ($product) {
                    return $product->integration_status === 'fail to crm';
                });

                $contractStatus = '';
                if ($hasSuccess && $hasFailed) {
                } elseif ($hasSuccess) {
                    $contractStatus = 'fully_integrated_crm';
                } else {
                    $contractStatus = 'failed';
                    $contract->update([
                        'legal_contract_document' => $legal_contract_document,
                        'legal_contract_number' => $legal_contract_number,
                        'contract_name' => $contract_name,
                        'transaction_type' => $transaction_type,
                        'transaction_sub_type' => $transaction_sub_type,
                        'service_category' => $service_category,
                        'currency' => $currency,
                        'site_triatra' => $site_triatra,
                        'start_date' => $start_date,
                        'expired_date' => $expired_date,
                        'contract_period' => $contract_period,
                        'last_billing_period' => $last_billing_period,
                        'contract_target' => $contract_target,
                        'employee_id' => $employee_id,
                        'latest_status' => $latest_status,
                        'approval_id' => $approval_id,
                        'contract_status' => $contract_status,
                        'attachment_draft_contract' => $attachment_draft_contract,
                        'approval_process_contract' => $approval_process_contract,
                        'integration_status' => $contractStatus,
                        'updated_at' => Carbon::now()
                    ]);

                    $data['result'] = null;
                    $data['message'] = "All products have the status 'fail to crm'.";
                    return response()->json(['data' => $data], 400);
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
                    $token = $get_token_crm;

                    $dateTimeNow = new DateTime();
                    $dateTimeNow->setTimezone(new DateTimeZone('UTC'));
                    $formattedDateTime = $dateTimeNow->format('Y-m-d\TH:i:s\Z');

                    // Update Contract
                    $payload = array(
                        'kre_validity_to' => $valid_through,
                        'kre_pricing_date' => $formattedDateTime,
                        'kre_approval_status' => 2, // Approved
                        'kre_url_attachment' => $contract->attachment_draft_contract,
                    );
                    $payload = json_encode($payload);

                    $url = SystemConfig::where('id', '84')->first()->value;
                    $url = str_replace('<contract_header_id_crm>', $contract->contract_header_id_crm, $url);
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
                        return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $contract->update([
                            'updated_at' => Carbon::now(),
                            'updated_by' => $userId,
                            'integration_status' => 'fail to crm',
                        ]);

                        $data['result'] = "error crm : " . $decode3->error->message;
                        $data['message'] = 'Failed to update Contract!';
                        return response()->json(['data' => $data], 500);
                    }

                    $systemConfigPosition = SystemConfig::where('id', '87')->first()->value;
                    $position = Position::where('id', $position)->first();

                    $latest_status = "Submitted by ";

                    $positionMappings = [];
                    foreach (explode('|', $systemConfigPosition) as $mapping) {
                        list($code, $name) = explode(':', $mapping);
                        $positionMappings[trim(str_replace("\u{00a0}", ' ', $name))] = trim($code);
                    }

                    if (isset($positionMappings[$position->sname])) {
                        $latest_status .= $positionMappings[$position->sname];
                    }

                    $payload = array(
                        'subject' => $latest_status,
                        'isdocument' => false,
                        'notetext' => "Contract Approval Status for " . $contract->contract_header_id_crm . " has been approved by " . $contract->quote->approval->organization->position->sname,
                        'objectid_kre_contract@odata.bind' => "/kre_contracts (kre_contract_number='" . $contract->contract_header_id_crm . "')",
                        'objecttypecode' => "kre_contract"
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
                        return response()->json(['status' => 200, 'values' => 'cURL error: ' . curl_error($ch)]);

                    }

                    curl_close($ch);
                    $decode3 = json_decode($response3);

                    if (isset($decode3->error)) {
                        $contract->update([
                            'updated_at' => Carbon::now(),
                            'updated_by' => $userId,
                            'integration_status' => 'fail to crm',
                        ]);

                        $data['result'] = "error crm : " . $decode3->error->message;
                        $data['message'] = 'Failed to update Contract!';
                        return response()->json(['data' => $data], 500);
                    }

                    $contract->update([
                        'legal_contract_document' => $legal_contract_document,
                        'legal_contract_number' => $legal_contract_number,
                        'contract_name' => $contract_name,
                        'transaction_type' => $transaction_type,
                        'transaction_sub_type' => $transaction_sub_type,
                        'service_category' => $service_category,
                        'currency' => $currency,
                        'site_triatra' => $site_triatra,
                        'start_date' => $start_date,
                        'expired_date' => $expired_date,
                        'contract_period' => $contract_period,
                        'last_billing_period' => $last_billing_period,
                        'contract_target' => $contract_target,
                        'employee_id' => $employee_id,
                        'latest_status' => $latest_status,
                        'approval_id' => $approval_id,
                        'contract_status' => $contract_status,
                        'attachment_draft_contract' => $attachment_draft_contract,
                        'approval_process_contract' => $approval_process_contract,
                        'integration_status' => $contractStatus,
                        'updated_by' => $userId,
                        'updated_at' => Carbon::now()
                    ]);

                    $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                                    <p>Dear " . $contract->quote->employee->full_name . "</p>
                                    <p>We are pleased to inform you that the legal contract number and document has been submitted.</p>
                                    <h3>Contract Detail:</h3>
                                    <table style='width: 100%; border-collapse: collapse;'>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Legal Contract Number </th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->legal_contract_number . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Legal Contract Document</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'><a href='" . $contract->legal_contract_document . "'>Link Attachment contract</a></td>
                                        </tr>
                                        <tr>
                                                <th style='text-align: left; padding: 8px;'>Contract Number CRM</th>
                                                <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->contract_number_header_crm_id . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Requester</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->quote->employee->full_name . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Datetime</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->created_at . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Business Type</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->business_type . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Transaction Type</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->transaction_type . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Service Category</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->quote->topic . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Sold to Party</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->quote->customer->company_name . "</td>
                                        </tr>
                                          <tr>
                                            <th style='text-align: left; padding: 8px;'>Site Triatra</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->quote->workLocation->sname . "</td>
                                        </tr>
                                          <tr>
                                            <th style='text-align: left; padding: 8px;'>Contract Start Date</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->start_date . "</td>
                                        </tr>
                                          <tr>
                                            <th style='text-align: left; padding: 8px;'>Contract Expired Date</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->expired_date . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Contract Period</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->contract_period . "</td>
                                        </tr>
                                        <tr>
                                            <th style='text-align: left; padding: 8px;'>Contract Target</th>
                                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $contract->contract_target . "</td>
                                        </tr>
                                    </table>
                                    <br>
                                    <br>
                                    <p>Please check the update in the CRM Dynamics365 with your account.</p>
                                    <br>
                                    <p>Thank you.</p>
                                    <br>
                                    <strong><p>Best regards,<br>PT Triatra Sinergia Pratama</p></strong>
                                </div>
                            ";

                    $findEmployee = Employee::where('id', $contract->quote->employee_id)->first();
                    $currentDateTime = date('Y-m-d H:i:s');

                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->subject = 'Legal Contract Submission – Contract –' . $contract->contract_header_id_crm . "-" . $contract->quote->employee->full_name . "-" . $contract->quote->transaction_type;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'Legal Contract Submission – Contract';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();

                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed to get crm token!';
                    return response()->json(['data' => $data], 500);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                return response()->json(['data' => $data], 401);
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            return response()->json(['data' => $data], 401);
        }
    }


}