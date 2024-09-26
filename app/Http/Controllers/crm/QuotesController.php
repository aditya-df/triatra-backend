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
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;

class QuotesController extends BaseController
{
    protected $globalController;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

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
                            
                            return $parameter;

                            $data['result'] = $result;
                            $data['message'] = 'Successfully processed!';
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
