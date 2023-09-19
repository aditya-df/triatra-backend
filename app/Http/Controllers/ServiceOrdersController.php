<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;
    use App\Http\Controllers\ConvertsController;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class ServiceOrdersController extends Controller
    {
        // protected $convertsController;

        // public function __construct(ConvertsController $globalController)
        // {
        //     $this->convertsController = $globalController;
        // }

        public function create(Request $request)
        {
            
            $error_log = "error_01";
            $parameter = $request->all();
           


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
            $device_data = $parameter['oppty_id'];
            
            //IT-OPERATION
            $activity = "10";
            $control_key = "INT";
            $work_center = "SERVICE";
            $description = "TEST1";
            $language = "EN";
            

            date_default_timezone_set('Asia/Jakarta');
            $data = array();
            include_once '../resources/config/CISHELP.php';
                    
            $config = [
                'ashost' => AHOST,
                'sysnr'  => SYSNR,
                'client' => CLIENT,
                'user'   => USER,
                'passwd' => PASSWORD,
                'trace'  => SapConnection::TRACE_LEVEL_OFF,
            ];
            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);

                $error_log = "error_05";
                $f = $c->getFunction('BAPI_ALM_ORDER_MAINTAIN');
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

                $service_orders = $result_query['RETURN'][0]['MESSAGE'];
                print_r($service_orders);exit();
                if (count($service_orders) > 0) {
                    // for ($i=0; $i < count($order_condition); $i++) { 
                    //     if ($order_condition[$i]['COND_TYPE'] == $condition_type) {
                    //         $pricelist = $order_condition[$i]['COND_VALUE'];
                    //     }
                    // }
                    // $data['result'] = intval($pricelist);
                } 
                
                $error_log = "false";
                $data['message'] = 'Successfully processed!';

            } catch(SapException $ex) {
                $data['record'] = $ex->getMessage();
                $data['message'] = 'Exception 1';
            }


            return response()->json([
                'data'    => $data
            ], 200);
        }

        public function check_status(Request $request)
        {
            $error_log = "error_01";
            $parameter = $request->all();

            date_default_timezone_set('Asia/Jakarta');
            $data = array();
            include_once '../resources/config/CISHELP.php';
                    
            $config = [
                'ashost' => AHOST,
                'sysnr'  => SYSNR,
                'client' => CLIENT,
                'user'   => USER,
                'passwd' => PASSWORD,
                'trace'  => SapConnection::TRACE_LEVEL_OFF,
            ];
            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);

                $error_log = "error_05";
                $f = $c->getFunction('BAPI_ALM_ORDER_GET_DETAIL');
                $result = $f->invoke([
                    'NUMBER' => str_pad($parameter['order_no'],12,"0",STR_PAD_LEFT)
                ]);

                $service_order_status = $result['ES_HEADER'][0]['SYS_STATUS'];
                print_r($service_order_status);exit();
                if (count($service_order_status) > 0) {
                    // for ($i=0; $i < count($order_condition); $i++) { 
                    //     if ($order_condition[$i]['COND_TYPE'] == $condition_type) {
                    //         $pricelist = $order_condition[$i]['COND_VALUE'];
                    //     }
                    // }
                    // $data['result'] = intval($pricelist);
                } 
                
                $error_log = "false";
                $data['message'] = 'Successfully processed!';

            } catch(SapException $ex) {
                $data['record'] = $ex->getMessage();
                $data['message'] = 'Exception 1';
            }


            return response()->json([
                'data'    => $data
            ], 200);

        }
    }
    
?>