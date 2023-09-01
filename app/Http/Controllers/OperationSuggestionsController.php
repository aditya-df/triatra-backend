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
            $data = $request->all();
            $bearerToken = $request->bearerToken();
            // echo $data['order_no'];
            // echo $bearerToken;
            // exit();

            $error_log = "error_01";
            if (isset($bearerToken)) {
                $check_user = User::join('user_tokens', 'users.id', '=', 'user_tokens.user_id')
                                  ->where('api_token', $bearerToken)
                                  ->get()->toArray();
                
                $error_log = "error_02";
                if (count($check_user) > 0) {
                    date_default_timezone_set('Asia/Jakarta');
                    $result = array();
                    include_once '../resources/config/IT_SUPPORT.php';
                    
                    $error_log = "error_03";
                    $config = [
                        'ashost' => AHOST,
                        'sysnr'  => SYSNR,
                        'client' => CLIENT,
                        'user'   => USER,
                        'passwd' => PASSWORD,
                        'trace'  => SapConnection::TRACE_LEVEL_OFF,
                    ];

                    $error_log = "error_04";
                    try {
                        $options = [
                            'use_function_desc_cache' => false,
                        ];
                        $c = new SapConnection($config, $options);

                        $order_no = str_pad($data['order_no'],12,"0",STR_PAD_LEFT);
                        $order_no_head = substr($data['order_no'], 0, 1);
                        
                        $error_log = "error_05";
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
                            $data['data'] = $result_query['DATA'];
            
                        }
                        
                        $error_log = "error_06";
                        if($order_no_head == '6'){
                            $f = $c->getFunction('BAPI_PRODORD_GET_DETAIL');
                            $result_query = $f->invoke([
                                'NUMBER' => $order_no,
                                'ORDER_OBJECTS' => ["OPERATIONS" => "x"]
                            ]);
                            $data['record'] = $result_query['OPERATION'];
                        }
                        
                        $error_log = "false";
                        $data['message'] = 'Successfully processed!';

                    } catch(SapException $ex) {
                        // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                        $data['record'] = $ex->getMessage();
                        $data['message'] = 'Exception 1';
                    }

                    // header("Content-Type: text/json");
                    // http_response_code(200);
                    // echo json_encode($result);  
                } else {
                    $data = $error_log;
                }
                
            } else {
                $data = $error_log;
            }
            

            // $users = User::where('email', '10117085')->first();
            // return "Success"; exit;


            return response()->json([
                'error_log' => $error_log,
                'message' =>'List Semua Post',
                'data'    => $data
            ], 200);
        }
    }
    
?>