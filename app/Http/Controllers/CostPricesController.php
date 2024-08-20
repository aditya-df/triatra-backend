<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;
    use App\Http\Controllers\GlobalController;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class CostPricesController extends Controller
    {
        protected $globalController;

        public function __construct(GlobalController $globalController)
        {
            $this->globalController = $globalController;
        }
        
        public function index(Request $request)
        {
            date_default_timezone_set('Asia/Jakarta');
            $error_log = "error:call function & variable declaration";
            $parameter = $request->all();
            $bearerToken = $request->bearerToken();
            
            if ($bearerToken != '' && $bearerToken != null) {
                $auth = $this->globalController->auth($bearerToken);
                if (!isset($auth->original['error'])) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');

                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        if ($date_now < date('Ymd H:i:s', $date)) {
                            $error_log = "error:configuration SAP";
                            date_default_timezone_set('Asia/Jakarta');
                            $result = array();
                            // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
                            // include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development
                            
                            $error_log = "error:import resource SAP config";
                            $config = [
                                'ashost' => env('SAP_AHOST'),
                                'sysnr'  => env('SAP_SYSNR'),
                                'client' => env('SAP_CLIENT'),
                                'user'   => env('SAP_USER'),
                                'passwd' => env('SAP_PASSWORD'),
                                'trace'  => SapConnection::TRACE_LEVEL_OFF,
                            ];

                            $error_log = "error:import resource SAP config";
                            $data['result'] = NULL;
                            $data['message'] = $error_log;
                            
                            try {
                                $options = [
                                    'use_function_desc_cache' => false,
                                ];
                                $c = new SapConnection($config, $options);

                                $mat_no = $parameter['mat_no'];
                                $area = $parameter['area'];

                                // echo $price; exit();
                                
                                $error_log = "error:access function SAP";

                                $f = $c->getFunction('RFC_READ_TABLE');
                                $result_query = $f->invoke([
                                    'QUERY_TABLE' => 'MBEW',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "MATNR = '$mat_no' AND BWKEY = '$area' AND VMVPR = 'V'"
                                        ]
                                    ],
                                    'FIELDS' => [
                                        [
                                            "FIELDNAME" => "MATNR",
                                            "OFFSET" => "000004",
                                            "LENGTH" => "000040",
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Material Number"
                                        ],
                                        [
                                            "FIELDNAME" => "BWKEY",
                                            "OFFSET" => "000045",
                                            "LENGTH" => "000004",
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Valuation area"
                                        ],
                                        [
                                            "FIELDNAME" => "VERPR",
                                            "OFFSET" => "000093",
                                            "LENGTH" => "000011",
                                            "TYPE" => "P",
                                            "FIELDTEXT" => "Moving Average Price/Periodic Unit Price"
                                        ]
                                    ]
                                ]);
                                $error_log = "error:processing results";
                                if (count($result_query['DATA']) > 0) {
                                    $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                    $price = floatval($exp_result[2]);
                                    $data['result'] = $price*100;
                                    $data['message'] = 'Successfully processed!';
                                } else {
                                    $data['result'] = 'Cost Price Not Found';
                                    $data['message'] = $error_log;
                                }

                            } catch(SapException $ex) {
                                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                                $data['result'] = $error_log;
                                $data['message'] = $ex->getMessage();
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
    }
    
?>