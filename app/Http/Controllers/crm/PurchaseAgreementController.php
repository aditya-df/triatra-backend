<?php
// PJB Controller
namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Models\Approval;
use App\Http\Models\Crm\Addendum;
use App\Http\Models\Crm\AddendumProduct;
use App\Http\Models\Crm\PurchaseAgreement;
use App\Http\Models\Crm\PurchaseAgreementProduct;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\Employee;
use App\Http\Models\Flow;
use App\Http\Models\Holiday;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\Position;
use App\Http\Models\User;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use App\Http\Models\EmailQueue;
use App\Http\Models\Customer;
use App\Models\SystemConfig;
use DateTime;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PurchaseAgreementController extends Controller
{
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

    function filterDataArray($data, $parameter, $value)
    {
        return array_filter($data, function ($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    function formatRupiah($amount)
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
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

    function convertDateIntoIndonesianFormat($date)
    {
        $dateTime = new DateTime($date);

        // Array of month names in Indonesian
        $months = [
            1 => 'Januari',
            'Februari',
            'Maret',
            'April',
            'Mei',
            'Juni',
            'Juli',
            'Agustus',
            'September',
            'Oktober',
            'November',
            'Desember'
        ];

        // Format the date as "d M Y"
        $day = $dateTime->format('j'); // Day without leading zero
        $month = $months[(int)$dateTime->format('n')]; // Get month name in Indonesian
        $year = $dateTime->format('Y'); // Full year

        return "{$day} {$month} {$year}";
    }

    // Generate function to convert date into Indonesian format
    function convertDateToIndonesianFormat($date) {
        $days_translation = [
            "Monday" => "Senin",
            "Tuesday" => "Selasa",
            "Wednesday" => "Rabu",
            "Thursday" => "Kamis",
            "Friday" => "Jumat",
            "Saturday" => "Sabtu",
            "Sunday" => "Minggu"
        ];

        $months_translation = [
            "January" => "Januari",
            "February" => "Februari",
            "March" => "Maret",
            "April" => "April",
            "May" => "Mei",
            "June" => "Juni",
            "July" => "Juli",
            "August" => "Agustus",
            "September" => "September",
            "October" => "Oktober",
            "November" => "November",
            "December" => "Desember"
        ];

        list($day, $rest) = explode(", ", $date);
        list($day_number, $month, $year) = explode(" ", $rest);

        // Translate the day and month
        $translated_day = $days_translation[$day];
        $translated_month = $months_translation[$month];

        // Reconstruct the date in Indonesian format
        $indonesian_date = $translated_day . ", " . $day_number . " " . $translated_month . " " . $year;

        return $indonesian_date;
    }

    public function generatePJBNumberFormat($id) {
        $romanMonths = [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII'
        ];
        $currentMonth = (int)date('m');
        $currentMonthRoman = $romanMonths[$currentMonth];
        $currentYearShort = date('y');

        return "LGL/PJB/TRIATRA/".$id."/".$currentMonthRoman."/".$currentYearShort;
    }

    function integerToRoman($num) {
        // Define the mapping of Roman numerals
        $map = [
            'M'  => 1000,
            'CM' => 900,
            'D'  => 500,
            'CD' => 400,
            'C'  => 100,
            'XC' => 90,
            'L'  => 50,
            'XL' => 40,
            'X'  => 10,
            'IX' => 9,
            'V'  => 5,
            'IV' => 4,
            'I'  => 1,
        ];

        $result = '';

        // Loop through the map and construct the Roman numeral
        foreach ($map as $roman => $value) {
            while ($num >= $value) {
                $result .= $roman;
                $num -= $value;
            }
        }

        return $result;
    }

    public function addnewApproval($type, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId, $levelProcess, $bodyMail)
    {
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
                                ->where('trx_organization_assignments.id', $findSuperior->approver_ora_id ?? null)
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
                        $notes = $approverList[0] . ' - ' . $locationId;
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
            return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $type, 'notes' => 'at ' . $notes];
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

    function insertFromCrm(Request $request): JsonResponse
    {
        $data = $request->all();
        if ($data) {
            try {
                $result = SystemConfig::whereIn('id', [77, 78, 79, 80, 81, 82])->get();
                $seller = [];
                foreach ($result as $item) {
                    switch ($item['name_space']) {
                        case "PJB Seller Name":
                            $seller['seller_name'] = $item['value'];
                            break;
                        case "PJB Seller Address":
                            $seller['seller_address'] = $item['value'];
                            break;
                        case "PJB Seller Province":
                            $seller['seller_province'] = $item['value'];
                            break;
                        case "PJB Seller City":
                            $seller['seller_city'] = $item['value'];
                            break;
                        case "PJB Seller District":
                            $seller['seller_district'] = $item['value'];
                            break;
                        case "PJB Seller Postal Code":
                            $seller["seller_postal_code"] = $item['value'];
                            break;
                    }
                }
                foreach ($data as $value) {
                    $quote_number_id = $value['quote_number_id'];

                    $quote = Quote::where('quote_number_id_crm', $quote_number_id)->first();
                    $quoteProduct = QuoteProduct::where('quote_id', $quote->id)->get();
                    $totalQuantity = QuoteProduct::where('quote_id', $quote->id)->sum("quantity");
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
                    $purchase_agreement->total_quantity = $totalQuantity;
                    $purchase_agreement->leadtime_production = $value["leadtime_production"];
                    $purchase_agreement->total_payment = $quote->total_extended_amount;

                    if ($purchase_agreement->save()) {
                        if ($purchase_agreement->pjb_type === "Triatra") {
                            $purchase_agreement->agreement_number = $purchase_agreement->id;
                        }
                        $purchase_agreement->save();
                        foreach ($quoteProduct as $product) {
                            $purchase_agreement->products()->create([
                                "quote_product_id" => $product->id,
                                "quantity" => $product->quantity,
                                "term_of_payment" => "",
                                "location_delivery" => "",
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
                // Email CRM

                $pjb_id = $purchase_agreement->id;
                $transaction_type = "pjb";
                $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <p><strong>Dear ".$get_emp->full_name.",</strong></p>
                        <p>Your PJB form is still incomplete. Please complete it at your earliest convenience.</p>
                        <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>". $purchase_agreement->agreement_number ."</h3>
                        <!-- Approval Button -->
                        <div style=' margin-top: 20px; align-item: center;'>
                            <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/request/". $purchase_agreement->id ."' target='_blank'
                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                Click here to access
                            </a>
                        </div>

                        </div>
                        <!-- Footer -->
                        <p style='margin-top: 20px;'>Needs to be completed before proceeding. Thank you for your prompt attention to this matter.  Thank you!</p>
                            <p>Best regards,
                        <strong>
                            <br>Dikantor Team<br>PT Triatra Sinergia Pratama</p>
                        </strong>
                    </div>
                </div>
                ";

                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $get_emp->office_email;
                    $newMail->user_id_target = $get_emp->user_id;
                    $newMail->subject = 'Complete Your PJB Form ' . $purchase_agreement->agreement_number;
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'approval';
                    $newMail->status_send = false;
                    $newMail->created_by =  $get_emp->user->id;
                    $newMail->save();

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
            ], 500);
        }
    }

    function requestPurchaseAgreement(Request $request, $id): JsonResponse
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
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;

        $purchaseAgreement = PurchaseAgreement::with("quote", "products")->where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }
        if(!$request->latest_status){
            $this->validate($request, [
                'agreement_number' => 'required',
                'request_date' => 'required|date',
                'seller_name' => 'required',
                'seller_address' => 'required',
                'seller_province' => 'required',
                'seller_city' => 'required',
                'seller_district' => 'required',
                'seller_postal_code' => 'required',
                'customer_id' => 'required',
                'products' => 'required|array|min:1',
                'products.*.id' => 'required',
                'products.*.quote_product_id' => 'required',
                'products.*.quantity' => 'required',
                'products.*.estimate_delivery' => 'required',
                'products.*.location_delivery' => 'required',
                'products.*.incoterm' => 'required',
                'type_payment' => 'required',
                'down_payment' => 'required',
                'term_of_payment' => 'required',
                'warranty' => 'required',
                'total_payment' => 'required',
                // 'payment_terms' => 'required',
                'is_down_payment' => 'required',
                'type_warranty' => 'required',
            ]);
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
            $purchaseAgreement->note = $request->note;
            $purchaseAgreement->voucher = $request->voucher;
            $purchaseAgreement->penalty = $request->penalty;
            $purchaseAgreement->term_of_payment = $request->term_of_payment;
            $purchaseAgreement->spesification = $request->spesification;
            $purchaseAgreement->sign_customer_1 = $request->sign_customer_1;
            $purchaseAgreement->sign_customer_2 = $request->sign_customer_2;
            $purchaseAgreement->customer_position_1 = $request->customer_position_1;
            $purchaseAgreement->customer_position_2 = $request->customer_position_2;
            $purchaseAgreement->warranty = str_replace("\n", ', ',  $request->warranty);
            $purchaseAgreement->total_payment = $request->total_payment;
            $purchaseAgreement->type_payment_detail = $request->type_payment_detail;
            $purchaseAgreement->payment_terms = str_replace("\n", ', ',  $request->payment_terms);
            $purchaseAgreement->is_down_payment = $request->is_down_payment;
            $purchaseAgreement->type_warranty = $request->type_warranty;
            $purchaseAgreement->created_by = $userId;
            $purchaseAgreement->updated_by = $userId;

            foreach ($request->products as $product) {
                try {
                    PurchaseAgreementProduct::where("id", $product['id'])->update([
                        "quote_product_id" => $product['quote_product_id'],
                        "quantity" => $product['quantity'],
                        "location_delivery" => $product['location_delivery'] ,
                        "estimate_delivery" => $product['estimate_delivery'] == "" ? null : $product['estimate_delivery'],
                        "start_production" => $product['start_production'] == "" ? null : $product['start_production'],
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

            $purchaseAgreement->save();

            if (!$request->latest_status) {
                $approval = $this->addNewApproval("PJB", $get_emp->user_id, $data_user['findOra']->id, $get_emp->id, 25, date("Y-m-d"), $id, 1, "");

                if (!$approval['status']) {
                    DB::rollBack();
                    return response()->json([
                        'message' => 'Failed to request Purchase Agreement'
                    ], 500);
                }

                $purchaseAgreement->approval_id = $approval['values']->id;
                $purchaseAgreement->latest_status = "Pending approval by Sales Manager";
                $purchaseAgreement->save();

                // Email req Approval awal manager
                $number_pjb = $purchaseAgreement->agreement_number;
                $pjb_id = $purchaseAgreement->id;
                $transaction_type = "pjb";

                $get_user = User::where('id', $userId)->first();
                
                $bodyMail = "

                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <strong><p>Dear ".$purchaseAgreement->approval->employee->full_name.",</p></strong>
                        <p>Please review and approve the PJB. Please ensure all data is accurate and correct.</p>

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
                          <p>Is sending you a request to approve this PJB</p>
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
                $newMail->recipient_email = $purchaseAgreement->approval->employee->office_email;
                $newMail->user_id_target = $purchaseAgreement->approval->employee->user_id;
                $newMail->subject = 'Request Approval '. $number_pjb ;
                $newMail->email_type = 'dikantor';
                $newMail->email_body_custom = $bodyMail;
                $newMail->action_from = 'Request Approval PJB';
                $newMail->status_send = false;
                $newMail->created_by = $userId;
                $newMail->created_at = $currentDateTime;
                $newMail->updated_at = $currentDateTime;

                $newMail->save();

            }

            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!',
                'data' => $purchaseAgreement
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function purchaseAgreement(Request $request): JsonResponse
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
                    FROM trx_purchase_agreements 
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    WHERE trx_quotes.employee_id = $get_emp->id
                    AND MONTH(trx_purchase_agreements.created_at) = $month
                    AND YEAR(trx_purchase_agreements.created_at) = $year";
          
        $whereOutstanding = $query . " AND (
                                  trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])in([^a-zA-Z]|$)' 
                        OR trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])rejected([^a-zA-Z]|$)' 
                        OR trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])pending([^a-zA-Z]|$)'
                       
                    ) 
                ";
    
        $whereCompleted = $query . " AND ( 
                        trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])fully([^a-zA-Z]|$)' 
                        OR trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])Completed([^a-zA-Z]|$)' 
                        OR trx_purchase_agreements.latest_status REGEXP '(^|[^a-zA-Z])Waiting to upload([^a-zA-Z]|$)'
                        ) 
                        ";
    
        $wherePending = $query . " AND trx_purchase_agreements.latest_status LIKE 'Pending%'";
    
        $whereRejected = $query . " AND trx_purchase_agreements.latest_status LIKE 'Rejected%'";
    
        $whereProgress = $query . " AND trx_purchase_agreements.latest_status = 'In Progress%'";
    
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
    
      
    function purchaseAgreementList(Request $request): JsonResponse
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


        $data_user = $this->globalController->get_info_user($auth->userId);
        $position_name = $data_user["findOra"]->position->sname;
        if ($position_name != 'BUSINESS CONSULTANT') {
            return response()->json([
                'message' => 'You are not authorized to access this page, please contact your administrator!'
            ], 503);
        }
        $userId = $auth->userId;
        $get_emp = Employee::where('user_id', $userId)->first();

        $status = $request->status;
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'desc';
        $filters = $request->filters;
        $year = $request->year;
        $month = $request->month;
        $latest_status = $request->latest_status;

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
                $sort_by = 'trx_purchase_agreements.created_at';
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

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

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
                    trx_purchase_agreements.file_pjb_sign_customer,
                    trx_purchase_agreements.reject_reason,
                    trx_purchase_agreements.created_at,
                    GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
                FROM
                    trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_purchase_agreement_products.quote_product_id = trx_quote_products.id
            ";

        if ($status == 'active') {
            $specialWhere = "((trx_purchase_agreements.latest_status = 'Fully Approved' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_purchase_agreements.latest_status = 'Completed' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_purchase_agreements.latest_status = 'Waiting to upload' AND trx_quotes.employee_id = $get_emp->id ))";
           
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
                    $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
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
                    $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
                }

                $dataQuery .= implode(" AND ", $conditions);
            }

            $dataQuery .= "
                GROUP BY
                    trx_purchase_agreements.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_purchase_agreements.request_date,
                    trx_purchase_agreements.latest_status,
                    trx_purchase_agreements.pjb_type
                ORDER BY
                    CASE
                        WHEN trx_purchase_agreements.latest_status = 'Fully Approved' THEN 1
                        WHEN trx_purchase_agreements.latest_status = 'Waiting to upload' THEN 2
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
        } else if ($status == 'outstanding') {
            $specialWhere = "(trx_purchase_agreements.latest_status = 'Fully Approved' OR trx_purchase_agreements.latest_status = 'Completed' OR trx_purchase_agreements.latest_status = 'Waiting to upload')";
           
            if (!$latest_status) {
                $specialWhere = "((trx_purchase_agreements.latest_status LIKE 'In Progress%' AND trx_quotes.employee_id = $get_emp->id ) OR (trx_purchase_agreements.latest_status LIKE 'Pending%' AND trx_quotes.employee_id = $get_emp->id) OR (trx_purchase_agreements.latest_status LIKE 'Rejected%' AND trx_quotes.employee_id = $get_emp->id))";
            } else {
                $specialWhere = "(trx_purchase_agreements.latest_status LIKE '$latest_status%')";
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
                    $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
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
                    $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
                }

                $dataQuery .= implode(" AND ", $conditions);
            }

            $dataQuery .= "
                GROUP BY
                    trx_purchase_agreements.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_purchase_agreements.request_date,
                    trx_purchase_agreements.latest_status,
                    trx_purchase_agreements.pjb_type
                ORDER BY
                    CASE
                        WHEN trx_purchase_agreements.latest_status = 'Fully Approved' THEN 1
                        WHEN trx_purchase_agreements.latest_status = 'Waiting to upload' THEN 2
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
            if ($position_name === "BUSINESS CONSULTANT") {
                $specialWhere = "(trx_purchase_agreements.latest_status != 'Fully Approved' AND trx_purchase_agreements.latest_status != 'Completed' AND trx_purchase_agreements.latest_status != 'Waiting to upload') AND (trx_quotes.employee_id = $get_emp->id)";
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

                $dataQuery .= "
                    GROUP BY
                        trx_purchase_agreements.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_purchase_agreements.request_date,
                        trx_purchase_agreements.latest_status,
                        trx_purchase_agreements.pjb_type
                    ORDER BY
                        CASE
                            WHEN trx_purchase_agreements.latest_status LIKE 'rejected%' THEN 1
                            WHEN trx_purchase_agreements.latest_status = 'In Progress' THEN 2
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
                                 trx_purchase_agreements.pjb_type) as total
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
                                 GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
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

                $dataQuery .= "
                    GROUP BY
                        trx_purchase_agreements.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_purchase_agreements.request_date,
                        trx_purchase_agreements.latest_status,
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
    }


    function countPurchaseAgreementAndAddendumList(Request $request) : JsonResponse {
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
        $status = $request->status;

        if ($status === "outstanding") {
            $countQueryPurchaseAgreement = "SELECT COUNT(*) as total FROM trx_purchase_agreements LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id WHERE trx_quotes.employee_id = $get_emp->id AND (trx_purchase_agreements.latest_status != 'Fully Approved' AND trx_purchase_agreements.latest_status != 'Completed' AND trx_purchase_agreements.latest_status != 'Waiting to upload')";
            $countQueryAddendum = "SELECT COUNT(*) as total FROM trx_addendums LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id WHERE trx_quotes.employee_id = $get_emp->id AND (trx_addendums.latest_status != 'Fully Approved' AND trx_addendums.latest_status != 'Completed' AND trx_addendums.latest_status != 'Waiting to upload')";

            $countPurchaseAgreement = DB::connection('crm')->select($countQueryPurchaseAgreement)[0]->total;
            $countAddendum = DB::connection('crm')->select($countQueryAddendum)[0]->total;

            return response()->json([
                'data' => [
                    'totalPjb' => $countPurchaseAgreement,
                    'totalAddendum' => $countAddendum
                ]
            ]);
        } else {
            $countActivePurchaseAgreement = "SELECT COUNT(*) as total FROM trx_purchase_agreements LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id WHERE trx_quotes.employee_id = $get_emp->id AND (trx_purchase_agreements.latest_status = 'Fully Approved' OR trx_purchase_agreements.latest_status = 'Completed' OR trx_purchase_agreements.latest_status = 'Waiting to upload')";
            $countQueryActiveAddendum = "SELECT COUNT(*) as total FROM trx_addendums LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id WHERE trx_quotes.employee_id = $get_emp->id AND (trx_addendums.latest_status = 'Fully Approved' OR trx_addendums.latest_status = 'Completed' OR trx_addendums.latest_status = 'Waiting to upload')";

            $countActivePjb = DB::connection('crm')->select($countActivePurchaseAgreement)[0]->total;
            $countActiveAddendum = DB::connection('crm')->select($countQueryActiveAddendum)[0]->total;

            return response()->json([
                'data' => [
                    'totalPjb' => $countActivePjb,
                    'totalAddendum' => $countActiveAddendum
                ]
            ]);
        }
    }

    function purchaseAgreementDetail(Request $request, $id): JsonResponse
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

        $purchaseAgreement = PurchaseAgreement::with("quote.employee.organizationAssignments.position", "products.quoteProduct", "customer")->where('id', $id)->first();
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

    function getAttachment(Request  $request, $id)
    {
        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $file_type = $request->type;

        if ($file_type === "pjb_generated") {
            $path = app()->basePath("public/uploads/purchase_agreement/pjb_customer/" . str_replace("/","_",$purchaseAgreement->agreement_number) . ".pdf");
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "pjb_customer") {
            $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->pjb_customer);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "purchase_order") {
            $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_purchase_order);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "prelim") {
            $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_prelim);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($file_type === "quotation") {
            $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_quotation);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else {
            if ($purchaseAgreement->latest_status === "Fully Approved" || $purchaseAgreement->latest_status === "Waiting to upload") {
                $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_pjb_sign_bod);
                $file = file_get_contents($path);
                $type = mime_content_type($path);
                return response($file)->header('Content-Type', $type);
            } else if ($purchaseAgreement->latest_status === "Completed") {
                $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_pjb_sign_customer);
                $file = file_get_contents($path);
                $type = mime_content_type($path);
                return response($file)->header('Content-Type', $type);
            } else {
                $path = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->pjb_customer);
                $file = file_get_contents($path);
                $type = mime_content_type($path);
                return response($file)->header('Content-Type', $type);
            }
        }
    }

    function uploadAttachment(Request $request, $id)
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

        $purchaseAgreement = PurchaseAgreement::findOrFail($id);
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }
        
        $isReupload = $request->is_reupload;
        $type = $request->type;

        $filename = "";
        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/purchase_agreement"), $filename);
            $request['attachment_pjb_by_customer'] = $filename;
        }

        if (!$type) {
            if ($isReupload) {
                $currentFile = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_pjb_sign_customer);
                unlink($currentFile);
                $purchaseAgreement->file_pjb_sign_customer = $filename;
            } else {
                if ($purchaseAgreement->latest_status === "Pending approval by BOD") {
                    $purchaseAgreement->file_pjb_sign_bod = $filename;
                    $purchaseAgreement->latest_status = "Fully Approved";

                    // Email notif approve (bc) 

                    $emailApprovalList = explode(',', env('EMAIL_APPROVAL', ''));

                    $bodNames = [];
                    foreach ($emailApprovalList as $approval) {
                        list(, $name) = explode(':', $approval); 
                        $bodNames[] = $name; 
                    }
                     
                    $bodNameString = implode(', ', $bodNames);

                    $pjb_id = $purchaseAgreement->id;
                    $transaction_type = "pjb";
                    $bc_name = $purchaseAgreement->quote->employee->full_name;
                    $number_pjb = $purchaseAgreement->agreement_number;
                    $nameApproverData = Employee::where('user_id', $userId)->first();
                    $name_approver = $nameApproverData->full_name;
        
                    $bodyMailBC = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <p>Dear " . $bc_name . ",</p>
                        <p>The PJB has been approved by ". $name_approver ." </p>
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
                        <p style='margin-top: 20px;'>The PJB will proceed to the next stage of the process. Thank you!</p>
                        <p>Best regards,
                            <strong>
                            <br>".$bodNameString."<br>PT Triatra Sinergia Pratama
                            </strong>
                        </p>
                    </div>
                    ";
        
                    $currentDateTime = date('Y-m-d H:i:s');
                    $findEmployee = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();
        
                    // send mail                        
                    $newMailBC = new EmailQueue;
                    $newMailBC->recipient_email = $findEmployee->office_email;
                    $newMailBC->user_id_target = $findEmployee->user_id;
                    $newMailBC->subject = 'Yeay! Your PJB' . $number_pjb . ' Has Been Approved';
                    $newMailBC->email_type = 'dikantor';
                    $newMailBC->email_body_custom = $bodyMailBC;
                    $newMailBC->action_from = 'PJB Approved';
                    $newMailBC->status_send = false;
                    $newMailBC->created_by = $userId;
                    $newMailBC->created_at = $currentDateTime;
                    $newMailBC->updated_at = $currentDateTime;
                    
                    $newMailBC->save();


                    // Email File ketika sudah di ttd bod & addendum di controller addendum

                    $pjb_id = $purchaseAgreement->id;
                    $transaction_type = "pjb";
                    $bc_name = $purchaseAgreement->quote->employee->full_name;
                    $number_pjb = $purchaseAgreement->agreement_number;

                    $bodyMail = "

                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p><strong>Dear ".$bc_name.",</strong></p>
                                                <p>The PJB has been fully approved, please complete it by obtaining the customer's signature as soon as possible. </p>
                                                <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                            <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/signing.png?updatedAt=1732509011819' alt='Dikantor' width='50'>
                                                <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                                <p>
                                                    Has Been Approved - by <strong>Nama Approver</strong>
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
                                    <p style='margin-top: 20px;'>After the customer signs, please upload the document to proceed with the PJB process. Thank you!</p>
                                    <p>Best regards,
                                    <strong>
                                            <br>Legal<br>PT Triatra Sinergia Pratama</p>
                                </strong>
                                    </div>
                    </div>
                    ";
                    $currentDateTime = date('Y-m-d H:i:s');

                    $findEmployee = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Good News! Your ' . $number_pjb . ' has been fully approved!';
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'Full Approve PJB';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();


                } else if ($purchaseAgreement->latest_status === "Waiting to upload") {
                    $purchaseAgreement->file_pjb_sign_customer = $filename;
                    $purchaseAgreement->latest_status = "Completed";
                    // Email File complated
                    // untuk legal pakai aproval->employee_id

                    $pjb_id = $purchaseAgreement->id;
                    $transaction_type = "pjb";
                    $file_pjb = $purchaseAgreement->file_pjb_sign_customer;
                    $number_pjb = $purchaseAgreement->agreement_number;
                    $bc_name = $purchaseAgreement->quote->employee->full_name;

                    $bodyMail = "

                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                        <p><strong>Dear ".$bc_name.",</strong></p>
                                            <p>The PJB has been completed, you can review the document below. </p>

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
                                                <p style='margin-top: 20px;'>The PJB process has reached this point. Thank you!</p>
                                                <p>Best regards,
                                        <strong>
                                        <br>Sales  Division<br>PT Triatra Sinergia Pratama</p>
                                    </strong>
                                </div>
                        </div>
                    ";

                    $currentDateTime = date('Y-m-d H:i:s');

                    $findEmployee = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Awesome! Your PJB ' . $number_pjb . ' has been Completed!';
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'Complated PJB';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();

                    //    Email TO Legal
                    $pjb_id = $purchaseAgreement->id;
                    $transaction_type = "pjb";
                    $file_pjb = $purchaseAgreement->file_pjb_sign_customer;
                    $number_pjb = $purchaseAgreement->agreement_number;
                    $bc_name = $purchaseAgreement->quote->employee->full_name;

                    $bodyMail = "

                    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                        <p><strong>Dear ".$bc_name.",</strong></p>
                                            <p>The PJB has been completed, you can review the document below. </p>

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
                                                <p style='margin-top: 20px;'>The PJB process has reached this point. Thank you!</p>
                                                <p>Best regards,
                                        <strong>
                                        <br>Sales  Division<br>PT Triatra Sinergia Pratama</p>
                                    </strong>
                                </div>
                        </div>
                    ";

                    $currentDateTime = date('Y-m-d H:i:s');

                    $findEmployee = Employee::where('id', $purchaseAgreement->approval->employee_id)->first();
                    // send mail
                    $newMail = new EmailQueue;
                    $newMail->recipient_email = $findEmployee->office_email;
                    $newMail->user_id_target = $findEmployee->user_id;
                    $newMail->subject = 'Awesome! Your PJB ' . $number_pjb . ' has been Completed!';
                    $newMail->email_type = 'dikantor';
                    $newMail->email_body_custom = $bodyMail;
                    $newMail->action_from = 'Complated PJB Legal';
                    $newMail->status_send = false;
                    $newMail->created_by = $userId;
                    $newMail->created_at = $currentDateTime;
                    $newMail->updated_at = $currentDateTime;

                    $newMail->save();


                } else {
                    $purchaseAgreement->pjb_customer = $filename;
                }
            }
        } else {
            if ($type === "purchase_order") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_purchase_order);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $purchaseAgreement->file_purchase_order = $filename;
            } else if($type === "prelim") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_prelim);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $purchaseAgreement->file_prelim = $filename;
            } else if ($type === "quotation") {
                if ($isReupload) {
                    $currentFile = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_quotation);
                    if (file_exists($currentFile)) {
                        unlink($currentFile);
                    }
                }
                $purchaseAgreement->file_quotation = $filename;
            }
        }

        $purchaseAgreement->save();
        return response()->json([
            "message" => "Successfully upload attachment",
            "data" => $filename,
        ]);
    }

    function previewAttachment(Request $request, $id)
    {
        $purchaseAgreement = PurchaseAgreement::find($id);
        $filename = $request->filename;
        $type = $request->type;

        if ($type === "pjb_generated") {
            $path = app()->basePath("public/uploads/purchase_agreement/pjb_customer/" . str_replace("/","_",$purchaseAgreement->agreement_number) . ".pdf");
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        }

        if ($filename) {
            $path = app()->basePath("public/uploads/purchase_agreement/" . $filename);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        }

        return response()->json([
            "message" => "no file preview!"
        ]);
    }

    function editPurchaseAgreement(Request  $request, $id): JsonResponse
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
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;

        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request, [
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
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
            'term_of_payment' => 'required'
        ]);

        $filename = $purchaseAgreement->pjb_customer;
        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/purchase_agreement"), $filename);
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
            $purchaseAgreement->term_of_payment = $request->term_of_payment;
            $purchaseAgreement->spesification = $request->spesification;
            $purchaseAgreement->note = $request->note;
            $purchaseAgreement->voucher = $request->voucher;
            $purchaseAgreement->penalty = $request->penalty;
            $purchaseAgreement->pjb_customer = $filename;
            $purchaseAgreement->sign_customer_1 = $request->sign_customer_1;
            $purchaseAgreement->sign_customer_2 = $request->sign_customer_2;
            $purchaseAgreement->customer_position_1 = $request->customer_position_1;
            $purchaseAgreement->customer_position_2 = $request->customer_position_2;
            $purchaseAgreement->warranty = str_replace("\n", ', ',  $request->warranty);
            $purchaseAgreement->total_payment = $request->total_payment;
            $purchaseAgreement->type_payment_detail = $request->type_payment_detail;
            $purchaseAgreement->payment_terms = str_replace("\n", ', ',  $request->payment_terms);
            $purchaseAgreement->is_down_payment = $request->is_down_payment;
            $purchaseAgreement->type_warranty = $request->type_warranty;
            $purchaseAgreement->updated_by = $userId;

            foreach ($request->products as $product) {
                try {
                    PurchaseAgreementProduct::where("id", $product['id'])->update([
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

               if ((Str::contains($purchaseAgreement->latest_status, "rejected") || Str::contains($purchaseAgreement->latest_status, "Rejected")) && !$request->latest_status) {
                $approval = $this->addNewApproval("PJB", $get_emp->user_id, $data_user['findOra']->id, $get_emp->id, 25, date("Y-m-d"), $id, 1, "");

                if (!$approval['status']) {
                    DB::rollBack();
                    return response()->json([
                        'message' => 'Failed to update Purchase Agreement'
                    ], 500);
                }

                $purchaseAgreement->approval_id = $approval['values']->id;
                $purchaseAgreement->latest_status = "Pending approval by Sales Manager";
                $purchaseAgreement->reject_reason = "";

                $number_pjb = $purchaseAgreement->agreement_number;
                $pjb_id = $purchaseAgreement->id;
                $transaction_type = "pjb";

                $get_user = User::where('id', $userId)->first();

                $bodyMail = "

                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                        <strong><p>Dear ".$purchaseAgreement->approval->employee->full_name.",</p></strong>
                        <p>Please review and approve the PJB. Please ensure all data is accurate and correct.</p>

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
                          <p>Is sending you a request to approve this PJB</p>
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

                $newMail = new EmailQueue;
                $newMail->recipient_email = $purchaseAgreement->approval->employee->office_email;
                $newMail->user_id_target = $purchaseAgreement->approval->employee->user_id;
                $newMail->subject = 'Request Approval '. $number_pjb ;
                $newMail->email_type = 'dikantor';
                $newMail->email_body_custom = $bodyMail;
                $newMail->action_from = 'Request Approval PJB';
                $newMail->status_send = false;
                $newMail->created_by = $userId;
                $newMail->created_at = $currentDateTime;
                $newMail->updated_at = $currentDateTime;

                $newMail->save();

            }

            $purchaseAgreement->save();
            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!'
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    function newAddendum(Request $request)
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
                case "PJB Seller Name":
                    $data['seller_name'] = $item['value'];
                    break;
                case "PJB Seller Address":
                    $data['seller_address'] = $item['value'];
                    break;
                case "PJB Seller Province":
                    $data['seller_province'] = $item['value'];
                    break;
                case "PJB Seller City":
                    $data['seller_city'] = $item['value'];
                    break;
                case "PJB Seller District":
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
        if (isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ], 401);
        }
        $userId = $auth->userId;

        $requestData = $request->all();
        $approvalIdList = $requestData['id'];

        DB::beginTransaction();
        for ($s = 0; $s < count($approvalIdList); $s++) {
            $approvalId = $approvalIdList[$s];
            $statusNew = null;

            $approvalData = Approval::select('trx_approvals.*', 'detailData.level')
                ->where('trx_approvals.id', $approvalId)
                ->leftJoin('ms_workflow_details as detailData', 'trx_approvals.workflow_detail_id', '=', 'detailData.id')
                ->first();

            if (!$approvalData) {
                return response()->json(['status' => 500, 'values' => 'no approval data found!']);
            }

            $levelProcess = $approvalData->level + 1;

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

                    $findEmployee = Employee::where('id', $trxData->quote->employee_id ?? $trxData->purchaseAgreement->quote->employee_id)->first();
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

            $existingData = Approval::findOrFail($approvalId);
            $existingData->processed = 'approved';

            $existingData->save();

            $logo_sysconf = SystemConfig::where("id",88)->first();

            if ($approvalData->flow_name === "PJB") {
                try {
                    $type = $requestData["type"];
                    $status = "";

                    if ($type == "approval-pjb") {
                        $existingResult = PurchaseAgreement::findOrFail($approvalData->trx_id);

                    } else {
                        $existingResult = Addendum::findOrFail($approvalData->trx_id);

                    }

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

                        $number_pjb = $trxData->agreement_number;
                        $pjb_id = $trxData->id;
                        $transaction_type = "pjb";

                        $get_user = User::where('id', $userId)->first();
                        $requestor = $type == "approval-pjb" ? $trxData->quote->employee->full_name : $trxData->purchaseAgreement->quote->employee->full_name;

                        if ($type == "approval-pjb") {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <strong><p>Dear ".$san["values"]->employee->full_name.",</p></strong>
                                    <p>Please review and approve the PJB. Please ensure all data is accurate and correct.</p>

                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                            <img src='https://ui-avatars.com/api/?name=" . $requestor . "&background=A0A2CE&color=fff'
                                                alt='" . $requestor . "'
                                                style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                            <div>
                                            <strong style='display: block;'>" . $requestor . "</strong>
                                            <span style='color: #888;'>Requester</span>
                                        </div>
                                    </div>

                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <p>Is sending you a request to approve this PJB</p>
                                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>".$number_pjb."</h3>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/hc/employee-management/approval-monitoring/203?id=".$pjb_id."&type=".$transaction_type."' target='_blank'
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
                        } else {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <strong><p>Dear ".$san["values"]->employee->full_name.",</p></strong>
                                    <p>Please review and approve the Perjanjian Jual Beli Addendum. Please ensure all data is accurate and correct.</p>

                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                            <img src='https://ui-avatars.com/api/?name=" . $requestor . "&background=A0A2CE&color=fff'
                                                alt='" . $requestor . "'
                                                style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                            <div>
                                            <strong style='display: block;'>" . $requestor . "</strong>
                                            <span style='color: #888;'>Requester</span>
                                        </div>
                                    </div>

                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <p>Is sending you a request to approve this PJB</p>
                                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>".$number_pjb."</h3>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/hc/employee-management/approval-monitoring/203?id=".$pjb_id."&type=".$transaction_type."' target='_blank'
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
                        }

                        $currentDateTime = date('Y-m-d H:i:s');
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $san["values"]->employee->office_email;
                        $newMail->user_id_target = $san["values"]->employee->user_id;
                        $newMail->subject = $type == "approval-pjb" ? 'Request Approval PJB ' . $number_pjb : 'Request Approval PJB Addendum ' . $number_pjb;
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Request Approval PJB';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();

                    } elseif ($san["finish"]) {
                        $status = "Pending approval by BOD";
                        $new_pjb_number = $trxData->agreement_number;
                        if ($trxData->pjb_type === "Triatra") {
                            $new_pjb_number = $this->generatePJBNumberFormat($trxData->id);
                            $existingResult->agreement_number = $new_pjb_number;
                        }
                        $number_pjb = $new_pjb_number;
                        $pjb_id = $trxData->id;
                        $transaction_type = "pjb";

                        $get_user = User::where('id', $userId)->first();
                        $requestor = $trxData->quote->employee->full_name ?? $trxData->purchaseAgreement->quote->employee->full_name;

                        if ($type == "approval-pjb") {
                            $sign_1_bod = $requestData['sign_1_bod'];
                            $sign2_bod = $requestData['sign_2_bod'];
                            $sign_customer = $requestData['sign_customer'] ? $requestData['sign_customer'] : "";
                            $position_customer = $requestData['position_customer'] ? $requestData['position_customer'] : "";
                            $sign_legal_employee_id = $requestData['sign_legal']['employee_id'];
                            $sign_legal_name = $requestData['sign_legal']['employee_name'];
                            $sign_finance_employee_id = $requestData['sign_finance']['employee_id'];
                            $sign_finance_name = $requestData['sign_finance']['employee_name'];
                            $sign_sales_employee_id = $requestData['sign_sales']['employee_id'];
                            $sign_sales_name = $requestData['sign_sales']['employee_name'];
                            $sign_mkt_head_employee_id = $requestData['sign_mkt_head']['employee_id'];
                            $sign_mkt_head_name = $requestData['sign_mkt_head']['employee_name'];
                            $sign_mkt_div_head_employee_id = $requestData['sign_mkt_div_head']['employee_id'];
                            $sign_mkt_div_head_name = $requestData['sign_mkt_div_head']['employee_name'];

                            $sign_legal_img = Employee::where("id", $sign_legal_employee_id)->first();
                            $sign_legal_url = $sign_legal_img->signature ? config("envconfig.api1") . "/" . $sign_legal_img->signature : "";

                            $sign_finance_img = Employee::where("id", $sign_finance_employee_id)->first();
                            $sign_finance_url = $sign_finance_img->signature ? config("envconfig.api1") . "/" . $sign_finance_img->signature : "";

                            $sign_sales_img = Employee::where("id", $sign_sales_employee_id)->first();
                            $sign_sales_url = $sign_sales_img->signature ? config("envconfig.api1") . "/" . $sign_sales_img->signature : "";

                            $sign_mkt_head_img = Employee::where("id",$sign_mkt_head_employee_id)->first();
                            $sign_mkt_head_url = $sign_mkt_head_img->signature ? config("envconfig.api1") . "/". $sign_mkt_head_img->signature : "";

                            $sign_mkt_div_head_img = Employee::where("id",$sign_mkt_div_head_employee_id)->first();
                            $sign_mkt_div_head_url = $sign_mkt_div_head_img->signature ? config("envconfig.api1") . "/". $sign_mkt_div_head_img->signature : "";

                            $totalUnit = PurchaseAgreementProduct::where("purchase_agreement_id", $trxData->id)->sum("quantity");
                            $pjbProduct = PurchaseAgreementProduct::with("quoteProduct")->where("purchase_agreement_id", $trxData->id)->get();
                            $groupingProduct = $pjbProduct->groupBy("quoteProduct.product_name");

                            $type_payment = $trxData->type_payment === "OTHER" ? $trxData->type_payment_detail : $trxData->type_payment;
                            $stringTerms = "";
                            $lines_payment_terms = preg_split('/-\s/', str_replace("\\n","",$trxData->view_payment_terms), -1, PREG_SPLIT_NO_EMPTY);
                            foreach ($lines_payment_terms as $line) {
                                $stringTerms .= '<li style="text-align: justify; font-size: 8px">' . $line . '</li>';
                            }

                            $lines_warranty = preg_split('/-\s/', str_replace("\\n","",$trxData->warranty), -1, PREG_SPLIT_NO_EMPTY);
                            $stringWarranty = "";
                            foreach ($lines_warranty as $line) {
                                $stringWarranty .= '<li style="text-align: justify; font-size: 8px">' . $line . '</li>';
                            }

                            if ($totalUnit > 1) {
                                $grouping = DB::table('crm-db.trx_purchase_agreement_products')
                                    ->select('estimate_delivery', DB::raw('SUM(quantity) as total_quantity'))
                                    ->where('purchase_agreement_id', $trxData->id)
                                    ->groupBy('estimate_delivery')
                                    ->orderBy('estimate_delivery')
                                    ->get();
                                $groupingString = $grouping->map(function ($item) {
                                    return "{$item->total_quantity} Unit " . $this->convertDateIntoIndonesianFormat($item->estimate_delivery) . "";
                                })->implode(' , ');
                            } else {
                                $groupingString = $trxData->products->first()->estimate_delivery;
                            }
                            $employee = Employee::with("organizationAssignments.position")->where('id', $trxData->quote->employee_id)->first();
                            $date = new \DateTime($trxData->created_at);
                            $currentDate = new \DateTime();
                            $html = '
                                <head>
                                    <meta charset="UTF-8">
                                    <meta name="viewport" content="width=device-width, initial-scale=1.0">
                                    <title>Sales Agreement Form</title>
                                    <style>
                                        * {
                                            margin: 0;
                                            padding: 0;
                                            box-sizing: border-box;
                                            font-family: Arial, sans-serif;
                                            font-size: 10px;
                                        }

                                        .page-break {
                                            page-break-before: always;
                                        }

                                        .container {
                                            max-width: 1000px;
                                            margin: 20px auto;
                                            padding: 20px;
                                        }

                                        .header-table {
                                            width: 100%;
                                        }

                                        .header-table td {
                                            border: none;
                                        }

                                        .img-style {
                                            width: 150px;
                                        }

                                        .logo span {
                                            color: #ff0000;
                                        }

                                        .logo-subtitle {
                                            font-size: 0.8em;
                                            color: #666;
                                            margin-top: -5px;
                                        }

                                        .confidential {
                                            color: #ff0000;
                                            font-weight: bold;
                                            text-align: right;
                                        }

                                        .version-title {
                                            text-align: right;
                                        }

                                        .title {
                                            text-align: center;
                                            margin-bottom: 25px;
                                        }

                                        .title h1 {
                                            font-size: 1.2em;
                                            margin-bottom: 5px;
                                            font-weight: bold;
                                        }

                                        .form-table {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border-spacing: 0;
                                        }

                                        .form-table td {
                                            padding: 8px;
                                            vertical-align: top;
                                            border: 1px solid black;
                                            border-collapse: collapse;
                                        }

                                        .nested-table {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border: 1px solid #000;
                                        }

                                        .nested-table td {
                                            padding: 8px;
                                            border: 1px solid #000;
                                        }

                                        .nested-table .section-header {
                                            background-color: #fff;
                                            font-weight: normal;
                                        }

                                        .nested-table .label-column {
                                            width: 150px;
                                        }

                                        .nested-table .colon-column {
                                            width: 30px;
                                        }

                                        .address-cell {
                                            white-space: pre-line;
                                        }

                                        .review-label {
                                            width: 120px;
                                            font-weight: bold;
                                        }

                                        .review-separator {
                                            width: 40px;
                                            text-align: center;
                                        }

                                        .legal-section {
                                            margin-top: 18px;
                                        }

                                        .table-legal {
                                            width: 100%;
                                        }

                                        .legal-note th {
                                            border: 1px solid black;
                                            text-align: left;
                                            vertical-align: top;
                                            padding: 4px;
                                            height: 20px;
                                        }

                                        .table-detail {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-detail th,
                                        td {
                                            border-left: 1px solid black;
                                            border-right: 1px solid black;
                                            border-bottom: 1px solid black;
                                            padding: 5px;
                                            text-align: left;
                                        }

                                        .table-detail th {
                                            text-align: center;
                                            vertical-align: middle;
                                            font-weight: bold;
                                        }

                                        .nested-list {
                                            margin: 0;
                                            padding-left: 20px;
                                            list-style: none;
                                        }

                                        .nested-list li {
                                            margin-bottom: 15px;
                                            /* Adjust spacing as needed */
                                        }

                                        .table-sign {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-sign td {
                                            border-top: 1px solid black;
                                            padding: 8px;
                                            vertical-align: top;
                                        }

                                        .table-sign th {
                                            border: 1px solid black;
                                            padding: 8px;
                                            vertical-align: top;
                                        }

                                        .sign-content {
                                            height: 80px;
                                        }

                                        .content-description {
                                            margin-top: 12px;
                                            margin-bottom: 10px;
                                        }

                                        .review-sign-section {
                                            margin-top: 22px;
                                        }

                                        .review-sign-table {
                                            width: 100%;
                                        }

                                        .review-sign-table td {
                                            text-align: center;
                                            border: none;
                                        }

                                        .empty-sign {
                                            width: 65px;
                                            height: 65px;
                                        }

                                        .sign-content {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border-spacing: 0 20px;
                                        }

                                        .header {
                                            font-weight: bold;
                                            text-align: center;
                                            letter-spacing: 2px;
                                            width: 50%;
                                        }

                                        .signature {
                                            text-align: center;
                                            height: 120px;
                                        }

                                        .signature-line {
                                            width: 100%;
                                            max-width: 200px;
                                            height: 1px;
                                            background-color: black;
                                            margin: 0 auto 8px;
                                        }

                                        .name {
                                            font-size: 14px;
                                            font-weight: 500;
                                        }

                                        .department {
                                            font-weight: bold;
                                            text-align: center;
                                            letter-spacing: 2px;
                                        }

                                        .container-sign {
                                            margin-top: 3rem;
                                        }

                                        .date-and-place {
                                            text-transform: uppercase;
                                        }

                                        .content-rule {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .content-rule td {
                                            border: none;
                                            vertical-align: top;
                                        }

                                        .content-rule td p,
                                        .content-rule td div,
                                        .content-rule td strong {
                                            font-size: 7px;
                                        }

                                        .title {
                                            text-align: center;
                                            margin-bottom: 30px;
                                        }

                                        .title h1 {
                                            font-size: 1.2em;
                                            margin-bottom: 5px;
                                            font-weight: bold;
                                        }
                                        .section-title {
                                            font-weight: bold;
                                            text-align: center;
                                            margin-bottom: 10px;
                                        }
                                        .list-item {
                                            line-height: 1.5;
                                            /* Adjust line spacing here */
                                            margin-bottom: 5px;
                                        }

                                        .list-item-large {
                                            line-height: 1.5;
                                            /* Adjust line spacing here */
                                            margin-bottom: 7px;
                                        }

                                        .list-item-number {
                                            font-weight: bold;
                                            font-size: 7px;
                                        }

                                        .table-product {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-product th,
                                        .table-product td {
                                            border: 1px solid black;
                                            padding: 8px;
                                            text-align: center;
                                        }

                                        .table-product th {
                                            background-color: #f2f2f2;
                                        }

                                        .multi-sign {
                                            margin: auto;
                                            width: 50%;
                                            border-collapse: collapse;
                                        }

                                        .table-legal-detail {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }
                                        .table-legal-detail td {
                                            border: none;
                                        }
                                    </style>
                                </head>

                                <body>
                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>FORM</h1>
                                            <h1>LEGAL REVIEW</h1>
                                            <h1>PT TRIATRA SINERGI PRATAMA</h1>
                                        </div>

                                        <table class="form-table">
                                            <tr>
                                                <td class="review-label">TANGGAL DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">'.$this->convertDateIntoIndonesianFormat($date->format('d F Y')).'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">PIC DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td>'. $trxData->quote->employee->full_name .'</td>
                                                <td class="review-label">DEPT</td>
                                                <td class="review-separator">:</td>
                                                <td>'.$employee->organizationAssignments[0]->position->sname.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NAMA PIHAK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">'.$trxData->customer->company_name.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">PERJANJIAN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">Perjanjian Jual Beli</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NOMOR DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">'.$new_pjb_number.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NAMA PRODUK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">'.$trxData->products[0]->quoteProduct->product_name.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">STATUS PRODUK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">PRODUKSI</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">TANGGAL DELIVERY</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">'.$this->convertWeeksToWorkdays($trxData->leadtime_production).' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> ('.$groupingString.')</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">INCOTERMS</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">'.$trxData->products[0]->incoterm.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">TERM OF PAYMENT</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase;">'.$trxData->term_of_payment.'</td>
                                            </tr>
                                        </table>

                                        <div class="legal-section">
                                            <table class="form-table">
                                                <tr class="legal-note">
                                                    <th colspan="3">CATATAN LEGAL</th>
                                                </tr>
                                            </table>
                                            <table class="table-detail">
                                                <tr>
                                                    <th style="width: 10%;">NO.</th>
                                                    <th style="width: 30%;">DESKRIPSI</th>
                                                    <th style="width: 40%;">CATATAN LEGAL</th>
                                                    <th style="width: 20%;">WAJIB DIVALIDASI OLEH</th>
                                                </tr>
                                                <tr>
                                                    <td style="text-align: center;">1</td>
                                                    <td style="text-transform: uppercase;">
                                                        <table class="table-legal-detail">
                                                            <tr>
                                                                <td><strong>A. DENDA</strong></td>
                                                            </tr>
                                                            <tr>
                                                                <td>'. $trxData->penalty .'</td>
                                                            </tr>
                                                            <tr>
                                                                <td><strong>B. VOUCHER</strong></td>
                                                            </tr>
                                                            <tr>
                                                                <td>'. $trxData->voucher .'</td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td style="vertical-align: top; text-transform: uppercase;">
                                                        <table class="table-legal-detail">
                                                            <tr>
                                                                <td rowspan="2" style="vertical-align: top;">'. $trxData->note .'</td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td style="vertical-align: top;">SLS - MKT - FIN - LGL</td>
                                                </tr>
                                            </table>
                                        </div>

                                        <div class="review-sign-section">
                                            <table class="review-sign-table">
                                                <tr>
                                                    <td>
                                                        <div class="date-and-place">
                                                            <p>JAKARTA, '.$currentDate->format('d M y').'</p>
                                                            <p>
                                                                <b>MENGETAHUI DAN MENYETUJUI</b>
                                                            </p>
                                                        </div>
                                                        <div class="container-sign">
                                                            <table class="sign-content">
                                                                <tr>
                                                                    <td class="header">LEGAL</td>
                                                                    <td class="header">FIN</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="signature">
                                                                        '. ( $sign_legal_url ? '<img src="'.$sign_legal_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>') .'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_legal_name.'</div>
                                                                    </td>
                                                                    <td class="signature">
                                                                        '. ( $sign_finance_url ? '<img src="'.$sign_finance_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_finance_name.'</div>
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="department">SLS</td>
                                                                    <td class="department">MKT</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="signature">
                                                                        '.  ( $sign_sales_url ? '<img src="'.$sign_sales_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_sales_name.'</div>
                                                                    </td>
                                                                    <td class="signature">
                                                                        <table class="multi-sign">
                                                                            <tr>
                                                                                <td>
                                                                                    '.  ( $sign_mkt_head_url ? '<img src="'.$sign_mkt_head_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                                </td>
                                                                                <td>
                                                                                    '.  ( $sign_mkt_div_head_url ? '<img src="'.$sign_mkt_div_head_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                                </td>
                                                                            </tr>
                                                                        </table>
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'. $sign_mkt_head_name .' & '.$sign_mkt_div_head_name.'</div>
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>
                                        </div>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>PERJANJIAN JUAL BELI</h1>
                                            <h1>BAGIAN I</h1>
                                        </div>

                                        <table class="form-table">
                                            <tr>
                                                <td>1</td>
                                                <td>Nomor Perjanjian</td>
                                                <td>: ' . $new_pjb_number . '</td>
                                            </tr>
                                            <tr>
                                                <td>2</td>
                                                <td>Hari, Tanggal</td>
                                                <td style="text-transform: uppercase;">: ' . $this->convertDateToIndonesianFormat($date->format('l, d F Y')) . '</td>
                                            </tr>
                                            <tr>
                                                <td>3</td>
                                                <td>Para Pihak</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td rowspan="3">a.</td>
                                                            <td colspan="3" class="section-header">Penjual</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->seller_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Alamat</td>
                                                            <td class="colon-column">:</td>
                                                            <td class="address-cell">' . $trxData->seller_address . ', ' . $trxData->district . ', ' . $trxData->seller_city . ', ' . $trxData->seller_province . ', ' . $trxData->seller_postal_code . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td rowspan="3">b.</td>
                                                            <td colspan="3" class="section-header">Pembeli</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->customer->company_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Alamat</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->customer->address . ', ' . $trxData->customer->district . ', ' . $trxData->customer->city . ', ' . $trxData->customer->province . ', ' . $trxData->customer->postal_code . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>4</td>
                                                <td>Produk</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column">a.</td>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td style="text-transform: uppercase;">' . $trxData->products[0]->quoteProduct->product_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Spesifikasi</td>
                                                            <td class="colon-column">:</td>
                                                            <td style="text-transform: uppercase;">'.$trxData->spesification.'</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">Jumlah (Unit/<strike>Set</strike>)*</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $totalUnit . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>5</td>
                                                <td>Waktu Penyerahan</td>
                                                <td style="text-transform: uppercase;">:'.$this->convertWeeksToWorkdays($trxData->leadtime_production).' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> ('.$groupingString.')</td>
                                            </tr>
                                            <tr>
                                                <td>6</td>
                                                <td>Tempat Penyerahan</td>
                                                <td style="text-transform: uppercase;">: ' . $trxData->products[0]->incoterm . ', ' . $trxData->products[0]->location_delivery . '</td>
                                            </tr>
                                            <tr>
                                                <td>7</td>
                                                <td>Harga (Rp)</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column">a.</td>
                                                            <td class="label-column">Harga per (Unit/<strike>Set</strike>)*</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->products[0]->quoteProduct->sales_price) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Total Harga Gross</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->quote->total_sales_price) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">PPN 11 <span>&#37;</span></td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->quote->total_tax) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">d.</td>
                                                            <td class="label-column">Total Harga</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->quote->total_extended_amount) . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>8</td>
                                                <td>Ketentuan Pembayaran</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column" colspan="2"><b>Ketentuan Pembayaran</b></td>
                                                            <td class="label-column" colspan="2"><b>Keterangan</b></td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Metode Pembayaran</td>
                                                            <td colspan="2" style="text-transform: uppercase;">' . $type_payment . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">Uang Muka</td>
                                                            <td colspan="2">' . $this->formatRupiah($trxData->down_payment) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">d.</td>
                                                            <td class="label-column">Pelunasan Pembayaran</td>
                                                            <td colspan="2">' . $this->formatRupiah($trxData->total_payment) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td colspan="4">
                                                                <p style="font-size: 8px; margin-bottom: 0;">Keterangan :</p>
                                                                <ul style="padding-left: 9px; text-align: justify; list-style-position: outside;">
                                                                    '.$stringTerms.'
                                                                <ul>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>9</td>
                                                <td>Masa Garansi</td>
                                                <td>
                                                    <ul style="padding-left: 9px; text-transform: uppercase;">
                                                        '.$stringWarranty.'
                                                    </ul>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <p class="content-description">
                                            Demikianlah Perjanjian ini dibuat dan ditandatargani Oleh Para Pihak dalam 2 (dua) rekap asli, yang
                                            masing-masing
                                            dibubuhi materai cukup
                                            dan mempunyai kekuatan hukum yang sama untuk dilaksanakan dengan itikad baik dan sesuai dengan
                                            perundang-undangan yang
                                            berlaku.
                                        </p>

                                        <table class="table-sign">
                                            <tr class="sign-title">
                                                <td colspan="2">
                                                    Penjual, <br>
                                                    <span style="font-weight: bold">' . $trxData->seller_name . '</span>
                                                </td>
                                                <td colspan="2">
                                                    Pembeli, <br>
                                                    <span style="font-weight: bold">' . $trxData->customer->company_name . '</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="sign-content" style="border-right: none; border-left: 1px solid black"></td>
                                                <td class="sign-content" style="border-left: none; border-right: 1px solid black"></td>
                                                <td class="sign-content" style="border: none;"></td>
                                                <td class="sign-content" style="border-left: none; border-right: 1px solid black"></td>
                                            </tr>
                                            <tr>
                                                <td>' . $sign_1_bod . '</td>
                                                <td>' . $sign2_bod . '</td>
                                                <td style="text-align: left" colspan="2">' . $sign_customer . '</td>
                                            </tr>
                                            <tr>
                                                <th style="text-align: left">DIREKTUR</th>
                                                <th style="text-align: left">DIREKTUR</th>
                                                <th style="text-align: left" colspan="2">' . $position_customer . '</th>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <div class="title" style="margin-bottom: 12px;">
                                            <h1>BAGIAN II</h1>
                                            <h1>KETENTUAN UMUM PERJANJIAN JUAL BELI</h1>
                                        </div>

                                        <table class="content-rule">
                                            <tr>
                                                <td width="33%" style="padding-right: 3px">
                                                    <div class="section-title">Pasal 1 - Definisi</div>
                                                    <p style="line-height: 1.5; margin-bottom: 4px;">Kecuali jika konteks ditetapkan lain dalam Perjanjian
                                                        ini, istilah-istilah
                                                        yang diawali dengan huruf
                                                        besar yang
                                                        didefinisikan untuk Perjanjian ini akan memiliki arti dan penafsiran sebagai berikut:</p>

                                                    <div class="list-content" style="margin-bottom: 18px;">
                                                        <div class="list-item"><span class="list-item-number">1.</span> <strong>BAST</strong> berarti suatu
                                                            berita acara serah
                                                            terima atau penyerahan Produk dari Penjual kepada Pembeli dan ditandatangani
                                                            oleh orang yang berwenang dari masing-masing Pihak.</div>
                                                        <div class="list-item"><span class="list-item-number">2.</span> <strong>Head Truck</strong> berarti
                                                            head
                                                            truck yang secara sah dimiliki oleh Pembeli dan akan disediakan kepada Penjual dalam rangka
                                                            pemasangan Produk (assembly) pada head truck tersebut.</div>
                                                        <div class="list-item"><span class="list-item-number">3.</span> <strong>Ketentuan
                                                                Pembayaran</strong>
                                                            berarti cara dan ketentuan pembayaran Total Harga yang akan dilakukan Pembeli sesuai dengan
                                                            Perjanjian ini.</div>
                                                        <div class="list-item"><span class="list-item-number">4.</span> <strong>Masa Garansi</strong>
                                                            berarti
                                                            masa berlakunya garansi atas Produk yang dberikan Penjual kepada Pembeli.</div>
                                                        <div class="list-item"><span class="list-item-number">5.</span> <strong>Para Pihak</strong> adalah
                                                            Penjual dan
                                                            Pembeli
                                                            secara bersama-sama, dan masing-masing disebut Pihak.</div>
                                                        <div class="list-item"><span class="list-item-number">6.</span> <strong>Perjanjian</strong> adalah
                                                            perjanjian ini yang
                                                            terdiri dari Bagian I dan Bagian II serta lampiran-lampirannya yang merupakan
                                                            satu kesatuan yang tidak terpisahkan.</div>
                                                        <div class="list-item"><span class="list-item-number">7.</span> <strong>Produk</strong> adalah
                                                            barang
                                                            yang diperjual
                                                            belikan oleh Penjual kepada Pembeli menurut Perjanjian ini.</div>
                                                        <div class="list-item"><span class="list-item-number">8.</span> <strong>Tempat Penyerahan</strong>
                                                            berarti tempat yang disepakati Para Pihak sebagai tempat penyerahan Produk dari Penjual kepada
                                                            Pembeli.</div>
                                                        <div class="list-item"><span class="list-item-number">9.</span> <strong>Total Harga Gross</strong>
                                                            berarti total harga
                                                            Produk yang belum termasuk pajak (PPN).</div>
                                                        <div class="list-item"><span class="list-item-number">10.</span> <strong>Total Harga</strong>
                                                            berarti
                                                            Total Harga
                                                            Gross ditambah pajak (PPN), wajib dibayar oleh Pembeli kepada Penjual.</div>
                                                        <div class="list-item"><span class="list-item-number">11.</span> <strong>Waktu Penyerahan</strong>
                                                            berarti jangka
                                                            waktu yang disepakati oleh Para Pihak sebagai waktu penyerahan Produk dari Penjual
                                                            kepada Pembeli.</div>
                                                        <div class="list-item">
                                                            <span class="list-item-number">12.</span> <strong>Lampiran </strong> berarti lampiran-lampiran
                                                            Perjanjian berupa gambar Produk, PO, dan dokumen lain yang wajib ada dan terlampir dalam
                                                            Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 2 - Ruang Lingkup</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">1. Penjual dengan ini sepakat untuk
                                                            menjual Produk kepada Pembeli sebagaimana Pembeli sepakat membeli Produk dari
                                                            Penjual.</div>
                                                        <div class="list-item">
                                                            2. Rincian spesifikasi teknis dan gambar Produk tercantum dalam Lampiran 1 Perjanjian.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 3 - Penyerahan Produk</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Para Pihak sepakat bahwa Penjual akan melakukan penyerahan Produk di Tempat Penyerahan sesuai
                                                            dengan Waktu
                                                            Penyerahan.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Sehubungan dengan Waktu Penyerahan, Pembeli setuju bahwa keterlambatan pembayaran uang muka
                                                            sesuai Ketentuan
                                                            Pembayaran dan/atau adanya keterlambatan kedatangan Head Truck ke pabrik Penjual sesuai jadwal
                                                            yang telah disepakati
                                                            Para Pihak (apabila ada), maka dapat mengakibatkan penyesuaian Waktu Penyerahan.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Atas Produk yang diserahkan, Pembeli wajib menandatangani BAST di Tempat Penyerahan. Pembeli
                                                            menyadari sepenuhnya
                                                            bahwa BAST merupakan dokumen yang membuktikan bahwa Pembeli telah memeriksa kondisi Produk
                                                            dengan teliti dan Produk
                                                            telah diterima dalam keadaan baik dan lengkap sehingga Pembeli sepakat melepaskan haknya untuk
                                                            menuntut Penjual atas
                                                            segala kekurangan, kerusakan atau cacat – cacat terlihat atau tersembunyi atas Produk, kecuali
                                                            masuk dalam lingkup
                                                            garansi Produk sebagaimana diatur dalam Pasal 5 Perjanjian.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Tanpa mengurangi ketentuan lainnya dalam Perjanjian ini, kepemilikan dan hak atas Produk
                                                            beralih dari Penjual kepada
                                                            Pembeli setelah Produk diserahkan Penjual kepada Pembeli dan pembayaran penuh Total Harga telah
                                                            dilakukan Pembeli dan
                                                            telah diterima Penjual.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 4 - Pembayaran</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Atas Produk yang dijual belikan sesuai Perjanjian ini, Pembeli wajib membayar kepada Penjual
                                                            sebesar Total Harga
                                                            dengan cara pembayaran sesuai Ketentuan Pembayaran.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Kecuali ditentukan lain dalam Bagian I Perjanjian ini dan Tanpa mengurangi ketentuan lainnya
                                                            dalam Perjanjian ini,
                                                            dalam setiap tahap, Pembeli wajib melakukan pembayaran dalam waktu paling lambat 14 (empat
                                                            belas) hari kalender dari
                                                            diterimanya dokumen penagihan (invoice) dari Penjual.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Para Pihak sepakat dan tunduk pada ketentuan pajak apapun yang dapat diterapkan dan
                                                            berhubungan dengan pemenuhan
                                                            Perjanjian ini sesuai dengan peraturan dan perundang – undangan yang berlaku di Negara Republik
                                                            Indonesia.
                                                        </div>
                                                    </div>
                                                </td>
                                                <td width="33%" style="padding-right: 3px">
                                                    <div class="section-title">Pasal 5 - Garansi</div>
                                                    <div class="list-content">
                                                        <div class="list-item">
                                                            1. Penjual menjamin kepada Pembeli bahwa Produk yang diserahkan bebas dari cacat rancangan,
                                                            material dan fabrikasi
                                                            selama Masa Garansi yang dihitung sejak tanggal BAST.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Lingkup garansi yang diberikan sebagaimana dimaksud dalam Pasal 5 ayat 1 diatas adalah sesuai
                                                            dengan ketentuan yang
                                                            diatur dalam Certificate of Warranty sebagaimana terlampir pada Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 6 <br>
                                                        Pilihan Hukum dan Penyelesaian Sengketa
                                                    </div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Perjanjian ini tunduk pada dan ditafsirkan menurut hukum yang berlaku di negara Republik
                                                            Indonesia.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Setiap sengketa atau kesalahpahaman yang timbul akibat pelaksanaan Perjanjian ini, Para Pihak
                                                            sepakat untuk
                                                            menyelesaikannya secara musyawarah-mufakat.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Jika setelah 30 (tiga puluh) hari kalender, sengketa atau kesalahpahaman tersebut tidak dapat
                                                            diselesaikan secara
                                                            musyawarah-mufakat, Para Pihak setuju untuk menyelesaikannya berdasarkan hukum yang berlaku di
                                                            Republik Indonesia di
                                                            Pengadilan Negeri Jakarta Timur.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 7 - Jangka Waktu Perjanjian</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Perjanjian ini berlaku efektif bagi Para Pihak sejak tanggal sebagaimana
                                                            tertera pada awal Bagian I Perjanjian ini
                                                            dan hanya akan berakhir pada saat seluruh hak dan kewajiban masing-masing Pihak berdasarkan
                                                            Perjanjian ini telah
                                                            terpenuhi.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Pembeli tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                                            kecuali apabila salah satu
                                                            Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Pembeli membatalkan Perjanjian ini
                                                            secara sepihak tanpa
                                                            putusan pailit dari Pengadilan yang berwenang, maka Pembeli akan dikenakan denda yaitu tidak
                                                            dapat dikembalikannya uang
                                                            muka dan/atau pembayaran yang telah dibayarkan oleh Pembeli kepada Penjual sebelumnya atau
                                                            membayar seluruh kerugian
                                                            Penjual akibat pembatalan.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Penjual tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                                            kecuali apabila salah satu
                                                            Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Penjual membatalkan Perjanjian ini
                                                            secara sepihak tanpa
                                                            putusan pailit dari Pengadilan yang berwenang, maka uang muka yang telah dibayarkan oleh Pembeli
                                                            kepada Penjual akan
                                                            dikembalikan ke pihak Pembeli.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Untuk tujuan pengakhiran Perjanjian ini, Para Pihak sepakat untuk mengesampingkan ketentuan
                                                            Pasal 1266 Kitab
                                                            Undang–Undang Hukum Perdata Indonesia, sepanjang menyangkut ketentuan bahwa suatu persetujuan
                                                            dari pengadilan diwajibkan
                                                            untuk efektifnya pengakhiran Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 8 - Force Majeure</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Setiap Pihak dapat dibebaskan atau melakukan penundaan dalam melakukan kewajibannya
                                                            sebagaimana diatur Perjanjian
                                                            ini, baik sebagian atau keseluruhan, jika kegagalan atau keterlambatan pelaksanaan Perjanjian
                                                            ini disebabkan oleh
                                                            keadaan Force Majeure.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Force Majeure sebagaimana dimaksud Pasal ini adalah situasi diluar kemampuan atau kontrol
                                                            setiap Pihak seperti
                                                            pandemi, endemic, bencana alam, banjir, badai, keadaan yang dinyatakan pemerintah sebagai
                                                            bencana alam, kerusuhan,
                                                            kebakaran, demonstrasi buruh, sabotase, perang, epidemi dan kepatuhan atas pelaksanaan
                                                            undang-undang.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Pihak yang mengalami Force Majeure harus seketika memberikan pemberitahuan lisan setelah
                                                            Force Majeure terjadi dengan
                                                            kewajiban untuk memberitahukan secara tertulis kepada Pihak lainnya mengenai terjadinya Force
                                                            Majeure paling lambat 7
                                                            (tujuh) hari kalender sejak terjadinya Force Majeure dengan memberikan penjelasan dan perkiraan
                                                            kapan ketentuan –
                                                            ketentuan dalam Perjanjian ini dapat dilaksanakan lagi. Keterlambatan atau gagal untuk
                                                            memberitahukan terjadinya Force
                                                            Majeure, dapat menyebabkan kejadian tersebut dianggap bukan Force Majeure oleh Pihak lainnya.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Semua dan tiap masalah yang timbul dari terjadinya Force Majeure harus diselesaikan oleh Para
                                                            Pihak secara musyawarah
                                                            mencapai mufakat.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 9 - Jaminan Pembeli</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Pembeli adalah perserorangan dan/atau badan hukum yang didirikan secara patut dan berdiri
                                                            berdasarkan Hukum Negara
                                                            Republik Indonesia dan memiliki segala kekuatan hukum dan kewenangan yang disyaratkan untuk
                                                            menandatangani Perjanjian
                                                            ini dan untuk menjalankan syarat, ketentuan dan pengaturan dalam Perjanjian ini.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Perjanjian ini memberikan kewajiban yang sah, berlaku dan mengikat bagi Pembeli.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Pembeli menyatakan bahwa masuknya Pembeli sebagai Pihak pada Perjanjian ini tidak dan tidak
                                                            akan bertentangan dengan
                                                            perjanjian, kesepakatan apapun dimana Pembeli adalah pihak dalam perjanjian tersebut.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Penandatanganan dari dan pelaksanaan kewajibannya berdasarkan Perjanjian ini oleh
                                                            masing-masing Pihak tidak akan
                                                            melanggar Hukum, peraturan, perintah, putusan atau perjanjian atau kewajiban apapun yang mungkin
                                                            akan mengikat.
                                                        </div>
                                                    </div>
                                                </td>
                                                <td width="33%">
                                                    <div class="section-title">Pasal 10 - Lain-lain</div>
                                                    <div class="list-content">
                                                        <div class="list-item-large">
                                                            1. Pembeli dengan ini menyatakan dan mengakui bahwa Pembeli berutang kepada Penjual sejumlah
                                                            Total Harga hingga Pembeli
                                                            menyelesaikan pembayaran Total Harga kepada Penjual. Pembeli sepakat bahwa utang berdasarkan
                                                            Perjanjian ini dari waktu
                                                            ke waktu akan terbukti dari: <br>
                                                            a. Tagihan/invoice yang diterbitkan Penjual;<br>
                                                            b. Pembukuan, catatan dan administrasi yang dipegang dan dipelihara oleh Penjual, termasuk namun
                                                            tidak terbatas pada
                                                            pembukuan dan catatan hasil rekonsiliasi oleh Para Pihak;
                                                        </div>
                                                        <div class="list-item-large">
                                                            2. Perjanjian ini merupakan keseluruhan perjanjian dan pengertian dari Para Pihak serta
                                                            menggantikan
                                                            segala pengertian
                                                            atau kesepakatan baik tertulis maupun tidak yang dibuat Para Pihak sebelumnya mengenai pokok
                                                            kesepakatan yang terkandung
                                                            dalam Perjanjian ini, oleh karena itu apabila terjadi perbedaan ketentuan diantaranya maka
                                                            ketentuan
                                                            dalam Perjanjian
                                                            ini yang berlaku.
                                                        </div>
                                                        <div class="list-item-large">
                                                            3. Perjanjian ini hanya dapat diubah dengan amandemen dan/atau perjanjian tambahan (addendum)
                                                            yang
                                                            dibuat tertulis oleh
                                                            Para Pihak dan akan menjadi bagian yang tidak terpisahkan dari Perjanjian ini.
                                                        </div>
                                                        <div class="list-item-large">
                                                            4. Pembeli wajib melakukan penerimaan (pengambilan) Produk dan menandatangani BAST di Tempat
                                                            Penyerahan pada Waktu
                                                            Penyerahan. Apabila setelah melewati 7 (tujuh) hari kalender dari Waktu Penyerahan dan/atau
                                                            BAST,
                                                            Pembeli tidak
                                                            melakukan penerimaan dan/atau bermaksud menitipkan Produk di lokasi Penjual atau lokasi yang
                                                            ditunjuk Penjual, maka
                                                            Pembeli wajib menandatangani Berita Acara Penitipan Barang (“BAPB”) (yang formatnya sebagaimana
                                                            ditentukan oleh
                                                            Penjual), dengan ketentuan sebagai berikut: <br>
                                                            a. Penjual tidak bertanggung jawab atas kejadian apapun yang menimpa Produk yang dititipkan;<br>
                                                            b. Pembeli membebaskan Penjual dari segala ganti rugi dan/atau tanggung jawab atas Produk yang
                                                            dititipkan oleh Pembeli
                                                            kepada Penjual; dan <br>
                                                            c. Penjual berhak mengalihkan penitipan Produk setelah berakhirnya jangka waktu penitipan Produk
                                                            kepada pihak ketiga
                                                            yang disediakan oleh Penjual dan/atau Pembeli dengan beban kewajiban sepenuhnya ditanggung oleh
                                                            Pembeli. <br>
                                                        </div>
                                                        <div class="list-item-large">
                                                            5. Tidak ada Pihak yang dapat mengalihkan hak atau kewajibannya kecuali dengan persetujuan
                                                            tertulis
                                                            terlebih dahulu dari
                                                            Pihak lainnya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            6. Semua pemberitahuan sehubungan dengan Perjanjian ini akan dianggap telah diberikan
                                                            sebagaimana
                                                            mestinya atau dibuat
                                                            oleh salah satu Pihak kepada Pihak lainnya dalam hal pemberitahuan tersebut dibuat secara
                                                            tertulis
                                                            dan disampaikan
                                                            kepada alamat sebagaimana diatur pada No. 3 Bagian I Perjanjian ini atau alamat lain sebagaimana
                                                            diberitahukan oleh
                                                            salah satu Pihak kepada Pihak lainya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            7. Semua rencana, gambar dan dokumen yang dikirimkan pada tiap Pihak, dalam kerangka Perjanjian
                                                            ini,
                                                            masih kepunyaan
                                                            pemiliknya yang mempertahankan semua hak kekayaan intelektual yang terkandung didalamnya. Oleh
                                                            karena itu tidak dapat
                                                            dikirim, baik langsung atau tidak langsung, kepada pihak ketiga, tanpa persetujuan sebelumnya
                                                            dari
                                                            Pihak lainnya.
                                                            Pembeli tidak akan menggunakan gambar atau dokumen teknis terkait untuk tujuan selain untuk
                                                            pengoperasian Produk. Para
                                                            Pihak harus bertanggung jawab atas pengaplikasian klausul ini oleh para personilnya ketika
                                                            melaksanakan fungsi mereka
                                                            dalam perusahaan.
                                                        </div>
                                                        <div class="list-item-large">
                                                            8. Setiap kegagalan, penundaan atau kelalaian oleh setiap Pihak untuk melaksanakan pada setiap
                                                            saat
                                                            ketentuan dalam
                                                            Perjanjian ini atau setiap pengesampingan yang diberikan oleh Pihak tersebut kepada Pihak
                                                            lainnya
                                                            tidak akan ditafsirkan
                                                            dan tidak akan dianggap sebagai suatu pelepasan atas hak-hak dari Pihak tersebut berdasarkan
                                                            Perjanjian ini atau dengan
                                                            cara apapun mempengaruhi keabsahan atas seluruh atau sebagian dari Perjanjian ini. Setiap
                                                            pelepasan
                                                            atas setiap hak dari
                                                            Pihak manapun berdasarkan Perjanjian ini hanya akan menjadi efektif apabila dibuat tertulis dan
                                                            ditandatangani oleh
                                                            Pihak yang melepaskan dan pelepasan atas hak tertentu dalam hal tertentu bukan merupakan atau
                                                            tidak
                                                            dianggap sebagai
                                                            pelepasan terhadap hak lainnya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            9. Apabila satu atau lebih ketentuan dari Perjanjian ini atau pengaturan yang mengacu dalam
                                                            Perjanjian ini dinyatakan
                                                            tidak sah, melanggar hukum atau tidak dapat dilaksanakan dalam hal apapun berdasarkan hukum atau
                                                            keputusan yang berlaku,
                                                            maka keabsahan, legalitas dan pelaksanaan atas ketentuan-ketentuan yang lainnya yang termasuk
                                                            atau
                                                            mengacu dalam
                                                            Perjanjian ini tidak akan terpengaruh atau dikurangi dalam hal apapun, dengan syarat bahwa
                                                            ketentuan
                                                            tersebut harus
                                                            diganti dengan ketentuan yang disepakati bersama, yang merupakan ketentuan yang sah dan dapat
                                                            dilaksanakan dan memenuhi
                                                            kebijakan pemerintah yang berlaku yang mendekati maksud dari Para Pihak yang mendasari ketentuan
                                                            yang tidak sah,
                                                            melanggar hukum atau tidak dapat dilaksanakan tersebut.
                                                        </div>
                                                        <div class="list-item-large">
                                                            10. Perjanjian ini dapat ditandatangani oleh masing-masing Pihak dalam salinan yang terpisah,
                                                            dimana
                                                            setiap salinan yang
                                                            ditandatangani dan disampaikan dianggap sebagai dokumen asli, dan seluruh salinan tersebut
                                                            secara
                                                            bersama-sama dianggap
                                                            sebagai satu kesatuan yang memiliki kekuatan hukum yang sama.
                                                        </div>
                                                        <div class="list-item-large">
                                                            11. Apabila terdapat pertentangan antara isi Bagian II dengan Bagian I Perjanjian ini, maka
                                                            Bagian I
                                                            Perjanjian ini yang
                                                            berlaku.
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>

                            ';

                            if ($totalUnit >= 1) {
                                $html .= '
                                    <div class="page-break"></div>

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>BAGIAN III</h1>
                                            <h1>WAKTU PENYERAHAN PRODUK</h1>
                                        </div>

                                        <table class="table-product">
                                            <thead>
                                                <tr>
                                                    <th>Produk</th>
                                                    <th>Qty</th>
                                                    <th>Waktu Penyerahan</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                ';

                                foreach ($groupingProduct as $productName => $productGroup) {
                                    $html .= '<tr>
                                                <td rowspan="' . count($productGroup) . '" style="text-transform: uppercase">' . htmlspecialchars($productName) . '</td>';

                                    foreach ($productGroup as $index => $product) {
                                        if ($index > 0) {
                                            $html .= '<tr>'; // Start new row for additional items in the group
                                        }
                                        $html .= '<td>' . htmlspecialchars($product->quantity) . '</td>
                                                <td style="text-transform: uppercase">' . \Carbon\Carbon::parse($product->estimate_delivery)->format('d F Y') . '</td>
                                                </tr>';
                                    }
                                }

                                $html .= '
                                            </tbody>
                                        </table>
                                    </div>
                                ';
                            }
                            $html .= "
                                </body>
                            ";
                            $filename = str_replace("/","_",$new_pjb_number) . ".pdf";
                            $folder_path = app()->basePath("public/uploads/purchase_agreement/pjb_customer");
                            if (!is_dir($folder_path)) {
                                mkdir($folder_path, 0777, true);
                            }
                            $path = $folder_path."/".$filename;
                            $responseUrl = "uploads/purchase_agreement/pjb_customer/".$filename;
                            $type_value = "pjb";
                        } else {
                            $sign_1_bod = $requestData['sign_1_bod'];
                            $sign2_bod = $requestData['sign_2_bod'];
                            $sign_customer = $requestData['sign_customer'] ? $requestData['sign_customer'] : "";
                            $position_customer = $requestData['position_customer'] ? $requestData['position_customer'] : "";
                            $sign_legal_employee_id = $requestData['sign_legal']['employee_id'];
                            $sign_legal_name = $requestData['sign_legal']['employee_name'];
                            $sign_finance_employee_id = $requestData['sign_finance']['employee_id'];
                            $sign_finance_name = $requestData['sign_finance']['employee_name'];
                            $sign_sales_employee_id = $requestData['sign_sales']['employee_id'];
                            $sign_sales_name = $requestData['sign_sales']['employee_name'];
                            $sign_mkt_head_employee_id = $requestData['sign_mkt_head']['employee_id'];
                            $sign_mkt_head_name = $requestData['sign_mkt_head']['employee_name'];
                            $sign_mkt_div_head_employee_id = $requestData['sign_mkt_div_head']['employee_id'];
                            $sign_mkt_div_head_name = $requestData['sign_mkt_div_head']['employee_name'];

                            $sign_legal_img = Employee::where("id", $sign_legal_employee_id)->first();
                            $sign_legal_url = $sign_legal_img->signature ? config("envconfig.api1") . "/" . $sign_legal_img->signature : "";

                            $sign_finance_img = Employee::where("id", $sign_finance_employee_id)->first();
                            $sign_finance_url = $sign_finance_img->signature ? config("envconfig.api1") . "/" . $sign_finance_img->signature : "";

                            $sign_sales_img = Employee::where("id", $sign_sales_employee_id)->first();
                            $sign_sales_url = $sign_sales_img->signature ? config("envconfig.api1") . "/" . $sign_sales_img->signature : "";

                            $sign_mkt_head_img = Employee::where("id",$sign_mkt_head_employee_id)->first();
                            $sign_mkt_head_url = $sign_mkt_head_img->signature ? config("envconfig.api1") . "/". $sign_mkt_head_img->signature : "";

                            $sign_mkt_div_head_img = Employee::where("id",$sign_mkt_div_head_employee_id)->first();
                            $sign_mkt_div_head_url = $sign_mkt_div_head_img->signature ? config("envconfig.api1") . "/". $sign_mkt_div_head_img->signature : "";

                            $totalUnit = AddendumProduct::where("addendum_id", $trxData->id)->sum("quantity");

                            $addmProd = AddendumProduct::with("quoteProduct")->where("addendum_id", $trxData->id)->get();
                            $groupingProduct = $addmProd->groupBy("quoteProduct.product_name");

                            $type_payment = $trxData->type_payment === "OTHER" ? $trxData->type_payment_detail : $trxData->type_payment;
                            $stringTerms = "";
                            $lines_payment_terms = preg_split('/-\s/', str_replace("\\n","",$trxData->view_payment_terms), -1, PREG_SPLIT_NO_EMPTY);
                            foreach ($lines_payment_terms as $line) {
                                $stringTerms .= '<li style="text-align: justify; font-size: 8px">' . $line . '</li>';
                            }

                            $lines_warranty = preg_split('/-\s/', str_replace("\\n","",$trxData->warranty), -1, PREG_SPLIT_NO_EMPTY);
                            $stringWarranty = "";
                            foreach ($lines_warranty as $line) {
                                $stringWarranty .= '<li style="text-align: justify; font-size: 8px">' . $line . '</li>';
                            }

                            if ($totalUnit > 1) {
                                $grouping = DB::table('crm-db.trx_addendum_products')
                                    ->select('estimate_delivery', DB::raw('SUM(quantity) as total_quantity'))
                                    ->where('addendum_id', $trxData->id)
                                    ->groupBy('estimate_delivery')
                                    ->orderBy('estimate_delivery')
                                    ->get();
                                $groupingString = $grouping->map(function ($item) {
                                    return "{$item->total_quantity} Unit " . $this->convertDateIntoIndonesianFormat($item->estimate_delivery) . "";
                                })->implode(' , ');
                            } else {
                                $groupingString = $trxData->addendumProduct->first()->estimate_delivery;
                            }
                            $employee = Employee::with("organizationAssignments.position")->where('id', $trxData->purchaseAgreement->quote->employee_id)->first();
                            $date = new \DateTime($trxData->created_at);
                            $currentDate = new \DateTime();
                            $html = '
                                <head>
                                    <meta charset="UTF-8">
                                    <meta name="viewport" content="width=device-width, initial-scale=1.0">
                                    <title>Sales Agreement Form</title>
                                    <style>
                                        * {
                                            margin: 0;
                                            padding: 0;
                                            box-sizing: border-box;
                                            font-family: Arial, sans-serif;
                                            font-size: 10px;
                                        }

                                        .page-break {
                                            page-break-before: always;
                                        }

                                        .container {
                                            max-width: 1000px;
                                            margin: 20px auto;
                                            padding: 20px;
                                        }

                                        .header-table {
                                            width: 100%;
                                        }

                                        .header-table td {
                                            border: none;
                                        }

                                        .img-style {
                                            width: 150px;
                                        }

                                        .logo span {
                                            color: #ff0000;
                                        }

                                        .logo-subtitle {
                                            font-size: 0.8em;
                                            color: #666;
                                            margin-top: -5px;
                                        }

                                        .confidential {
                                            color: #ff0000;
                                            font-weight: bold;
                                            text-align: right;
                                        }

                                        .version-title {
                                            text-align: right;
                                        }

                                        .title {
                                            text-align: center;
                                            margin-bottom: 30px;
                                        }

                                        .title h1 {
                                            font-size: 1.2em;
                                            margin-bottom: 5px;
                                            font-weight: bold;
                                        }

                                        .form-table {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border-spacing: 0;
                                        }

                                        .form-table td {
                                            padding: 8px;
                                            vertical-align: top;
                                            border: 1px solid black;
                                            border-collapse: collapse;
                                        }

                                        .nested-table {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border: 1px solid #000;
                                        }

                                        .nested-table td {
                                            padding: 8px;
                                            border: 1px solid #000;
                                        }

                                        .nested-table .section-header {
                                            background-color: #fff;
                                            font-weight: normal;
                                        }

                                        .nested-table .label-column {
                                            width: 150px;
                                        }

                                        .nested-table .colon-column {
                                            width: 30px;
                                        }

                                        .address-cell {
                                            white-space: pre-line;
                                        }

                                        .review-label {
                                            width: 120px;
                                            font-weight: bold;
                                        }

                                        .review-separator {
                                            width: 40px;
                                            text-align: center;
                                        }

                                        .legal-section {
                                            margin-top: 18px;
                                        }

                                        .table-legal {
                                            width: 100%;
                                        }

                                        .legal-note th {
                                            border: 1px solid black;
                                            text-align: left;
                                            vertical-align: top;
                                            padding: 4px;
                                            height: 50px;
                                        }

                                        .table-detail {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-detail th,
                                        td {
                                            border-left: 1px solid black;
                                            border-right: 1px solid black;
                                            border-bottom: 1px solid black;
                                            padding: 5px;
                                            text-align: left;
                                        }

                                        .table-detail th {
                                            text-align: center;
                                            vertical-align: middle;
                                            font-weight: bold;
                                        }

                                        .nested-list {
                                            margin: 0;
                                            padding-left: 20px;
                                            list-style: none;
                                        }

                                        .nested-list li {
                                            margin-bottom: 15px;
                                            /* Adjust spacing as needed */
                                        }

                                        .table-sign {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-sign td {
                                            border-top: 1px solid black;
                                            padding: 8px;
                                            vertical-align: top;
                                        }

                                        .table-sign th {
                                            border: 1px solid black;
                                            padding: 8px;
                                            vertical-align: top;
                                        }

                                        .sign-content {
                                            height: 80px;
                                        }

                                        .content-description {
                                            margin-top: 12px;
                                            margin-bottom: 10px;
                                        }

                                        .review-sign-section {
                                            margin-top: 22px;
                                        }

                                        .review-sign-table {
                                            width: 100%;
                                        }

                                        .review-sign-table td {
                                            text-align: center;
                                            border: none;
                                        }

                                        .sign-content {
                                            width: 100%;
                                            border-collapse: collapse;
                                            border-spacing: 0 20px;
                                        }

                                        .empty-sign {
                                            width: 60px;
                                            height: 60px;
                                        }

                                        .header {
                                            font-weight: bold;
                                            text-align: center;
                                            letter-spacing: 2px;
                                            width: 50%;
                                        }

                                        .signature {
                                            text-align: center;
                                            min-height: 190px;
                                        }

                                        .signature-line {
                                            width: 100%;
                                            max-width: 200px;
                                            height: 1px;
                                            background-color: black;
                                            margin: 0 auto 8px;
                                        }

                                        .name {
                                            font-size: 14px;
                                            font-weight: 500;
                                        }

                                        .department {
                                            font-weight: bold;
                                            text-align: center;
                                            letter-spacing: 2px;
                                        }

                                        .container-sign {
                                            margin-top: 4rem;
                                        }

                                        .date-and-place {
                                            text-transform: uppercase;
                                        }

                                        .content-rule {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .content-rule td {
                                            border: none;
                                            vertical-align: top;
                                        }

                                        .content-rule td p,
                                        .content-rule td div,
                                        .content-rule td strong {
                                            font-size: 7px;
                                        }

                                        .title {
                                            text-align: center;
                                            margin-bottom: 30px;
                                        }

                                        .title h1 {
                                            font-size: 1.2em;
                                            margin-bottom: 5px;
                                            font-weight: bold;
                                        }
                                        .section-title {
                                            font-weight: bold;
                                            text-align: center;
                                            margin-bottom: 10px;
                                        }
                                        .list-item {
                                            line-height: 1.5;
                                            /* Adjust line spacing here */
                                            margin-bottom: 5px;
                                        }

                                        .list-item-large {
                                            line-height: 1.5;
                                            /* Adjust line spacing here */
                                            margin-bottom: 7px;
                                        }

                                        .list-item-number {
                                            font-weight: bold;
                                            font-size: 7px;
                                        }

                                        .table-product {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }

                                        .table-product th,
                                        .table-product td {
                                            border: 1px solid black;
                                            padding: 8px;
                                            text-align: center;
                                        }

                                        .table-product th {
                                            background-color: #f2f2f2;
                                        }

                                        .multi-sign {
                                            margin: auto;
                                            width: 50%;
                                            border-collapse: collapse;
                                        }

                                        .table-legal-detail {
                                            width: 100%;
                                            border-collapse: collapse;
                                        }
                                        .table-legal-detail td {
                                            border: none;
                                        }
                                    </style>
                                </head>

                                <body>
                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>FORM</h1>
                                            <h1>LEGAL REVIEW</h1>
                                            <h1>PT TRIATRA SINERGI PRATAMA</h1>
                                        </div>

                                        <table class="form-table">
                                            <tr>
                                                <td class="review-label">TANGGAL DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">'.$this->convertDateIntoIndonesianFormat($date->format('d F Y')).'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">PIC DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td>'. $trxData->purchaseAgreement->quote->employee->full_name .'</td>
                                                <td class="review-label">DEPT</td>
                                                <td class="review-separator">:</td>
                                                <td>'.$employee->organizationAssignments[0]->position->sname.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NAMA PIHAK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">'.$trxData->customer->company_name.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">PERJANJIAN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">Perjanjian Jual Beli</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NOMOR DOKUMEN</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">'.$trxData->agreement_number.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">NAMA PRODUK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">'.$trxData->addendumProduct[0]->quoteProduct->product_name.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">STATUS PRODUK</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4">PRODUKSI</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">TANGGAL DELIVERY</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">'.$this->convertWeeksToWorkdays($trxData->leadtime_production).' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> ('.$groupingString.')</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">INCOTERMS</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">'.$trxData->addendumProduct[0]->incoterm.'</td>
                                            </tr>
                                            <tr>
                                                <td class="review-label">TERM OF PAYMENT</td>
                                                <td class="review-separator">:</td>
                                                <td colspan="4" style="text-transform: uppercase">'.$trxData->term_of_payment.'</td>
                                            </tr>
                                        </table>

                                        <div class="legal-section">
                                            <table class="form-table">
                                                <tr class="legal-note">
                                                    <th colspan="3">CATATAN LEGAL</th>
                                                </tr>
                                            </table>
                                            <table class="table-detail">
                                                <tr>
                                                    <th style="width: 10%;">NO.</th>
                                                    <th style="width: 30%;">DESKRIPSI</th>
                                                    <th style="width: 40%;">CATATAN LEGAL</th>
                                                    <th style="width: 20%;">WAJIB DIVALIDASI OLEH</th>
                                                </tr>
                                                <tr>
                                                    <td style="text-align: center;">1</td>
                                                    <td style="text-transform: uppercase">
                                                        <table class="table-legal-detail">
                                                            <tr>
                                                                <td><strong>A. DENDA</strong></td>
                                                            </tr>
                                                            <tr>
                                                                <td>'. $trxData->penalty .'</td>
                                                            </tr>
                                                            <tr>
                                                                <td><strong>B. VOUCHER</strong></td>
                                                            </tr>
                                                            <tr>
                                                                <td>'. $trxData->voucher .'</td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td style="vertical-align: top;text-transform: uppercase">
                                                        <table class="table-legal-detail">
                                                            <tr>
                                                                <td rowspan="2" style="vertical-align: top;">'. $trxData->note .'</td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td style="vertical-align: top;">SLS - MKT - FIN - LGL</td>
                                                </tr>
                                            </table>
                                        </div>

                                        <div class="review-sign-section">
                                            <table class="review-sign-table">
                                                <tr>
                                                    <td>
                                                        <div class="date-and-place">
                                                            <p>JAKARTA, '.$currentDate->format('d M y').'</p>
                                                            <p>
                                                                <b>MENGETAHUI DAN MENYETUJUI</b>
                                                            </p>
                                                        </div>
                                                        <div class="container-sign">
                                                            <table class="sign-content">
                                                                <tr>
                                                                    <td class="header">LEGAL</td>
                                                                    <td class="header">FIN</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="signature">
                                                                        '. ( $sign_legal_url ? '<img src="'.$sign_legal_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>') .'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_legal_name.'</div>
                                                                    </td>
                                                                    <td class="signature">
                                                                        '. ( $sign_finance_url ? '<img src="'.$sign_finance_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_finance_name.'</div>
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="department">SLS</td>
                                                                    <td class="department">MKT</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="signature">
                                                                        '.  ( $sign_sales_url ? '<img src="'.$sign_sales_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'.$sign_sales_name.'</div>
                                                                    </td>
                                                                    <td class="signature">
                                                                        <table class="multi-sign">
                                                                            <tr>
                                                                                <td>
                                                                                    '.  ( $sign_mkt_head_url ? '<img src="'.$sign_mkt_head_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                                </td>
                                                                                <td>
                                                                                    '.  ( $sign_mkt_div_head_url ? '<img src="'.$sign_mkt_div_head_url.'" alt="sign image" width="55" height="55"/>' : '<div class="empty-sign"></div>' ).'
                                                                                </td>
                                                                            </tr>
                                                                        </table>
                                                                        <div class="signature-line"></div>
                                                                        <div class="name">'. $sign_mkt_head_name .' & '.$sign_mkt_div_head_name.'</div>
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>
                                        </div>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>AMANDEMEN '. $this->integerToRoman($trxData->queue) .'</h1>
                                            <h1>BAGIAN I</h1>
                                        </div>

                                        <table class="form-table">
                                            <tr>
                                                <td>1</td>
                                                <td>Nomor Perjanjian</td>
                                                <td>: ' . $trxData->agreement_number . '</td>
                                            </tr>
                                            <tr>
                                                <td>2</td>
                                                <td>Hari, Tanggal</td>
                                                <td style="text-transform: uppercase">: ' . $this->convertDateToIndonesianFormat($date->format('l, d F Y')) . '</td>
                                            </tr>
                                            <tr>
                                                <td>3</td>
                                                <td>Para Pihak</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td rowspan="3">a.</td>
                                                            <td colspan="3" class="section-header">Penjual</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->seller_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Alamat</td>
                                                            <td class="colon-column">:</td>
                                                            <td class="address-cell">' . $trxData->seller_address . ', ' . $trxData->district . ', ' . $trxData->seller_city . ', ' . $trxData->seller_province . ', ' . $trxData->seller_postal_code . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td rowspan="3">b.</td>
                                                            <td colspan="3" class="section-header">Pembeli</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->customer->company_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-column">Alamat</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $trxData->customer->address . ', ' . $trxData->customer->district . ', ' . $trxData->customer->city . ', ' . $trxData->customer->province . ', ' . $trxData->customer->postal_code . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>4</td>
                                                <td>Produk</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column">a.</td>
                                                            <td class="label-column">Nama</td>
                                                            <td class="colon-column">:</td>
                                                            <td style="text-transform: uppercase">' . $trxData->addendumProduct[0]->quoteProduct->product_name . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Spesifikasi</td>
                                                            <td class="colon-column">:</td>
                                                            <td style="text-transform: uppercase">'.$trxData->spesification.'</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">Jumlah (Unit/<strike>Set</strike>)*</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $totalUnit . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>5</td>
                                                <td>Waktu Penyerahan</td>
                                                <td style="text-transform: uppercase">:'.$this->convertWeeksToWorkdays($trxData->leadtime_production).' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> ('.$groupingString.')</td>
                                            </tr>
                                            <tr>
                                                <td>6</td>
                                                <td>Tempat Penyerahan</td>
                                                <td style="text-transform: uppercase">: ' . $trxData->addendumProduct[0]->incoterm . ', ' . $trxData->addendumProduct[0]->location_delivery . '</td>
                                            </tr>
                                            <tr>
                                                <td>7</td>
                                                <td>Harga (Rp)</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column">a.</td>
                                                            <td class="label-column">Harga per (Unit/<strike>Set</strike>)*</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->addendumProduct[0]->quoteProduct->sales_price) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Total Harga Gross</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->purchaseAgreement->quote->total_sales_price) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">PPN 11 <span>&#37;</span></td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->purchaseAgreement->quote->total_tax) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">d.</td>
                                                            <td class="label-column">Total Harga</td>
                                                            <td class="colon-column">:</td>
                                                            <td>' . $this->formatRupiah($trxData->purchaseAgreement->quote->total_extended_amount) . '</td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>8</td>
                                                <td>Ketentuan Pembayaran</td>
                                                <td>
                                                    <table class="nested-table">
                                                        <tr>
                                                            <td class="colon-column" colspan="2"><b>Ketentuan Pembayaran</b></td>
                                                            <td class="label-column" colspan="2"><b>Keterangan</b></td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">b.</td>
                                                            <td class="label-column">Metode Pembayaran</td>
                                                            <td colspan="2">' . $type_payment . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">c.</td>
                                                            <td class="label-column">Uang Muka</td>
                                                            <td colspan="2">' . $this->formatRupiah($trxData->down_payment) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td class="colon-column">d.</td>
                                                            <td class="label-column">Pelunasan Pembayaran</td>
                                                            <td colspan="2">' . $this->formatRupiah($trxData->total_payment) . '</td>
                                                        </tr>
                                                        <tr>
                                                            <td colspan="4">
                                                                <p style="font-size: 8px; margin-bottom:0;">Ketentuan</p>
                                                                <ul style="padding-left: 9px">
                                                                    '.$stringTerms.'
                                                                <ul>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>9</td>
                                                <td>Masa Garansi</td>
                                                <td>
                                                    <ul style="padding-left: 9px; text-transform: uppercase; list-style-position: outside; text-align: justify;">
                                                        '.$stringWarranty.'
                                                    </ul>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <p class="content-description">
                                            Demikianlah Perjanjian ini dibuat dan ditandatargani Oleh Para Pihak dalam 2 (dua) rekap asli, yang
                                            masing-masing
                                            dibubuhi materai cukup
                                            dan mempunyai kekuatan hukum yang sama untuk dilaksanakan dengan itikad baik dan sesuai dengan
                                            perundang-undangan yang
                                            berlaku.
                                        </p>

                                        <table class="table-sign">
                                            <tr class="sign-title">
                                                <td colspan="2">
                                                    Penjual, <br>
                                                    <span style="font-weight: bold">' . $trxData->seller_name . '</span>
                                                </td>
                                                <td colspan="2">
                                                    Pembeli, <br>
                                                    <span style="font-weight: bold">' . $trxData->customer->company_name . '</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="sign-content" style="border-right: none; border-left: 1px solid black"></td>
                                                <td class="sign-content" style="border-left: none; border-right: 1px solid black"></td>
                                                <td class="sign-content" style="border: none;"></td>
                                                <td class="sign-content" style="border-left: none; border-right: 1px solid black"></td>
                                            </tr>
                                            <tr>
                                                <td>' . $sign_1_bod . '</td>
                                                <td>' . $sign2_bod . '</td>
                                                <td style="text-align: left" colspan="2">' . $sign_customer . '</td>
                                            </tr>
                                            <tr>
                                                <th style="text-align: left">DIREKTUR</th>
                                                <th style="text-align: left">DIREKTUR</th>
                                                <th style="text-align: left" colspan="2">' . $position_customer . '</th>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="page-break"></div> <!-- Force a new page -->

                                    <div class="container">
                                        <div class="title" style="margin-bottom: 12px;">
                                            <h1>BAGIAN II</h1>
                                            <h1>KETENTUAN UMUM PERJANJIAN JUAL BELI</h1>
                                        </div>

                                        <table class="content-rule">
                                            <tr>
                                                <td width="33%" style="padding-right: 3px">
                                                    <div class="section-title">Pasal 1 - Definisi</div>
                                                    <p style="line-height: 1.5; margin-bottom: 4px;">Kecuali jika konteks ditetapkan lain dalam Perjanjian
                                                        ini, istilah-istilah
                                                        yang diawali dengan huruf
                                                        besar yang
                                                        didefinisikan untuk Perjanjian ini akan memiliki arti dan penafsiran sebagai berikut:</p>

                                                    <div class="list-content" style="margin-bottom: 18px;">
                                                        <div class="list-item"><span class="list-item-number">1.</span> <strong>BAST</strong> berarti suatu
                                                            berita acara serah
                                                            terima atau penyerahan Produk dari Penjual kepada Pembeli dan ditandatangani
                                                            oleh orang yang berwenang dari masing-masing Pihak.</div>
                                                        <div class="list-item"><span class="list-item-number">2.</span> <strong>Head Truck</strong> berarti
                                                            head
                                                            truck yang secara sah dimiliki oleh Pembeli dan akan disediakan kepada Penjual dalam rangka
                                                            pemasangan Produk (assembly) pada head truck tersebut.</div>
                                                        <div class="list-item"><span class="list-item-number">3.</span> <strong>Ketentuan
                                                                Pembayaran</strong>
                                                            berarti cara dan ketentuan pembayaran Total Harga yang akan dilakukan Pembeli sesuai dengan
                                                            Perjanjian ini.</div>
                                                        <div class="list-item"><span class="list-item-number">4.</span> <strong>Masa Garansi</strong>
                                                            berarti
                                                            masa berlakunya garansi atas Produk yang dberikan Penjual kepada Pembeli.</div>
                                                        <div class="list-item"><span class="list-item-number">5.</span> <strong>Para Pihak</strong> adalah
                                                            Penjual dan
                                                            Pembeli
                                                            secara bersama-sama, dan masing-masing disebut Pihak.</div>
                                                        <div class="list-item"><span class="list-item-number">6.</span> <strong>Perjanjian</strong> adalah
                                                            perjanjian ini yang
                                                            terdiri dari Bagian I dan Bagian II serta lampiran-lampirannya yang merupakan
                                                            satu kesatuan yang tidak terpisahkan.</div>
                                                        <div class="list-item"><span class="list-item-number">7.</span> <strong>Produk</strong> adalah
                                                            barang
                                                            yang diperjual
                                                            belikan oleh Penjual kepada Pembeli menurut Perjanjian ini.</div>
                                                        <div class="list-item"><span class="list-item-number">8.</span> <strong>Tempat Penyerahan</strong>
                                                            berarti tempat yang disepakati Para Pihak sebagai tempat penyerahan Produk dari Penjual kepada
                                                            Pembeli.</div>
                                                        <div class="list-item"><span class="list-item-number">9.</span> <strong>Total Harga Gross</strong>
                                                            berarti total harga
                                                            Produk yang belum termasuk pajak (PPN).</div>
                                                        <div class="list-item"><span class="list-item-number">10.</span> <strong>Total Harga</strong>
                                                            berarti
                                                            Total Harga
                                                            Gross ditambah pajak (PPN), wajib dibayar oleh Pembeli kepada Penjual.</div>
                                                        <div class="list-item"><span class="list-item-number">11.</span> <strong>Waktu Penyerahan</strong>
                                                            berarti jangka
                                                            waktu yang disepakati oleh Para Pihak sebagai waktu penyerahan Produk dari Penjual
                                                            kepada Pembeli.</div>
                                                        <div class="list-item">
                                                            <span class="list-item-number">12.</span> <strong>Lampiran </strong> berarti lampiran-lampiran
                                                            Perjanjian berupa gambar Produk, PO, dan dokumen lain yang wajib ada dan terlampir dalam
                                                            Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 2 - Ruang Lingkup</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">1. Penjual dengan ini sepakat untuk
                                                            menjual Produk kepada Pembeli sebagaimana Pembeli sepakat membeli Produk dari
                                                            Penjual.</div>
                                                        <div class="list-item">
                                                            2. Rincian spesifikasi teknis dan gambar Produk tercantum dalam Lampiran 1 Perjanjian.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 3 - Penyerahan Produk</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Para Pihak sepakat bahwa Penjual akan melakukan penyerahan Produk di Tempat Penyerahan sesuai
                                                            dengan Waktu
                                                            Penyerahan.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Sehubungan dengan Waktu Penyerahan, Pembeli setuju bahwa keterlambatan pembayaran uang muka
                                                            sesuai Ketentuan
                                                            Pembayaran dan/atau adanya keterlambatan kedatangan Head Truck ke pabrik Penjual sesuai jadwal
                                                            yang telah disepakati
                                                            Para Pihak (apabila ada), maka dapat mengakibatkan penyesuaian Waktu Penyerahan.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Atas Produk yang diserahkan, Pembeli wajib menandatangani BAST di Tempat Penyerahan. Pembeli
                                                            menyadari sepenuhnya
                                                            bahwa BAST merupakan dokumen yang membuktikan bahwa Pembeli telah memeriksa kondisi Produk
                                                            dengan teliti dan Produk
                                                            telah diterima dalam keadaan baik dan lengkap sehingga Pembeli sepakat melepaskan haknya untuk
                                                            menuntut Penjual atas
                                                            segala kekurangan, kerusakan atau cacat – cacat terlihat atau tersembunyi atas Produk, kecuali
                                                            masuk dalam lingkup
                                                            garansi Produk sebagaimana diatur dalam Pasal 5 Perjanjian.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Tanpa mengurangi ketentuan lainnya dalam Perjanjian ini, kepemilikan dan hak atas Produk
                                                            beralih dari Penjual kepada
                                                            Pembeli setelah Produk diserahkan Penjual kepada Pembeli dan pembayaran penuh Total Harga telah
                                                            dilakukan Pembeli dan
                                                            telah diterima Penjual.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 4 - Pembayaran</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Atas Produk yang dijual belikan sesuai Perjanjian ini, Pembeli wajib membayar kepada Penjual
                                                            sebesar Total Harga
                                                            dengan cara pembayaran sesuai Ketentuan Pembayaran.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Kecuali ditentukan lain dalam Bagian I Perjanjian ini dan Tanpa mengurangi ketentuan lainnya
                                                            dalam Perjanjian ini,
                                                            dalam setiap tahap, Pembeli wajib melakukan pembayaran dalam waktu paling lambat 14 (empat
                                                            belas) hari kalender dari
                                                            diterimanya dokumen penagihan (invoice) dari Penjual.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Para Pihak sepakat dan tunduk pada ketentuan pajak apapun yang dapat diterapkan dan
                                                            berhubungan dengan pemenuhan
                                                            Perjanjian ini sesuai dengan peraturan dan perundang – undangan yang berlaku di Negara Republik
                                                            Indonesia.
                                                        </div>
                                                    </div>
                                                </td>
                                                <td width="33%" style="padding-right: 3px">
                                                    <div class="section-title">Pasal 5 - Garansi</div>
                                                    <div class="list-content">
                                                        <div class="list-item">
                                                            1. Penjual menjamin kepada Pembeli bahwa Produk yang diserahkan bebas dari cacat rancangan,
                                                            material dan fabrikasi
                                                            selama Masa Garansi yang dihitung sejak tanggal BAST.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Lingkup garansi yang diberikan sebagaimana dimaksud dalam Pasal 5 ayat 1 diatas adalah sesuai
                                                            dengan ketentuan yang
                                                            diatur dalam Certificate of Warranty sebagaimana terlampir pada Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 6 <br>
                                                        Pilihan Hukum dan Penyelesaian Sengketa
                                                    </div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Perjanjian ini tunduk pada dan ditafsirkan menurut hukum yang berlaku di negara Republik
                                                            Indonesia.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Setiap sengketa atau kesalahpahaman yang timbul akibat pelaksanaan Perjanjian ini, Para Pihak
                                                            sepakat untuk
                                                            menyelesaikannya secara musyawarah-mufakat.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Jika setelah 30 (tiga puluh) hari kalender, sengketa atau kesalahpahaman tersebut tidak dapat
                                                            diselesaikan secara
                                                            musyawarah-mufakat, Para Pihak setuju untuk menyelesaikannya berdasarkan hukum yang berlaku di
                                                            Republik Indonesia di
                                                            Pengadilan Negeri Jakarta Timur.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 7 - Jangka Waktu Perjanjian</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Perjanjian ini berlaku efektif bagi Para Pihak sejak tanggal sebagaimana
                                                            tertera pada awal Bagian I Perjanjian ini
                                                            dan hanya akan berakhir pada saat seluruh hak dan kewajiban masing-masing Pihak berdasarkan
                                                            Perjanjian ini telah
                                                            terpenuhi.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Pembeli tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                                            kecuali apabila salah satu
                                                            Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Pembeli membatalkan Perjanjian ini
                                                            secara sepihak tanpa
                                                            putusan pailit dari Pengadilan yang berwenang, maka Pembeli akan dikenakan denda yaitu tidak
                                                            dapat dikembalikannya uang
                                                            muka dan/atau pembayaran yang telah dibayarkan oleh Pembeli kepada Penjual sebelumnya atau
                                                            membayar seluruh kerugian
                                                            Penjual akibat pembatalan.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Penjual tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                                            kecuali apabila salah satu
                                                            Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Penjual membatalkan Perjanjian ini
                                                            secara sepihak tanpa
                                                            putusan pailit dari Pengadilan yang berwenang, maka uang muka yang telah dibayarkan oleh Pembeli
                                                            kepada Penjual akan
                                                            dikembalikan ke pihak Pembeli.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Untuk tujuan pengakhiran Perjanjian ini, Para Pihak sepakat untuk mengesampingkan ketentuan
                                                            Pasal 1266 Kitab
                                                            Undang–Undang Hukum Perdata Indonesia, sepanjang menyangkut ketentuan bahwa suatu persetujuan
                                                            dari pengadilan diwajibkan
                                                            untuk efektifnya pengakhiran Perjanjian ini.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 8 - Force Majeure</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Setiap Pihak dapat dibebaskan atau melakukan penundaan dalam melakukan kewajibannya
                                                            sebagaimana diatur Perjanjian
                                                            ini, baik sebagian atau keseluruhan, jika kegagalan atau keterlambatan pelaksanaan Perjanjian
                                                            ini disebabkan oleh
                                                            keadaan Force Majeure.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Force Majeure sebagaimana dimaksud Pasal ini adalah situasi diluar kemampuan atau kontrol
                                                            setiap Pihak seperti
                                                            pandemi, endemic, bencana alam, banjir, badai, keadaan yang dinyatakan pemerintah sebagai
                                                            bencana alam, kerusuhan,
                                                            kebakaran, demonstrasi buruh, sabotase, perang, epidemi dan kepatuhan atas pelaksanaan
                                                            undang-undang.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Pihak yang mengalami Force Majeure harus seketika memberikan pemberitahuan lisan setelah
                                                            Force Majeure terjadi dengan
                                                            kewajiban untuk memberitahukan secara tertulis kepada Pihak lainnya mengenai terjadinya Force
                                                            Majeure paling lambat 7
                                                            (tujuh) hari kalender sejak terjadinya Force Majeure dengan memberikan penjelasan dan perkiraan
                                                            kapan ketentuan –
                                                            ketentuan dalam Perjanjian ini dapat dilaksanakan lagi. Keterlambatan atau gagal untuk
                                                            memberitahukan terjadinya Force
                                                            Majeure, dapat menyebabkan kejadian tersebut dianggap bukan Force Majeure oleh Pihak lainnya.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Semua dan tiap masalah yang timbul dari terjadinya Force Majeure harus diselesaikan oleh Para
                                                            Pihak secara musyawarah
                                                            mencapai mufakat.
                                                        </div>
                                                    </div>

                                                    <div class="section-title">Pasal 9 - Jaminan Pembeli</div>
                                                    <div class="list-content" style="margin-bottom: 12px;">
                                                        <div class="list-item">
                                                            1. Pembeli adalah perserorangan dan/atau badan hukum yang didirikan secara patut dan berdiri
                                                            berdasarkan Hukum Negara
                                                            Republik Indonesia dan memiliki segala kekuatan hukum dan kewenangan yang disyaratkan untuk
                                                            menandatangani Perjanjian
                                                            ini dan untuk menjalankan syarat, ketentuan dan pengaturan dalam Perjanjian ini.
                                                        </div>
                                                        <div class="list-item">
                                                            2. Perjanjian ini memberikan kewajiban yang sah, berlaku dan mengikat bagi Pembeli.
                                                        </div>
                                                        <div class="list-item">
                                                            3. Pembeli menyatakan bahwa masuknya Pembeli sebagai Pihak pada Perjanjian ini tidak dan tidak
                                                            akan bertentangan dengan
                                                            perjanjian, kesepakatan apapun dimana Pembeli adalah pihak dalam perjanjian tersebut.
                                                        </div>
                                                        <div class="list-item">
                                                            4. Penandatanganan dari dan pelaksanaan kewajibannya berdasarkan Perjanjian ini oleh
                                                            masing-masing Pihak tidak akan
                                                            melanggar Hukum, peraturan, perintah, putusan atau perjanjian atau kewajiban apapun yang mungkin
                                                            akan mengikat.
                                                        </div>
                                                    </div>
                                                </td>
                                                <td width="33%">
                                                    <div class="section-title">Pasal 10 - Lain-lain</div>
                                                    <div class="list-content">
                                                        <div class="list-item-large">
                                                            1. Pembeli dengan ini menyatakan dan mengakui bahwa Pembeli berutang kepada Penjual sejumlah
                                                            Total Harga hingga Pembeli
                                                            menyelesaikan pembayaran Total Harga kepada Penjual. Pembeli sepakat bahwa utang berdasarkan
                                                            Perjanjian ini dari waktu
                                                            ke waktu akan terbukti dari: <br>
                                                            a. Tagihan/invoice yang diterbitkan Penjual;<br>
                                                            b. Pembukuan, catatan dan administrasi yang dipegang dan dipelihara oleh Penjual, termasuk namun
                                                            tidak terbatas pada
                                                            pembukuan dan catatan hasil rekonsiliasi oleh Para Pihak;
                                                        </div>
                                                        <div class="list-item-large">
                                                            2. Perjanjian ini merupakan keseluruhan perjanjian dan pengertian dari Para Pihak serta
                                                            menggantikan
                                                            segala pengertian
                                                            atau kesepakatan baik tertulis maupun tidak yang dibuat Para Pihak sebelumnya mengenai pokok
                                                            kesepakatan yang terkandung
                                                            dalam Perjanjian ini, oleh karena itu apabila terjadi perbedaan ketentuan diantaranya maka
                                                            ketentuan
                                                            dalam Perjanjian
                                                            ini yang berlaku.
                                                        </div>
                                                        <div class="list-item-large">
                                                            3. Perjanjian ini hanya dapat diubah dengan amandemen dan/atau perjanjian tambahan (addendum)
                                                            yang
                                                            dibuat tertulis oleh
                                                            Para Pihak dan akan menjadi bagian yang tidak terpisahkan dari Perjanjian ini.
                                                        </div>
                                                        <div class="list-item-large">
                                                            4. Pembeli wajib melakukan penerimaan (pengambilan) Produk dan menandatangani BAST di Tempat
                                                            Penyerahan pada Waktu
                                                            Penyerahan. Apabila setelah melewati 7 (tujuh) hari kalender dari Waktu Penyerahan dan/atau
                                                            BAST,
                                                            Pembeli tidak
                                                            melakukan penerimaan dan/atau bermaksud menitipkan Produk di lokasi Penjual atau lokasi yang
                                                            ditunjuk Penjual, maka
                                                            Pembeli wajib menandatangani Berita Acara Penitipan Barang (“BAPB”) (yang formatnya sebagaimana
                                                            ditentukan oleh
                                                            Penjual), dengan ketentuan sebagai berikut: <br>
                                                            a. Penjual tidak bertanggung jawab atas kejadian apapun yang menimpa Produk yang dititipkan;<br>
                                                            b. Pembeli membebaskan Penjual dari segala ganti rugi dan/atau tanggung jawab atas Produk yang
                                                            dititipkan oleh Pembeli
                                                            kepada Penjual; dan <br>
                                                            c. Penjual berhak mengalihkan penitipan Produk setelah berakhirnya jangka waktu penitipan Produk
                                                            kepada pihak ketiga
                                                            yang disediakan oleh Penjual dan/atau Pembeli dengan beban kewajiban sepenuhnya ditanggung oleh
                                                            Pembeli. <br>
                                                        </div>
                                                        <div class="list-item-large">
                                                            5. Tidak ada Pihak yang dapat mengalihkan hak atau kewajibannya kecuali dengan persetujuan
                                                            tertulis
                                                            terlebih dahulu dari
                                                            Pihak lainnya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            6. Semua pemberitahuan sehubungan dengan Perjanjian ini akan dianggap telah diberikan
                                                            sebagaimana
                                                            mestinya atau dibuat
                                                            oleh salah satu Pihak kepada Pihak lainnya dalam hal pemberitahuan tersebut dibuat secara
                                                            tertulis
                                                            dan disampaikan
                                                            kepada alamat sebagaimana diatur pada No. 3 Bagian I Perjanjian ini atau alamat lain sebagaimana
                                                            diberitahukan oleh
                                                            salah satu Pihak kepada Pihak lainya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            7. Semua rencana, gambar dan dokumen yang dikirimkan pada tiap Pihak, dalam kerangka Perjanjian
                                                            ini,
                                                            masih kepunyaan
                                                            pemiliknya yang mempertahankan semua hak kekayaan intelektual yang terkandung didalamnya. Oleh
                                                            karena itu tidak dapat
                                                            dikirim, baik langsung atau tidak langsung, kepada pihak ketiga, tanpa persetujuan sebelumnya
                                                            dari
                                                            Pihak lainnya.
                                                            Pembeli tidak akan menggunakan gambar atau dokumen teknis terkait untuk tujuan selain untuk
                                                            pengoperasian Produk. Para
                                                            Pihak harus bertanggung jawab atas pengaplikasian klausul ini oleh para personilnya ketika
                                                            melaksanakan fungsi mereka
                                                            dalam perusahaan.
                                                        </div>
                                                        <div class="list-item-large">
                                                            8. Setiap kegagalan, penundaan atau kelalaian oleh setiap Pihak untuk melaksanakan pada setiap
                                                            saat
                                                            ketentuan dalam
                                                            Perjanjian ini atau setiap pengesampingan yang diberikan oleh Pihak tersebut kepada Pihak
                                                            lainnya
                                                            tidak akan ditafsirkan
                                                            dan tidak akan dianggap sebagai suatu pelepasan atas hak-hak dari Pihak tersebut berdasarkan
                                                            Perjanjian ini atau dengan
                                                            cara apapun mempengaruhi keabsahan atas seluruh atau sebagian dari Perjanjian ini. Setiap
                                                            pelepasan
                                                            atas setiap hak dari
                                                            Pihak manapun berdasarkan Perjanjian ini hanya akan menjadi efektif apabila dibuat tertulis dan
                                                            ditandatangani oleh
                                                            Pihak yang melepaskan dan pelepasan atas hak tertentu dalam hal tertentu bukan merupakan atau
                                                            tidak
                                                            dianggap sebagai
                                                            pelepasan terhadap hak lainnya.
                                                        </div>
                                                        <div class="list-item-large">
                                                            9. Apabila satu atau lebih ketentuan dari Perjanjian ini atau pengaturan yang mengacu dalam
                                                            Perjanjian ini dinyatakan
                                                            tidak sah, melanggar hukum atau tidak dapat dilaksanakan dalam hal apapun berdasarkan hukum atau
                                                            keputusan yang berlaku,
                                                            maka keabsahan, legalitas dan pelaksanaan atas ketentuan-ketentuan yang lainnya yang termasuk
                                                            atau
                                                            mengacu dalam
                                                            Perjanjian ini tidak akan terpengaruh atau dikurangi dalam hal apapun, dengan syarat bahwa
                                                            ketentuan
                                                            tersebut harus
                                                            diganti dengan ketentuan yang disepakati bersama, yang merupakan ketentuan yang sah dan dapat
                                                            dilaksanakan dan memenuhi
                                                            kebijakan pemerintah yang berlaku yang mendekati maksud dari Para Pihak yang mendasari ketentuan
                                                            yang tidak sah,
                                                            melanggar hukum atau tidak dapat dilaksanakan tersebut.
                                                        </div>
                                                        <div class="list-item-large">
                                                            10. Perjanjian ini dapat ditandatangani oleh masing-masing Pihak dalam salinan yang terpisah,
                                                            dimana
                                                            setiap salinan yang
                                                            ditandatangani dan disampaikan dianggap sebagai dokumen asli, dan seluruh salinan tersebut
                                                            secara
                                                            bersama-sama dianggap
                                                            sebagai satu kesatuan yang memiliki kekuatan hukum yang sama.
                                                        </div>
                                                        <div class="list-item-large">
                                                            11. Apabila terdapat pertentangan antara isi Bagian II dengan Bagian I Perjanjian ini, maka
                                                            Bagian I
                                                            Perjanjian ini yang
                                                            berlaku.
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                            ';

                            if ($totalUnit >= 1) {
                                $html .= '
                                    <div class="page-break"></div>

                                    <div class="container">
                                        <table class="header-table">
                                            <tr>
                                                <td>
                                                    <img alt="logo triatra" class="img-style" src="'.$logo_sysconf->value.'"/>
                                                </td>
                                                <td>
                                                    <div class="confidential">CONFIDENTIAL</div>
                                                </td>
                                            </tr>
                                        </table>

                                        <div class="title">
                                            <h1>BAGIAN III</h1>
                                            <h1>WAKTU PENYERAHAN PRODUK</h1>
                                        </div>

                                        <table class="table-product">
                                            <thead>
                                                <tr>
                                                    <th>Produk</th>
                                                    <th>Qty</th>
                                                    <th>Waktu Penyerahan</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                ';

                                foreach ($groupingProduct as $productName => $productGroup) {
                                    $html .= '<tr>
                                                <td rowspan="' . count($productGroup) . '" style="text-transform: uppercase">' . htmlspecialchars($productName) . '</td>';

                                    foreach ($productGroup as $index => $product) {
                                        if ($index > 0) {
                                            $html .= '<tr>'; // Start new row for additional items in the group
                                        }
                                        $html .= '<td style="text-transform: uppercase">' . htmlspecialchars($product->quantity) . '</td>
                                                <td>' . \Carbon\Carbon::parse($product->estimate_delivery)->format('d F Y') . '</td>
                                                </tr>';
                                    }
                                }

                                $html .= '
                                            </tbody>
                                        </table>
                                    </div>
                                </body>
                                ';

                            }
                            $filename = str_replace("/","_",$trxData->agreement_number) . ".pdf";
                            $folder_path = app()->basePath("public/uploads/purchase_agreement/pjb_addendum");
                            if (!is_dir($folder_path)) {
                                mkdir($folder_path, 0777, true);
                            }
                            $path = $folder_path."/".$filename;
                            $responseUrl = "uploads/purchase_agreement/pjb_addendum/$filename";
                            $type_value = "addendum";
                        }

                        $options = new Options();
                        $options->set('isRemoteEnabled', true);

                        $domPdf = new Dompdf($options);

                        $domPdf->loadHtml($html);
                        $domPdf->setPaper("a4", 'portrait');
                        $domPdf->render();
                        $pdfOutput = $domPdf->output();

                        $domPdf->render();
                        $pdfOutput = $domPdf->output();

                        file_put_contents($path, $pdfOutput);

                        $filesize = filesize($path);

                        $existingResult->latest_status = $status;
                        $existingResult->save();
                        DB::commit();

                        
                        // Email approval BOD

                        if ($type === "approval-pjb") {
                            $number_pjb = $trxData->agreement_number;
                            $pjb_id = $trxData->id;
                            $trxdataID = $trxdata->id;
                            $transaction_type = "pjb_generated";

                            $recipients = explode(',', env('EMAIL_APPROVAL'));
                            
                            $bc_name = $trxData->quote->employee->full_name;

                            foreach ($recipients as $recipient) {
                                [$email, $name] = explode(':', $recipient);
                        
                        
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <strong><p>Dear Mr. ".$name.",</p></strong>
                                    <p>Please review and approve the PJB. Please ensure all data is accurate and correct.</p>
                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                        <img src='https://ui-avatars.com/api/?name=" . $bc_name . "&background=A0A2CE&color=fff'
                                            alt='" . $bc_name . "'
                                            style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                        <div>
                                            <strong style='display: block;'>" . $bc_name . "</strong>
                                            <span style='color: #888;'>Requester</span>
                                        </div>
                                    </div>
                        
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <p>Is sending you a request to approve this PJB</p>
                                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>" . $number_pjb . "</h3>
                                        <!-- Approval Button -->
                                        <div style='margin-top: 20px; align-item: center;'>
                                            <a href='" . env('API2') . "/purchase-agreement/attachment/preview/" . $trxdataID . "?type=" . $transaction_type . "' target='_blank'
                                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                Review
                                            </a>
                                        </div>
                                    </div>
                        
                                    <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                                    <p>Best regards,</p>
                                    <strong>
                                        <br>Sales Division<br>PT Triatra Sinergia Pratama
                                    </strong>
                                </div>
                            ";
                        
                            $currentDateTime = date('Y-m-d H:i:s');
                        
                            $newMail = new EmailQueue;
                            $newMail->recipient_email = $email;
                            $newMail->user_id_target = $trxData->approval->employee->user_id;
                            $newMail->subject = 'Request Approval ' . $number_pjb;
                            $newMail->email_type = 'dikantor';
                            $newMail->email_body_custom = $bodyMail;
                            $newMail->action_from = 'Request Approval PJB';
                            $newMail->status_send = false;
                            $newMail->created_by = $userId;
                            $newMail->created_at = $currentDateTime;
                            $newMail->updated_at = $currentDateTime;
                        
                            $newMail->save();  
                            }
                                
                        } else {

                            $number_pjb = $trxData->agreement_number;
                            $pjb_id = $trxData->id;
                            $trxdataID = $trxdata->id;
                            $transaction_type = "pjb_addendum";

                            $recipients = explode(',', env('EMAIL_APPROVAL'));

                            foreach ($recipients as $recipient) {
                                [$email, $name] = explode(':', $recipient);

                            $bc_name = $trxData->quote->employee->full_name;
                        
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <strong><p>Dear Mr. ".$name.",</p></strong>
                                    <p>Please review and approve the PJB Addendum. Please ensure all data is accurate and correct.</p>
                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                        <img src='https://ui-avatars.com/api/?name=" . $bc_name . "&background=A0A2CE&color=fff'
                                            alt='" . $bc_name . "'
                                            style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                        <div>
                                            <strong style='display: block;'>" . $bc_name . "</strong>
                                            <span style='color: #888;'>Requester</span>
                                        </div>
                                    </div>
                        
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <p>Is sending you a request to approve this PJB</p>
                                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>" . $number_pjb . "</h3>
                                        <!-- Approval Button -->
                                        <div style='margin-top: 20px; align-item: center;'>
                                            <a href='" . env('API2') . "/purchase-agreement/attachment/preview/" . $trxdataID . "?type=" . $transaction_type . "' target='_blank'
                                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                Review
                                            </a>
                                        </div>
                                    </div>
                        
                                    <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                                    <p>Best regards,</p>
                                    <strong>
                                        <br>Sales Division<br>PT Triatra Sinergia Pratama
                                    </strong>
                                </div>
                            ";
                        
                            // Tanggal dan waktu saat ini
                            $currentDateTime = date('Y-m-d H:i:s');
                        
                            // Simpan email ke queue
                            $newMail = new EmailQueue;
                            $newMail->recipient_email = $email;
                            $newMail->user_id_target = $trxData->approval->employee->user_id;
                            $newMail->subject = 'Request Approval ' . $number_pjb;
                            $newMail->email_type = 'dikantor';
                            $newMail->email_body_custom = $bodyMail;
                            $newMail->action_from = 'Request Approval PJB';
                            $newMail->status_send = false;
                            $newMail->created_by = $userId;
                            $newMail->created_at = $currentDateTime;
                            $newMail->updated_at = $currentDateTime;
                        
                            $newMail->save();
                            }
                        }
                        
                        return response()->json([
                            "message" => "approval successfully",
                            "pdf_link" => app("url")->to($responseUrl),
                            "file_size" => number_format($filesize / 1024, 2),
                            "type_value" => $type_value
                        ]);
                    }

                    if ($san['values'] != 'Done approve') {
                        $existingResult->approval_id = $san['values']->id;

                        $existingResult->latest_status = $status;
                        $existingResult->save();

                        $pjb_id = $trxData->id;
                        $transaction_type = $type === "approval-pjb" ? "pjb" : "addendum";

                        $number_pjb = $trxData->agreement_number;
                        $nameApproverData = Employee::where('user_id', $userId)->first();
                        $name_approver = $nameApproverData->full_name;
                        $bc_name = $type === "approval-pjb" ? $trxData->quote->employee->full_name : $trxData->purchaseAgreement->quote->employee->full_name;
                        $next_approver = Employee::find($trxData->approval->organization->employee->full_name);
                        $next_approver = $san['values']->employee->full_name;

                        if ($type == "approval-pjb") {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p>Dear " . $bc_name . ",</p>
                                    <p>The PJB has been approved by ". $name_approver ." </p>
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Approved.png?updatedAt=1732509011955' alt='Dikantor' width='50'>
                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                        <p> Has Been Approved - by <strong>".$name_approver."</strong></p>
                                        <p>Next Approver</p>
                                        <p><strong>".$next_approver."</strong></p>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB
                                        </a>
                                        </div>
                                    </div>
                                    <!-- Footer -->
                                    <p style='margin-top: 20px;'>The PJB will proceed to the next stage of the process. Thank you!</p>
                                    <p>Best regards,
                                        <strong>
                                        <br>Staging (".$trxData->latest_status.")<br>PT Triatra Sinergia Pratama
                                        </strong>
                                    </p>
                                </div>
                            ";
                        } else {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p>Dear " . $bc_name . ",</p>
                                    <p>The PJB Addendum has been approved by ". $name_approver ." </p>
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Approved.png?updatedAt=1732509011955' alt='Dikantor' width='50'>
                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                        <p> Has Been Approved - by <strong>".$name_approver."</strong></p>
                                        <p>Next Approver</p>
                                        <p><strong>".$next_approver."</strong></p>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB
                                        </a>
                                        </div>
                                    </div>
                                    <!-- Footer -->
                                    <p style='margin-top: 20px;'>The PJB will proceed to the next stage of the process. Thank you!</p>
                                    <p>Best regards,
                                        <strong>
                                        <br>Staging (".$trxData->latest_status.")<br>PT Triatra Sinergia Pratama
                                        </strong>
                                    </p>
                                </div>
                            ";
                        }

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $type === "approval-pjb" ? $trxData->quote->employee_id : $trxData->purchaseAgreement->quote->employee_id)->first();
                        // send mail
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = $type === "approval-pjb" ? 'Yeay! Your PJB ' . $trxData->agreement_number . ' has been Approved!' : 'Yeay! Your PJB Addendum ' . $trxData->agreement_number . ' has been Approved!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Approval PJB';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();

                        $existingResult->latest_status = $status;
                        $existingResult->save();
                    } else {
                        $pjb_id = $trxData->id;
                        $transaction_type = $type === "approval-pjb" ? "pjb" : "addendum";
                        $number_pjb = $trxData->agreement_number;
                        $nameApproverData = Employee::where('user_id', $userId)->first();
                        $name_approver = $nameApproverData->full_name;
                        $bc_name = $trxData->purchaseAgreement->quote->employee->full_name;
                        $next_approver = Employee::find($trxData->approval->organization->employee->full_name);
                        $next_approver = $san['values']->employee->full_name;

                        if ($type == "approval-pjb") {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p>Dear " . $bc_name . ",</p>
                                    <p>The PJB has been approved by ". $name_approver ." </p>
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Approved.png?updatedAt=1732509011955' alt='Dikantor' width='50'>
                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                        <p> Has Been Approved - by <strong>".$name_approver."</strong></p>
                                        <p>Next Approver</p>
                                        <p><strong>".$next_approver."</strong></p>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB
                                        </a>
                                        </div>
                                    </div>
                                    <!-- Footer -->
                                    <p style='margin-top: 20px;'>The PJB will proceed to the next stage of the process. Thank you!</p>
                                    <p>Best regards,
                                        <strong>
                                        <br>Staging (".$trxData->latest_status.")<br>PT Triatra Sinergia Pratama
                                        </strong>
                                    </p>
                                </div>
                            ";
                        } else {
                            $bodyMail = "
                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                    <p>Dear " . $bc_name . ",</p>
                                    <p>The PJB Addendum has been approved by ". $name_approver ." </p>
                                    <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Approved.png?updatedAt=1732509011955' alt='Dikantor' width='50'>
                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                        <p> Has Been Approved - by <strong>".$name_approver."</strong></p>
                                        <p>Next Approver</p>
                                        <p><strong>".$next_approver."</strong></p>
                                        <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/259' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB
                                        </a>
                                        </div>
                                    </div>
                                    <!-- Footer -->
                                    <p style='margin-top: 20px;'>The PJB will proceed to the next stage of the process. Thank you!</p>
                                    <p>Best regards,
                                        <strong>
                                        <br>Staging (".$trxData->latest_status.")<br>PT Triatra Sinergia Pratama
                                        </strong>
                                    </p>
                                </div>
                            ";
                        }

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $trxData->approval->employee_id)->first();
                        // send mail
                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $findEmployee->office_email;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = $type === "approval-pjb" ? 'Yeay! Your PJB ' . $trxData->agreement_number . ' has been Approved!' : 'Yeay! Your PJB Addendum ' . $trxData->agreement_number . ' has been Approved!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Approval PJB';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();

                    }
                } catch (\Exception $e) {
                    DB::rollBack();
                    dd($e->getMessage());
                    return response()->json(['status' => 500, 'values' => "Error when running approval process"]);
                }
            }
        }
        DB::commit();
        return response()->json(['status' => 200, 'values' => 'Success Approved!']);
    }

    public function RejectApproval(Request $request)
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

        $requestData = $request->all();
        $approvalIdList = $requestData['id'];
        $type = $requestData['type'];
        $statusNew = 'rejected';

        DB::beginTransaction();
        for ($s = 0; $s < count($approvalIdList); $s++) {
            $approvalId = $approvalIdList[$s];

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
                            case 1 :
                                $status = "Rejected by Sales Manager";
                                break;
                            case 2:
                                $status = "Rejected by Marketing Manager";
                                break;
                            case 3:
                                $status = "Rejected by Finance Manager";
                                break;
                            case 4:
                                $status = "Rejected by Legal";
                                break;
                        }
                    }

                    $reason = $requestData["reject_reason"];
                    if ($type == "approval-pjb") {
                        $existingResult = PurchaseAgreement::findOrFail($approvalData->trx_id);

                        $existingResult->latest_status = $status;
                        $existingResult->reject_reason = $reason;
                        $existingResult->save();

                        $pjb_id = $trxData->id;
                        $remark = $trxData->remark_delivery;
                        $staging = $trxData->latest_status;
                        $bc_name = $trxData->quote->employee->full_name;
                        $number_pjb = $trxData->agreement_number;
                        $nameApproverData = Employee::where('user_id', $userId)->first();
                        $name_reject = $nameApproverData->full_name;


                        $bodyMail = "
                            <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                <p>Dear ".$bc_name.",</p>
                                <p>The PJB has been rejected. Please review the remarks below for necessary revisions.</p>
                                <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                    <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Rejected.png?updatedAt=1732509012043' alt='Dikantor' width='50''>
                                    <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                       <p> Has Been Rejected - by <strong>".$name_reject."</strong></p>
                                    <p>Remark:</p>
                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        ".$reason."
                                    </div>
                                    <div style='margin-top: 20px; text-align: center;'>
                                        <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/request/".$pjb_id."' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB & Revision
                                        </a>
                                    </div>
                                </div>
                                <p style='margin-top: 20px;'>The PJB process cannot proceed until the issues are addressed. Thank you!</p>
                                <p>Best regards,<br><strong>". $staging ."<br>PT Triatra Sinergia Pratama</strong></p>
                            </div>
                        ";

                        $recepient = $trxData->quote->employee->office_email;

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $trxData->approval->employee_id)->first();

                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $recepient;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = 'Bad News! Your ' . $number_pjb . ' has been Rejected!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Rejected PJB';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();


                    } else {

                        $existingResult = Addendum::findOrFail($approvalData->trx_id);

                        $existingResult->latest_status = $status;
                        $existingResult->reject_reason = $reason;
                        $existingResult->save();

                        $remark = $trxData->remark_delivery;
                        $staging = $trxData->latest_status;
                        $bc_name = $trxData->purchaseAgreement->quote->employee->full_name;
                        $number_pjb = $trxData->agreement_number;
                        $nameApproverData = Employee::where('user_id', $userId)->first();
                        $name_reject = $nameApproverData->full_name;
                        $pjb_id = $trxData->id;

                        $bodyMail = "
                            <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                <p>Dear ".$bc_name.",</p>
                                <p>The PJB Addendum has been rejected. Please review the remarks below for necessary revisions.</p>
                                <div style='text-align: center; background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                    <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/PNG/Rejected.png?updatedAt=1732509012043' alt='cancel' width='50''>
                                    <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>". $number_pjb ."</h3>
                                    <p> Has Been Rejected - by <strong>".$name_reject."</strong></p>
                                    <p>Remarks</p>
                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                        ".$reason."
                                    </div>
                                    <div style='margin-top: 20px; text-align: center;'>
                                         <a href='" . env('URL_DESKTOP') . "/#/sales/business-consultant/pjb/request/".$pjb_id."' target='_blank'
                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                            View PJB & Revision
                                        </a>
                                    </div>
                                </div>
                                <p style='margin-top: 20px;'>The PJB Addendum process cannot proceed until the issues are addressed. Thank you!</p>
                                <p>Best regards,<br><strong>". $staging ."<br>PT Triatra Sinergia Pratama</strong></p>
                            </div>
                        ";

                        $recepient = $trxData->purchaseAgreement->quote->employee->office_email;

                        $currentDateTime = date('Y-m-d H:i:s');

                        $findEmployee = Employee::where('id', $trxData->approval->employee_id)->first();

                        $newMail = new EmailQueue;
                        $newMail->recipient_email = $recepient;
                        $newMail->user_id_target = $findEmployee->user_id;
                        $newMail->subject = 'Bad News! Your PJB Addendum ' . $number_pjb . ' has been Rejected!';
                        $newMail->email_type = 'dikantor';
                        $newMail->email_body_custom = $bodyMail;
                        $newMail->action_from = 'Rejected PJB (Addendum)';
                        $newMail->status_send = false;
                        $newMail->created_by = $userId;
                        $newMail->created_at = $currentDateTime;
                        $newMail->updated_at = $currentDateTime;

                        $newMail->save();
                    }

                } catch (\Exception $e) {
                    DB::rollBack();
                    dd($e->getMessage());
                    return response()->json(['status' => 500, 'values' => "Error when running approval process"]);
                }
            }
        }

        DB::commit();
        return response()->json(['status' => 200, 'values' => 'Rejected Successfully!']);
    }

    public function approvalMonitoring(Request $request)
    {
        $year = $request->year;
        $month = $request->month;
    
        $query = "
            SELECT COUNT(*) as total FROM trx_purchase_agreements WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month
        ";
    
        $whereOutstanding = $query . " AND (
            latest_status REGEXP '(^|[^a-zA-Z])progress([^a-zA-Z]|$)' 
            OR latest_status REGEXP '(^|[^a-zA-Z])rejected([^a-zA-Z]|$)' 
            OR latest_status REGEXP '(^|[^a-zA-Z])pending([^a-zA-Z]|$)'
        ) 
        AND latest_status NOT REGEXP 'approved by'
        AND latest_status NOT REGEXP 'fully approved'";
        

        $whereCompleted = $query . " AND (latest_status = 'Completed')";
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
    

    public function listApprovalMonitoring(Request $request)
    {
        $status = $request->status;
        $latest_status = $request->latest_status;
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
                $sort_by = 'trx_purchase_agreements.created_at';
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

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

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
                    trx_purchase_agreements.file_pjb_sign_customer,
                    trx_purchase_agreements.reject_reason,
                    trx_purchase_agreements.created_at,
                    employee_approvals.full_name AS pic,
                    employee_requestor.full_name AS request_by,
                    GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
                FROM
                    trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_purchase_agreement_products.quote_product_id = trx_quote_products.id
                LEFT JOIN `main-db`.trx_approvals ON trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
                LEFT JOIN `main-db`.ms_employees employee_approvals ON  `main-db`.trx_approvals.employee_id = employee_approvals.id
                LEFT JOIN `main-db`.ms_employees employee_requestor ON trx_quotes.employee_id = employee_requestor.id
            ";

            if ($status == 'outstanding') {
            
                if (!$latest_status) {
                    $specialWhere = "(trx_purchase_agreements.latest_status LIKE 'Rejected%' OR trx_purchase_agreements.latest_status LIKE 'Pending%' OR trx_purchase_agreements.latest_status LIKE 'In Progress%')";
                } else {
                    $specialWhere = "(trx_purchase_agreements.latest_status LIKE '$latest_status%')";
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
                        $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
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
                        $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
                    }
                    $dataQuery .= implode(" AND ", $conditions);
                }
            
                $dataQuery .= "
                    GROUP BY
                        trx_purchase_agreements.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_purchase_agreements.request_date,
                        trx_purchase_agreements.latest_status,
                        trx_purchase_agreements.pjb_type,
                        trx_purchase_agreements.file_pjb_sign_customer,
                        trx_purchase_agreements.reject_reason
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
           } else if ($status == 'active') {
                // Filter berdasarkan status tertentu
                $specialWhere = "(trx_purchase_agreements.latest_status = 'Completed' OR trx_purchase_agreements.latest_status = 'Fully Approved')";
                
                // Menyusun query COUNT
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
                        $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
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
                        $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
                    }
            
                    $dataQuery .= implode(" AND ", $conditions);
                }
            
                $dataQuery .= "
                    GROUP BY
                        trx_purchase_agreements.id,
                        trx_quotes.quote_number_id_crm,
                        trx_purchase_agreements.agreement_number,
                        trx_purchase_agreements.request_date,
                        trx_purchase_agreements.latest_status,
                        trx_purchase_agreements.pjb_type,
                        trx_purchase_agreements.file_pjb_sign_customer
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


    public function countAllApprovalMonitoring(Request $request) {
        $status = $request->status;
        $year = $request->year;
        $month = $request->month;

        $queryPurchaseAgreement = "
            SELECT COUNT(*) as total FROM trx_purchase_agreements WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month
        ";
        $queryAddendum = "
            SELECT COUNT(*) as total FROM trx_addendums WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month
        ";

        if ($status === "outstanding") {
            $countOtsPurchaseAgreement = $queryPurchaseAgreement. " AND (latest_status != 'Fully Approved' AND latest_status != 'Completed' AND latest_status != 'Waiting to upload' AND latest_status != 'In Progress') ";
            $countOtsAddendum = $queryAddendum." AND (latest_status != 'Fully Approved' AND latest_status != 'Completed' AND latest_status != 'Waiting to upload' AND latest_status != 'In Progress')";

            $countOtsPurchaseAgreementQuery = DB::connection('crm')->select($countOtsPurchaseAgreement)[0]->total;
            $countOtsAddendumQuery = DB::connection('crm')->select($countOtsAddendum)[0]->total;

            return response()->json([
                "data" => [
                    "totalPjb" => $countOtsPurchaseAgreementQuery,
                    "totalAddendum" => $countOtsAddendumQuery
                ]
            ]);
        } else {
            $countActivePurchaseAgreement = $queryPurchaseAgreement." AND (latest_status = 'Completed' OR latest_status = 'Fully Approved' OR latest_status = 'Waiting to upload')";
            $countActiveAddendum = $queryAddendum." AND (latest_status = 'Completed' OR latest_status = 'Fully Approved' OR latest_status = 'Waiting to upload')";

            $countActivePurchaseAgreementQuery = DB::connection('crm')->select($countActivePurchaseAgreement)[0]->total;
            $countActiveAddendumQuery = DB::connection('crm')->select($countActiveAddendum)[0]->total;

            return response()->json([
                "data" => [
                    "totalPjb" => $countActivePurchaseAgreementQuery,
                    "totalAddendum" => $countActiveAddendumQuery
                ]
            ]);
        }

    }

    public function listNeedApproval(Request $request)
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
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;
        $employee = Employee::where("user_id", $userId)->first();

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
        $get_emp = Employee::where("user_id", $userId)->first();
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'desc';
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
                $sort_by = 'trx_purchase_agreements.created_at';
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

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $position_name = $data_user["findOra"]->position->sname;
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
                                 trx_purchase_agreements.pjb_type) as total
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
                                 trx_purchase_agreements.approval_id,
                                 trx_purchase_agreements.created_at,
                                 GROUP_CONCAT(trx_quote_products.product_name SEPARATOR ', ') AS product_name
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

        $dataQuery .= "
            GROUP BY
                trx_purchase_agreements.id,
                trx_quotes.quote_number_id_crm,
                trx_purchase_agreements.agreement_number,
                trx_purchase_agreements.request_date,
                trx_purchase_agreements.latest_status,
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

    public function countListNeedApproval(Request $request) {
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
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;
        $employee = Employee::where("user_id", $userId)->first();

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
        $get_emp = Employee::where("user_id", $userId)->first();

        $countPurchaseAgreementQuery = "
            SELECT COUNT(DISTINCT  trx_purchase_agreements.id,
                                trx_quotes.quote_number_id_crm,
                                trx_purchase_agreements.agreement_number,
                                trx_purchase_agreements.request_date,
                                trx_purchase_agreements.latest_status,
                                trx_purchase_agreements.pjb_type) as total
            FROM trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
        ";

        $countQueryAddendum = "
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

        $position_name = $data_user["findOra"]->position->sname;
        if ($position_name === "LEGAL ASSOCIATE") {
            $specialWherePjb = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_purchase_agreements.latest_status = 'Pending approval by BOD')";
            $specialWhereAddendum = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_addendums.latest_status = 'Pending approval by BOD')";
        } else {
            $specialWherePjb = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
            $specialWhereAddendum = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
        }

        if ($specialWherePjb) {
            $countPurchaseAgreementQuery .= " WHERE ";
            $conditions = [];
            if ($specialWherePjb) {
                $conditions[] = $specialWherePjb;
            }

            $countPurchaseAgreementQuery .= implode(' AND ', $conditions);
        }

        if ($specialWhereAddendum) {
            $countQueryAddendum .= " WHERE ";
            $conditions = [];
            if ($specialWhereAddendum) {
                $conditions[] = $specialWhereAddendum;
            }

            $countQueryAddendum .= implode(' AND ', $conditions);
        }

        $countQueryAddendum .= ";";
        $countPurchaseAgreementQuery .= ";";
        $totalCountPjb = DB::connection('crm')->select($countPurchaseAgreementQuery)[0]->total;
        $totalCountAddendum = DB::connection('crm')->select($countQueryAddendum)[0]->total;

        return response()->json([
            "data" => [
                "totalPjb" => $totalCountPjb,
                "totalAddendum" => $totalCountAddendum,
            ],
            "message" => "Success"
        ], 200);


    }

    public function countApprovalOutstanding($employee_id,$position_name) {

        $countPurchaseAgreementQuery = "
            SELECT COUNT(DISTINCT  trx_purchase_agreements.id,
                                trx_quotes.quote_number_id_crm,
                                trx_purchase_agreements.agreement_number,
                                trx_purchase_agreements.request_date,
                                trx_purchase_agreements.latest_status,
                                trx_purchase_agreements.pjb_type) as total
            FROM trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
        ";

        $countQueryAddendum = "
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

        if ($position_name === "LEGAL ASSOCIATE") {
            $specialWherePjb = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $employee_id) OR trx_purchase_agreements.latest_status = 'Pending approval by BOD')";
            $specialWhereAddendum = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $employee_id) OR trx_addendums.latest_status = 'Pending approval by BOD')";
        } else {
            $specialWherePjb = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $employee_id)";
            $specialWhereAddendum = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $employee_id)";
        }

        if ($specialWherePjb) {
            $countPurchaseAgreementQuery .= " WHERE ";
            $conditions = [];
            if ($specialWherePjb) {
                $conditions[] = $specialWherePjb;
            }

            $countPurchaseAgreementQuery .= implode(' AND ', $conditions);
        }

        if ($specialWhereAddendum) {
            $countQueryAddendum .= " WHERE ";
            $conditions = [];
            if ($specialWhereAddendum) {
                $conditions[] = $specialWhereAddendum;
            }

            $countQueryAddendum .= implode(' AND ', $conditions);
        }

        $countQueryAddendum .= ";";
        $countPurchaseAgreementQuery .= ";";
        $totalCountPjb = DB::connection('crm')->select($countPurchaseAgreementQuery)[0]->total;
        $totalCountAddendum = DB::connection('crm')->select($countQueryAddendum)[0]->total;

        return [
            "totalPjb" => $totalCountPjb,
            "totalAddendum" => $totalCountAddendum,
        ];
    }

    public function approvalSummary(Request $request)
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

    public function getApproverList(Request $request, $id)
    {
        $purchaseAgreement = PurchaseAgreement::with("approval")->where("id", $id)->first();
        $approverList = DB::select(
            "
                SELECT DISTINCT
                    ms_employees.full_name,
                    ms_employees.id
                FROM trx_approvals JOIN `main-db`.ms_employees ON trx_approvals.employee_id = ms_employees.id
                WHERE trx_id = ".$id." AND flow_name = 'PJB' AND (processed = 'approved')
            "
        );

        $legalApproval = (object) [
            "full_name" => $purchaseAgreement->approval->employee->full_name,
            "id" => $purchaseAgreement->approval->employee->id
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
        $customer_sign = $purchaseAgreement->sign_customer_1;
        $customer_position = $purchaseAgreement->customer_position_1;
        $customer_sign .= $purchaseAgreement->sign_customer_2 ? " DAN ". $purchaseAgreement->sign_customer_2 : "";
        $customer_position .= $purchaseAgreement->customer_position_2 ? " DAN ". $purchaseAgreement->customer_position_2 : "";
        $data[] = [
            "sign_customer" => $customer_sign,
            "position_customer" => $customer_position
        ];
        return response()->json([
            "approver_list" => $data
        ]);
    }

    public function getTermsConditions()
    {
        $term_condition = SystemConfig::where("id", 85)->first();
        return response()->json([
            "data" => $term_condition
        ]);
    }

    public function generatePdf($id)
    {
        $logoPath = app()->basePath("public\uploads\purchase_agreement\pdf\logo.png");
        $logoBase64 = base64_encode(file_get_contents($logoPath));

        $trxData = PurchaseAgreement::with("quote.employee", "products.quoteProduct", "customer")->where('id', $id)->first();
        $totalUnit = PurchaseAgreementProduct::where("purchase_agreement_id", $trxData->id)->sum("quantity");
        $pjbProduct = PurchaseAgreementProduct::with("quoteProduct")->where("purchase_agreement_id", $trxData->id)->get();
        $groupingProduct = $pjbProduct->groupBy("quoteProduct.product_name");

        if ($totalUnit > 1) {
            $grouping = DB::table('crm-db.trx_purchase_agreement_products')
                ->select('estimate_delivery', DB::raw('SUM(quantity) as total_quantity'))
                ->where('purchase_agreement_id', $id)
                ->groupBy('estimate_delivery')
                ->orderBy('estimate_delivery')
                ->get();
            $groupingString = $grouping->map(function ($item) {
                return "{$item->total_quantity} Unit " . $this->convertDateIntoIndonesianFormat($item->estimate_delivery) . "";
            })->implode(' , ');
        } else {
            $groupingString = $trxData->products->first()->estimate_delivery;
        }
        $employee = Employee::with("organizationAssignments.position")->where('id', $trxData->quote->employee_id)->first();
        $date = new \DateTime($trxData->request_date);
        $currentDate = new \DateTime();
        $employee = Employee::findOrFail(4122);
        $sign_url = config("envconfig.api1") . "/" . $employee->signature;
        $html = '
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Sales Agreement Form</title>
                 <style>
                    * {
                        margin: 0;
                        padding: 0;
                        box-sizing: border-box;
                        font-family: Arial, sans-serif;
                        font-size: 10px;
                    }

                    .page-break {
                        page-break-before: always;
                    }

                    .container {
                        max-width: 1000px;
                        margin: 20px auto;
                        padding: 20px;
                    }

                    .header-table {
                        width: 100%;
                    }

                    .header-table td {
                        border: none;
                    }

                    .img-style {
                        width: 150px;
                    }

                    .logo span {
                        color: #ff0000;
                    }

                    .logo-subtitle {
                        font-size: 0.8em;
                        color: #666;
                        margin-top: -5px;
                    }

                    .confidential {
                        color: #ff0000;
                        font-weight: bold;
                        text-align: right;
                    }

                    .version-title {
                        text-align: right;
                    }

                    .title {
                        text-align: center;
                        margin-bottom: 30px;
                    }

                    .title h1 {
                        font-size: 1.2em;
                        margin-bottom: 5px;
                        font-weight: bold;
                    }

                    .form-table {
                        width: 100%;
                        border-collapse: collapse;
                        border-spacing: 0;
                    }

                    .form-table td {
                        padding: 8px;
                        vertical-align: top;
                        border: 1px solid black;
                        border-collapse: collapse;
                    }

                    .nested-table {
                        width: 100%;
                        border-collapse: collapse;
                        border: 1px solid #000;
                    }

                    .nested-table td {
                        padding: 8px;
                        border: 1px solid #000;
                    }

                    .nested-table .section-header {
                        background-color: #fff;
                        font-weight: normal;
                    }

                    .nested-table .label-column {
                        width: 150px;
                    }

                    .nested-table .colon-column {
                        width: 30px;
                    }

                    .address-cell {
                        white-space: pre-line;
                    }

                    .review-label {
                        width: 120px;
                        font-weight: bold;
                    }

                    .review-separator {
                        width: 40px;
                        text-align: center;
                    }

                    .legal-section {
                        margin-top: 18px;
                    }

                    .table-legal {
                        width: 100%;
                    }

                    .legal-note th {
                        border: 1px solid black;
                        text-align: left;
                        vertical-align: top;
                        padding: 4px;
                        height: 50px;
                    }

                    .table-detail {
                        width: 100%;
                        border-collapse: collapse;
                    }

                    .table-detail th,
                    td {
                        border-left: 1px solid black;
                        border-right: 1px solid black;
                        border-bottom: 1px solid black;
                        padding: 5px;
                        text-align: left;
                    }

                    .table-detail th {
                        text-align: center;
                        vertical-align: middle;
                        font-weight: bold;
                    }

                    .nested-list {
                        margin: 0;
                        padding-left: 20px;
                        list-style: none;
                    }

                    .nested-list li {
                        margin-bottom: 15px;
                        /* Adjust spacing as needed */
                    }

                    .table-sign {
                        width: 100%;
                        border-collapse: collapse;
                    }

                    .table-sign td {
                        border-top: 1px solid black;
                        padding: 8px;
                        vertical-align: top;
                    }

                    .table-sign th {
                        border: 1px solid black;
                        padding: 8px;
                        vertical-align: top;
                    }

                    .sign-content {
                        height: 80px;
                    }

                    .content-description {
                        margin-top: 12px;
                        margin-bottom: 10px;
                    }

                    .review-sign-section {
                        margin-top: 22px;
                    }

                    .review-sign-table {
                        width: 100%;
                    }

                    .review-sign-table td {
                        text-align: center;
                        border: none;
                    }

                    .sign-content {
                        width: 100%;
                        border-collapse: collapse;
                        border-spacing: 0 20px;
                    }

                    .header {
                        font-weight: bold;
                        text-align: center;
                        letter-spacing: 2px;
                        width: 50%;
                    }

                    .signature {
                        text-align: center;
                        height: 120px;
                    }

                    .signature-line {
                        width: 100%;
                        max-width: 200px;
                        height: 1px;
                        background-color: black;
                        margin: 0 auto 8px;
                    }

                    .name {
                        font-size: 14px;
                        font-weight: 500;
                    }

                    .department {
                        font-weight: bold;
                        text-align: center;
                        letter-spacing: 2px;
                    }

                    .container-sign {
                        margin-top: 4rem;
                    }

                    .date-and-place {
                        text-transform: uppercase;
                    }

                    .section-rule {
                        break-inside: avoid;
                        /* Prevents breaking sections across columns */
                        margin-bottom: 20px;
                        border: 1px solid black;
                        padding: 8px;
                    }

                    .section-title {
                        font-weight: bold;
                        text-align: center;
                        margin-bottom: 10px;
                    }

                    .list-item {
                        line-height: 1.5;
                        /* Adjust line spacing here */
                        margin-bottom: 5px;
                    }

                    .list-item-large {
                        line-height: 1.5;
                        /* Adjust line spacing here */
                        margin-bottom: 10px;
                    }

                    .list-item-number {
                        font-weight: bold;
                    }

                    .table-product {
                        width: 100%;
                        border-collapse: collapse;
                    }

                    .table-product th,
                    .table-product td {
                        border: 1px solid black;
                        padding: 8px;
                        text-align: center;
                    }

                    .table-product th {
                        background-color: #f2f2f2;
                    }
                    .multi-sign {
                        margin: auto;
                        width: 50%;
                        border-collapse: collapse;
                    }
                </style>
            </head>

            <body>
                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,'.$logoBase64.'"/>
                            </td>
                            <td>
                                <div class="version-title">Version 1.2</div>
                            </td>
                        </tr>
                    </table>

                    <div class="title">
                        <h1>FORM</h1>
                        <h1>LEGAL REVIEW</h1>
                        <h1>PT TRIATRA SINERGI PRATAMA</h1>
                    </div>

                    <table class="form-table">
                        <tr>
                            <td class="review-label">TANGGAL DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$date->format('d F Y').'</td>
                        </tr>
                        <tr>
                            <td class="review-label">PIC DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td>'. $trxData->quote->employee->full_name .'</td>
                            <td class="review-label">DEPT</td>
                            <td class="review-separator">:</td>
                            <td>'.$employee->organizationAssignments[0]->position->sname.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">NAMA PIHAK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->customer->company_name.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">PERJANJIAN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">Perjanjian Jual Beli</td>
                        </tr>
                        <tr>
                            <td class="review-label">NOMOR DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->agreement_number.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">NAMA PRODUK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->quoteProduct->product_name.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">STATUS PRODUK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">PRODUKSI</td>
                        </tr>
                        <tr>
                            <td class="review-label">TANGGAL DELIVERY</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$groupingString.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">INCOTERMS</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->incoterm.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">TERM OF PAYMENT</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->term_of_payment.'</td>
                        </tr>
                    </table>

                    <div class="legal-section">
                        <table class="form-table">
                            <tr class="legal-note">
                                <th colspan="4">CATATAN LEGAL: <br>'.$trxData->note.'</th>
                            </tr>
                        </table>
                        <table class="table-detail">
                            <tr>
                                <th>NO.</th>
                                <th>DESKRIPSI</th>
                                <th>CATATAN LEGAL</th>
                                <th>WAJIB DIVALIDASI OLEH</th>
                            </tr>
                            <tr>
                                <td>1</td>
                                <td>
                                    <ol class="nested-list">
                                        <li>A. DENDA</li>
                                        <li>B. VOUCHER</li>
                                    </ol>
                                </td>
                                <td>
                                    <ol class="nested-list">
                                        <li>'.$trxData->penalty.'</li>
                                        <li>'.$trxData->voucher.'</li>
                                    </ol>
                                </td>
                                <td>SLS - MKT - FIN - GL<br>💬</td>
                            </tr>
                        </table>
                    </div>

                    <div class="review-sign-section">
                        <table class="review-sign-table">
                            <tr>
                                <td>
                                    <div class="date-and-place">
                                        <p>JAKARTA, '.$date->format('d M y').'</p>
                                        <p>
                                            <b>MENGETAHUI DAN MENYETUJUI</b>
                                        </p>
                                    </div>
                                    <div class="container-sign">
                                        <table class="sign-content">
                                            <tr>
                                                <td class="header">LEGAL</td>
                                                <td class="header">FIN</td>
                                            </tr>
                                            <tr>
                                                <td class="signature">
                                                    <img src="'.$sign_url.'" alt="sign image" width="80"/>
                                                    <div class="signature-line"></div>
                                                    <div class="name">FAKHRI A</div>
                                                </td>
                                                <td class="signature">
                                                    <div class="signature-line"></div>
                                                    <div class="name">ADINDA K</div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="department">SLS</td>
                                                <td class="department">MKT</td>
                                            </tr>
                                            <tr>
                                                <td class="signature">
                                                    <div class="signature-line"></div>
                                                    <div class="name">ROGER</div>
                                                </td>
                                                <td class="signature">
                                                    <table class="multi-sign">
                                                        <tr>
                                                            <td>
                                                                <img src="'.$sign_url.'" alt="sign image" width="70" style="margin: auto;"/>
                                                            </td>
                                                            <td>
                                                                <img src="'.$sign_url.'" alt="sign image" width="70" style="margin: auto;"/>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                    <div class="signature-line"></div>
                                                    <div class="name">KRESNANTO W & ALBERTUS H</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="page-break"></div> <!-- Force a new page -->

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="version-title">Version 1.2</div>
                            </td>
                        </tr>
                    </table>

                    <div class="title">
                        <h1>FORM</h1>
                        <h1>LEGAL REVIEW</h1>
                        <h1>PT TRIATRA SINERGI PRATAMA</h1>
                    </div>

                    <table class="form-table">
                        <tr>
                            <td class="review-label">TANGGAL DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$date->format('d F Y').'</td>
                        </tr>
                        <tr>
                            <td class="review-label">PIC DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td>'. $trxData->quote->employee->full_name .'</td>
                            <td class="review-label">DEPT</td>
                            <td class="review-separator">:</td>
                            <td>'.$employee->organizationAssignments[0]->position->sname.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">NAMA PIHAK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->customer->company_name.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">PERJANJIAN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">Perjanjian Jual Beli</td>
                        </tr>
                        <tr>
                            <td class="review-label">NOMOR DOKUMEN</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->agreement_number.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">NAMA PRODUK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->quoteProduct->product_name.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">STATUS PRODUK</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">PRODUKSI</td>
                        </tr>
                        <tr>
                            <td class="review-label">TANGGAL DELIVERY</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$groupingString.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">INCOTERMS</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->incoterm.'</td>
                        </tr>
                        <tr>
                            <td class="review-label">TERM OF PAYMENT</td>
                            <td class="review-separator">:</td>
                            <td colspan="4">'.$trxData->products[0]->term_of_payment.'</td>
                        </tr>
                    </table>

                    <div class="legal-section">
                        <table class="form-table">
                            <tr class="legal-note">
                                <th colspan="4">CATATAN LEGAL: <br>'.$trxData->note.'</th>
                            </tr>
                        </table>
                        <table class="table-detail">
                            <tr>
                                <th>NO.</th>
                                <th>DESKRIPSI</th>
                                <th>CATATAN LEGAL</th>
                                <th>WAJIB DIVALIDASI OLEH</th>
                            </tr>
                            <tr>
                                <td>1</td>
                                <td>
                                    <ol class="nested-list">
                                        <li>A. DENDA</li>
                                        <li>B. VOUCHER</li>
                                    </ol>
                                </td>
                                <td>
                                    <ol class="nested-list">
                                        <li>'.$trxData->penalty.'</li>
                                        <li>'.$trxData->voucher.'</li>
                                    </ol>
                                </td>
                                <td>SLS - MKT - FIN - GL<br>💬</td>
                            </tr>
                        </table>
                    </div>

                    <div class="review-sign-section">
                        <table class="review-sign-table">
                            <tr>
                                <td>
                                    <div class="date-and-place">
                                        <p>JAKARTA, '.$date->format('d M y').'</p>
                                        <p>
                                            <b>MENGETAHUI DAN MENYETUJUI</b>
                                        </p>
                                    </div>
                                    <div class="container-sign">
                                        <table class="sign-content">
                                            <tr>
                                                <td class="header">LEGAL</td>
                                                <td class="header">FIN</td>
                                            </tr>
                                            <tr>
                                                <td class="signature">
                                                    <img src="'.$sign_url.'" alt="sign image" width="80"/>
                                                    <div class="signature-line"></div>
                                                    <div class="name">FAKHRI A</div>
                                                </td>
                                                <td class="signature">
                                                    <div class="signature-line"></div>
                                                    <div class="name">ADINDA K</div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="department">SLS</td>
                                                <td class="department">MKT</td>
                                            </tr>
                                            <tr>
                                                <td class="signature">
                                                    <div class="signature-line"></div>
                                                    <div class="name">ROGER</div>
                                                </td>
                                                <td class="signature">
                                                    <table class="multi-sign">
                                                        <tr>
                                                            <td>
                                                                <img src="'.$sign_url.'" alt="sign image" width="70" style="margin: auto;"/>
                                                            </td>
                                                            <td>
                                                                <img src="'.$sign_url.'" alt="sign image" width="70" style="margin: auto;"/>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                    <div class="signature-line"></div>
                                                    <div class="name">KRESNANTO W & ALBERTUS H</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="page-break"></div> <!-- Force a new page -->

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>

                    <div class="title">
                        <h1>PERJANJIAN JUAL BELI</h1>
                        <h1>BAGIAN I</h1>
                    </div>

                    <table class="form-table">
                        <tr>
                            <td>1</td>
                            <td>Nomor Perjanjian</td>
                            <td>: ' . $trxData->agreement_number . '</td>
                        </tr>
                        <tr>
                            <td>2</td>
                            <td>Hari, Tanggal</td>
                            <td>: ' . $date->format('l, d F Y') . '</td>
                        </tr>
                        <tr>
                            <td>3</td>
                            <td>Para Pihak</td>
                            <td>
                                <table class="nested-table">
                                    <tr>
                                        <td rowspan="3">a.</td>
                                        <td colspan="3" class="section-header">Penjual</td>
                                    </tr>
                                    <tr>
                                        <td class="label-column">Nama</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $trxData->seller_name . '</td>
                                    </tr>
                                    <tr>
                                        <td class="label-column">Alamat</td>
                                        <td class="colon-column">:</td>
                                        <td class="address-cell">' . $trxData->seller_address . ', ' . $trxData->district . ', ' . $trxData->seller_city . ', ' . $trxData->seller_province . ', ' . $trxData->seller_postal_code . '</td>
                                    </tr>
                                    <tr>
                                        <td rowspan="3">b.</td>
                                        <td colspan="3" class="section-header">Pembeli</td>
                                    </tr>
                                    <tr>
                                        <td class="label-column">Nama</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $trxData->customer->company_name . '</td>
                                    </tr>
                                    <tr>
                                        <td class="label-column">Alamat</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $trxData->customer->address . ', ' . $trxData->customer->district . ', ' . $trxData->customer->city . ', ' . $trxData->customer->province . ', ' . $trxData->customer->postal_code . '</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td>4</td>
                            <td>Produk</td>
                            <td>
                                <table class="nested-table">
                                    <tr>
                                        <td class="colon-column">a.</td>
                                        <td class="label-column">Nama</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $trxData->products[0]->quoteProduct->product_name . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">b.</td>
                                        <td class="label-column">Spesifikasi</td>
                                        <td class="colon-column">:</td>
                                        <td>TERLAMPIR</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">c.</td>
                                        <td class="label-column">Jumlah (Unit/<strike>Set</strike>)*</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $totalUnit . '</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td>5</td>
                            <td>Waktu Penyerahan</td>
                            <td>' . $this->convertWeeksToWorkdays($trxData->leadtime_production) . ' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> (' . $groupingString . ')</td>
                        </tr>
                        <tr>
                            <td>6</td>
                            <td>Tempat Penyerahan</td>
                            <td>: ' . $trxData->products[0]->incoterm . ', ' . $trxData->products[0]->location_delivery . '</td>
                        </tr>
                        <tr>
                            <td>7</td>
                            <td>Harga (Rp)</td>
                            <td>
                                <table class="nested-table">
                                    <tr>
                                        <td class="colon-column">a.</td>
                                        <td class="label-column">Harga per (Unit/<strike>Set</strike>)*</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $this->formatRupiah($trxData->products[0]->quoteProduct->sales_price) . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">b.</td>
                                        <td class="label-column">Total Harga Gross</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $this->formatRupiah($trxData->quote->total_sales_price) . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">c.</td>
                                        <td class="label-column">PPN 11 <span>&#37;</span></td>
                                        <td class="colon-column">:</td>
                                        <td>' . $this->formatRupiah($trxData->quote->total_tax) . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">d.</td>
                                        <td class="label-column">Total Harga</td>
                                        <td class="colon-column">:</td>
                                        <td>' . $this->formatRupiah($trxData->quote->total_extended_amount) . '</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td>8</td>
                            <td>Ketentuan Pembayaran</td>
                            <td>
                                <table class="nested-table">
                                    <tr>
                                        <td class="colon-column" colspan="2"><b>Ketentuan Pembayaran</b></td>
                                        <td class="label-column" colspan="2"><b>Keterangan</b></td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">b.</td>
                                        <td class="label-column">Metode Pembayaran</td>
                                        <td colspan="2">' . $trxData->type_payment . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">c.</td>
                                        <td class="label-column">Uang Muka</td>
                                        <td colspan="2">' . $this->formatRupiah($trxData->down_payment) . '</td>
                                    </tr>
                                    <tr>
                                        <td class="colon-column">d.</td>
                                        <td class="label-column">Pelunasan Pembayaran</td>
                                        <td colspan="2">' . $this->formatRupiah($trxData->quote->total_extended_amount - $trxData->down_payment) . '</td>
                                    </tr>
                                    <tr>
                                        <td colspan="4">
                                            Keterangan : <br>
                                            - Sejak Perjanjian Jual Beli (Perjanjian) ini ditandatangani Oleh Penjual dan/atau
                                            Pembeli, maka Pembeli tidak dapat mengakhiri Perjanjian ini secara sepihak tanpa
                                            persetujuan tertulis
                                            terlebih dahulu dari Penjual.<br>

                                            - Setelah tandatangan Berita Acara Serah Terima (BAST), maka seluruh resiko dan status
                                            kepemilikan Produk menjadi beban dan tanggung jawab Pembeli dimana Pembeli tetap wajib
                                            melaksanakan kewajiban kepada Penjual (bila ada). <br>

                                            - Tidak diperkenankan adanya pembatalan dan/atau perubahan baik sebagian atau
                                            seluruhnya atas Perjanjian ini. <br>

                                            - Setiap keterlambatan atas Ketentuan Pembayaran dan/atau Waktu Penyerahan Produk
                                            secara langsung akan Penjual dan/atau Pembeli dikenakan denda minimal 1360 (satu per
                                            mill)
                                            per hari hingga maksimal 3% (tiga persen) atas Total Harga dalam Perjanjian ini.

                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td>9</td>
                            <td>Masa Garansi</td>
                            <td>
                                - 1 (Satu) tahun masa garansi untuk struktur; dan <br>
                                - 6 (Enam) bulan masa garansi untuk komponen;
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="page-break"></div> <!-- Force a new page -->

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>

                    <p class="content-description">
                        Demikianlah Perjarjian ini dibuat dan ditandatargani Oleh Para Pihak dalam 2 (dua) rekap asli, yang
                        masing-masing
                        dibubuhi meterai cukup
                        dan mempunyai kekuatan hukum yang sama untuk dilaksanakan dengan itikad baik dan sesuai dengan
                        perundang-undangan yang
                        berlaku.
                    </p>

                    <table class="table-sign">
                        <tr class="sign-title">
                            <td colspan="2">
                                Penjual, <br>
                                PT TRIATRA SINERGI PRATAMA
                            </td>
                            <td colspan="2">
                                Pembeli, <br>
                                PT HEXINDO ADIPERKASA, TBK
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" class="sign-content"></td>
                            <td colspan="2" class="sign-content"></td>
                        </tr>
                        <tr>
                            <td>ERWIN OKTARIYANTO</td>
                            <td>CHRISMAN WIBOWO</td>
                            <th colspan="2">DJONGGI GULTOM DAN DWI SWASONO</th>
                        </tr>
                        <tr>
                            <th>DIREKTUR</th>
                            <th>DIREKTUR</th>
                            <th colspan="2">DIREKSI DAN DIREKSI</th>
                        </tr>
                    </table>
                </div>

                <div class="page-break"></div> <!-- Force a new page -->

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>

                    <div class="title">
                        <h1>BAGIAN II</h1>
                        <h1>KETENTUAN UMUM PERJANJIAN JUAL BELI</h1>
                    </div>

                    <div class="content-rule">
                        <div class="section-rule">
                            <div class="section-title">Pasal 1 - Definisi</div>
                            <p style="line-height: 1.5; margin-bottom: 4px;">Kecuali jika konteks ditetapkan lain dalam Perjanjian
                                ini, istilah-istilah
                                yang diawali dengan huruf
                                besar yang
                                didefinisikan untuk Perjanjian ini akan memiliki arti dan penafsiran sebagai berikut:</p>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item"><span class="list-item-number">1.</span> <strong>BAST</strong> berarti suatu
                                    berita acara serah
                                    terima atau penyerahan Produk dari Penjual kepada Pembeli dan ditandatangani
                                    oleh orang yang berwenang dari masing-masing Pihak.</div>
                                <div class="list-item"><span class="list-item-number">2.</span> <strong>Head Truck</strong> berarti
                                    head
                                    truck yang secara sah dimiliki oleh Pembeli dan akan disediakan kepada Penjual dalam rangka
                                    pemasangan Produk (assembly) pada head truck tersebut.</div>
                                <div class="list-item"><span class="list-item-number">3.</span> <strong>Ketentuan
                                        Pembayaran</strong>
                                    berarti cara dan ketentuan pembayaran Total Harga yang akan dilakukan Pembeli sesuai dengan
                                    Perjanjian ini.</div>
                                <div class="list-item"><span class="list-item-number">4.</span> <strong>Masa Garansi</strong>
                                    berarti
                                    masa berlakunya garansi atas Produk yang dberikan Penjual kepada Pembeli.</div>
                                <div class="list-item"><span class="list-item-number">5.</span> <strong>Para Pihak</strong> adalah
                                    Penjual dan
                                    Pembeli
                                    secara bersama-sama, dan masing-masing disebut Pihak.</div>
                                <div class="list-item"><span class="list-item-number">6.</span> <strong>Perjanjian</strong> adalah
                                    perjanjian ini yang
                                    terdiri dari Bagian I dan Bagian II serta lampiran-lampirannya yang merupakan
                                    satu kesatuan yang tidak terpisahkan.</div>
                                <div class="list-item"><span class="list-item-number">7.</span> <strong>Produk</strong> adalah
                                    barang
                                    yang diperjual
                                    belikan oleh Penjual kepada Pembeli menurut Perjanjian ini.</div>
                                <div class="list-item"><span class="list-item-number">8.</span> <strong>Tempat Penyerahan</strong>
                                    berarti tempat yang disepakati Para Pihak sebagai tempat penyerahan Produk dari Penjual kepada
                                    Pembeli.</div>
                                <div class="list-item"><span class="list-item-number">9.</span> <strong>Total Harga Gross</strong>
                                    berarti total harga
                                    Produk yang belum termasuk pajak (PPN).</div>
                                <div class="list-item"><span class="list-item-number">10.</span> <strong>Total Harga</strong>
                                    berarti
                                    Total Harga
                                    Gross ditambah pajak (PPN), wajib dibayar oleh Pembeli kepada Penjual.</div>
                                <div class="list-item"><span class="list-item-number">11.</span> <strong>Waktu Penyerahan</strong>
                                    berarti jangka
                                    waktu yang disepakati oleh Para Pihak sebagai waktu penyerahan Produk dari Penjual
                                    kepada Pembeli.</div>
                                <div class="list-item">
                                    <span class="list-item-number">12.</span> <strong>Lampiran </strong> berarti lampiran-lampiran
                                    Perjanjian berupa gambar Produk, PO, dan dokumen lain yang wajib ada dan terlampir dalam
                                    Perjanjian ini.
                                </div>
                            </div>

                            <div class="section-title">Pasal 2 - Ruang Lingkup</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">1. Penjual dengan ini sepakat untuk
                                    menjual Produk kepada Pembeli sebagaimana Pembeli sepakat membeli Produk dari
                                    Penjual.</div>
                                <div class="list-item">
                                    2. Rincian spesifikasi teknis dan gambar Produk tercantum dalam Lampiran 1 Perjanjian.
                                </div>
                            </div>

                            <div class="section-title">Pasal 3 - Penyerahan Produk</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Para Pihak sepakat bahwa Penjual akan melakukan penyerahan Produk di Tempat Penyerahan sesuai
                                    dengan Waktu
                                    Penyerahan.
                                </div>
                                <div class="list-item">
                                    2. Sehubungan dengan Waktu Penyerahan, Pembeli setuju bahwa keterlambatan pembayaran uang muka
                                    sesuai Ketentuan
                                    Pembayaran dan/atau adanya keterlambatan kedatangan Head Truck ke pabrik Penjual sesuai jadwal
                                    yang telah disepakati
                                    Para Pihak (apabila ada), maka dapat mengakibatkan penyesuaian Waktu Penyerahan.
                                </div>
                                <div class="list-item">
                                    3. Atas Produk yang diserahkan, Pembeli wajib menandatangani BAST di Tempat Penyerahan. Pembeli
                                    menyadari sepenuhnya
                                    bahwa BAST merupakan dokumen yang membuktikan bahwa Pembeli telah memeriksa kondisi Produk
                                    dengan teliti dan Produk
                                    telah diterima dalam keadaan baik dan lengkap sehingga Pembeli sepakat melepaskan haknya untuk
                                    menuntut Penjual atas
                                    segala kekurangan, kerusakan atau cacat – cacat terlihat atau tersembunyi atas Produk, kecuali
                                    masuk dalam lingkup
                                    garansi Produk sebagaimana diatur dalam Pasal 5 Perjanjian.
                                </div>
                                <div class="list-item">
                                    4. Tanpa mengurangi ketentuan lainnya dalam Perjanjian ini, kepemilikan dan hak atas Produk
                                    beralih dari Penjual kepada
                                    Pembeli setelah Produk diserahkan Penjual kepada Pembeli dan pembayaran penuh Total Harga telah
                                    dilakukan Pembeli dan
                                    telah diterima Penjual.
                                </div>
                            </div>

                            <div class="section-title">Pasal 4 - Pembayaran</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Atas Produk yang dijual belikan sesuai Perjanjian ini, Pembeli wajib membayar kepada Penjual
                                    sebesar Total Harga
                                    dengan cara pembayaran sesuai Ketentuan Pembayaran.
                                </div>
                                <div class="list-item">
                                    2. Kecuali ditentukan lain dalam Bagian I Perjanjian ini dan Tanpa mengurangi ketentuan lainnya
                                    dalam Perjanjian ini,
                                    dalam setiap tahap, Pembeli wajib melakukan pembayaran dalam waktu paling lambat 14 (empat
                                    belas) hari kalender dari
                                    diterimanya dokumen penagihan (invoice) dari Penjual.
                                </div>
                                <div class="list-item">
                                    3. Para Pihak sepakat dan tunduk pada ketentuan pajak apapun yang dapat diterapkan dan
                                    berhubungan dengan pemenuhan
                                    Perjanjian ini sesuai dengan peraturan dan perundang – undangan yang berlaku di Negara Republik
                                    Indonesia.
                                </div>
                            </div>

                            <div class="section-title">Pasal 5 - Garansi</div>
                            <div class="list-content">
                                <div class="list-item">
                                    1. Penjual menjamin kepada Pembeli bahwa Produk yang diserahkan bebas dari cacat rancangan,
                                    material dan fabrikasi
                                    selama Masa Garansi yang dihitung sejak tanggal BAST.
                                </div>
                                <div class="list-item">
                                    2. Lingkup garansi yang diberikan sebagaimana dimaksud dalam Pasal 5 ayat 1 diatas adalah sesuai
                                    dengan ketentuan yang
                                    diatur dalam Certificate of Warranty sebagaimana terlampir pada Perjanjian ini.
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="page-break"></div>

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>
                    <div class="content-rule">
                        <div class="section-rule">
                            <div class="section-title">Pasal 6 <br>
                                Pilihan Hukum dan Penyelesaian Sengketa
                            </div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Perjanjian ini tunduk pada dan ditafsirkan menurut hukum yang berlaku di negara Republik
                                    Indonesia.
                                </div>
                                <div class="list-item">
                                    2. Setiap sengketa atau kesalahpahaman yang timbul akibat pelaksanaan Perjanjian ini, Para Pihak
                                    sepakat untuk
                                    menyelesaikannya secara musyawarah-mufakat.
                                </div>
                                <div class="list-item">
                                    3. Jika setelah 30 (tiga puluh) hari kalender, sengketa atau kesalahpahaman tersebut tidak dapat
                                    diselesaikan secara
                                    musyawarah-mufakat, Para Pihak setuju untuk menyelesaikannya berdasarkan hukum yang berlaku di
                                    Republik Indonesia di
                                    Pengadilan Negeri Jakarta Timur.
                                </div>
                            </div>

                            <div class="section-title">Pasal 7 - Jangka Waktu Perjanjian</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Perjanjian ini berlaku efektif bagi Para Pihak sejak tanggal sebagaimana
                                    tertera pada awal Bagian I Perjanjian ini
                                    dan hanya akan berakhir pada saat seluruh hak dan kewajiban masing-masing Pihak berdasarkan
                                    Perjanjian ini telah
                                    terpenuhi.
                                </div>
                                <div class="list-item">
                                    2. Pembeli tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                    kecuali apabila salah satu
                                    Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Pembeli membatalkan Perjanjian ini
                                    secara sepihak tanpa
                                    putusan pailit dari Pengadilan yang berwenang, maka Pembeli akan dikenakan denda yaitu tidak
                                    dapat dikembalikannya uang
                                    muka dan/atau pembayaran yang telah dibayarkan oleh Pembeli kepada Penjual sebelumnya atau
                                    membayar seluruh kerugian
                                    Penjual akibat pembatalan.
                                </div>
                                <div class="list-item">
                                    3. Penjual tidak diperkenankan untuk membatalkan sebagian atau keseluruhan Perjanjian ini,
                                    kecuali apabila salah satu
                                    Pihak dinyatakan pailit atas putusan pengadilan. Dalam hal Penjual membatalkan Perjanjian ini
                                    secara sepihak tanpa
                                    putusan pailit dari Pengadilan yang berwenang, maka uang muka yang telah dibayarkan oleh Pembeli
                                    kepada Penjual akan
                                    dikembalikan ke pihak Pembeli.
                                </div>
                                <div class="list-item">
                                    4. Untuk tujuan pengakhiran Perjanjian ini, Para Pihak sepakat untuk mengesampingkan ketentuan
                                    Pasal 1266 Kitab
                                    Undang–Undang Hukum Perdata Indonesia, sepanjang menyangkut ketentuan bahwa suatu persetujuan
                                    dari pengadilan diwajibkan
                                    untuk efektifnya pengakhiran Perjanjian ini.
                                </div>
                            </div>

                            <div class="section-title">Pasal 8 - Force Majeure</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Setiap Pihak dapat dibebaskan atau melakukan penundaan dalam melakukan kewajibannya
                                    sebagaimana diatur Perjanjian
                                    ini, baik sebagian atau keseluruhan, jika kegagalan atau keterlambatan pelaksanaan Perjanjian
                                    ini disebabkan oleh
                                    keadaan Force Majeure.
                                </div>
                                <div class="list-item">
                                    2. Force Majeure sebagaimana dimaksud Pasal ini adalah situasi diluar kemampuan atau kontrol
                                    setiap Pihak seperti
                                    pandemi, endemic, bencana alam, banjir, badai, keadaan yang dinyatakan pemerintah sebagai
                                    bencana alam, kerusuhan,
                                    kebakaran, demonstrasi buruh, sabotase, perang, epidemi dan kepatuhan atas pelaksanaan
                                    undang-undang.
                                </div>
                                <div class="list-item">
                                    3. Pihak yang mengalami Force Majeure harus seketika memberikan pemberitahuan lisan setelah
                                    Force Majeure terjadi dengan
                                    kewajiban untuk memberitahukan secara tertulis kepada Pihak lainnya mengenai terjadinya Force
                                    Majeure paling lambat 7
                                    (tujuh) hari kalender sejak terjadinya Force Majeure dengan memberikan penjelasan dan perkiraan
                                    kapan ketentuan –
                                    ketentuan dalam Perjanjian ini dapat dilaksanakan lagi. Keterlambatan atau gagal untuk
                                    memberitahukan terjadinya Force
                                    Majeure, dapat menyebabkan kejadian tersebut dianggap bukan Force Majeure oleh Pihak lainnya.
                                </div>
                                <div class="list-item">
                                    4. Semua dan tiap masalah yang timbul dari terjadinya Force Majeure harus diselesaikan oleh Para
                                    Pihak secara musyawarah
                                    mencapai mufakat.
                                </div>
                            </div>

                            <div class="section-title">Pasal 9 - Jaminan Pembeli</div>
                            <div class="list-content" style="margin-bottom: 18px;">
                                <div class="list-item">
                                    1. Pembeli adalah perserorangan dan/atau badan hukum yang didirikan secara patut dan berdiri
                                    berdasarkan Hukum Negara
                                    Republik Indonesia dan memiliki segala kekuatan hukum dan kewenangan yang disyaratkan untuk
                                    menandatangani Perjanjian
                                    ini dan untuk menjalankan syarat, ketentuan dan pengaturan dalam Perjanjian ini.
                                </div>
                                <div class="list-item">
                                    2. Perjanjian ini memberikan kewajiban yang sah, berlaku dan mengikat bagi Pembeli.
                                </div>
                                <div class="list-item">
                                    3. Pembeli menyatakan bahwa masuknya Pembeli sebagai Pihak pada Perjanjian ini tidak dan tidak
                                    akan bertentangan dengan
                                    perjanjian, kesepakatan apapun dimana Pembeli adalah pihak dalam perjanjian tersebut.
                                </div>
                                <div class="list-item">
                                    4. Penandatanganan dari dan pelaksanaan kewajibannya berdasarkan Perjanjian ini oleh
                                    masing-masing Pihak tidak akan
                                    melanggar Hukum, peraturan, perintah, putusan atau perjanjian atau kewajiban apapun yang mungkin
                                    akan mengikat.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="page-break"></div>

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>
                    <div class="section-rule">
                            <div class="section-title">Pasal 10 - Lain-lain</div>
                            <div class="list-content">
                                <div class="list-item-large">
                                    1. Pembeli dengan ini menyatakan dan mengakui bahwa Pembeli berutang kepada Penjual sejumlah
                                    Total Harga hingga Pembeli
                                    menyelesaikan pembayaran Total Harga kepada Penjual. Pembeli sepakat bahwa utang berdasarkan
                                    Perjanjian ini dari waktu
                                    ke waktu akan terbukti dari: <br>
                                    a. Tagihan/invoice yang diterbitkan Penjual;<br>
                                    b. Pembukuan, catatan dan administrasi yang dipegang dan dipelihara oleh Penjual, termasuk namun
                                    tidak terbatas pada
                                    pembukuan dan catatan hasil rekonsiliasi oleh Para Pihak;
                                </div>
                                <div class="list-item-large">
                                    2. Perjanjian ini merupakan keseluruhan perjanjian dan pengertian dari Para Pihak serta
                                    menggantikan
                                    segala pengertian
                                    atau kesepakatan baik tertulis maupun tidak yang dibuat Para Pihak sebelumnya mengenai pokok
                                    kesepakatan yang terkandung
                                    dalam Perjanjian ini, oleh karena itu apabila terjadi perbedaan ketentuan diantaranya maka
                                    ketentuan
                                    dalam Perjanjian
                                    ini yang berlaku.
                                </div>
                                <div class="list-item-large">
                                    3. Perjanjian ini hanya dapat diubah dengan amandemen dan/atau perjanjian tambahan (addendum)
                                    yang
                                    dibuat tertulis oleh
                                    Para Pihak dan akan menjadi bagian yang tidak terpisahkan dari Perjanjian ini.
                                </div>
                                <div class="list-item-large">
                                    4. Pembeli wajib melakukan penerimaan (pengambilan) Produk dan menandatangani BAST di Tempat
                                    Penyerahan pada Waktu
                                    Penyerahan. Apabila setelah melewati 7 (tujuh) hari kalender dari Waktu Penyerahan dan/atau
                                    BAST,
                                    Pembeli tidak
                                    melakukan penerimaan dan/atau bermaksud menitipkan Produk di lokasi Penjual atau lokasi yang
                                    ditunjuk Penjual, maka
                                    Pembeli wajib menandatangani Berita Acara Penitipan Barang (“BAPB”) (yang formatnya sebagaimana
                                    ditentukan oleh
                                    Penjual), dengan ketentuan sebagai berikut: <br>
                                    a. Penjual tidak bertanggung jawab atas kejadian apapun yang menimpa Produk yang dititipkan;<br>
                                    b. Pembeli membebaskan Penjual dari segala ganti rugi dan/atau tanggung jawab atas Produk yang
                                    dititipkan oleh Pembeli
                                    kepada Penjual; dan <br>
                                    c. Penjual berhak mengalihkan penitipan Produk setelah berakhirnya jangka waktu penitipan Produk
                                    kepada pihak ketiga
                                    yang disediakan oleh Penjual dan/atau Pembeli dengan beban kewajiban sepenuhnya ditanggung oleh
                                    Pembeli. <br>
                                </div>
                                <div class="list-item-large">
                                    5. Tidak ada Pihak yang dapat mengalihkan hak atau kewajibannya kecuali dengan persetujuan
                                    tertulis
                                    terlebih dahulu dari
                                    Pihak lainnya.
                                </div>
                                <div class="list-item-large">
                                    6. Semua pemberitahuan sehubungan dengan Perjanjian ini akan dianggap telah diberikan
                                    sebagaimana
                                    mestinya atau dibuat
                                    oleh salah satu Pihak kepada Pihak lainnya dalam hal pemberitahuan tersebut dibuat secara
                                    tertulis
                                    dan disampaikan
                                    kepada alamat sebagaimana diatur pada No. 3 Bagian I Perjanjian ini atau alamat lain sebagaimana
                                    diberitahukan oleh
                                    salah satu Pihak kepada Pihak lainya.
                                </div>
                                <div class="list-item-large">
                                    7. Semua rencana, gambar dan dokumen yang dikirimkan pada tiap Pihak, dalam kerangka Perjanjian
                                    ini,
                                    masih kepunyaan
                                    pemiliknya yang mempertahankan semua hak kekayaan intelektual yang terkandung didalamnya. Oleh
                                    karena itu tidak dapat
                                    dikirim, baik langsung atau tidak langsung, kepada pihak ketiga, tanpa persetujuan sebelumnya
                                    dari
                                    Pihak lainnya.
                                    Pembeli tidak akan menggunakan gambar atau dokumen teknis terkait untuk tujuan selain untuk
                                    pengoperasian Produk. Para
                                    Pihak harus bertanggung jawab atas pengaplikasian klausul ini oleh para personilnya ketika
                                    melaksanakan fungsi mereka
                                    dalam perusahaan.
                                </div>
                                <div class="list-item-large">
                                    8. Setiap kegagalan, penundaan atau kelalaian oleh setiap Pihak untuk melaksanakan pada setiap
                                    saat
                                    ketentuan dalam
                                    Perjanjian ini atau setiap pengesampingan yang diberikan oleh Pihak tersebut kepada Pihak
                                    lainnya
                                    tidak akan ditafsirkan
                                    dan tidak akan dianggap sebagai suatu pelepasan atas hak-hak dari Pihak tersebut berdasarkan
                                    Perjanjian ini atau dengan
                                    cara apapun mempengaruhi keabsahan atas seluruh atau sebagian dari Perjanjian ini. Setiap
                                    pelepasan
                                    atas setiap hak dari
                                    Pihak manapun berdasarkan Perjanjian ini hanya akan menjadi efektif apabila dibuat tertulis dan
                                    ditandatangani oleh
                                    Pihak yang melepaskan dan pelepasan atas hak tertentu dalam hal tertentu bukan merupakan atau
                                    tidak
                                    dianggap sebagai
                                    pelepasan terhadap hak lainnya.
                                </div>
                                <div class="list-item-large">
                                    9. Apabila satu atau lebih ketentuan dari Perjanjian ini atau pengaturan yang mengacu dalam
                                    Perjanjian ini dinyatakan
                                    tidak sah, melanggar hukum atau tidak dapat dilaksanakan dalam hal apapun berdasarkan hukum atau
                                    keputusan yang berlaku,
                                    maka keabsahan, legalitas dan pelaksanaan atas ketentuan-ketentuan yang lainnya yang termasuk
                                    atau
                                    mengacu dalam
                                    Perjanjian ini tidak akan terpengaruh atau dikurangi dalam hal apapun, dengan syarat bahwa
                                    ketentuan
                                    tersebut harus
                                    diganti dengan ketentuan yang disepakati bersama, yang merupakan ketentuan yang sah dan dapat
                                    dilaksanakan dan memenuhi
                                    kebijakan pemerintah yang berlaku yang mendekati maksud dari Para Pihak yang mendasari ketentuan
                                    yang tidak sah,
                                    melanggar hukum atau tidak dapat dilaksanakan tersebut.
                                </div>
                                <div class="list-item-large">
                                    10. Perjanjian ini dapat ditandatangani oleh masing-masing Pihak dalam salinan yang terpisah,
                                    dimana
                                    setiap salinan yang
                                    ditandatangani dan disampaikan dianggap sebagai dokumen asli, dan seluruh salinan tersebut
                                    secara
                                    bersama-sama dianggap
                                    sebagai satu kesatuan yang memiliki kekuatan hukum yang sama.
                                </div>
                                <div class="list-item-large">
                                    11. Apabila terdapat pertentangan antara isi Bagian II dengan Bagian I Perjanjian ini, maka
                                    Bagian I
                                    Perjanjian ini yang
                                    berlaku.
                                </div>
                            </div>
                    </div>
                </div>

        ';


        if ($totalUnit >= 1) {
            $html .= '
                <div class="page-break"></div>

                <div class="container">
                    <table class="header-table">
                        <tr>
                            <td>
                                <img alt="logo triatra" class="img-style" src="data:image/png;base64,' . $logoBase64 . '"/>
                            </td>
                            <td>
                                <div class="confidential">CONFIDENTIAL</div>
                            </td>
                        </tr>
                    </table>

                    <div class="title">
                        <h1>BAGIAN III</h1>
                        <h1>WAKTU PENYERAHAN PRODUK</h1>
                    </div>

                    <table class="table-product">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Qty</th>
                                <th>Waktu Penyerahan</th>
                            </tr>
                        </thead>
                        <tbody>
            ';

            foreach ($groupingProduct as $productName => $productGroup) {
                $html .= '<tr>
                            <td rowspan="' . count($productGroup) . '">' . htmlspecialchars($productName) . '</td>';

                foreach ($productGroup as $index => $product) {
                    if ($index > 0) {
                        $html .= '<tr>'; // Start new row for additional items in the group
                    }
                    $html .= '<td>' . htmlspecialchars($product->quantity) . '</td>
                            <td>' . \Carbon\Carbon::parse($product->estimate_delivery)->format('d F Y') . '</td>
                            </tr>';
                }
            }

            $html .= '
                        </tbody>
                    </table>
                </div>

            </body>
            ';

        }

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $filename = $trxData->agreement_number . ".pdf";
        $folder_path = app()->basePath("public/uploads/purchase_agreement/pjb_trial");
        if (!is_dir($folder_path)) {
            mkdir($folder_path, 0777, true);
        }
        $path = $folder_path."/" . $filename;
        $domPdf = new Dompdf($options);

        $domPdf->loadHtml($html);
        $domPdf->setPaper("a4", 'portrait');
        $domPdf->render();
        return $domPdf->stream("generate.pdf");
    }

    public function getFileSize(Request $request,$id) {
        $type = $request->type;
        $file_type = $request->file_type;
        if ($type === "pjb") {
            $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
            if (!$purchaseAgreement) {
                return response()->json([
                    'message' => 'Purchase Agreement not found'
                ], 404);
            }

            if ($file_type === "pjb_customer") {
                $pjb_customer = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->pjb_customer ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($pjb_customer) / 1024),
                ]);

            } else if($file_type === "file_pjb_sign_bod") {
                $file_pjb_sign_bod  = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_pjb_sign_bod ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_pjb_sign_bod)/1024),
                ]);
            } else if ($file_type === "file_pjb_sign_customer") {
                $file_pjb_sign_customer = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_pjb_sign_customer ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_pjb_sign_customer)/1024),
                ]);
            } else if($file_type === "file_generated") {
                $file_generated = app()->basePath("public/uploads/purchase_agreement/pjb_customer/".str_replace("/","_",$purchaseAgreement->agreement_number) . ".pdf") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_generated)/1024),
                ]);
            } else if ($file_type === "file_purchase_order") {
                $file_purchase_order = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_purchase_order ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_purchase_order)/1024),
                ]);
            } else if ($file_type === "file_prelim") {
                $file_prelim = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_prelim ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_prelim)/1024),
                ]);
            } else if ($file_type === "file_quotation") {
                $file_quotation = app()->basePath("public/uploads/purchase_agreement/" . $purchaseAgreement->file_quotation ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_quotation)/1024),
                ]);
            }


            return response()->json([
                "message" => "Something error when calculate file size",
            ], 400);
        } else {
            $addendum = Addendum::where('id', $id)->first();
            if (!$addendum) {
                return response()->json([
                    'message' => 'Addendum not found'
                ], 404);
            }

            if($file_type === "file_pjb_sign_bod") {
                $file_pjb_sign_bod = app()->basePath("public/uploads/addendum/" . $addendum->file_pjb_sign_bod ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_pjb_sign_bod)/1024),
                ]);
            } else if ($file_type === "file_pjb_sign_customer") {
                $file_pjb_sign_customer = app()->basePath("public/uploads/addendum/" . $addendum->file_pjb_sign_customer ?? "") ?? "";
                return response()->json([
                    "file_size" => number_Format(filesize($file_pjb_sign_customer)/1024),
                ]);
            } else if ($file_type === "file_generated") {
                $file_generated = app()->basePath("public/uploads/purchase_agreement/pjb_addendum/".str_replace("/","_",$addendum->agreement_number) . ".pdf") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_generated)/1024),
                ]);
            } else if ($file_type === "file_purchase_order") {
                $file_purchase_order = app()->basePath("public/uploads/addendum/" . $addendum->file_purchase_order ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_purchase_order)/1024),
                ]);
            } else if ($file_type === "file_prelim") {
                $file_prelim = app()->basePath("public/uploads/addendum/" . $addendum->file_prelim ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_prelim)/1024),
                ]);
            } else if ($file_type === "file_quotation") {
                $file_quotation = app()->basePath("public/uploads/addendum/" . $addendum->file_quotation ?? "") ?? "";
                return response()->json([
                    "file_size" => number_format(filesize($file_quotation)/1024),
                ]);
            }
        }

    }

    public function getHoliday() {
        $holidays = Holiday::all();
        return response()->json($holidays);
    }

    public function updateStatus(Request $request, $id) {
        $status = $request->status;
        $purchaseAgreement = PurchaseAgreement::find($id);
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

    public function getWarranty(Request $request) {
        $warranty = SystemConfig::where("id",89)->first();
        $date = $this->convertDateToIndonesianFormat(date("l, d F Y"));
        return response()->json($date);
    }

    public function getListOfAddendum(Request $request, $id) {
        $addendum = Addendum::where("id", $id)->first();
        $addendumList = DB::connection("crm")->select("SELECT * FROM trx_addendums WHERE purchase_agreement_id = $addendum->purchase_agreement_id AND (latest_status = 'Completed' OR latest_status = 'Fully Approved' OR latest_status = 'Waiting to upload')");
        $purchaseAgreement = PurchaseAgreement::find($addendum->purchase_agreement_id);

        $lastIndex = count($addendumList) - 1;
        $data = [];
        foreach ($addendumList as $index => $addm) {
            if ($index === $lastIndex) {
                array_push($data, [
                    "id" => $addm->id,
                    "title" => "Amandemen ".$addm->queue,
                    "type" => "addendum",
                    "active" => true,
                ]);
            } else {
                array_push($data, [
                    "id" => $addm->id,
                    "title" => "Amandemen ".$addm->queue,
                    "type" => "addendum",
                    "active" => false,
                ]);
            }
        }

        array_unshift($data, [
            "id" => $purchaseAgreement->id,
            "title" => "PJB",
            "type" => "pjb",
            "active" => false,
        ]);

        return response()->json([
            "data" => $data
        ]);
    }

    public function getListDocument(Request $request, $id) {
        $type = $request->type;

        $trxData = null;
        if ($type === "addendum") {
            $trxData = Addendum::where("id", $id)->first();
            $name = "PJB Amandemen";
        } else {
            $trxData = PurchaseAgreement::where("id", $id)->first();
            $name = "PJB";
        }

        if (!$trxData) {
            return response()->json([
                "message" => "Data not found"
            ], 404);
        }

        $file = [];

        if ($trxData->status === "Fully Approved" || $trxData->status === "Waiting to upload") {
            $file[] = [
                "name" => $name,
                "filename" => $trxData->file_pjb_sign_bod
            ];
        } else if($trxData->status === "Completed") {
            $file[] = [
                "name" => $name,
                "filename" => $trxData->file_pjb_sign_customer
            ];
        }

        if ($trxData->queue) {
            $file[] = [
                "name" => "PJB",
                "filename" => $trxData->purchase_agreement->file_pjb_sign_customer
            ];
        }

        return response()->json([
            "data" => $file
        ]);

    }

/////// enhancement /////////////////////////////////////////////////////////////////

    function getSubmitterPJB(Request $request) {
        $parameter = $request->all();
        $get_data = DB::connection('crm')
            ->select("SELECT `ms_users`.`id`, `ms_users`.`sname`
                FROM `main-db`.`ms_users`
                JOIN `crm-db`.`trx_purchase_agreements` on `ms_users`.`id` = `trx_purchase_agreements`.`created_by`"
            );
        $return_data = array();
        foreach ($get_data as $data) {
            if (isset($return_data[$data->id])) {
            } else {
                $return_data[$data->id] = array(
                    'id' => $data->id,
                    'name' => $data->sname
                );
            }
            
        }
        return response()->json(['status' => 200, 'values' => array_values($return_data)]);
    }

    function getCustomerPJB(Request $request) {
        $parameter = $request->all();
        $get_data = DB::connection('crm')
            ->select("SELECT `ms_users`.`id`, `ms_users`.`sname`
                FROM `main-db`.`ms_users`
                JOIN `crm-db`.`trx_purchase_agreements` on `ms_users`.`id` = `trx_purchase_agreements`.`created_by`
                WHERE `ms_users`.`sname` LIKE '%" . strtoupper($parameter['value']) . "%' OR `ms_users`.`username` LIKE '%" . $parameter['value'] . "%'"
            );
        $return_data = array();
        foreach ($get_data as $data) {
            if (isset($return_data[$data->id])) {
            } else {
                $return_data[$data->id] = array(
                    'id' => $data->id,
                    'name' => $data->sname
                );
            }
            
        }
        return array_values($return_data);
    }

    public function getDataPJBExcel(Request $request) {
        $parameter = $request->all();
        $return_data = array();

        $date_start = date('Y-m-d', strtotime($parameter['date_start']));
        $date_end = date('Y-m-d', strtotime($parameter['date_end']));

        $get_data = PurchaseAgreement::where('request_date', '>=', $date_start)
                                     ->where('request_date', '<=', $date_end)
                                     ->get();

        foreach ($get_data as $data) {
            $submitter = Employee::where('user_id', '=', $data->created_by)->first();
            $customer = Customer::where('id', '=', $data->customer_id)->first();
            $quote = Quote::join('trx_quote_products', 'trx_quotes.id', '=', 'trx_quote_products.quote_id')
                          ->where('trx_quotes.id', '=', $data->quote_id)->first();

            $totalUnit = PurchaseAgreementProduct::where("purchase_agreement_id", $data->id)->sum("quantity");
            if ($totalUnit > 1) {
                $grouping = DB::table('crm-db.trx_purchase_agreement_products')
                    ->select('estimate_delivery', DB::raw('SUM(quantity) as total_quantity'))
                    ->where('purchase_agreement_id', $data->id)
                    ->groupBy('estimate_delivery')
                    ->orderBy('estimate_delivery')
                    ->get();
                $groupingString = $grouping->map(function ($item) {
                    return "{$item->total_quantity} Unit " . $this->convertDateIntoIndonesianFormat($item->estimate_delivery) . "";
                })->implode(' , ');
            } else {
                $groupingString = $data->products->first()->estimate_delivery;
            }

            $return_data[] = array(
                'request_by' => $submitter->full_name,
                'request_date' => $data->created_at,
                'nama_pembeli' => $customer->company_name,
                'nama_produk' => $quote->product_name,
                'pjb_id' => $data->agreement_number,
                'status' => $data->latest_status,
                'waktu_penyerahan' => $this->convertWeeksToWorkdays($data->leadtime_production).' Hari Kerja terhitung sejak tanggal terakhir diterimanya dan ditandatanganinya Dokumen Perjanjian, Purchase Order, Drawing dan/atau Down Payment oleh Penjual. <br> ('.$groupingString.')'
            );
        }

        return $return_data;

        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();

        // Add data to the worksheet
        $worksheet->fromArray([
            ['Request By', 'Request Date', 'Nama Pembeli', 'Nama Produk', 'PJB ID', 'Status', 'Waktu Penyerahan'],
            ...$return_data,
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:G1')->applyFromArray($headerStyle);

        $writer = new Xlsx($workbook);  

        // Set headers to force download the Excel file
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename=Employee Worktime Template.xlsx');
        header('Cache-Control: max-age=0');

        $writer->save('php://output');
        exit;
    }

    public function getAllProducts(Request $request)
    {
        $products = Quote::join('trx_quote_products', 'trx_quotes.id', '=', 'trx_quote_products.quote_id')
            ->select('trx_quote_products.id', 'trx_quote_products.product_name', 'trx_quote_products.quote_id')
            ->get();

        if ($products->isEmpty()) {
            return response()->json(['status' => 404, 'message' => 'No products found'], 404);
        }

        $return_data = $products->map(function ($product) {
            return [
                'id' => $product->id,
                'product_name' => $product->product_name,
            ];
        });

        return response()->json(['status' => 200, 'values' => array_values($return_data->toArray())], 200);
    }



    public function getAllCompany(Request $request)
    {
        $customers = Customer::select('id', 'company_name')->get();
    
        if ($customers->isEmpty()) {
            return response()->json(['status' => 404, 'message' => 'No companies found'], 404);
        }
    
        $return_data = $customers->map(function ($customer) {
            return [
                'id' => $customer->id,
                'company_name' => $customer->company_name,
            ];
        });
    
        return response()->json(['status' => 200, 'values' => array_values($return_data->toArray())], 200);
    }
    

    public function FilterSalesPJB(Request $request) {

    
    }
}
