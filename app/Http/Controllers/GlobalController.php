<?php
namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;

use Firebase\JWT\Key;
use Laravel\Lumen\Routing\Controller as BaseController;
use App\Models\SystemConfig;
use Firebase\JWT\JWT;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\User;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Flow;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use Illuminate\Support\Facades\Log;


class GlobalController extends BaseController
{
    protected $jwtKey;

    public function __construct()
    {
        $this->jwtKey = config('envconfig.jwt_secret');
    }

    /* digunakan untuk konversi UOM dan PARTNER dari SAP*/
    public function conversion($parameter)
    {
        $output = array();
        $index_array = array_keys($parameter);

        for ($i = 0; $i < count($index_array); $i++) {
            $value_array = strtoupper($parameter[$index_array[$i]]);

            switch (strtoupper($index_array[$i])) {
                case 'UOM':
                    $new_value = "";
                    switch ($value_array) {
                        case 'PC':
                            $new_value = "ST";
                            break;
                        case 'EU':
                            $new_value = "EE";
                            break;
                        case 'PAC':
                            $new_value = "PAK";
                            break;
                        case 'ST':
                            $new_value = "PC";
                            break;
                        default:
                            $new_value = $value_array;
                            break;
                    }
                    break;
                case 'PARTNER':
                    $new_value = "";
                    switch ($value_array) {
                        case 'SH':
                            $new_value = "WE";
                            break;
                        case 'SP':
                            $new_value = "AG";
                            break;
                        default:
                            $new_value = $value_array;
                            break;
                    }
                    break;

                default:
                    $new_value = "Not yet set parameter fuction for Convert";
                    break;
            }

            $output[$index_array[$i]] = $new_value;
        }

        return $output;
    }

    /* digunakan untuk mendapatkan Token untuk di tempelkan pada API CRM */
    public function get_token_crm()
    {
        $url_get_token = SystemConfig::where('id', '9')->first()->value;
        $grant_type = SystemConfig::where('id', '10')->first()->value;
        $client_id = SystemConfig::where('id', '11')->first()->value;
        $client_secret = SystemConfig::where('id', '12')->first()->value;
        $scope = SystemConfig::where('id', '13')->first()->value;
        // print_r($url_get_token);
        // exit();
        // $url = "https://login.microsoftonline.com/d020a731-a81e-4c38-a17d-2e07f7647cd9/oauth2/v2.0/token";
        $data = array(
            "grant_type" => $grant_type,
            "client_id" => $client_id,
            "client_secret" => $client_secret,
            "scope" => $scope
        );

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url_get_token);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/x-www-form-urlencoded'
        ));
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'cURL error: ' . curl_error($ch);
        }

        curl_close($ch);

        $decode = json_decode($response);
        if (isset($decode->access_token)) {
            $token = $decode->access_token;
            return $token;
        } else {
            return 'failed get token';
        }
    }

    /* digunakan untuk mendapatkan Token untuk di tempelkan pada API CRM TRIATRA */
    public function get_token_crm_triatra()
    {
        $url_get_token = SystemConfig::where('id', '68')->first()->value;
        $grant_type = SystemConfig::where('id', '10')->first()->value;
        $client_id = SystemConfig::where('id', '69')->first()->value;
        $client_secret = SystemConfig::where('id', '70')->first()->value;
        $scope = SystemConfig::where('id', '71')->first()->value;
        // print_r($url_get_token);
        // exit();
        // $url = "https://login.microsoftonline.com/d020a731-a81e-4c38-a17d-2e07f7647cd9/oauth2/v2.0/token";
        $data = array(
            "grant_type" => $grant_type,
            "client_id" => $client_id,
            "client_secret" => $client_secret,
            "scope" => $scope
        );

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url_get_token);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/x-www-form-urlencoded'
        ));
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'cURL error: ' . curl_error($ch);
        }

        curl_close($ch);

        $decode = json_decode($response);
        if (isset($decode->access_token)) {
            $token = $decode->access_token;
            return $token;
        } else {
            return 'failed get token';
        }
    }

    /* digunakan untuk pengecekkan Token API dikantor */
    public function auth($parameter)
    {
        try {
            $token = $parameter;

            if (!$token) {
                return response()->json(['error' => 'Token not provided'], 401);
            }

            $token = str_replace('Bearer ', '', $token);

            // Log::info('JWT_SECRET:', ['secret' => $this->jwtKey]);

            $decodedToken = JWT::decode($token, $this->jwtKey, ['HS256']);
            // $decodedToken = JWT::decode($token, new Key($this->jwtKey, 'HS256'));

            // print_r($decodedToken);

            return $decodedToken;
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 401);
        }
    }

    /* digunakan untuk mendapatkan informasi user aktif dari data User, Employee, Org Ass, Emp Worktime*/
    public function get_info_user($userId)
    {
        // find nrp
        $findNrp = user::where('id', $userId)->first();
        if (!$findNrp) {
            return array('status' => 500, 'values' => 'No User found!');
        }

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $findNrp->username)->first();
        if (!$findEmployee) {
            return array('status' => 500, 'values' => 'No employee found!');
        }

        // Check organization assignments
        $findOra = OrganizationAssignment::where([
            'employee_id' => $findEmployee->id,
            'default_ora' => true,
            'end_date'=> null
        ])->first();

        if (!$findOra) {
            return array('status' => 500, 'values' => 'No assignment found!');
        }

        $cur_date = date('Y-m-d');

        $findEwt = EmployeeWorktime::where('ora_id', $findOra->id)
            ->where('valid_from', '<=', $cur_date)
            ->where('valid_to', '>=', $cur_date)
            ->first();

        if (!$findEwt) {
            return array('status' => 500, 'values' => 'Your worktime not found, please contact superior or HC!');
        }

        $values = array(
            'status' => 200,
            'findNrp' => $findNrp,
            'findEmp' => $findEmployee,
            'findOra' => $findOra,
            'findEwt' => $findEwt
        );

        return $values;
    }

    /* digunakan untuk pengecekkan apakah workflow sudah termaintain di suatu area */
    public function check_workflow_area($type, $locationId)
    {
        $dateProcess = date('Y-m-d');

        $flow = Flow::where('flow_name', $type)->first();

        if (!$flow) {
            return ['status' => true, 'values' => '... contact IT now!', 'cek' => $type];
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
                return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'cek' => $type];
            }
        } else {
            return ['status' => true];
        }
    }

    /* digunakan untuk konversi tanggal dari upload excel yang bernilai angka bukan format tanggal */
    public function convert_date_from_excel($excelDate)
    {
        // Excel mendefinisikan 1 Januari 1900 sebagai hari pertama (nilai 1)
        // Jadi kita mulai dari 1 Januari 1900 dan menambahkan hari
        // - Mengurangi 1 hari karena Excel secara keliru menganggap 1900 adalah tahun kabisat
        // jika nilainya lebih besar dari 60
        $unixDate = ($excelDate - 25569) * 86400; // 25569 = selisih hari dari 1 Jan 1970 ke 1 Jan 1900

        return gmdate("Y-m-d", $unixDate);
    }

    /* digunakan untuk konversi Jam dari upload excel yang bernilai angka bukan format jam */
    public function convert_time_from_excel($excelTime)
    {
        // Menghitung jam, menit, dan detik dari nilai desimal
        $totalSeconds = $excelTime * 86400; // 86400 adalah jumlah detik dalam sehari
        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        $seconds = $totalSeconds % 60;

        // Format menjadi jam, menit, detik
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    public function get_info_sn($serial_number, $area_code) {
        $config = [
            'ashost' => env('SAP_AHOST'),
            'sysnr'  => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user'   => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace'  => SapConnection::TRACE_LEVEL_OFF,
        ];

        $data = array();

        try {
            $options = [
                'use_function_desc_cache' => false,
            ];
            $c = new SapConnection($config, $options);
            
            $error_log = "error_05";
            $f = $c->getFunction('RFC_READ_TABLE');
            
            // echo $serial_number; exit();
            $array_data = array();
            $array_keys = array();

            if ($area_code == '') {
                $array_data[]["TEXT"] = "EQUNR = '$serial_number'";
            } else {
                $array_data[]["TEXT"] = "EQUNR = '$serial_number' AND IWERK = '$area_code' ";
            }
            
            
            $object = array('OPTIONS' => $array_data);
            $check_obj = array(
                'QUERY_TABLE' => 'V_EQUI',
                'DELIMITER' => '|',
                'OPTIONS' => $array_data,
                'FIELDS' => [
                    [
                        "FIELDNAME" => "EQUNR",
                        "OFFSET" => "000004",
                        "LENGTH" => "000018",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Equipment Number"
                    ],
                    [
                        "FIELDNAME" => "IWERK",
                        "OFFSET" => "002580",
                        "LENGTH" => "000004",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Maintenance Planning Plant"
                    ],
                    [
                        "FIELDNAME" => "INVNR",
                        "OFFSET" => "000156",
                        "LENGTH" => "000025",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Inventory number"
                    ],
                    [
                        "FIELDNAME" => "CHARGE",
                        "OFFSET" => "001098",
                        "LENGTH" => "000010",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Batch Number"
                    ],
                    [
                        "FIELDNAME" => "MATNR",
                        "OFFSET" => "000966",
                        "LENGTH" => "000040",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Material Number"
                    ],
                    [
                        "FIELDNAME" => "OBJNR",
                        "OFFSET" => "000768",
                        "LENGTH" => "000022",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Object number"
                    ]
                ]
            );
            
            $result_query = $f->invoke($check_obj);
            $data_send = array();
            $data_print = array();
            // return $result_query['DATA'];
            $g = $c->getFunction('BAPI_EQUI_GETSTATUS');
            for ($i=0; $i < count($result_query['DATA']); $i++) { 
                $exp_detail = explode('|', $result_query['DATA'][$i]['WA']);
                $equi_no = ltrim(trim($exp_detail[0]),'0');
                $iwerk = trim($exp_detail[1]);
                $invnr = trim($exp_detail[2]);
                $charge = trim($exp_detail[3]);
                $matnr = trim($exp_detail[4]);
                $objnr = trim($exp_detail[5]);
                
                $result_query3 = $g->invoke(['EQUIPMENT' => $equi_no]);
                $status_from_sap = $result_query3['SYSTEM_STATUS'][0]['TEXT'];

                $h = $c->getFunction('RFC_READ_TABLE');
                
                $mara_query = $h->invoke([
                    'QUERY_TABLE' => 'MARA',
                    'DELIMITER' => '|',
                    'OPTIONS' => [
                        [
                            "TEXT" => "MATNR = '$matnr'"
                        ]
                    ],
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "MTART"
                        ],
                        [
                            "FIELDNAME" => "MATKL"
                        ]
                    ],
                ]);

                $mara_data = explode('|', $mara_query['DATA'][0]['WA']);

                $data = array(
                    'serial_number' => $equi_no,
                    'site' => $iwerk,
                    'material_number' => $matnr,
                    'status_serial_number' => $status_from_sap,
                    'material_group' => trim($mara_data[1]),
                    'material_type' => trim($mara_data[0])
                );
            }

            
            $c->close();

            if (count($data) == 0) {
                return 'Data Serial Number Not Found';
            } else {
                return $data;
            }
            

            // $data['result'] =  $data_print;
            // $data['message'] = 'Successfully processed!';
        } catch(SapException $ex) {
            echo $ex;
        }
    }
}
