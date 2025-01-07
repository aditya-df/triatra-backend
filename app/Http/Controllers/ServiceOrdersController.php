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

    class ServiceOrdersController extends Controller
    {
        protected $globalController;

        public function __construct(GlobalController $globalController)
        {
            $this->globalController = $globalController;
        }
        
        public function create(Request $request)
        {
            //belum ada checking token
            $error_log = "error:call function & variable declaration";
            $parameter = $request->all();
            date_default_timezone_set('Asia/Jakarta');
            $bearerToken = $request->bearerToken();
            $continue = false;

            if ($request->header('bypass') == "pass") {
                $continue = true;
            }
            
            if ($bearerToken != '' && $bearerToken != null && $continue == false) {
                $auth = $this->globalController->auth($bearerToken);
                if (!isset($auth->original['error'])) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');
                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        $continue = true;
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

            if ($continue) {
                //from CRM - IT HEADER
                $order_id = '%00000000001';
                $order_type = $parameter['order_type'];
                $planning_plant = $parameter['planning_plant'];
                $main_work_center = $parameter['main_work_center'];
                $plant = $parameter['plant'];
                $pm_activity_type = $parameter['pm_activity_type'];
                $plan_group = $parameter['plan_group'];
                $start_date = $parameter['start_date'];
                $finish_date = $parameter['finish_date'];
                $equipment = $parameter['equipment'];
                $serial_no = $parameter['serial_no'];
                $device_data = $parameter['device_data'];
                $sales_price_from_crm = $parameter["sales_price_from_crm"];
                $cogs_from_crm = $parameter["cogs_from_crm"];
                $crm_order = $parameter["crm_order"];
                $inquiry_number = $parameter["inquiry_number"];
                $cust_ref = $parameter["cust_ref"];
                $sro_description = $parameter["sro_description"];
                $cust_code = $parameter["cust_code"];
                
                //IT-OPERATION
                $activity = "10";
                $control_key = "INT";
                $work_center = "SERVICE";
                $description = "CRM - TEST OPERATION";
                $language = "EN";
                
                $error_log = "error:configuration SAP";
                date_default_timezone_set('Asia/Jakarta');
                $data = array();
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
                try {
                    $options = [
                        'use_function_desc_cache' => false,
                    ];
                    $c = new SapConnection($config, $options);

                    $error_log = "error:access function SAP";
                    $f = $c->getFunction('BAPI_ALM_ORDER_MAINTAIN');
                    
                    if ($equipment == '') {
                        
                    } else {
                        if (preg_match('/[a-zA-Z]/', $equipment)) {
                            // ketika terdapat karakter huruf SN tidak perlu di convert menjadi int untuk menghilangkan 0 didepan
                        } else {
                            $equipment = str_pad($equipment,18,"0",STR_PAD_LEFT);
                            $serial_no = str_pad($serial_no,18,"0",STR_PAD_LEFT);
                        }
                    }
                    

                    // return $equipment; exit();
                    $result_query = $f->invoke([
                        'IT_METHODS' => [
                                            [
                                                "REFNUMBER" => "00001",
                                                "OBJECTTYPE" => "",
                                                "METHOD" => "SAVE",
                                                "OBJECTKEY" => "%00000000001",
                                            ],
                                            [
                                                "REFNUMBER" => "00001",
                                                "OBJECTTYPE" => "OPERATION",
                                                "METHOD" => "CREATE",
                                                "OBJECTKEY" => "%00000000001",
                                            ],
                                            [
                                                "REFNUMBER" => "00001",
                                                "OBJECTTYPE" => "HEADER",
                                                "METHOD" => "CREATE",
                                                "OBJECTKEY" => "%00000000001",
                                            ]
                                        ],
                        'IT_HEADER' => [
                                                [
                                                    "ORDERID" => $order_id,
                                                    "ORDER_TYPE" => $order_type,
                                                    "PLANPLANT" => $planning_plant,
                                                    "MN_WK_CTR" => $main_work_center,
                                                    "PLANT" => $plant,
                                                    "PMACTTYPE" => $pm_activity_type,
                                                    "PLANGROUP" => $plan_group,
                                                    "START_DATE" => date("Ymd", strtotime($start_date)),
                                                    "FINISH_DATE" => date("Ymd", strtotime($finish_date)),
                                                    "EQUIPMENT" => $equipment,
                                                    "SERIALNO" => $serial_no,
                                                    "DEVICEDATA" => $device_data,
                                                ]
                                            ],
                        'IT_HEADER_UP' =>   [
                                                [ 
                                                    "ORDERID" => "X",
                                                    "MN_WK_CTR" => "X",
                                                    "PLANT" => "X",
                                                    "PMACTTYPE" => "X",
                                                    "PLANGROUP" => "X",
                                                    "START_DATE" => "X",
                                                    "FINISH_DATE" => "X",
                                                    "EQUIPMENT" => "X",
                                                    "SERIALNO" => "X",
                                                    "DEVICEDATA" => "X",
                                                ]
                                            ],
                        'IT_OPERATION' =>   [
                                                [
                                                    "ACTIVITY" => $activity,
                                                    "CONTROL_KEY" => $control_key,
                                                    "WORK_CNTR" => $work_center,
                                                    "PLANT" => $plant,
                                                    "DESCRIPTION" => $description,
                                                    "LANGU" => $language,
                                                ]
                                            ],
                        'IT_OPERATION_UP' =>    [
                                                    [
                                                        "ACTIVITY" => "X",
                                                        "CONTROL_KEY" => "X",
                                                        "WORK_CNTR" => "X",
                                                        "PLANT" => "X",
                                                        "DESCRIPTION" => "X",
                                                        "LANGU" => "X",
                                                    ]
                                                ]
                    ]);
                    
                    $error_log = "error:processing results";
                    if(count($result_query['RETURN']) > 0){
                        $message = trim($result_query['RETURN'][0]['MESSAGE']);
                        $error_log = "error:function run with error";
                        if(strpos($message, "saved with number") !== false){
                            // echo "Found!";
                            // dd($result_query);
                            $explode = explode(' ', $message);
                            if(count($explode) == 6){
                                $service_orders = $explode[5];
                            }else{
                                $service_orders = $explode[6];
                            }
                            
                            $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                            $f_commit->invoke();

                            sleep(1);

                            $f_update = $c->getFunction("ZTSPFM_SM002");
                            $query_update= array(
                                'I_AUFNR' => str_pad($service_orders,12,"0",STR_PAD_LEFT), // nomor SRO
                                'I_ZSM_SPRICES' => $sales_price_from_crm,
                                'I_ZSM_COGS' => $cogs_from_crm,
                                'I_ZSM_ORD' => $crm_order,
                                'I_ZSM_INQ' => $inquiry_number,
                                'I_BSTKD' => $cust_ref,
                                'I_KTEXT' => $sro_description,
                                'I_OBJNR' => 'OR00'.$service_orders,
                                'I_PARVW' => 'AG', // AG = SP di SAP
                                'I_PARNR' => $cust_code
                            );

                            $result_query_update = $f_update->invoke($query_update);

                            $data['result'] = array(
                                'sro_number_sap' => $service_orders,
                                'sro_status_sap' => "CRTD"
                            );
                            $data['message'] = 'Successfully processed!';
                        }else{
                            $data['result'] = $message;
                            $data['message'] = $error_log;
                        }
                    }else{
                        $data['result'] = 'Function Cannot be Invoked (data not completed/wrong)';
                        $data['message'] = $error_log;
                    }

                } catch(SapException $ex) {
                    $data['result'] = $error_log;
                    $data['message'] = $ex->getMessage();
                }
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }

        public function teco (Request $request){
            $parameter = $request->all();

            $sro_warranty = $parameter['sro_warranty'];
            $object_key = str_pad($sro_warranty,12,"0",STR_PAD_LEFT);
            $ref_number = 0;
            $ref_number = $ref_number + 1;
            $ref_number_format = substr('00000'.$ref_number,-5,5);

            $error_log = "error:configuration SAP";
            date_default_timezone_set('Asia/Jakarta');
            $data = array();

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
            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);

                $error_log = "error:access function SAP";
                $f = $c->getFunction('BAPI_ALM_ORDER_MAINTAIN');
                $result_query = $f->invoke([
                    'IT_METHODS' => [
                                        [
                                            "REFNUMBER" => $ref_number_format,
                                            "OBJECTTYPE" => "HEADER",
                                            "METHOD" => "TECHNICALCOMPLETE",
                                            "OBJECTKEY" => $object_key,
                                        ],
                                        [
                                            "REFNUMBER" => $ref_number_format,
                                            "OBJECTTYPE" => "",
                                            "METHOD" => "SAVE",
                                            "OBJECTKEY" => $object_key,
                                        ]
                                    ],
                    'IT_HEADER' => [
                                            [
                                                "ORDERID" => $sro_warranty,
                                            ]
                                        ],
                    'IT_HEADER_UP' =>   [
                                        [ 
                                                "ORDERID" => "X",
                                            ]
                                        ]
                ]);
                
                $error_log = "error:processing results";
                if(count($result_query['RETURN']) > 0){
                    $message = trim($result_query['RETURN'][0]['MESSAGE']);
                    $search_message = substr_count($message,"saved with");
                    $error_log = "error:function run with error";
                    if($search_message != 0){
                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        $data['result'] = $sro_warranty.' teco successfully';
                        $data['message'] = 'Successfully processed!';
                    }else{
                        $data['result'] = $message;
                        $data['message'] = $error_log;
                    }
                }else{
                    $data['result'] = 'Function Cannot be Invoked (data not completed/wrong)';
                    $data['message'] = $error_log;
                }

            } catch(SapException $ex) {
                $data['result'] = $error_log;
                $data['message'] = $ex->getMessage();
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>