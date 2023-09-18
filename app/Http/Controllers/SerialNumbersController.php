<?php

    namespace App\Http\Controllers;
    set_time_limit(0);
    ini_set('memory_limit', '-1');
    
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;
    use Illuminate\Support\Facades\Http;

    class SerialNumbersController extends Controller
    {
        public function index(Request $request)
        {
            // $parameter = $request->all();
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

                        // $rowcount = $parameter['rowcount'];
                        // $area = $parameter['area'];

                        // echo $price; exit();

                        
                        
                        $error_log = "error_05";
                        $f = $c->getFunction('RFC_READ_TABLE');
                        /////// dipake ///////////////
                        // $result_query = $f->invoke([
                        //     'QUERY_TABLE' => 'EQUI',
                        //     'DELIMITER' => '|',
                        //     'ROWCOUNT' => 100,
                        //     'FIELDS' => [
                        //         [
                        //             "FIELDNAME" => "EQUNR",
                        //             "OFFSET" => "000006",
                        //             "LENGTH" => "000018",
                        //             "TYPE" => "C",
                        //             "FIELDTEXT" => "Equipment Number"
                        //         ],
                        //         [
                        //             "FIELDNAME" => "INVNR",
                        //             "OFFSET" => "000165",
                        //             "LENGTH" => "000025",
                        //             "TYPE" => "C",
                        //             "FIELDTEXT" => "Inventory number"
                        //         ],
                        //         [
                        //             "FIELDNAME" => "CHARGE",
                        //             "OFFSET" => "001104",
                        //             "LENGTH" => "000010",
                        //             "TYPE" => "C",
                        //             "FIELDTEXT" => "Batch Number"
                        //         ],
                        //         [
                        //             "FIELDNAME" => "MATNR",
                        //             "OFFSET" => "000972",
                        //             "LENGTH" => "000040",
                        //             "TYPE" => "C",
                        //             "FIELDTEXT" => "Material"
                        //         ],
                        //         [
                        //             "FIELDNAME" => "OBJNR",
                        //             "OFFSET" => "000774",
                        //             "LENGTH" => "000022",
                        //             "TYPE" => "C",
                        //             "FIELDTEXT" => "Object number"
                        //         ]
                        //     ]
                        // ]);
                        //////////////////////////////
                        $area_query = $f->invoke([
                            'QUERY_TABLE' => 'T001K',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "BUKRS = '2000'"
                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "BWKEY",
                                    "OFFSET" => "000004",
                                    "LENGTH" => "000004",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "Valuation area"
                                ]
                            ],
                        ]);

                        $array_data = array();
                        $array_keys = array();
                        $array_data[]["TEXT"] = "DATBI = '99991231'";
                        $array_keys[] = "TEXT";
                        
                        $check_loop = "start";
                        for ($i=0; $i < count($area_query['DATA']); $i++) { 
                            if ($area_query['DATA'][$i]['WA'] != '' && $area_query['DATA'][$i]['WA'] != null) {
                                if ($i == 0) {
                                    $array_data[]['TEXT'] = "AND (IWERK = '".trim($area_query['DATA'][$i]['WA'])."'";
                                    $array_keys[] = "TEXT";
                                } else {
                                    if ($i == count($area_query['DATA'])-1) {
                                        $array_data[]['TEXT'] = " OR IWERK = '".trim($area_query['DATA'][$i]['WA'])."')";
                                        $array_keys[] = "TEXT";
                                    } else {
                                        $array_data[]['TEXT'] = " OR IWERK = '".trim($area_query['DATA'][$i]['WA'])."'";
                                        $array_keys[] = "TEXT";
                                    }
                                }
                            }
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

                        // print_r($result_query['DATA']);
                        // exit();
                        $data_send = array();
                        $data_print = array();
                        $g = $c->getFunction('BAPI_EQUI_GETSTATUS');
                        for ($i=0; $i < count($result_query['DATA']); $i++) { 
                            $exp_detail = explode('|', $result_query['DATA'][$i]['WA']);
                            $equi_no = $exp_detail[0];

                            $result_query3 = $g->invoke(['EQUIPMENT' => $equi_no]);

                            $data_print[] = $result_query['DATA'][$i]['WA'].'~'.$result_query3['SYSTEM_STATUS'][0]['DESCRIPTION'];
                        }

                        $c->close();

                        // print_r($data_print);
                        // exit();

                        $data['result'] =  $data_print;
                        // $data['result'] =  $this->jest_process($data_send, $result_query['DATA']);

                        // //////////////////  dipake /////////////////
                        // for ($i=0; $i < count($result_query['DATA']); $i++) { 
                        //     $exp_query = explode('|',$result_query['DATA'][$i]['WA']);
                        //     $equi_no = trim($exp_query[0]);
                        //     $objnr = trim($exp_query[5]);

                        //     $result_query2 = $f->invoke([
                        //         'QUERY_TABLE' => 'EQKT',
                        //         'DELIMITER' => '|',
                        //         'OPTIONS' => [
                        //             [
                        //                 "TEXT" => "EQUNR = '$equi_no'"
                        //             ]
                        //         ],
                        //         'FIELDS' => [
                        //             [
                        //                 "FIELDNAME" => "EQUNR",
                        //                 "OFFSET" => "000004",
                        //                 "LENGTH" => "000018",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "Equipment Number"
                        //             ],
                        //             [
                        //                 "FIELDNAME" => "EQKTX",
                        //                 "OFFSET" => "000025",
                        //                 "LENGTH" => "000040",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "Description of technical object"
                        //             ]
                        //         ]
                        //     ]);
                            
                        //     $result_query3 = $f->invoke([
                        //         'QUERY_TABLE' => 'JEST',
                        //         'DELIMITER' => '|',
                        //         'OPTIONS' => [
                        //             [
                        //                 "TEXT" => "OBJNR = '$objnr' AND STAT LIKE 'I%'"
                        //             ]
                        //         ],
                        //         'FIELDS' => [
                        //             [
                        //                 "FIELDNAME" => "OBJNR",
                        //                 "OFFSET" => "000006",
                        //                 "LENGTH" => "000022",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "Object number"
                        //             ],
                        //             [
                        //                 "FIELDNAME" => "STAT",
                        //                 "OFFSET" => "000050",
                        //                 "LENGTH" => "000005",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "Object status"
                        //             ]
                        //         ],
                        //     ]);

                        //     $jest_data = explode('|', $result_query3['DATA'][0]['WA']);
                        //     $jest_stat = trim($jest_data[1]);

                        //     $result_query4 = $f->invoke([
                        //         'QUERY_TABLE' => 'TJ02T',
                        //         'DELIMITER' => '|',
                        //         'OPTIONS' => [
                        //             [
                        //                 "TEXT" => "ISTAT = '$jest_stat' AND SPRAS = 'EN'"
                        //             ]
                        //         ],
                        //         'FIELDS' => [
                        //             [
                        //                 "FIELDNAME" => "ISTAT",
                        //                 "OFFSET" => "000000",
                        //                 "LENGTH" => "000005",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "System status"
                        //             ],
                        //             [
                        //                 "FIELDNAME" => "TXT30",
                        //                 "OFFSET" => "000020",
                        //                 "LENGTH" => "000030",
                        //                 "TYPE" => "C",
                        //                 "FIELDTEXT" => "Object status"
                        //             ]
                        //         ],
                        //     ]);

                        // //     // $data_V_EQUI[] = $result_query3['DATA'];
                        // //     $temp_result[] = $result_query2['DATA'][0]['WA'];
                        //     $temp_result[] = $result_query['DATA'][$i]['WA'].'~'.$result_query2['DATA'][0]['WA']."~".$result_query3['DATA'][0]['WA'].'~'.$result_query4['DATA'][0]['WA'];
                            
                        // }
                        // ////////////////////////////////////////////



                        // // echo $objnr;
                        // print_r($temp_result);
                        // exit();
                        // if (count($result_query['DATA']) > 0) {
                        //     $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                        //     $price = floatval($exp_result[2])*100;
                        //     $data['result'] = $price;
                        // } else {
                        //     $data['result'] = 'Price Not Found';
                        // }
                        
                        
                        
                        // $error_log = "false";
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

        private function jest_process($data, $size) {
            $payload = json_encode($data);

            ////  Multi CURL for JEST & TJ02T ////
            $multiHandle = curl_multi_init();
                    
            $responses = [];
            $responses["succses"] = "succses";
            
            $count_data = count($size);
            $limit_data = 800;
            $start = 0;
            $finish = $limit_data;
            $temp_result = array();
            
            while ($start < $count_data) {
                $temp_result[] = getenv('APP_URL').'/sn_processes?start='.$start.'&finish='.$finish;
                $start = $start + $limit_data;
                $finish = $finish + $limit_data;
                if ($finish > $count_data) {
                    $finish = $count_data;
                }
            }

            for ($i=0; $i < count($temp_result); $i++) { 
                $url = $temp_result[$i];
                $ch = curl_init(); 
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                curl_multi_add_handle($multiHandle, $ch);
                $chunks[$i]['handle'] = $ch;
            }

            do {
                $status = curl_multi_exec($multiHandle, $running);
            } while ($status === CURLM_CALL_MULTI_PERFORM || $running);
    
            // check for any errors
            if ($status !== CURLM_OK) {
                // handle the error as needed
                echo "Error occurred: " . curl_multi_strerror($status);
                return;
            }

            foreach ($chunks as $i => $chunk) {
                $ch = $chunk['handle'];
                $response = curl_multi_getcontent($ch);
                $responses[$i] = $response;
                curl_multi_remove_handle($multiHandle, $ch);
                curl_close($ch);
            }

            curl_multi_close($multiHandle);
            //////////////////////////////////////
            return $responses;
        }
    }
    
?>