<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class OperationSuggestionsController extends Controller
    {
        public function index(Request $request)
        {
            $error_log = "error:call function & variable declaration";
            $data = $request->all();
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

                $order_no = str_pad($data['order_no'],12,"0",STR_PAD_LEFT);
                $order_no_head = substr($data['order_no'], 0, 1);
                
                $error_log = "error:access function SAP & processing results";
                if($order_no_head == '2' || $order_no_head == '4' || $order_no_head == '3'){
                    $f = $c->getFunction('RFC_READ_TABLE');
                    $result_query = $f->invoke([
                        'QUERY_TABLE' => 'VIAUF_AFVC',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "AUFNR = '$order_no' AND STEUS <> 'EXT'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "LTXA1",
                                "OFFSET" => "000263",
                                "LENGTH" => "000040",
                                "TYPE" => "C",
                                "FIELDTEXT" => "OPERATION SHORT TEXT"
                            ],
                            [
                                "FIELDNAME" => "STEUS",
                                "OFFSET" => "000236",
                                "LENGTH" => "000004",
                                "TYPE" => "C",
                                "FIELDTEXT" => "CONTROL KEY"
                            ],
                            [
                                "FIELDNAME" => "VORNR",
                                "OFFSET" => "000231",
                                "LENGTH" => "000004",
                                "TYPE" => "C",
                                "FIELDTEXT" => "OPERATION"
                            ]
                        ]
                    ]);
                    $data['result'] = $result_query['DATA'];
                    $data['message'] = 'Successfully processed!';
                }
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $data['result'] = $error_log;
                $data['message'] = $ex->getMessage();
            }
            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>