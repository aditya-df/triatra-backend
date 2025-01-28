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

    class PriceListsController extends Controller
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
                            $conv_data = array
                                (
                                    'uom' => $parameter['target_qu'],
                                    'partner' => $parameter['partner_role']
                                );
                            $conv_result = $this->globalController->conversion($conv_data);
            
                            // echo $conv_result['partner']; exit();
                            
                            $document_type = $parameter['document_type'];
                            $sales_org = $parameter['sales_org'];
                            $distribution_channel = $parameter['distribution_channel'];
                            $division = $parameter['division'];
                            $sales_office = $parameter['sales_office'];
                            $price_date = $parameter['price_date'];
                            $item_number = $parameter['item_number'];
                            $material = $parameter['material'];
                            $plant = $parameter['plant'];
                            $storage_loc = $parameter['storage_loc'];
                            $target_qty = $parameter['target_qty'];
                            $target_qu = $conv_result['uom'];
                            $req_qty = $parameter['req_qty'];
                            $sales_unit = $conv_result['uom'];;
                            $partner_role = $conv_result['partner'];
                            $partner_number = str_pad($parameter['partner_number'],10,0,STR_PAD_LEFT);
                            $condition_type = $parameter['condition_type']; //untuk pengecekkan data yang diambil COND_TYPE di dalam ORDER_CONDITION_EX
                            $price_list_type = $parameter['price_list_type']; //untuk pengecekkan data yang diambil COND_TYPE di dalam ORDER_CONDITION_EX
                            $price_group = $parameter['price_group'];

                            
                            $error_log = "error:configuration SAP";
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

                            $error_log = "error:create connection SAP";
                            
                            switch ($price_list_type) {
                                case 'PCAS':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('BAPI_SALESORDER_SIMULATE');
                                        $result_query = $f->invoke([
                                            'ORDER_HEADER_IN' => ["DOC_TYPE" => $document_type,
                                                                    "SALES_ORG" => $sales_org,
                                                                    "DISTR_CHAN" => $distribution_channel,
                                                                    "DIVISION" => $division,
                                                                    // "SALES_OFF" => $sales_office,
                                                                    "PRICE_DATE" => $price_date
                                                                ],
                                            'ORDER_ITEMS_IN' => [
                                                [
                                                    "ITM_NUMBER" => $item_number,
                                                    "MATERIAL" => $material,
                                                    // "PLANT" => $plant,
                                                    // "STORE_LOC" => $storage_loc,
                                                    "TARGET_QTY" => $target_qty,
                                                    "TARGET_QU" => $target_qu,
                                                    "REQ_QTY" => $req_qty,
                                                    "SALES_UNIT" => $sales_unit
                                                ]
                                            ],
                                            'ORDER_PARTNERS' => [
                                                [
                                                    "PARTN_ROLE" => $partner_role,
                                                    "PARTN_NUMB" => $partner_number
                                                ]
                                            ]
                                        ]);
                                        
                                        // echo $partner_role." ".$partner_number; exit();
                                        $error_log = "error:processing results";
                                        $order_condition = $result_query['ORDER_CONDITION_EX'];
                                        $pricelist = '';
                                        if (count($order_condition) > 0) {
                                            for ($i=0; $i < count($order_condition); $i++) { 
                                                if ($order_condition[$i]['COND_TYPE'] == $condition_type) {
                                                    $pricelist = $order_condition[$i]['COND_VALUE'];
                                                }
                                            }
                                            $data['result'] = intval($pricelist);
                                            $data['message'] = 'Successfully processed!';
                                        } else {
                                            $return = trim($result_query['RETURN']['MESSAGE']);
                                            $explode = explode(' ', $return);
                                            $data['result'] = 'Price Not Found';
                                            $data['message'] = $error_log;
                                        }
                                        
                                    } catch(SapException $ex) {
                                        $data['result'] = $error_log;
                                        $data['message'] = $ex->getMessage();
                                    }

                                    break;
                                
                                case 'ACAS':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A304',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KNUMH"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                    [
                                                        "TEXT" => "KNUMH = '$exp_result[0]'"
                                                    ]
                                                ],
                                                'FIELDS' => [
                                                    [
                                                        "FIELDNAME" => "KBETR"
                                                    ],
                                                    [
                                                        "FIELDNAME" => "KNUMH"
                                                    ]
                                                ]
                                            ]);
                                            $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                            $price = floatval($exp_result2[0]);
                                            $data['result'] = $price*100;
                                            $data['message'] = 'Successfully processed!';
                                        } else {
                                            $data['result'] = 'Cost Price Not Found';
                                            $data['message'] = $error_log;
                                        }
                                    } catch(SapException $ex) {
                                        $data['result'] = $error_log;
                                        $data['message'] = $ex->getMessage();
                                    }
                                    break;

                                    case 'PCPS':
                                        try {
                                            $options = [
                                                'use_function_desc_cache' => false,
                                            ];
                                            $c = new SapConnection($config, $options);
                        
                                            $error_log = "error:access function SAP";
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query = $f->invoke([
                                                'QUERY_TABLE' => 'A814',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                    [
                                                        "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                    ],
                                                    [
                                                        "TEXT" => "AND MATNR = '$material' "
                                                    ],
                                                    [
                                                        "TEXT" => "AND KSCHL = '$condition_type'"
                                                    ]
                                                ],
                                                'FIELDS' => [
                                                    [
                                                        "FIELDNAME" => "KNUMH"
                                                    ],
                                                    [
                                                        "FIELDNAME" => "MATNR"
                                                    ],
                                                    [
                                                        "FIELDNAME" => "DATAB"
                                                    ],
                                                    [
                                                        "FIELDNAME" => "DATBI"
                                                    ]
                                                ]
                                            ]);
                                            if (count($result_query['DATA']) > 0) {
                                                $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                                $f = $c->getFunction('RFC_READ_TABLE');
                                                $result_query2 = $f->invoke([
                                                    'QUERY_TABLE' => 'KONP',
                                                    'DELIMITER' => '|',
                                                    'OPTIONS' => [
                                                        [
                                                            "TEXT" => "KNUMH = '$exp_result[0]'"
                                                        ]
                                                    ],
                                                    'FIELDS' => [
                                                        [
                                                            "FIELDNAME" => "KBETR"
                                                        ],
                                                        [
                                                            "FIELDNAME" => "KNUMH"
                                                        ]
                                                    ]
                                                ]);
                                                $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                                $price = floatval($exp_result2[0]);
                                                $data['result'] = $price*100;
                                                $data['message'] = 'Successfully processed!';
                                            } else {
                                                $data['result'] = 'Cost Price Not Found';
                                                $data['message'] = $error_log;
                                            }
                                        } catch(SapException $ex) {
                                            $data['result'] = $error_log;
                                            $data['message'] = $ex->getMessage();
                                        }
                                        break;

                                        case 'PPAS':
                                            try {
                                                $options = [
                                                    'use_function_desc_cache' => false,
                                                ];
                                                $c = new SapConnection($config, $options);
                            
                                                $error_log = "error:access function SAP";
                                                $f = $c->getFunction('RFC_READ_TABLE');
                                                $result_query = $f->invoke([
                                                    'QUERY_TABLE' => 'A305',
                                                    'DELIMITER' => '|',
                                                    'OPTIONS' => [
                                                        [
                                                            "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                        ],
                                                        [
                                                            "TEXT" => "AND MATNR = '$material' "
                                                        ],
                                                        [
                                                            "TEXT" => "AND KSCHL = '$condition_type'"
                                                        ]
                                                    ],
                                                    'FIELDS' => [
                                                        [
                                                            "FIELDNAME" => "KNUMH"
                                                        ],
                                                        [
                                                            "FIELDNAME" => "MATNR"
                                                        ],
                                                        [
                                                            "FIELDNAME" => "DATAB"
                                                        ],
                                                        [
                                                            "FIELDNAME" => "DATBI"
                                                        ]
                                                    ]
                                                ]);
                                                if (count($result_query['DATA']) > 0) {
                                                    $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                                    $f = $c->getFunction('RFC_READ_TABLE');
                                                    $result_query2 = $f->invoke([
                                                        'QUERY_TABLE' => 'KONP',
                                                        'DELIMITER' => '|',
                                                        'OPTIONS' => [
                                                            [
                                                                "TEXT" => "KNUMH = '$exp_result[0]'"
                                                            ]
                                                        ],
                                                        'FIELDS' => [
                                                            [
                                                                "FIELDNAME" => "KBETR"
                                                            ],
                                                            [
                                                                "FIELDNAME" => "KNUMH"
                                                            ]
                                                        ]
                                                    ]);
                                                    $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                                    $price = floatval($exp_result2[0]);
                                                    $data['result'] = $price*100;
                                                    $data['message'] = 'Successfully processed!';
                                                } else {
                                                    $data['result'] = 'Cost Price Not Found';
                                                    $data['message'] = $error_log;
                                                }
                                            } catch(SapException $ex) {
                                                $data['result'] = $error_log;
                                                $data['message'] = $ex->getMessage();
                                            }
                                            break;
                            
                                default:
                                    $data['result'] = NULL;
                                    $data['message'] = 'Invalid Price List Type Parameter!';
                                    break;       
                            }

                            switch ($price_group){
                                case '01':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;
                            
                                case '02':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break; 
                                
                                case 'AF':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                                case 'DL':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                                case 'EU':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                                case 'NA':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                                case 'AT':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                                case 'UT':
                                    try {
                                        $options = [
                                            'use_function_desc_cache' => false,
                                        ];
                                        $c = new SapConnection($config, $options);
                    
                                        $error_log = "error:access function SAP";
                                        $f = $c->getFunction('RFC_READ_TABLE');
                                        $result_query = $f->invoke([
                                            'QUERY_TABLE' => 'A811',
                                            'DELIMITER' => '|',
                                            'OPTIONS' => [
                                                [
                                                    "TEXT" => "DATAB <= '$price_date' AND DATBI >= '$price_date' "
                                                ],
                                                [
                                                    "TEXT" => "AND MATNR = '$material' "
                                                ],
                                                [
                                                    "TEXT" => "AND KSCHL = '$condition_type'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ],
                                                [
                                                    "FIELDNAME" => "MATNR"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATAB"
                                                ],
                                                [
                                                    "FIELDNAME" => "DATBI"
                                                ]
                                            ]
                                        ]);
                                        if (count($result_query['DATA']) > 0) {
                                            $exp_result = explode('|',$result_query['DATA'][0]['WA']);
                                            $f = $c->getFunction('RFC_READ_TABLE');
                                            $result_query2 = $f->invoke([
                                                'QUERY_TABLE' => 'KONP',
                                                'DELIMITER' => '|',
                                                'OPTIONS' => [
                                                [
                                                    "TEXT" => "KONDA = '$exp_result[0]'"
                                                ]
                                            ],
                                            'FIELDS' => [
                                                [
                                                    "FIELDNAME" => "KBETR"
                                                ],
                                                [
                                                    "FIELDNAME" => "KONDA"
                                                ]
                                            ]
                                        ]);
                                        $exp_result2 = explode('|',$result_query2['DATA'][0]['WA']);
                                        $price = floatval($exp_result2[0]);
                                        $data['result'] = $price*100;
                                        $data['message'] = 'Successfully processed!';
                                    } else {
                                        $data['result'] = 'Cost Price Not Found';
                                        $data['message'] = $error_log;
                                    }
                                } catch(SapException $ex) {
                                    $data['result'] = $error_log;
                                    $data['message'] = $ex->getMessage();
                                }
                                break;

                            default:
                                $data['result'] = NULL;
                                $data['message'] = 'Invalid Price Price Group Parameter!';
                                break;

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