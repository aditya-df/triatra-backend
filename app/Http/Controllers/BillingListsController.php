<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class BillingListsController extends Controller
    {
        public function index(Request $request)
        {
            date_default_timezone_set('Asia/Jakarta');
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
                
                $f_vbrk = $c->getFunction('RFC_READ_TABLE');
                $yesterday = date('Ymd', strtotime('-1 days'));
                $result_vbrk = $f_vbrk->invoke([
                    'QUERY_TABLE' => 'VBRK',
                    'DELIMITER' => '|',
                    'OPTIONS' => [
                        [
                            "TEXT" => "ERDAT = '$yesterday' AND FKSTO <> 'X' AND VKORG = '2000' AND"
                        ],
                        [
                            "TEXT" => "FKART <> 'ZBE'"

                        ]
                    ],
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "VBELN",
                            "OFFSET" => "000004",
                            "LENGTH" => "000010",
                            "TYPE" => "C",
                            "FIELDTEXT" => "BILLING DOCUMENT"
                        ],
                        [
                            "FIELDNAME" => "FKART",
                            "OFFSET" => "000015",
                            "LENGTH" => "000004",
                            "TYPE" => "C",
                            "FIELDTEXT" => "BILLING TYPE"
                        ],
                        [
                            "FIELDNAME" => "ERDAT",
                            "OFFSET" => "000295",
                            "LENGTH" => "000008",
                            "TYPE" => "D",
                            "FIELDTEXT" => "DATE ON WHICH THE RECORD WAS CREATED"
                        ],
                        [
                            "FIELDNAME" => "VKORG",
                            "OFFSET" => "000033",
                            "LENGTH" => "000004",
                            "TYPE" => "C",
                            "FIELDTEXT" => "SALES ORGANIZATION"
                        ],
                    ]
                ]);

                $final_result = array();
                
                for ($i=0; $i < count($result_vbrk['DATA']) ; $i++) { 
                    $row = explode('|', $result_vbrk['DATA'][$i]['WA']);
                    $billing_no = trim($row[0]);
                    $billing_type = trim($row[1]);
                    $billing_created_date = trim($row[2]);
                    
                    $f_vbrp = $c->getFunction('RFC_READ_TABLE');
                    $result_vbrp = $f_vbrp->invoke([
                        'QUERY_TABLE' => 'VBRP',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "VBELN = '$billing_no'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "VBELN",
                                "OFFSET" => "000004",
                                "LENGTH" => "000010",
                                "TYPE" => "C",
                                "FIELDTEXT" => "BILLING DOCUMENT"
                            ],
                            [
                                "FIELDNAME" => "AUBEL",
                                "OFFSET" => "000251",
                                "LENGTH" => "000010",
                                "TYPE" => "C",
                                "FIELDTEXT" => "SALES DOCUMENT"
                            ],
                            [
                                "FIELDNAME" => "AUPOS",
                                "OFFSET" => "000262",
                                "LENGTH" => "000006",
                                "TYPE" => "N",
                                "FIELDTEXT" => "SALES DOCUMENT ITEM"
                            ],
                            [
                                "FIELDNAME" => "MATNR",
                                "OFFSET" => "000271",
                                "LENGTH" => "000040",
                                "TYPE" => "C",
                                "FIELDTEXT" => "MATERIAL NUMBER"
                            ],
                            [
                                "FIELDNAME" => "ARKTX",
                                "OFFSET" => "000312",
                                "LENGTH" => "000040",
                                "TYPE" => "C",
                                "FIELDTEXT" => "SHORT TEXT FOR SALES ORDER ITEM"
                            ],
                            [
                                "FIELDNAME" => "WERKS",
                                "OFFSET" => "000458",
                                "LENGTH" => "000004",
                                "TYPE" => "C",
                                "FIELDTEXT" => "PLANT"
                            ],
                            [
                                "FIELDNAME" => "NETWR",
                                "OFFSET" => "000194",
                                "LENGTH" => "000015",
                                "TYPE" => "P",
                                "FIELDTEXT" => "NET VALUE OF THE BILLING ITEM IN DOCUMENT CURRENCY"
                            ]
                        ]
                    ]);

                    if (count($result_vbrp['DATA']) > 0) {
                        $sample = explode('|', $result_vbrp['DATA'][0]['WA']);
                        $so_no = trim($sample[1]);

                        $f_vbak = $c->getFunction('RFC_READ_TABLE');
                        $result_vbak = $f_vbak->invoke([
                            'QUERY_TABLE' => 'VBAK',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "VBELN = '$so_no'"
                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "VBELN",
                                    "OFFSET" => "000004",
                                    "LENGTH" => "000010",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "BILLING DOCUMENT"
                                ],
                                [
                                    "FIELDNAME" => "ERDAT",
                                    "OFFSET" => "000015",
                                    "LENGTH" => "000008",
                                    "TYPE" => "D",
                                    "FIELDTEXT" => "DATE ON WHICH THE RECORD WAS CREATED"
                                ]
                            ]
                        ]);

                        if(count($result_vbak['DATA']) > 0){
                            $row_2 = explode('|', $result_vbak['DATA'][0]['WA']);
                            $so_created_date = trim($row_2[1]);
                            $date1 = date_create($billing_created_date); 
                            $date2 = date_create($so_created_date);
                            $diff = date_diff($date1,$date2);
                            $diff = intval($diff->format('%a'));
                            for ($j=0; $j < count($result_vbrp['DATA']); $j++) { 
                                $row_3 = explode('|', $result_vbrp['DATA'][$j]['WA']); 
                                if(date('Ymd', strtotime($so_created_date)) == date('Ymd', strtotime($billing_created_date)) || $diff > 30){
                                    $billing_amount = floatval(trim($row_3[6])) * 100 ;
                                    $final_result[] = array(
                                                    'billing_no' => $billing_no,
                                                    'billing_type' => $billing_type,
                                                    'billing_created_date' => date('d-M-Y', strtotime($billing_created_date)),
                                                    'billing_amount' => $billing_amount,
                                                    'so_no' => $so_no,
                                                    'so_created_date' => date('d-M-Y', strtotime($so_created_date)),
                                                    'so_item' => intval($row_3[2]),
                                                    'pn' => trim($row_3[3]),
                                                    'pn_desc' => trim($row_3[4]),
                                                    'plant' => trim($row_3[5]),
                                                    'diff' => $diff
                                                );
                                }
                            }
                        }else{
                            echo $so_no.'~'.$billing_no;exit();
                        }
                    }else{
                        echo $billing_no;exit();
                    }
                }

                $result['data'] = $final_result;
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