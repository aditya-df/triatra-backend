<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class TimesheetsController extends Controller
    {
        public function index(Request $request)
        {

        }
        public function approval(Request $request)
        {
            $result = array();
            // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
            // include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development

            $config = [
                'ashost' => env('SAP_AHOST'),
                'sysnr'  => env('SAP_SYSNR'),
                'client' => env('SAP_CLIENT'),
                'user'   => env('SAP_USER'),
                'passwd' => env('SAP_PASSWORD'),
                'trace'  => SapConnection::TRACE_LEVEL_OFF,
                // 'saprouter' => env('SAP_SAPROUTER'),
            ];

            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);
                $f_status = $c->getFunction('ZUTRFM_PP001');
                $order_no = str_pad($data['order_no'],12,"0",STR_PAD_LEFT);
                $result_status = $f_status->invoke([
                                    'ORDER_NUMBER_RANGE' => [
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => $order_no
                                        ]
                                    ]
                                ]);
                $order_no_found = array();
                $order_no_found[] = $result_status['ORDER_HEAD'][0]['AUFNR'];
                if(count($order_no_found) > 0){
                    list($h,$m,$s) = explode(':',$data['start_at']);
                    $time_1 = mktime($h,$m,$s,'1','1','1');
                    list($h,$m,$s) = explode(':',$data['end_at']);
                    $time_2 = mktime($h,$m,$s,'1','1','1');
                    $diff = $time_2-$time_1;
                    $diff = $diff/3600;

                    if(substr($data['personnel_number'], 0, 1) == 'P'){
                        $CONF_ACTIVITY1 = "0";
                        $CONF_ACTIVITY2 = $diff;
                        if(substr($data['personnel_number'], 0, 4) == 'PWST'){
                            $CONF_ACTIVITY2 = "0";
                        }
                        
                        switch ($data['area_id']) {
                            case '21': //1005 - Site Operation Balikpapan
                                // $personnel_number = "90000002"; untuk testing
                                $personnel_number = "19999906"; //79999904
                                break;
                            case '22': //9001 - Site Operation Jakarta
                                $personnel_number = "19999912"; //79999907
                                break;
                            case '23': //1001 - Site Operation Sangatta
                                $personnel_number = "19999906"; //79999911
                                break;
                            case '24': //2001 - Site Operation Tanjung
                                $personnel_number = "19999907"; //79999902
                                break;
                            case '25': //9002 - Site Operation Timika
                                $personnel_number = "19999913"; //79999902
                                break;
                            case '26': //2003 - Site Representative Banjarmasin
                                $personnel_number = "19999909";
                                break;
                            case '27': //2002 - Site Representative Batu Kajang
                                $personnel_number = "19999908";
                                break;
                            case '28': //1004 - Site Representative Melak
                                $personnel_number = "19999905";
                                break;
                            case '29': //2005 - Site Representative Muara Teweh
                                $personnel_number = "19999911";
                                break;
                            case '30': //9004 - Site Representative Pekanbaru
                                $personnel_number = "19999915";
                                break;
                            case '31': //2004 - Site Representative Sungai Danau
                                $personnel_number = "19999910";
                                break;
                            case '32': //1003 - Site Representative Tabang
                                $personnel_number = "19999904";
                                break;
                            case '33': //9003 - Site Representative Tanjung Enim
                                $personnel_number = "19999914";
                                break;
                            case '34': //1002 - Site Representative Tanjung Redeb
                                $personnel_number = "19999903";
                                break;
                            /////////////////////// plant utpe
                            case '37': //rjkt
                                $personnel_number = "18888802";
                                break;
                            case '41': //rpkb
                                $personnel_number = "18888803";
                                break;
                            case '36': //rbps
                                $personnel_number = "18888805";
                                break;
                            case '35': //rbpm
                                $personnel_number = "18888810";
                                break;
                            case '40': //rbjn
                                $personnel_number = "18888808";
                                break;
                            case '39': //rado
                                $personnel_number = "18888807";
                                break;
                            case '42': //rsgt
                                $personnel_number = "18888806";
                                break;
                            case '43': //rtje
                                $personnel_number = "18888804";
                                break;
                            case '38': //rtmk
                                $personnel_number = "18888809";
                                break;
                            default: 
                                echo 'exit';exit();
                                break;
                        }
                    }else{
                        // $personnel_number = "90000002"; //untuk testing
                        $personnel_number = $data['personnel_number'];
                        $CONF_ACTIVITY1 = $diff;
                        $CONF_ACTIVITY2 = "0";
                    }

                    if($CONF_ACTIVITY1 > $CONF_ACTIVITY2){
                        $CONF_ACTIVITY3 = $CONF_ACTIVITY1;
                        $CONF_ACTIVITY4 = $CONF_ACTIVITY1;
                        $CONF_ACTIVITY5 = $CONF_ACTIVITY1;
                    }else{
                        $CONF_ACTIVITY3 = $CONF_ACTIVITY2;
                        $CONF_ACTIVITY4 = $CONF_ACTIVITY2;
                        $CONF_ACTIVITY5 = $CONF_ACTIVITY2;
                    }

                    $final_confirmation = "";

                    if($data['final_confirmation'] == "y"){
                        $final_confirmation = "X";
                    }

                    $exec_start_time    = explode(':',$data['start_at']);
                    $exec_fin_time      = explode(':',$data['end_at']);

                    $work_order = str_pad($data['order_no'],12,"0",STR_PAD_LEFT);
                    $created_at = $data['created_at'];
                    $operation = explode(' - ', $data['operation']);
                    $operation_no = str_pad($operation[0],4,"0",STR_PAD_LEFT);


                    //////
                    if(substr($data['order_no'], 0, 1) == "6" || substr($data['order_no'], 0, 1) == "7"){
                        if ($data['equipment_utilization'] > 0) {
                            //$CONF_ACTIVITY3 = $data['equipment_utilization'];
                            $CONF_ACTIVITY3 = $CONF_ACTIVITY3 + $data['equipment_utilization'];
                        }
                        $f = $c->getFunction("BAPI_PRODORDCONF_CREATE_TT");
                        if($CONF_ACTIVITY1 > $CONF_ACTIVITY2){
                            $result_query = $f->invoke([
                                                'TESTRUN' => '',
                                                'POST_WRONG_ENTRIES' => '0',
                                                'CALL_ON_INBOUND_QUEUE' => '',
                                                'TIMETICKETS' => [
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "CONF_TEXT"         => $operation[1],
                                                        "PERS_NO"           => $personnel_number, 
                                                        // "YIELD"             => 1,
                                                        // "CONF_QUAN_UNIT"    => 'PC',                                            
                                                        "CONF_ACTI_UNIT1"   => 'H',
                                                        // "CONF_ACTI_UNIT2"   => 'H',
                                                        "CONF_ACTI_UNIT3"   => 'H',
                                                        "CONF_ACTI_UNIT4"   => 'H',
                                                        // "CONF_ACTI_UNIT5"   => 'H',
                                                        "CONF_ACTIVITY1"    => round($CONF_ACTIVITY1, 2), //labour
                                                        // "CONF_ACTIVITY2"    => round($CONF_ACTIVITY2, 2), //subcon
                                                        "CONF_ACTIVITY3"    => round($CONF_ACTIVITY3, 2), //FOH (Factory Overhead)
                                                        "CONF_ACTIVITY4"    => round($CONF_ACTIVITY4, 2), //indirect consumable
                                                        // "CONF_ACTIVITY5"    => round($CONF_ACTIVITY5, 2), //overhead
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_START_TIME"   => $exec_start_time[0].$exec_start_time[1].$exec_start_time[2],
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "EXEC_FIN_TIME"     => $exec_fin_time[0].$exec_fin_time[1].$exec_fin_time[2],
                                                        "FIN_CONF"          => $final_confirmation
                                                    ]
                                                ]
                                            ]);
                        }else{
                        $result_query = $f->invoke([
                                                'TESTRUN' => '',
                                                'POST_WRONG_ENTRIES' => '0',
                                                'CALL_ON_INBOUND_QUEUE' => '',
                                                'TIMETICKETS' => [
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "CONF_TEXT"         => $operation[1],
                                                        "PERS_NO"           => $personnel_number, 
                                                        // "YIELD"             => 1,
                                                        // "CONF_QUAN_UNIT"    => 'PC',                                            
                                                        // "CONF_ACTI_UNIT1"   => 'H',
                                                        "CONF_ACTI_UNIT2"   => 'H',
                                                        "CONF_ACTI_UNIT3"   => 'H',
                                                        "CONF_ACTI_UNIT4"   => 'H',
                                                        // "CONF_ACTI_UNIT5"   => 'H',
                                                        // "CONF_ACTIVITY1"    => round($CONF_ACTIVITY1, 2), //labour
                                                        "CONF_ACTIVITY2"    => round($CONF_ACTIVITY2, 2), //subcon
                                                        "CONF_ACTIVITY3"    => round($CONF_ACTIVITY3, 2), //FOH (Factory Overhead)
                                                        "CONF_ACTIVITY4"    => round($CONF_ACTIVITY4, 2), //indirect consumable
                                                        // "CONF_ACTIVITY5"    => round($CONF_ACTIVITY5, 2), //overhead
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_START_TIME"   => $exec_start_time[0].$exec_start_time[1].$exec_start_time[2],
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "EXEC_FIN_TIME"     => $exec_fin_time[0].$exec_fin_time[1].$exec_fin_time[2],
                                                        "FIN_CONF"          => $final_confirmation
                                                    ]
                                                ]
                                            ]); 
                        }
                    }else{
                        //yang sro utpevperlu dipastikan lagi activity type nya apakah sama dengan triatra atau ga
                        $f = $c->getFunction("BAPI_ALM_CONF_CREATE");
                        if($data['company'] == '3'){
                            $result_query = $f->invoke([
                                                'TESTRUN' => '',
                                                'POST_WRONG_ENTRIES' => '0',
                                                'TIMETICKETS' => [
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "PERS_NO"           => $personnel_number, 
                                                        "UN_WORK"           => 'H',
                                                        "CONF_TEXT"         => $operation[1],
                                                        "ACT_TYPE"          => "1001",
                                                        "ACT_WORK"          => round($CONF_ACTIVITY1, 2),
                                                        "FIN_CONF"          => $final_confirmation
                                                    ],
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "PERS_NO"           => $personnel_number, 
                                                        "UN_WORK"           => 'H',
                                                        "CONF_TEXT"         => $operation[1],
                                                        "ACT_TYPE"          => "1002",
                                                        "ACT_WORK"          => round($CONF_ACTIVITY2, 2),
                                                        "FIN_CONF"          => $final_confirmation
                                                    ],
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "PERS_NO"           => $personnel_number, 
                                                        "UN_WORK"           => 'H',
                                                        "CONF_TEXT"         => $operation[1],
                                                        "ACT_TYPE"          => "1003",
                                                        "ACT_WORK"          => round($CONF_ACTIVITY3, 2),
                                                        "FIN_CONF"          => $final_confirmation
                                                    ],
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "PERS_NO"           => $personnel_number, 
                                                        "UN_WORK"           => 'H',
                                                        "CONF_TEXT"         => $operation[1],
                                                        "ACT_TYPE"          => "1004",
                                                        "ACT_WORK"          => round($CONF_ACTIVITY4, 2),
                                                        "FIN_CONF"          => $final_confirmation
                                                    ],
                                                    [
                                                        "ORDERID"           => $work_order,
                                                        "OPERATION"         => $operation_no,
                                                        "POSTG_DATE"        => date("Ymd"),
                                                        "EXEC_START_DATE"   => $created_at,
                                                        "EXEC_FIN_DATE"     => $created_at,  
                                                        "PERS_NO"           => $personnel_number, 
                                                        "UN_WORK"           => 'H',
                                                        "CONF_TEXT"         => $operation[1],
                                                        "ACT_TYPE"          => "1005",
                                                        "ACT_WORK"          => round($CONF_ACTIVITY5, 2),
                                                        "FIN_CONF"          => $final_confirmation
                                                    ]
                                                ]
                                            ]);
                        }else{
                            if($CONF_ACTIVITY1 > $CONF_ACTIVITY2){
                                $result_query = $f->invoke([
                                                    'TESTRUN' => '',
                                                    'POST_WRONG_ENTRIES' => '0',
                                                    'TIMETICKETS' => [
                                                        [
                                                            "ORDERID"           => $work_order,
                                                            "OPERATION"         => $operation_no,
                                                            "POSTG_DATE"        => date("Ymd"),
                                                            "EXEC_START_DATE"   => $created_at,
                                                            "EXEC_FIN_DATE"     => $created_at,  
                                                            "PERS_NO"           => $personnel_number, 
                                                            "UN_WORK"           => 'H',
                                                            "CONF_TEXT"         => $operation[1],
                                                            "ACT_TYPE"          => "1001",
                                                            "ACT_WORK"          => round($CONF_ACTIVITY1, 2),
                                                            "FIN_CONF"          => $final_confirmation
                                                        ],
                                                        // [
                                                        //     "ORDERID"           => $work_order,
                                                        //     "OPERATION"         => $operation_no,
                                                        //     "POSTG_DATE"        => date("Ymd"),
                                                        //     "EXEC_START_DATE"   => $created_at,
                                                        //     "EXEC_FIN_DATE"     => $created_at,  
                                                        //     "PERS_NO"           => $personnel_number, 
                                                        //     "UN_WORK"           => 'H',
                                                        //     "CONF_TEXT"         => $operation[1],
                                                        //     "ACT_TYPE"          => "1002",
                                                        //     "ACT_WORK"          => round($CONF_ACTIVITY2, 2),
                                                        //     "FIN_CONF"          => $final_confirmation
                                                        // ],
                                                        [
                                                            "ORDERID"           => $work_order,
                                                            "OPERATION"         => $operation_no,
                                                            "POSTG_DATE"        => date("Ymd"),
                                                            "EXEC_START_DATE"   => $created_at,
                                                            "EXEC_FIN_DATE"     => $created_at,  
                                                            "PERS_NO"           => $personnel_number, 
                                                            "UN_WORK"           => 'H',
                                                            "CONF_TEXT"         => $operation[1],
                                                            "ACT_TYPE"          => "1003",
                                                            "ACT_WORK"          => round($CONF_ACTIVITY3, 2),
                                                            "FIN_CONF"          => $final_confirmation
                                                        ],
                                                        [
                                                            "ORDERID"           => $work_order,
                                                            "OPERATION"         => $operation_no,
                                                            "POSTG_DATE"        => date("Ymd"),
                                                            "EXEC_START_DATE"   => $created_at,
                                                            "EXEC_FIN_DATE"     => $created_at,  
                                                            "PERS_NO"           => $personnel_number, 
                                                            "UN_WORK"           => 'H',
                                                            "CONF_TEXT"         => $operation[1],
                                                            "ACT_TYPE"          => "1004",
                                                            "ACT_WORK"          => round($CONF_ACTIVITY4, 2),
                                                            "FIN_CONF"          => $final_confirmation
                                                        ]
                                                    ]
                                                ]);
                            }else{
                                if(substr($data['personnel_number'], 0, 1) == 'P'){
                                    $result_query = $f->invoke([
                                                        'TESTRUN' => '',
                                                        'POST_WRONG_ENTRIES' => '0',
                                                        'TIMETICKETS' => [
                                                            // [
                                                            //     "ORDERID"           => $work_order,
                                                            //     "OPERATION"         => $operation_no,
                                                            //     "POSTG_DATE"        => date("Ymd"),
                                                            //     "EXEC_START_DATE"   => $created_at,
                                                            //     "EXEC_FIN_DATE"     => $created_at,  
                                                            //     "PERS_NO"           => $personnel_number, 
                                                            //     "UN_WORK"           => 'H',
                                                            //     "CONF_TEXT"         => $operation[1],
                                                            //     "ACT_TYPE"          => "1001",
                                                            //     "ACT_WORK"          => round($CONF_ACTIVITY1, 2),
                                                            //     "FIN_CONF"          => $final_confirmation
                                                            // ],
                                                            [
                                                                "ORDERID"           => $work_order,
                                                                "OPERATION"         => $operation_no,
                                                                "POSTG_DATE"        => date("Ymd"),
                                                                "EXEC_START_DATE"   => $created_at,
                                                                "EXEC_FIN_DATE"     => $created_at,  
                                                                "PERS_NO"           => $personnel_number, 
                                                                "UN_WORK"           => 'H',
                                                                "CONF_TEXT"         => $operation[1],
                                                                "ACT_TYPE"          => "1002",
                                                                "ACT_WORK"          => round($CONF_ACTIVITY2, 2),
                                                                "FIN_CONF"          => $final_confirmation
                                                            ],
                                                            [
                                                                "ORDERID"           => $work_order,
                                                                "OPERATION"         => $operation_no,
                                                                "POSTG_DATE"        => date("Ymd"),
                                                                "EXEC_START_DATE"   => $created_at,
                                                                "EXEC_FIN_DATE"     => $created_at,  
                                                                "PERS_NO"           => $personnel_number, 
                                                                "UN_WORK"           => 'H',
                                                                "CONF_TEXT"         => $operation[1],
                                                                "ACT_TYPE"          => "1003",
                                                                "ACT_WORK"          => round($CONF_ACTIVITY3, 2),
                                                                "FIN_CONF"          => $final_confirmation
                                                            ],
                                                            [
                                                                "ORDERID"           => $work_order,
                                                                "OPERATION"         => $operation_no,
                                                                "POSTG_DATE"        => date("Ymd"),
                                                                "EXEC_START_DATE"   => $created_at,
                                                                "EXEC_FIN_DATE"     => $created_at,  
                                                                "PERS_NO"           => $personnel_number, 
                                                                "UN_WORK"           => 'H',
                                                                "CONF_TEXT"         => $operation[1],
                                                                "ACT_TYPE"          => "1004",
                                                                "ACT_WORK"          => round($CONF_ACTIVITY4, 2),
                                                                "FIN_CONF"          => $final_confirmation
                                                            ]
                                                        ]
                                                    ]);
                                }
                            }
                        }
                    }
                    $message = $result_query['DETAIL_RETURN'][0]['MESSAGE'];
                    if(strpos($message, 'saved') === false){
                        $result['message'] = 'Exception 3';
                    }else{
                        if(substr($data['personnel_number'], 0, 4) != 'PWST'){
                            $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                            $f_commit->invoke();
                        }
                        $result['message'] = "Successfully processed!";    
                    }
                }else{
                    $result['message'] = 'Exception 2';
                }
            } catch(SapException $ex) {
                // $result['message'] = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $result['message'] = 'Exception 1';
            }
            header("Content-Type: text/json");
            http_response_code(200);
            echo json_encode($result);
        }
    }
    
?>