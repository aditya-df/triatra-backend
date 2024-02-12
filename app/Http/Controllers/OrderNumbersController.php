<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class OrderNumbersController extends Controller
    {
        public function index(Request $request)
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
                if(isset($_GET['order_no'])){
                    $order_no = str_pad($_GET['order_no'],12,"0",STR_PAD_LEFT);
                    $result_status = $f_status->invoke([
                                    'ORDER_NUMBER_RANGE' => [
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => $order_no
                                        ]
                                    ]
                                ]);
                }else{
                    if($_GET['company'] == '3'){
                        $result_status = $f_status->invoke();
                    }else{
                        $result_status = $f_status->invoke([
                                    'ORDER_TYPE_RANGE' => [
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "Z001" //71
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "Z002" //72
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "Z003" //73
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZRDA" //61
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZRMC" //62
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZRRD" //63
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZRKT" //64
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZRFB" //65
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZMDR" //67
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZPRD" //68
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS01"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS02"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS03"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS04"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS05"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS06"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS07"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS08"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS09"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS40"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS41"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS42"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS43"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS44"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS45"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS46"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZS47"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZM01"
                                        ],
                                        [
                                            "SIGN" => "I",
                                            "OPTION" => "EQ",
                                            "LOW" => "ZM02"
                                        ],

                                    ]
                                ]);
                    }
                }
                
                $result['data'] = $result_status;
                $result['message'] = 'Successfully processed!';

            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $result['data'] = null;
                $result['message'] = 'Exception 1';
            }

            header("Content-Type: text/json");
            http_response_code(200);
            echo json_encode($result);
        }
    }
    
?>