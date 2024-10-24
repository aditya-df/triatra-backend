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

class CasesController extends BaseController
{
    protected $globalController;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

    public function getReport(Request $request) {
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
                                $date_start = date('Y-m-d', strtotime($_GET['date_start']));

                                $date_end = date('Y-m-d', strtotime($_GET['date_stop']));
                                
                                $date_filter = 'createdon+ge+'.$date_start.'T00:00:00Z+and+createdon+le+'.$date_end.'T23:59:59Z';
                                
                                //get oppty status list
                                $url_get_crm = SystemConfig::where('id', '74')->first()->value; //dev&prod
                                $url_replace_crm = str_replace('<date_filter>', $date_filter, $url_get_crm);
                                // echo $url_replace_crm; exit();
                                
                                $ch = curl_init();

                                curl_setopt($ch, CURLOPT_URL, $url_replace_crm);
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
                                // print_r($decode); exit();

                                $data_owner = $this->get_owner($token);
                                $data_customer = $this->get_customer($token);


                                $result = array();
                                $queue = 0;
                                foreach ($decode->value as $value) {
                                    $get_data_emp = $this->get_fullname($data_owner, $value->_ownerid_value);

                                    $result[$queue]['ticket_number'] = $value->ticketnumber;
                                    $result[$queue]['created_on'] = $value->createdon;
                                    $result[$queue]['promise_date'] = $value->kre_promisedate;
                                    $result[$queue]['resolved_date'] = $value->kre_resolveddate2;
                                    $result[$queue]['customer'] = $data_customer[$value->_customerid_value];
                                    
                                    if ($value->_kre_location_value == null) {
                                        $result[$queue]['location'] = null;
                                    } else {
                                        $result[$queue]['location'] = $value->kre_location->kre_name;
                                    }

                                    $result[$queue]['model_unit'] = $value->kre_modelunit;

                                    if ($value->_kre_serialnumber1_value == null) {
                                        $result[$queue]['serial_number'] = null;
                                    } else {
                                        $result[$queue]['serial_number'] = $value->kre_serialnumber1->kre_serialnumber;
                                    }
                                    
                                    $result[$queue]['theme_of_failure'] = $value->title;
                                    $result[$queue]['owner'] = $get_data_emp['fullname'];

                                    if ($value->_kre_problemparameter_value == null) {
                                        $result[$queue]['problem_parameter'] = null;
                                    } else {
                                        $result[$queue]['problem_parameter'] = $value->kre_problemparameter->kre_problemparameter;
                                    }

                                    switch ($value->tra_action) {
                                        case '1':
                                            $result[$queue]['action'] = 'Approve';
                                            break;
                                        case '0':
                                            $result[$queue]['action'] = 'Reject';
                                            break;
                                        default:
                                            $result[$queue]['action'] = '';
                                            break;
                                    }

                                    switch ($value->new_failurecategory) {
                                        case '1':
                                            $result[$queue]['failure_category'] = 'Structure';
                                            break;
                                        case '2':
                                            $result[$queue]['failure_category'] = 'System';
                                            break;
                                        default:
                                            $result[$queue]['failure_category'] = '';
                                            break;
                                    }

                                    switch ($value->tra_4m) {
                                        case '1':
                                            $result[$queue]['4m'] = 'Man';
                                            break;
                                        case '2':
                                            $result[$queue]['4m'] = 'Machine';
                                            break;
                                        case '3':
                                            $result[$queue]['4m'] = 'Methode';
                                            break;
                                        case '4':
                                            $result[$queue]['4m'] = 'Material';
                                            break;
                                        default:
                                            $result[$queue]['4m'] = '';
                                            break;
                                    }

                                    if ($value->_kre_complaintgroupcategory_value == null) {
                                        $result[$queue]['group_category'] = null;
                                    } else {
                                        $result[$queue]['group_category'] = $value->kre_complaintgroupcategory->kre_groupcategory;
                                    }

                                    if ($value->kre_complaintsubcategory == null) {
                                        $result[$queue]['sub_category'] = null;
                                    } else {
                                        $result[$queue]['sub_category'] = $value->kre_complaintsubcategory->kre_subcategory;
                                    }
                                    

                                    switch ($value->kre_warrantystatus) {
                                        case '1':
                                            $result[$queue]['warranty_status'] = 'Warranty';
                                            break;
                                        case '2':
                                            $result[$queue]['warranty_status'] = 'Out of Warranty';
                                            break;
                                        default:
                                            $result[$queue]['warranty_status'] = '';
                                            break;
                                    }

                                    $data_annotation = $this->get_annotation($token, $value->incidentid);

                                    $result[$queue]['annotation'] = $data_annotation;


                                    $queue++;
                                }

                                
                                // print_r($decode->value);
                                $data['message'] = 'Successfully processed!';
                                $data['result'] = $result;
                            }
                        } else {
                            $data['message'] = 'Token Expired!';
                            $data['result'] = NULL;
                        }
                    } else {
                        $data['message'] = 'Access Denied!';
                        $data['result'] = NULL;
                    }
                } else {
                    $data['message'] = 'Token verification is wrong!';
                    $data['result'] = NULL;
                }
            } else {
                $data['message'] = 'Token verification failed!';
                $data['result'] = NULL;
            }
        } else {
            $data['message'] = 'Authorization Required!';
            $data['result'] = NULL;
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

    public function get_customer($token) {
        $url_get_customer = SystemConfig::where('id', '75')->first()->value; //dev&prod
        
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url_get_customer);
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

        $result = array();
        foreach ($decode2->value as $value) {
            $result[$value->accountid] = $value->name;
        }

        return $result;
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

    public function get_annotation($token, $case_id) {
        $url_get_owner_oppty = SystemConfig::where('id', '76')->first()->value.$case_id; //dev&prod
        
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
            $result[$queue]['filename'] = $value->filename;
            $result[$queue]['createdon'] = $value->createdon;
            $result[$queue]['documentbody'] = $value->documentbody;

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
