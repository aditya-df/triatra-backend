<?php

namespace App\Http\Controllers\crm;

set_time_limit(0);
ini_set('memory_limit', '2G');

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Models\SystemConfig;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\Employee;
use App\Http\Models\WorkLocation;
use App\Http\Models\Customer;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Illuminate\Support\Facades\Log;

class QuotesController extends BaseController
{
    protected $globalController;
    use TransactionApprovalTrait;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

// start Sales Price
    public function saveApprovalQuote(Request $request) {
        date_default_timezone_set('Asia/Jakarta');
        $error_log = "error:call function & variable declaration";
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        
        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            // print_r($auth); exit();
            if (!isset($auth->original['error'])) {
                if (property_exists($auth, 'expiredAt')) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');

                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        if ($date_now < date('Ymd H:i:s', $date)) {

                            $opportunity_id_crm = $parameter['opportunity_id_crm'];
                            $quote_number_id_crm = $parameter['quote_number_id_crm'];
                            $quote_id_crm = $parameter['quote_id_crm'];
                            $quote_no_crm = $parameter['quote_no_crm'];
                            $quote_name_crm = $parameter['quote_name_crm'];
                            $quote_description = $parameter['quote_description'];
                            $business_type = $parameter['business_type'];
                            $transaction_type = $parameter['transaction_type'];
                            $transaction_sub_type = $parameter['transaction_sub_type'];
                            $service_category = $parameter['service_category'];
                            $job_type = $parameter['job_type'];
                            $topic = $parameter['topic'];
                            $currency = $parameter['currency'];
                            $serial_number = $parameter['serial_number'];
                            $total_cogs = $parameter['total_cogs'];
                            $total_bottom_price = $parameter['total_bottom_price'];
                            $total_standard_price = $parameter['total_standard_price'];
                            $total_sales_price = $parameter['total_sales_price'];
                            $total_tax = $parameter['total_tax'];
                            $total_extended_amount = $parameter['total_extended_amount'];
                            $total_discount = $parameter['total_discount'];
                            $total_gp_margin_sales_price = $parameter['total_gp_margin_sales_price'];
                            $total_gp_margin_standard_price = $parameter['total_gp_margin_standard_price'];
                            $total_gp_margin_bottom_price = $parameter['total_gp_margin_bottom_price'];
                            $approval_process_sales_price = strtoupper($parameter['approval_process_sales_price']);
                            $quote_status_crm = $parameter['quote_status_crm'];
                            $quote_status_reason_crm = $parameter['quote_status_reason_crm'];

                            $owner = $parameter["owner"];
                            $sold_to_party = $parameter["sold_to_party"];
                            $site = $parameter["site"];

                            $save_quote = new Quote;

                            $save_quote->opportunity_id_crm = $opportunity_id_crm;
                            $save_quote->quote_number_id_crm = $quote_number_id_crm;
                            $save_quote->quote_id_crm = $quote_id_crm;
                            $save_quote->quote_no_crm = $quote_no_crm;
                            $save_quote->quote_name_crm = $quote_name_crm;
                            $save_quote->quote_description = $quote_description;
                            $save_quote->business_type = $business_type;
                            $save_quote->transaction_type = $transaction_type;
                            $save_quote->transaction_sub_type = $transaction_sub_type;
                            $save_quote->service_category = $service_category;
                            $save_quote->job_type = $job_type;
                            $save_quote->topic = $topic;
                            $save_quote->currency = $currency;
                            $save_quote->serial_number = $serial_number;
                            $save_quote->total_cogs = $total_cogs;
                            $save_quote->total_bottom_price = $total_bottom_price;
                            $save_quote->total_standard_price = $total_standard_price;
                            $save_quote->total_sales_price = $total_sales_price;
                            $save_quote->total_tax = $total_tax;
                            $save_quote->total_extended_amount = $total_extended_amount;
                            $save_quote->total_discount = $total_discount;
                            $save_quote->total_gp_margin_sales_price = $total_gp_margin_sales_price;
                            $save_quote->total_gp_margin_standard_price = $total_gp_margin_standard_price;
                            $save_quote->total_gp_margin_bottom_price = $total_gp_margin_bottom_price;
                            $save_quote->approval_process_sales_price = $approval_process_sales_price;
                            $save_quote->quote_status_crm = $quote_status_crm;
                            $save_quote->quote_status_reason_crm = $quote_status_reason_crm;

                            $get_emp = Employee::where('nrp', '=', $owner)->first();
                            if ($get_emp) {
                                $save_quote->employee_id = $get_emp->id;
                                $save_quote->created_by = $get_emp->user_id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Employee not found!, please check owner input";
                                
                                return response()->json(['data' => $data], 200);
                            }

                            $get_cus = Customer::where('code', '=', $sold_to_party)->first();
                            if ($get_cus) {
                                $save_quote->customer_id = $get_cus->id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Customer not found!, please check sold_to_party input";
                                
                                return response()->json(['data' => $data], 200);
                            }

                            $get_work_loc = WorkLocation::where('sname', 'LIKE', $site.'%')->first();
                            if ($get_work_loc) {
                                $save_quote->work_location_id = $get_work_loc->id;
                            } else {
                                $data['result'] = 'error';
                                $data['message'] = "Work Location not found!, please check site input";
                                
                                return response()->json(['data' => $data], 200);
                            }
                            
                            if (isset($parameter["material_group"])) {
                                $save_quote->material_group = $parameter["material_group"];
                            }
                            
                            $save_quote->latest_status = "Submitted";
                            

                            if ($save_quote->save()) {
                                $position_name = explode(', ', $approval_process_sales_price);
                                $position = $position_name[0];
                                
                                $bodyMail = "
                                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p>Dear ".$position.",</p>
                                                    <p>Please review and approve the sales price for the following quote, as the sales price is below the standard:</p>

                                                    <div style='display: flex; align-items: center; margin-bottom: 20px;'>
                                                          <img src='https://ui-avatars.com/api/?name=" . $save_quote->employee->full_name . "&background=A0A2CE&color=fff' 
                                                            alt='".$save_quote->employee->full_name."' 
                                                            style='border-radius: 50%; width: 48px; height: 48px; margin-right: 10px;'>
                                                        <div>
                                                            <strong style='display: block;'>".$save_quote->employee->full_name."</strong>
                                                            <span style='color: #888;'>Requester</span>
                                                        </div>
                                                    </div>

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>Request Detail:</h3>
                                                        <table style='width: 100%; border-collapse: collapse; background-color: #FFFFFF; border-radius: 8px; overflow: hidden;'>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Quote</th>
                                                                <td style='padding: 10px;'>".$save_quote->quote_no_crm."</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Requester</th>
                                                                <td style='padding: 10px;'>".$save_quote->employee->full_name."</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Datetime</th>
                                                                <td style='padding: 10px;'>".$save_quote->created_at."</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Transaction Type</th>
                                                                <td style='padding: 10px;'>".$save_quote->transaction_type."</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Opportunity Topic</th>
                                                                <td style='padding: 10px;'>".$save_quote->topic."</td>
                                                            </tr>
                                                            <tr>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Sold to Party</th>
                                                                <td style='padding: 10px;'>".$save_quote->customer->company_name."</td>
                                                            </tr>
                                                            <tr style='background-color: #f0f0f0;'>
                                                                <th style='text-align: left; padding: 10px; font-weight: normal;'>Site Triatra</th>
                                                                <td style='padding: 10px;'>".$save_quote->workLocation->sname."</td>
                                                            </tr>
                                                            <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Standard Price</th>
                                                            <td style='padding: 10px;'> ".$save_quote->currency . " " . number_format($save_quote->total_standard_price, 2)." </td>
                                                        </tr>
                                                        <tr style='background-color: #f0f0f0;'>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total Sales Price</th>
                                                            <td style='padding: 10px;'> ".$save_quote->currency . " " . number_format($save_quote->total_sales_price, 2)." </td>
                                                        </tr>
                                                        <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %GP Standard Price</th>
                                                            <td style='padding: 10px;'> ".number_format($save_quote->total_gp_margin_standard_price, 2)." %</td>
                                                        </tr>
                                                        <tr style='background-color: #f0f0f0;'>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %Discount</th>
                                                            <td style='padding: 10px;'> ".number_format($save_quote->total_discount, 2)." %</td>
                                                        </tr>
                                                        <tr>
                                                            <th style='text-align: left; padding: 10px; font-weight: normal;'>Total %GP Sales Price</th>
                                                            <td style='padding: 10px;'> ".number_format($save_quote->total_gp_margin_sales_price, 2)." %</td>
                                                        </tr>
                                                        </table>
                                                    </div>

                                                    <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; text-align: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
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

                                if ($transaction_type == 'Contract Part' || $transaction_type == 'Contract Service') {
                                    $work_loc_to_apv = 25;
                                } else {
                                    $work_loc_to_apv = $get_work_loc->id;
                                }


                                $san = $this->addnewApproval('Sales Price '.$transaction_type, $get_emp->user_id, $get_emp->user_id,  $get_emp->id, $work_loc_to_apv, date('Y-m-d'), $save_quote->id, 1, $bodyMail);
                                
                                if (!$san['status']) {
                                    Quote::find($save_quote->id)->delete();
                                    // return response()->json(['status' => 500, 'values' => $san]); 
                                    $data['result'] = 'error';
                                    $data['message'] = $san['values'];
                                    return response()->json(['data' => $data], 200);
                                }

                                $existingData = Quote::findOrFail($save_quote->id);
                                $existingData->approval_id = $san['values']->id;

                                // Kirim notifikasi
                                $this->sendFCMNotification(
                                    $existingData->approval->employee->user->fcm_token, 
                                    'Please review and approve the sales price for quote ' . $save_quote->quote_no_crm
                                );

                                // Start Add Notification mobile dikantor
                                $QuoteNumber = $existingData->quote_number_id_crm;
                                $SalesName = $existingData->employee->full_name;
                                $nameExplode = explode(' ', $SalesName);
                                $SalesName = $nameExplode[0];
                                $Type = $existingData->transaction_type;
                                $subject = 'RequestApproval-SalesPrice-' .$QuoteNumber. '-' .$SalesName. '-' .$Type;
                                
                                $userId = $existingData->approval->employee->user->id;
                                $message = $subject;
                                $url = '/approval-sales-price';
                                
                                $this->addNotification($userId, $message, $url);
                                // End Add Notification mobile dikantor

                                $existingData->save();

                                $item_product = $parameter["items"];
                                for ($i=0; $i < count($item_product); $i++) {
                                    $product_name = $item_product[$i]['product_name'];
                                    $part_number = $item_product[$i]['part_number'];
                                    $material_type = $item_product[$i]['material_type'];
                                    $storage_location = $item_product[$i]['storage_location'];
                                    $quote_product_id_crm = $item_product[$i]['quote_product_id_crm'];
                                    $quote_product_reference = $item_product[$i]['quote_product_reference'];
                                    $currency_product = $item_product[$i]['currency_product'];
                                    $quantity = $item_product[$i]['quantity'];
                                    $customer_material_number = $item_product[$i]['customer_material_number'];
                                    $product_description = $item_product[$i]['product_description'];
                                    $serial_number_product = $item_product[$i]['serial_number_product'];
                                    $cogs = $item_product[$i]['cogs'];
                                    $bottom_price = $item_product[$i]['bottom_price'];
                                    $standard_price = $item_product[$i]['standard_price'];
                                    $sales_price = $item_product[$i]['sales_price'];
                                    $amount_bottom_price = $item_product[$i]['amount_bottom_price'];
                                    $amount_standard_price = $item_product[$i]['amount_standard_price'];
                                    $amount_sales_price = $item_product[$i]['amount_sales_price'];
                                    $tax = $item_product[$i]['tax'];
                                    $extended_amount = $item_product[$i]['extended_amount'];
                                    $gp_margin_standard_price = $item_product[$i]['gp_margin_standard_price'];
                                    $gp_margin_bottom_price = $item_product[$i]['gp_margin_bottom_price'];
                                    $gp_margin_sales_price = $item_product[$i]['gp_margin_sales_price'];
                                    $discount = $item_product[$i]['discount'];
                                    $pricing_date = $item_product[$i]['pricing_date']; 

                                    $save_quote_product = new QuoteProduct;
                                    $save_quote_product->quote_id = $save_quote->id;
                                    
                                    $save_quote_product->product_name = $product_name;
                                    $save_quote_product->part_number = $part_number;
                                    $save_quote_product->material_type = $material_type;
                                    $save_quote_product->storage_location = $storage_location;
                                    $save_quote_product->quote_product_id_crm = $quote_product_id_crm;
                                    $save_quote_product->quote_product_reference = $quote_product_reference;
                                    $save_quote_product->currency_product = $currency_product;
                                    $save_quote_product->quantity = $quantity;
                                    $save_quote_product->customer_material_number = $customer_material_number;
                                    $save_quote_product->product_description = $product_description;
                                    $save_quote_product->serial_number_product = $serial_number_product;
                                    $save_quote_product->cogs = $cogs;
                                    $save_quote_product->bottom_price = $bottom_price;
                                    $save_quote_product->standard_price = $standard_price;
                                    $save_quote_product->sales_price = $sales_price;
                                    $save_quote_product->amount_bottom_price = $amount_bottom_price;
                                    $save_quote_product->amount_standard_price = $amount_standard_price;
                                    $save_quote_product->amount_sales_price = $amount_sales_price;
                                    $save_quote_product->tax = $tax;
                                    $save_quote_product->extended_amount = $extended_amount;
                                    $save_quote_product->gp_margin_standard_price = $gp_margin_standard_price;
                                    $save_quote_product->gp_margin_bottom_price = $gp_margin_bottom_price;
                                    $save_quote_product->gp_margin_sales_price = $gp_margin_sales_price;
                                    $save_quote_product->discount = $discount;
                                    $save_quote_product->pricing_date = $pricing_date;

                                    if (isset($item_product[$i]["material_group_product"])) {
                                        $save_quote_product->material_group_product = $item_product[$i]["material_group_product"];
                                    }

                                    $save_quote_product->created_by = $save_quote->created_by;
                                    $save_quote_product->save();
                                }

                                $data['result'] = $save_quote->id;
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
            'data'    => $data
        ], 200);

    }

    public function listTypeSalesPrice(Request $request) {
        $data = $request->all();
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
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        
        $ora_id = $data_user['findOra']->id;
        
        // $ora_id = 3546;

        $get_list = SystemConfig::where('id', '=', 67)->first();
        $exp_datas = explode(',', str_replace("_", " ", $get_list->value));
        $return_values = array();
        for ($i=0; $i < count($exp_datas); $i++) { 
            $data = explode('~', $exp_datas[$i]);


            $query = "SELECT count(*) as total
                        FROM `crm-db`.trx_quotes as q
                        JOIN `main-db`.trx_approvals as a on q.approval_id = a.id
                        WHERE a.processed = 'waiting' AND a.ora_id = $ora_id AND lower(q.transaction_type) = '$data[1]'";

            $count_data = DB::connection('main')->select($query);

            $return_values[] = array(
                'label' => $data[1],
                'url' => $data[0],
                'count' => $count_data[0]->total
            );
        }

        return response()->json(['status' => 200, 'values' => $return_values]);

    }


    public function detailSalesPrice(Request $request) {
        $data = $request->all();
        
        $quote_id = explode(",", $data['quote_id']);
        
        $query = Quote::whereIn('id', $quote_id)->get()->toArray();

        for ($i=0; $i < count($query); $i++) { 
            $data_detail = QuoteProduct::where('quote_id', '=', $query[$i]['id'])->get()->toArray();
            $owner = Employee::select('nrp', 'full_name')->where('id', '=', $query[$i]['employee_id'])->get()->toArray();
            $site = WorkLocation::select('sname')->where('id', '=', $query[$i]['work_location_id'])->get()->toArray();
            $customer = Customer::select('company_name')->where('id', '=', $query[$i]['customer_id'])->get()->toArray();

            $query[$i]['products'] = $data_detail;
            $query[$i]['owner'] = $owner;
            $query[$i]['site'] = $site;
            $query[$i]['customer'] = $customer;
        }
        

        return response()->json(['status' => 200, 'values' => $query]);
    }

    public function detailProductSalesPrice(Request $request) {
        $data = $request->all();
        
        $query = QuoteProduct::where('id', '=', $data['quote_product_id'])->get()->toArray();

        return response()->json(['status' => 200, 'values' => $query]);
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

    
    private function sendFCMNotification($token, $message) {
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
// end Sales Price

// start Price Calculation Request
    public function dataSerialNumber(Request $request) {
        date_default_timezone_set('Asia/Jakarta');
        $error_log = "error:call function & variable declaration";
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        
        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            // print_r($auth); exit();
            if (!isset($auth->original['error'])) {
                if (property_exists($auth, 'expiredAt')) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');

                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        if ($date_now < date('Ymd H:i:s', $date)) {
                            if (isset($_GET['area_code'])) {
                                $area_code = $_GET['area_code'];

                                if (preg_match('/^\d{4}$/', $area_code)) {
                                    
                                } else {
                                    $data['message'] = 'Please fill Area Code with Correct Code';        
                                    $data['result'] = [];
                                    return response()->json([
                                        'data'    => $data
                                    ], 200);
                                }

                            } else {
                                $area_code = '';
                            }
                            
                            try {
                                $result = $this->globalController->get_info_sn($_GET['serial_number'], $area_code);
                                
                                if ($result == 'Data Serial Number Not Found') {
                                    $data['message'] = $result;        
                                    $data['result'] = [];
                                } else {
                                    $data['message'] = 'Successfully processed!';        
                                    $data['result'] = $result;
                                }
                                
                                return response()->json([
                                    'data'    => $data
                                ], 200);
                            } catch (\Throwable $th) {
                                $data['message'] = 'Somethings Error';        
                                $data['result'] = $th;
                                return response()->json([
                                    'data'    => $data
                                ], 500);
                                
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
            'data'    => $data
        ], 200);
        
    }
// end Price Calculation Request
    
}
