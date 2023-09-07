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

    class CostPricesController extends Controller
    {
        public function index(Request $request)
        {
            $parameter = $request->all();
            // $bearerToken = $request->bearerToken();
            // echo $data['order_no'];
            // echo $bearerToken;
            // exit();

            $error_log = "error_01";
            // if (isset($bearerToken)) {
            //     $check_user = User::join('user_tokens', 'users.id', '=', 'user_tokens.user_id')
            //                       ->where('api_token', $bearerToken)
            //                       ->get()->toArray();
                
                $error_log = "error_02";
                // if (count($check_user) > 0) {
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

                        $mat_no = $parameter['mat_no'];
                        $area = $parameter['area'];

                        // echo $price; exit();
                        
                        $error_log = "error_05";
                        $f = $c->getFunction('RFC_READ_TABLE');
                        $result_query = $f->invoke([
                            'QUERY_TABLE' => 'MBEW',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "MATNR = '$mat_no' AND BWKEY = '$area'"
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
                        $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                        if ($exp_result[2] == '' || $exp_result[2] == null) {
                            $data['result'] = 'Price Not Found';
                        } else {
                            $price = floatval($exp_result[2])*100;
                            $data['result'] = $price;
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
                // } else {
                //     $data = $error_log;
                // }
                
            // } else {
            //     $data = $error_log;
            // }
            

            // $users = User::where('email', '10117085')->first();
            // return "Success"; exit;


            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>