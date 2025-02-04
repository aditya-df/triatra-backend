<?php

namespace App\Http\Controllers;

use App\Http\Models\TransactionType;

set_time_limit(0);
ini_set('memory_limit', '2G');

use App\Http\Controllers\GlobalController;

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
use App\Http\Models\WorkOrderLetter;
use App\Http\Models\WorkOrderLetterProduct;
use App\Http\Models\Position;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

class WorkOrderLettersController extends Controller
{
    protected $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    public function saveApproval(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $error_log = "error:call function & variable declaration";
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
                                "owner",
                                "sold_to_party",
                                "site",
                                "quote_status_crm",
                                "quote_status_reason_crm",
                                "spk_header_id_crm",
                                "spk_number_crm",
                                "work_reference",
                                "attachment_spk",
                                "total_cogs",
                                "total_standard_price",
                                "total_sales_price",
                                "total_tax",
                                "total_extended_amount",
                                "gp_margin_standard_price",
                                "gp_margin_sales_price",
                                "spk_description",
                                "items"
                            ];

                            // Parameter yang hilang
                            $missingParameters = "";

                            // Periksa setiap parameter
                            foreach ($requiredParameters as $param) {
                                if (!isset($parameter[$param])) {
                                    $missingParameters .= " $param";
                                }
                            }

                            $requiredItemParameters = [
                                "spk_product_crm_id",
                                "product_name",
                                "part_number",
                                "material_type",
                                "storage_location",
                                "material_group_product",
                                "quote_product_id_crm",
                                "quote_product_reference",
                                "currency_product",
                                "quantity",
                                "customer_material_number",
                                "product_description",
                                "cogs",
                                "bottom_price",
                                "standard_price",
                                "sales_price",
                                "amount_standard_price",
                                "amount_sales_price",
                                "tax",
                                "extended_amount",
                                "gp_margin_standard_price",
                                "gp_margin_sales_price",
                                "discount",
                                "pricing_date",
                            ];

                            // Periksa setiap parameter
                            foreach ($parameter["items"] as $item) {
                                foreach ($requiredItemParameters as $param) {
                                    if (!isset($item[$param])) {
                                        $missingParameters .= " $param";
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
                                $save_quote->service_category = $parameter["service_category"];
                                $save_quote->job_type = $parameter["job_type"];
                                $save_quote->approval_process_sales_price = $parameter["approval_process_sales_price"];
                                $save_quote->opportunity_id_crm = $parameter["opportunity_id_crm"];
                                $save_quote->topic = $parameter["topic"];
                                $save_quote->quote_status_crm = $parameter["quote_status_crm"];
                                $save_quote->quote_status_reason_crm = $parameter["quote_status_reason_crm"];
                                $save_quote->latest_status = "Submitted by Sales";
                                $save_quote->material_group = $parameter["material_group"];
                                $save_quote->currency = $parameter["currency"];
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

                            // Create SPK
                            $save_spk = new WorkOrderLetter();
                            $save_spk->spk_header_id_crm = $parameter["spk_header_id_crm"];
                            $save_spk->spk_number_crm = $parameter["spk_number_crm"];
                            $save_spk->work_reference = $parameter["work_reference"];
                            $save_spk->attachment_spk = $parameter["attachment_spk"];
                            $save_spk->total_cogs = $parameter["total_cogs"];
                            $save_spk->total_standard_price = $parameter["total_standard_price"];
                            $save_spk->total_sales_price = $parameter["total_sales_price"];
                            $save_spk->total_tax = $parameter["total_tax"];
                            $save_spk->total_extended_amount = $parameter["total_extended_amount"];
                            $save_spk->gp_margin_standard_price = $parameter["gp_margin_standard_price"];
                            $save_spk->gp_margin_sales_price = $parameter["gp_margin_sales_price"];
                            $save_spk->spk_description = $parameter["spk_description"];
                            $save_spk->created_by = $save_quote->created_by;
                            $save_spk->latest_status = "Submitted by Sales";
                            $save_spk->approval_id = 1;

                            if ($save_quote->save()) {
                                $save_spk->quote_id = $save_quote->id;
                                $save_spk->save();

                                $san = $this->addnewApproval($save_quote, $save_spk, $get_emp->user_id, $get_emp->user_id, $get_emp->id, $get_work_loc->id, date('Y-m-d'), $save_spk->id, 1);
                                if (!$san['status']) {
                                    WorkOrderLetter::find($save_spk->id)->delete();

                                    $data['result'] = 'error';
                                    $data['message'] = $san['values'];

                                    return response()->json(['data' => $data], 200);
                                }

                                $existingData = Quote::findOrFail($save_quote->id);
                                if (!$existingQuote) {
                                    $existingData->approval_id = $san['values']->id;
                                    $existingData->save();
                                }

                                $existingSPK = WorkOrderLetter::with('quote')->findOrFail($save_spk->id);
                                $existingSPK->approval_id = $san['values']->id;
                                $existingSPK->save();

                                $item_product = $parameter["items"];
                                for ($i = 0; $i < count($item_product); $i++) {
                                    $spk_product_crm_id = $item_product[$i]["spk_product_crm_id"];
                                    $product_name = $item_product[$i]["product_name"];
                                    $part_number = $item_product[$i]["part_number"];
                                    $material_type = $item_product[$i]["material_type"];
                                    $storage_location = $item_product[$i]["storage_location"];
                                    $material_group_product = $item_product[$i]["material_group_product"];
                                    $quote_product_id_crm = $item_product[$i]["quote_product_id_crm"];
                                    $quote_product_reference = $item_product[$i]["quote_product_reference"];
                                    $currency_product = $item_product[$i]["currency_product"];
                                    $quantity = $item_product[$i]["quantity"];
                                    $customer_material_number = $item_product[$i]["customer_material_number"];
                                    $product_description = $item_product[$i]["product_description"];
                                    $cogs = $item_product[$i]["cogs"];
                                    $bottom_price = $item_product[$i]["bottom_price"];
                                    $standard_price = $item_product[$i]["standard_price"];
                                    $sales_price = $item_product[$i]["sales_price"];
                                    $amount_standard_price = $item_product[$i]["amount_standard_price"];
                                    $amount_sales_price = $item_product[$i]["amount_sales_price"];
                                    $tax = $item_product[$i]["tax"];
                                    $extended_amount = $item_product[$i]["extended_amount"];
                                    $gp_margin_standard_price = $item_product[$i]["gp_margin_standard_price"];
                                    $gp_margin_sales_price = $item_product[$i]["gp_margin_sales_price"];
                                    $discount = $item_product[$i]["discount"];
                                    $pricing_date = $item_product[$i]["pricing_date"];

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
                                        $save_quote_product->material_group_product = $material_group_product;
                                        $save_quote_product->currency_product = $currency_product;
                                        $save_quote_product->quantity = $quantity;
                                        $save_quote_product->bottom_price = $bottom_price;
                                        $save_quote_product->discount = $discount;
                                        $save_quote_product->pricing_date = $pricing_date;
                                        $save_quote_product->created_by = $existingData->created_by;
                                        $save_quote_product->save();
                                    }

                                    $save_spk_product = new WorkOrderLetterProduct();
                                    $save_spk_product->spk_id = $save_spk->id;
                                    $save_spk_product->quote_product_id = $save_quote_product->id;
                                    $save_spk_product->created_by = $existingData->created_by;
                                    $save_spk_product->spk_product_crm_id = $spk_product_crm_id;
                                    $save_spk_product->quantity = $quantity;
                                    $save_spk_product->cogs = $cogs;
                                    $save_spk_product->standard_price = $standard_price;
                                    $save_spk_product->sales_price = $sales_price;
                                    $save_spk_product->amount_standard_price = $amount_standard_price;
                                    $save_spk_product->amount_sales_price = $amount_sales_price;
                                    $save_spk_product->tax = $tax;
                                    $save_spk_product->extended_amount = $extended_amount;
                                    $save_spk_product->gp_margin_standard_price = $gp_margin_standard_price;
                                    $save_spk_product->gp_margin_sales_price = $gp_margin_sales_price;
                                    $save_spk_product->save();
                                }

                                // Jika Ordinary, langsung approve spk
                                if ($existingSPK->quote->transaction_type == "Ordinary") {
                                    $approvalData = Approval::select('trx_approvals.*', 'detailData.level')
                                        ->where('trx_approvals.id', $existingSPK->approval_id)
                                        ->leftJoin('ms_workflow_details as detailData', 'trx_approvals.workflow_detail_id', '=', 'detailData.id')
                                        ->first();

                                    $approval = new ApprovalsController($this->globalController);
                                    $response = $approval->approveSPK($approvalData, $auth->userId, $approvalData, "");

                                    if ($response["status"] != 200) {
                                        WorkOrderLetterProduct::where('spk_id', $existingSPK->id)->delete();
                                        $existingSPK->delete();

                                        $data['result'] = 'Error while approving SPK';
                                        $data['message'] = $response["message"];

                                        return response()->json(['data' => $data], 200);
                                    }
                                } else {
                                    // Kirim notifikasi
                                    $this->sendFCMNotification(
                                        $existingData->approval->employee->user->fcm_token,
                                        'Please review and approve the standard price for id ' . $existingSPK->spk_header_id_crm
                                    );
                                }

                                $data['result'] = $save_spk->id;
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

    public function addnewApproval($savedQuote, $savedSPK, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId, $levelProcess)
    {
        $flowName = 'Surat Perintah Kerja';
        // Find approval hierarchy
        $flow = Flow::where('flow_name', $flowName)->first();

        if (!$flow) {
            return ['status' => false, 'values' => '... contact IT now!', 'workflow' => 'Surat Perintah Kerja'];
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
                return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'workflow' => 'SPK'];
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
                return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => 'SPK', 'notes' => 'at select workflow'];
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
            return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $flowName, 'notes' => 'at ' . $notes];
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
        $Quote = Quote::find($savedSPK->quote_id);
        $SalesName = $Quote->employee->full_name;
        $nameExplode = explode(' ', $SalesName);
        $SalesName = $nameExplode[0];
        $Type = $Quote->transaction_type;

        DB::beginTransaction();

        $urlMobile = SystemConfig::where('id', 8)->first();
        $urlDesktop = env("URL_DIKANTOR_DESKTOP");

        try {
            $newApproval->save();

            $positionIds = explode(', ', $newApproval->workflowDetail->position_id_included);
            $positionId = $positionIds[0];

            $position = Position::where('id', $positionId)->first();

            $bodyMail = $Quote->transaction_type == "Ordinary" ?
                "
                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                    <p>Dear " . $position->sname . ",</p>
                    <p>Please review and kindly approve the Surat Perintah Kerja (SPK) below to initiate the service order process. Please note that for service ordinary transactions, the system will proceed with automatic approval.</p>

                    <h3>Request Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote No</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_no_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedSPK->spk_header_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK Description</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedSPK->spk_description . "</td>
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
                            <th style='text-align: left; padding: 8px;'>Attachment SPK</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'><a href='" . $savedSPK->attachment_spk . "'>Link Attachment SPK</a></td>
                        </tr>
                    </table>
                    <br>
                    <p>We appreciate your prompt approval to ensure the smooth continuation of the service order process.</p>
                    <br>
                    <p>You can view the detailed request in the <a href='" . $urlMobile->value . "'>Dikantor Mobile</a> & <a href='$urlDesktop'>Dikantor Desktop</a>.</p>
                    <br>
                    <a href='https://dikantor-desktop.triatra.co.id'></a>
                    <br>
                    <p>Thank you!</p>
                    <strong><p>Best regards,<br>Sales Division<br>PT Triatra Sinergia Pratama</p></strong>
                </div>
            " : "
                <div style='margin: 20px; font-family: Arial, sans-serif;'>
                    <p>Dear " . $position->sname . ",</p>
                    <p>Please review and kindly approve the Surat Perintah Kerja (SPK) below to initiate the service order process.</p>

                    <h3>Request Detail:</h3>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>Quote No</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedQuote->quote_no_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK ID</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedSPK->spk_header_id_crm . "</td>
                        </tr>
                        <tr>
                            <th style='text-align: left; padding: 8px;'>SPK Description</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'>" . $savedSPK->spk_description . "</td>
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
                            <th style='text-align: left; padding: 8px;'>Attachment SPK</th>
                            <td style='border: 1px solid #ddd; padding: 8px;'><a href='" . $savedSPK->attachment_spk . "'>Link Attachment SPK</a></td>
                        </tr>
                    </table>
                    <br>
                    <p>We appreciate your prompt approval to ensure the smooth continuation of the service order process.</p>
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
                $newMail->subject = 'Request Confirm SPK-' . $Type . '-' . $savedSPK->spk_number_crm . '-' . $SalesName;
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

    public function listTypeSPK(Request $request, $month = null, $year = null)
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

                $transaction_types = TransactionType::pluck('description')->toArray();

                $get_list = SystemConfig::find(67);
                $exp_datas = explode(',', str_replace("_", " ", $get_list->value));
                $exp_data_map = [];
                foreach ($exp_datas as $exp_data) {
                    [$url, $type] = explode('~', $exp_data);
                    $exp_data_map[trim($type)] = trim($url);
                }

                $return_values = array();
                $total_count = 0;
                foreach ($transaction_types as $transaction_type) {
                    $url = $exp_data_map[$transaction_type] ?? '';

                    $query = "SELECT count(*) as total
                              FROM `crm-db`.trx_spks as spks
                              JOIN `main-db`.trx_approvals as approvals ON spks.approval_id = approvals.id
                              JOIN `main-db`.ms_workflow_details as workflow_details ON approvals.workflow_detail_id = workflow_details.id
                              JOIN `crm-db`.trx_quotes as quotes ON spks.quote_id = quotes.id
                              WHERE spks.latest_status = 'Submitted by Sales' 
                              AND workflow_details.position_id_included = $position 
                              AND quotes.transaction_type = '$transaction_type'" .
                        ($workLocation != $seeAllDataLocation->value ? "AND quotes.work_location_id = $workLocation " : "") .
                        (($month && $year) ?
                            "AND MONTH(approvals.created_at) = " . $month . " AND YEAR(approvals.created_at) = " . $year :
                            "");

                    $count_data = DB::connection('main')->select($query);

                    $current_count = $count_data[0]->total ?? 0;
                    $total_count += $current_count;

                    $return_values[] = [
                        'label' => $transaction_type,
                        'url' => $url,
                        'count' => $current_count
                    ];
                }

                $data['result'] = $return_values;
                $data['total_count'] = $total_count;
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
                    $modelField = "spks.$field";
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

                $transaction_types = TransactionType::pluck('description')->toArray();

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
                    'spk_header_id_crm' => null,
                    'spk_number_crm' => null,
                    'work_reference' => null,
                    'attachment_spk' => null,
                    'total_cogs' => null,
                    'total_standard_price' => null,
                    'total_sales_price' => null,
                    'total_tax' => null,
                    'total_extended_amount' => null,
                    'gp_margin_standard_price' => null,
                    'gp_margin_sales_price' => null,
                    'spk_description' => null,
                    'sro_number_sap' => null,
                    'sro_status_sap' => null,
                    'latest_status' => null,
                    'integration_status' => null,
                    'approval_id' => null,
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
                            'total_bottom_price',
                            'total_gp_margin_bottom_price',
                            'approval_process_sales_price',
                            'currency',
                            'quote_status_crm',
                            'quote_status_reason_crm'
                        ],
                    ]
                ];

                $sortBy = $parameter['sortBy'] ?? 'spks.id';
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
                        trx_spks AS spks
                    LEFT JOIN
                        trx_quotes AS quotes ON spks.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON spks.approval_id = approvals.id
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
                    $conditions[] = "spks.latest_status = 'Submitted by Sales'";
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
                        spks.*,
                        quotes.employee_id, quotes.customer_id, quotes.work_location_id, quotes.opportunity_id_crm,
                        quotes.quote_number_id_crm, quotes.quote_id_crm, quotes.quote_no_crm, quotes.quote_name_crm,
                        quotes.quote_description, quotes.business_type, quotes.transaction_type, quotes.transaction_sub_type,
                        quotes.service_category, quotes.job_type, quotes.topic, quotes.material_group, quotes.serial_number,
                        quotes.total_bottom_price, quotes.total_gp_margin_bottom_price, quotes.approval_process_sales_price,
                        quotes.currency, quotes.quote_status_crm, quotes.quote_status_reason_crm,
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
                        trx_spks AS spks
                    LEFT JOIN
                        trx_quotes AS quotes ON spks.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON spks.approval_id = approvals.id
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
                    $conditions[] = "spks.latest_status = 'Submitted by Sales'";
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

    public function getById(Request $request, $id)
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

                $spk = WorkOrderLetter::with(['quote.employee', 'quote.customer', 'quote.workLocation', 'products.quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$spk) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $spk], 200);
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

                $spkProduct = WorkOrderLetterProduct::with(['quoteProduct'])
                    ->where('id', $id)
                    ->first();

                if (!$spkProduct) {
                    $data['result'] = NULL;
                    $data['message'] = 'No data found!';
                    return response()->json(['data' => $data], 404);
                }

                return response()->json(['data' => $spkProduct], 200);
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
                        $specialWhere = "spks.id IN (" . implode(',', array_map('intval', $ids)) . ")";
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
                                'total_bottom_price',
                                'total_gp_margin_bottom_price',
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
                    SELECT
                        spks.*,
                        quotes.employee_id, quotes.customer_id, quotes.work_location_id, quotes.opportunity_id_crm,
                        quotes.quote_number_id_crm, quotes.quote_id_crm, quotes.quote_no_crm, quotes.quote_name_crm,
                        quotes.quote_description, quotes.business_type, quotes.transaction_type, quotes.transaction_sub_type,
                        quotes.service_category, quotes.job_type, quotes.topic, quotes.material_group, quotes.serial_number,
                        quotes.total_bottom_price, quotes.total_gp_margin_bottom_price, quotes.approval_process_sales_price,
                        quotes.currency, quotes.quote_status_crm, quotes.quote_status_reason_crm,
                        approvals.flow_name, approvals.processed, approvals.updated_at,
                        work_locations.sname,
                        employees.full_name,
                        approver.full_name,
                        positions.sname as position_name,
                        CASE 
                            WHEN approvals.processed = 'approved' THEN CONCAT(approver.full_name, ' - ', positions.sname)
                            ELSE NULL
                        END AS approved_by,
                        CASE 
                            WHEN approvals.processed = 'rejected' THEN CONCAT(approver.full_name, ' - ', positions.sname)
                            ELSE NULL
                        END AS rejected_by,
                        CASE 
                            WHEN approvals.processed = 'approved' THEN approvals.updated_at
                            ELSE NULL
                        END AS approved_at,
                        CASE 
                            WHEN approvals.processed = 'rejected' THEN approvals.updated_at
                            ELSE NULL
                        END AS rejected_at
                    FROM
                        trx_spks AS spks
                    LEFT JOIN
                        trx_quotes AS quotes ON spks.quote_id = quotes.id
                    LEFT JOIN
                        `main-db`.trx_approvals AS approvals ON spks.approval_id = approvals.id
                    LEFT JOIN
                        `main-db`.ms_workflow_details AS workflow_details ON approvals.workflow_detail_id = workflow_details.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON quotes.work_location_id = work_locations.id
                    LEFT JOIN
                        `main-db`.ms_employees AS employees ON quotes.employee_id = employees.id
                    LEFT JOIN
                        `main-db`.ms_employees AS approver ON approvals.updated_by = approver.user_id
                    LEFT JOIN
                        `main-db`.trx_organization_assignments AS organization_assignments ON organization_assignments.id = approvals.ora_id
                    LEFT JOIN
                        `main-db`.ms_positions AS positions ON organization_assignments.position_id = positions.id";

                    $conditions = [];
                    if ($whereCondition)
                        $conditions[] = $whereCondition;
                    if ($specialWhere)
                        $conditions[] = $specialWhere;
                    if ($isApproval === true) {
                        $conditions[] = "spks.latest_status = 'Submitted by Sales'";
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
                    header('Content-Disposition: attachment; filename=Surat Perintah Kerja ' . $transactionType . ' Data.xlsx');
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
}
