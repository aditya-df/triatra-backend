<?php

namespace App\Http\Controllers\crm;

set_time_limit(0);
ini_set('memory_limit', '2G');
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Controllers\GlobalController;
use App\Models\SystemConfig;

class OpportunitiesController extends BaseController
{
    protected $globalController;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

    public function getReport(Request $request, $month, $year) {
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

                    if ($auth->nrp == 'EAN3W4QJ') {
                        if ($date_now < date('Ymd H:i:s', $date)) {
                            $status_token = 'on_process';
                            $limit_loop = 0;
                            while ($status_token == 'on_process' && $limit_loop < 10) {
                                $get_token_crm = $this->globalController->get_token_crm();
                                if ($get_token_crm != 'failed get token') {
                                    $status_token = 'finish';
                                    // break;
                                }
                                $limit_loop++;
                            }

                            // return $get_token_crm;

                            if ($status_token == 'finish') {
                                // Do something with the response (e.g., display or process it)
                                $token = $get_token_crm;
                                $date_start = date('Y-m-d', strtotime($year.'-'.$month.'-01'));

                                $date_end = date('Y-m-d', strtotime($date_start.'last day of this month'));
                                
                                $date_filter = 'createdon+ge+'.$date_start.'T00:00:00Z+and+createdon+le+'.$date_end.'T23:59:59Z';
                                
                                //get oppty status list
                                $url_get_oppty_crm = SystemConfig::where('id', '48')->first()->value; //dev&prod
                                $url_get_oppty_crm = str_replace('<date_filter>', $date_filter, $url_get_oppty_crm);
                                // echo $url_get_oppty_crm; exit();
                                
                                $ch = curl_init();

                                curl_setopt($ch, CURLOPT_URL, $url_get_oppty_crm);
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($ch, CURLOPT_HTTPGET, true);
                                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                    'Content-type: application/json',
                                    'Authorization: Bearer '.$token
                                ));

                                $response = curl_exec($ch);
                                if (curl_errno($ch)) {
                                    echo 'cURL error: ' . curl_error($ch);
                                }

                                curl_close($ch);
                                $decode = json_decode($response);
                                // print_r($response); exit();

                                $data_owner = $this->get_owner($token);


                                $result = array();
                                $queue = 0;
                                foreach ($decode->value as $value) {
                                    $get_data_emp = $this->get_fullname($data_owner, $value->_ownerid_value);

                                    $result[$queue]['device_data'] = $value->opportunityid;
                                    $result[$queue]['oppty_no'] = $value->kre_opportunityid;
                                    $result[$queue]['topic'] = $value->name;
                                    $result[$queue]['created_on'] = $value->createdon;

                                    $result[$queue]['owner'] = $get_data_emp['fullname'];

                                    $result[$queue]['actual_revenue'] = $value->actualvalue;
                                    $result[$queue]['currency'] = $value->transactioncurrencyid->isocurrencycode;
                                    $result[$queue]['account'] = $value->parentaccountid->name;

                                    switch ($value->kre_approvalstatus) {
                                        case '1':
                                            $approval_status = 'New';
                                            break;
                                        case '2':
                                            $approval_status = 'Submitted';
                                            break;
                                        case '3':
                                            $approval_status = 'Approved by Marketing Manager';
                                            break;
                                        case '4':
                                            $approval_status = 'Approved by Sales Manager';
                                            break;
                                        case '5':
                                            $approval_status = 'Rejected';
                                            break;
                                        default:
                                            $approval_status = null;
                                            break;
                                    }

                                    $result[$queue]['approval_status'] = $approval_status;
                                    $result[$queue]['ppn'] = $value->kre_ppn;

                                    switch ($value->kre_servicetype) {
                                        case '1':
                                            $service_type = 'Job Order';
                                            break;
                                        case '2':
                                            $service_type = 'Contract Service';
                                            break;
                                        case '3':
                                            $service_type = 'Ordinary';
                                            break;
                                        case '4':
                                            $service_type = 'GOH';
                                            break;
                                        default:
                                            $service_type = null;
                                            break;
                                    }
                                    
                                    $result[$queue]['service_type'] = $service_type;
                                    
                                    switch ($value->kre_spareparttype) {
                                        case '1':
                                            $spare_part_type = 'Direct Part';
                                            break;
                                        case '2':
                                            $spare_part_type = 'Contract Sparepart';
                                            break;
                                        case '3':
                                            $spare_part_type = 'Direct Component';
                                            break;
                                        default:
                                            $spare_part_type = null;
                                            break;
                                    }
                                    
                                    $result[$queue]['spare_part_type'] = $spare_part_type;

                                    switch ($value->kre_staging) {
                                        case '1':
                                            $staging = 'Forecast (N+2)';
                                            break;
                                        case '2':
                                            $staging = 'Potential (N+1)';
                                            break;
                                        case '3':
                                            $staging = 'Hot Prospect (N)';
                                            break;
                                        case '4':
                                            $staging = 'Close Won';
                                            break;
                                        case '5':
                                            $staging = 'Close Lost';
                                            break;
                                        case '6':
                                            $staging = 'Close Lost Back to Potential';
                                            break;
                                        case '7':
                                            $staging = 'Cancel Quotation';
                                            break;
                                        default:
                                            $staging = null;
                                            break;
                                    }

                                    $result[$queue]['staging'] = $staging;

                                    switch ($value->kre_transactiontype) {
                                        case '1':
                                            $transaction_type = 'Unit';
                                            break;
                                        case '2':
                                            $transaction_type = 'Part';
                                            break;
                                        case '3':
                                            $transaction_type = 'Service';
                                            break;
                                        case '4':
                                            $transaction_type = 'Switching';
                                            break;
                                        default:
                                            $transaction_type = null;
                                            break;
                                    }

                                    $result[$queue]['transaction_type'] = $transaction_type;

                                    $sales_office = null;
                                    if (($value->kre_salesoffice)) {
                                        $sales_office = $value->kre_salesoffice->kre_sales_office_code.' - '.$value->kre_salesoffice->kre_sales_office_name;
                                    }

                                    $result[$queue]['sales_office'] = $sales_office;
                                    $result[$queue]['sales_manager'] = $get_data_emp['sales_manager'];

                                    switch ($value->kre_is_new_customer) {
                                        case '0':
                                            $new_customer = 'No';
                                            break;
                                        case '1':
                                            $new_customer = 'Yes';
                                            break;
                                        default:
                                            $new_customer = null;
                                            break;
                                    }

                                    $result[$queue]['new_customer'] = $new_customer;

                                    switch ($value->kre_business_sector) {
                                        case '0':
                                            $business_sector = 'Coal Mining';
                                            break;
                                        case '1':
                                            $business_sector = 'Non Coal Mining';
                                            break;
                                        case '2':
                                            $business_sector = 'Non Mining';
                                            break;
                                        default:
                                            $business_sector = null;
                                            break;
                                    }

                                    $result[$queue]['business_sector'] = $business_sector;

                                    switch ($value->kre_business_segment) {
                                        case '0':
                                            $business_segment = 'Mining';
                                            break;
                                        case '1':
                                            $business_segment = 'Industrial, Construction & Logistic';
                                            break;
                                        case '2':
                                            $business_segment = 'Forestry & Agro';
                                            break;
                                        case '3':
                                            $business_segment = 'Overseas';
                                            break;
                                        case '4':
                                            $business_segment = 'Truck & Bus';
                                            break;
                                        case '5':
                                            $business_segment = 'Rental';
                                            break;
                                        default:
                                            $business_segment = null;
                                            break;
                                    }

                                    $result[$queue]['business_segment'] = $business_segment;
                                    $result[$queue]['estimatedclosedate'] = $value->estimatedclosedate;
                                    $result[$queue]['actualclosedate'] = $value->actualclosedate;
                                    $result[$queue]['estimatedrevenue'] = $value->estimatedvalue;

                                    switch ($value->kre_unittype) {
                                        case '1':
                                            $result[$queue]['unittype'] = 'Standard Product';
                                            break;
                                        case '2':
                                            $result[$queue]['unittype'] = 'Custom Product';
                                            break;
                                        default:
                                            $result[$queue]['unittype'] = '';
                                            break;
                                    }

                                    if ($value->kre_quotegenerated == true) {
                                        $result[$queue]['quotegenerated'] = 'Quoted';
                                    } else {
                                        $result[$queue]['quotegenerated'] = 'Unquoted';
                                    }


                                    switch ($value->statuscode) {
                                        case '1':
                                            $result[$queue]['statusreason'] = 'In Progress';
                                            break;
                                        case '2':
                                            $result[$queue]['statusreason'] = 'On Hold';
                                            break;
                                        case '3':
                                            $result[$queue]['statusreason'] = 'Won';
                                            break;
                                        case '4':
                                            $result[$queue]['statusreason'] = 'Data Input Error';
                                            break;
                                        case '5':
                                            $result[$queue]['statusreason'] = 'Product Spec';
                                            break;
                                        case '168.500.000':
                                            $result[$queue]['statusreason'] = 'Lead Time Delivery';
                                            break;
                                        case '168.500.001':
                                            $result[$queue]['statusreason'] = 'Project Cancelled';
                                            break;
                                        case '168.500.002':
                                            $result[$queue]['statusreason'] = 'Administration';
                                            break;
                                        case '168.500.003':
                                            $result[$queue]['statusreason'] = 'Regulation';
                                            break;
                                        case '168.500.004':
                                            $result[$queue]['statusreason'] = 'Regulation';
                                            break;
                                        case '168.500.005':
                                            $result[$queue]['statusreason'] = 'Price';
                                            break;
                                        case '168.500.006':
                                            $result[$queue]['statusreason'] = 'Other';
                                            break;
                                        case '168.500.007':
                                            $result[$queue]['statusreason'] = 'Project Pending';
                                            break;
                                        case '168.500.008':
                                            $result[$queue]['statusreason'] = 'Close Lost Unspecified';
                                            break;
                                        default:
                                            $result[$queue]['statusreason'] = '';
                                            break;
                                    }

                                    switch ($value->kre_flag) {
                                        case '0':
                                            $result[$queue]['flag'] = 'Manual';
                                            break;
                                        case '1':
                                            $result[$queue]['flag'] = 'Integration';
                                            break;
                                        case '2':
                                            $result[$queue]['flag'] = 'TSM';
                                            break;
                                        case '167.490.000':
                                            $result[$queue]['flag'] = 'Minex';
                                            break;
                                        default:
                                            $result[$queue]['flag'] = '';
                                            break;
                                    }


                                    $queue++;
                                }

                                
                                // print_r($decode->value);
                                $data['result'] = $result;
                                $data['message'] = 'Successfully processed!';
                            }
                        } else {
                            $data['result'] = NULL;
                            $data['message'] = 'Token Expired!';
                        }
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'Access Denied!';
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Token verification is wrong!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json([
            'data'    => $data
        ], 200);

    }

    public function get_fullname($array, $owner_id) {
        // Menggunakan array_filter untuk memfilter array berdasarkan owner_id
        $filteredArray = array_filter($array, function($item) use ($owner_id) {
            return $item['owner_id'] === $owner_id;
        });

        // Mengembalikan fullname jika ditemukan, atau null jika tidak ditemukan
        if (!empty($filteredArray)) {
            $filteredItem = array_shift($filteredArray); // Mengambil elemen pertama dari hasil filter
            return $filteredItem;
        }
        return null;
    }

    public function get_owner($token) {
        $url_get_owner_oppty = SystemConfig::where('id', '49')->first()->value; //dev&prod
        
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url_get_owner_oppty);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer '.$token
        ));

        $response2 = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'cURL error: ' . curl_error($ch);
        }

        curl_close($ch);
        $decode2 = json_decode($response2);

        $data_manager = $this->get_data_manager($token);

        $queue = 0;
        $result = array();
        foreach ($decode2->value as $value) {
            $result[$queue]['owner_id'] = $value->ownerid;
            $result[$queue]['fullname'] = $value->fullname;

            $result[$queue]['sales_manager'] = $this->get_manager($data_manager, $value->_kre_salesmanagerpic_value);

            $queue++;
        }

        return $result;
    }

    public function get_manager($array, $employee_id) {
        // Menggunakan array_filter untuk memfilter array berdasarkan owner_id
        $filteredArray = array_filter($array, function($item) use ($employee_id) {
            return $item['employee_id'] === $employee_id;
        });

        // Mengembalikan fullname jika ditemukan, atau null jika tidak ditemukan
        if (!empty($filteredArray)) {
            $filteredItem = array_shift($filteredArray); // Mengambil elemen pertama dari hasil filter
            return $filteredItem['nrp'].' - '.$filteredItem['fullname'];
        }
        return null;
    }

    public function get_data_manager($token) {
        $url_get_owner_oppty = SystemConfig::where('id', '50')->first()->value; //dev&prod
        
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url_get_owner_oppty);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: application/json',
            'Authorization: Bearer '.$token
        ));

        $response2 = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'cURL error: ' . curl_error($ch);
        }

        curl_close($ch);
        $decode2 = json_decode($response2);

        $queue = 0;
        $result = array();
        foreach ($decode2->value as $value) {
            $result[$queue]['employee_id'] = $value->kre_employeeid;
            $result[$queue]['fullname'] = $value->kre_nrp;
            $result[$queue]['nrp'] = $value->kre_fullname;
            $queue++;
        }

        return $result;
    }
}
