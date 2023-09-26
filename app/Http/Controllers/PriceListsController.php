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
            
            $error_log = "error_01:call function & variable declaration";
            $parameter = $request->all();
            // $bearerToken = $request->bearerToken();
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

            // echo $partner_number;
            // echo $sales_org;
            // exit();

            // if (isset($bearerToken)) {
            //     $check_user = User::join('user_tokens', 'users.id', '=', 'user_tokens.user_id')
            //                       ->where('api_token', $bearerToken)
            //                       ->get()->toArray();
                
                $error_log = "error_02:configuration SAP";
                // if (count($check_user) > 0) {
                    date_default_timezone_set('Asia/Jakarta');
                    $result = array();
                    include_once '../resources/config/IT_SUPPORT.php';
                    
                    $error_log = "error_03:import resource SAP config";
                    $config = [
                        'ashost' => AHOST,
                        'sysnr'  => SYSNR,
                        'client' => CLIENT,
                        'user'   => USER,
                        'passwd' => PASSWORD,
                        'trace'  => SapConnection::TRACE_LEVEL_OFF,
                    ];

                    $error_log = "error_04:create connection SAP";
                    try {
                        $options = [
                            'use_function_desc_cache' => false,
                        ];
                        $c = new SapConnection($config, $options);

                        $error_log = "error_05:access function SAP";
                        $f = $c->getFunction('BAPI_SALESORDER_SIMULATE');
                        $result_query = $f->invoke([
                            'ORDER_HEADER_IN' => ["DOC_TYPE" => $document_type,
                                                    "SALES_ORG" => $sales_org,
                                                    "DISTR_CHAN" => $distribution_channel,
                                                    "DIVISION" => $division,
                                                    "SALES_OFF" => $sales_office,
                                                    "PRICE_DATE" => $price_date
                                                ],
                            'ORDER_ITEMS_IN' => [
                                [
                                    "ITM_NUMBER" => $item_number,
                                    "MATERIAL" => $material,
                                    "PLANT" => $plant,
                                    "STORE_LOC" => $storage_loc,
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

                        $data_query = ([
                            'ORDER_HEADER_IN' => ["DOC_TYPE" => $document_type,
                                                    "SALES_ORG" => $sales_org,
                                                    "DISTR_CHAN" => $distribution_channel,
                                                    "DIVISION" => $division,
                                                    "SALES_OFF" => $sales_office,
                                                    "PRICE_DATE" => $price_date
                                                ],
                            'ORDER_ITEMS_IN' => [
                                [
                                    "ITM_NUMBER" => $item_number,
                                    "MATERIAL" => $material,
                                    "PLANT" => $plant,
                                    "STORE_LOC" => $storage_loc,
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
                        $error_log = "error_06:processing results";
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
                            $data['result'] = 'Price Not Found';
                            $data['message'] = $error_log;
                        }
                        
                    } catch(SapException $ex) {
                        // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                        $data['result'] = $ex->getMessage();
                        $data['message'] = $error_log;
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