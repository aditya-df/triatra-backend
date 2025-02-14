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

    class SalesOrdersController extends Controller
    {
        protected $globalController;

        public function __construct(GlobalController $globalController)
        {
            $this->globalController = $globalController;
        }
        
        public function index(Request $request){
            $error_log = "error:call function & variable declaration";
            $response = $request->all();
            date_default_timezone_set('Asia/Jakarta');
            $bearerToken = $request->bearerToken();
            
            if ($bearerToken != '' && $bearerToken != null) {
                $auth = $this->globalController->auth($bearerToken);
                if (!isset($auth->original['error'])) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');
                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ'){
                        $result = array();
                        // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
                        // include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development
                        
                        $error_log = "error:configuration SAP";
                        $config = [
                            'ashost' => env('SAP_AHOST'),
                            'sysnr'  => env('SAP_SYSNR'),
                            'client' => env('SAP_CLIENT'),
                            'user'   => env('SAP_USER'),
                            'passwd' => env('SAP_PASSWORD'),
                            'trace'  => SapConnection::TRACE_LEVEL_OFF,
                            // 'saprouter' => env('SAP_SAPROUTER'),
                        ];

                        $error_log = "error:create connection SAP";
                        $data['result'] = NULL;
                        $data['message'] = $error_log;
                        try {
                            $options = [
                                'use_function_desc_cache' => false,
                            ];
                            $c = new SapConnection($config, $options);

                            $order_items_in = array();
                            $order_items_inx = array();
                            $order_partners = array();
                            $order_schedules_in = array();
                            $order_schedules_inx = array(); 
                            $order_conditions_in = array();
                            $order_conditions_inx = array();

                            $error_log = "error_05";
                            $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');
                            
                            $item_no = 10;

                            if ($response['doc_type'] == "ZSC" || $response['doc_type'] == "ZST" ) {
                                # code...
                                
                                // Sold to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "AG",
                                    "PARTN_NUMB" => str_pad($response['sold_to_party'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                );
                                // Sales Emp 1
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "VE",
                                    "PARTN_NUMB" => $response['sales_emp_1']// "10117050" // isian
                                );

                                // Ship to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "WE",
                                    "PARTN_NUMB" => str_pad($response['ship_to_party'],10,"0",STR_PAD_LEFT) // "72003289" // isian
                                );

                                // End Cust
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZC",
                                    "PARTN_NUMB" => str_pad($response['end_customer'],10,"0",STR_PAD_LEFT) // "72001179" // isian
                                );
                                
                                // Sold to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZG",
                                    "PARTN_NUMB" => str_pad($response['customer_group'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                );

                                // MKT Representative
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZM",
                                    "PARTN_NUMB" => $response['mkt_rep']// "10114033" // isian
                                );

                                // Sales Emp 2
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "S2",
                                    "PARTN_NUMB" => $response['sales_emp_2']// "10117050" // isian
                                );

                                $list_item = $response['items'];
                                for ($i=0; $i < count($list_item); $i++) { 
                                    $item_no_pad = str_pad($item_no,6,"0",STR_PAD_LEFT);

                                    $conv_data = array
                                        (
                                            'uom' => $list_item[$i]['target_qu']
                                        );

                                    $conv_result = $this->globalController->conversion($conv_data);

                                    $order_items_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad, // "000010",
                                        "PO_ITM_NO" => strval($item_no),
                                        "HG_LV_ITEM" => $list_item[$i]['hg_lv_item'],
                                        "MATERIAL" => $list_item[$i]['material'], // "RC1790625", // isian
                                        "PLANT" => $list_item[$i]['plant'], // "1005", // isian
                                        "STORE_LOC" => $list_item[$i]['store_loc'], // "BL01", // isian
                                        "TARGET_QU" => $conv_result['uom'], // "PC", // isian
                                        "ITEM_CATEG" => $list_item[$i]['item_categ'], // "ZSSW", // isian
                                        "PURCH_NO_S" => $list_item[$i]['purch_no_s'] // "ORT230014523" // isian
                                    );
        
                                    $order_items_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "PO_ITM_NO" => "X",
                                        "HG_LV_ITEM" => "X",
                                        "MATERIAL" => "X",
                                        "CUST_MAT22" => "X",
                                        "PLANT" => "X",
                                        "STORE_LOC" => "X",
                                        "TARGET_QU" => "X",
                                        "ITEM_CATEG" => "X",
                                        "PURCH_NO_S" => "X"
                                    );
                                    
                                    $order_schedules_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => $list_item[$i]['req_date'], // "20230926", // isian
                                        "REQ_QTY" => $list_item[$i]['req_qty'] // 1 // isian
                                    );
                                    
                                    $order_schedules_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => "X",
                                        "REQ_QTY" => "X"
                                    );

                                    if (substr($list_item[$i]['material'],0,2) == "RC") {
                                        $item_no_to_condition = str_pad($item_no,6,"0",STR_PAD_LEFT);
                                        $cond_type_1 = $list_item[$i]['cond_type_1'];
                                        $cond_value = $list_item[$i]['value_cond_type_1'];
                                        $cond_type_2 = $list_item[$i]['cond_type_2'];
                                        $cond_type_3 = $list_item[$i]['cond_type_3'];
                                        $amount = floatval($list_item[$i]['value_cond_type_3'])/1000;
                                    }
        
                                    
                                    $item_no = $item_no + 10;
                                }

                                $order_conditions_in[] = array(
                                    "ITM_NUMBER" => $item_no_to_condition,
                                    "COND_TYPE" => $cond_type_1, // "ZPWR", // isian
                                    "COND_VALUE" => $cond_value // 3 // isian
                                );

                                $order_conditions_inx[] = array(
                                    "ITM_NUMBER" => $item_no_to_condition,
                                    "COND_TYPE" => $cond_type_1, // isian
                                    "COND_VALUE" => "X",
                                    "CURRENCY" => "X"
                                );
        
                                $order_conditions_inx[] = array(
                                    "ITM_NUMBER" => $item_no_to_condition,
                                    "COND_TYPE" => $cond_type_2, // isian
                                    "COND_VALUE" => "X",
                                    "CURRENCY" => "X"
                                );

                                if ($amount != '0') {
                                    $order_conditions_in[] = array(
                                        "ITM_NUMBER" => $item_no_to_condition,
                                        "COND_TYPE" => $cond_type_3, // "ZPAM/ZIDM", // isian
                                        "COND_VALUE" => $amount // 3 // isian
                                    );
                                    
                                    $order_conditions_inx[] = array(
                                        "ITM_NUMBER" => $item_no_to_condition,
                                        "COND_TYPE" => $cond_type_3, // isian
                                        "COND_VALUE" => "X",
                                        "CURRENCY" => "X"
                                    );
                                }
                                

                            } else if ($response['doc_type'] == "ZSP" || $response['doc_type'] == "ZSVH" || $response['doc_type'] == "ZIP") || $response['doc_type'] == "ZVHS" ) {
                                # code...

                                // Sold to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "AG",
                                    "PARTN_NUMB" => str_pad($response['sold_to_party'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                );
                                // Sales Emp 1
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "VE",
                                    "PARTN_NUMB" => $response['sales_emp_1']// "10117050" // isian
                                );

                                // Ship to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "WE",
                                    "PARTN_NUMB" => str_pad($response['ship_to_party'],10,"0",STR_PAD_LEFT) // "72003289" // isian
                                );

                                // End Cust
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZC",
                                    "PARTN_NUMB" => str_pad($response['end_customer'],10,"0",STR_PAD_LEFT) // "72001179" // isian
                                );
                                
                                // Sold to Party
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZG",
                                    "PARTN_NUMB" => str_pad($response['customer_group'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                );

                                // MKT Representative
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "ZM",
                                    "PARTN_NUMB" => $response['mkt_rep']// "10114033" // isian
                                );

                                // Sales Emp 2
                                $order_partners[] = array(
                                    "PARTN_ROLE" => "S2",
                                    "PARTN_NUMB" => $response['sales_emp_2']// "10117050" // isian
                                );

                                $list_item = $response['items'];
                                for ($i=0; $i < count($list_item); $i++) { 
                                    $item_no_pad = str_pad($item_no,6,"0",STR_PAD_LEFT);

                                    $conv_data = array
                                        (
                                            'uom' => $list_item[$i]['target_qu']
                                        );

                                    $conv_result = $this->globalController->conversion($conv_data);

                                    $order_items_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad, // "000010",
                                        "PO_ITM_NO" => strval($item_no),
                                        "HG_LV_ITEM" => $list_item[$i]['hg_lv_item'],
                                        "MATERIAL" => $list_item[$i]['material'], // "RC1790625", // isian
                                        "PLANT" => $list_item[$i]['plant'], // "1005", // isian
                                        "STORE_LOC" => $list_item[$i]['store_loc'], // "BL01", // isian
                                        "TARGET_QU" => $conv_result['uom'], // "PC", // isian
                                        "ITEM_CATEG" => $list_item[$i]['item_categ'], // "ZSSW", // isian
                                        "PURCH_NO_S" => $list_item[$i]['purch_no_s'] // "ORT230014523" // isian
                                    );
        
                                    $order_items_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "PO_ITM_NO" => "X",
                                        "HG_LV_ITEM" => "X",
                                        "MATERIAL" => "X",
                                        "CUST_MAT22" => "X",
                                        "PLANT" => "X",
                                        "STORE_LOC" => "X",
                                        "TARGET_QU" => "X",
                                        "ITEM_CATEG" => "X",
                                        "PURCH_NO_S" => "X"
                                    );
                                    
                                    $order_schedules_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => $list_item[$i]['req_date'], // "20230926", // isian
                                        "REQ_QTY" => $list_item[$i]['req_qty'] // 1 // isian
                                    );
                                    
                                    $order_schedules_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => "X",
                                        "REQ_QTY" => "X"
                                    );

                                    $cond_type_1 = $list_item[$i]['cond_type_1'];
                                    $cond_value = $list_item[$i]['value_cond_type_1'];
                                    $cond_type_2 = $list_item[$i]['cond_type_2'];
                                    $cond_type_3 = $list_item[$i]['cond_type_3'];
                                    $amount = floatval($list_item[$i]['value_cond_type_3'])/1000;
                                    
                                    $array_data = array(
                                        'document_type'=>'ZIP',
                                        'sales_org' => $response['sales_org'],
                                        'distribution_channel'=>$response['distr_chan'],
                                        'division'=>$response['division'],
                                        'sales_office'=>$list_item[$i]['plant'],
                                        'price_date'=>$list_item[$i]['price_date_item'],
                                        'item_number'=>'00010',
                                        'material'=>$list_item[$i]['material'],
                                        'plant'=>$list_item[$i]['plant'],
                                        'storage_loc'=>$list_item[$i]['store_loc'],
                                        'target_qty'=> strval($list_item[$i]['req_qty']),
                                        'target_qu'=>$list_item[$i]['target_qu'],
                                        'req_qty'=> strval($list_item[$i]['req_qty']),
                                        'sales_unit'=>$list_item[$i]['target_qu'],
                                        'partner_role'=>'SP',
                                        'partner_number'=>$response['sold_to_party'],
                                        'condition_type'=>$list_item[$i]['cond_type_2'],
                                        'price_list_type'=>$list_item[$i]['price_list_type'],
                                        'price_group'=>$list_item[$i]['price_group']
                                    );
                                    $return_price_list = $this->getPriceList($array_data);
                                    
                                    if ($return_price_list->data->message != 'Successfully processed!') {
                                        $data['result'] = NULL;
                                        $data['message'] = 'Please Check Price List Item : '.$list_item[$i]['material'];
                                        
                                        return response()->json([
                                            'data'    => $data
                                        ], 200);
                                    }

                                    if ($return_price_list->data->result == 0) {
                                        $data['result'] = NULL;
                                        $data['message'] = 'Price List Item not maintenance or devine by 0 : '.$list_item[$i]['material'];
                                        
                                        return response()->json([
                                            'data'    => $data
                                        ], 200);
                                    }

                                    $order_conditions_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "COND_TYPE" => $cond_type_2, // "ZPRT", // isian
                                        "COND_VALUE" => floatval($return_price_list->data->result)/1000 // 3 // isian
                                    );
            
                                    $order_conditions_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "COND_TYPE" => $cond_type_2, // isian
                                        "COND_VALUE" => "X",
                                        "CURRENCY" => "X"
                                    );
    
                                    if ($amount != '0') {
                                        $order_conditions_in[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "COND_TYPE" => $cond_type_3, // "ZPAM/ZIDM", // isian
                                            "COND_VALUE" => $amount // 3 // isian
                                        );
                                        
                                        $order_conditions_inx[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "COND_TYPE" => $cond_type_3, // isian
                                            "COND_VALUE" => "X",
                                            "CURRENCY" => "X"
                                        );
                                    }

                                    $item_no = $item_no + 10;
                                }

                            } else {
                                # code...
                                $list_item = $response['items'];
                                for ($i=0; $i < count($list_item); $i++) { 
                                    $item_no_pad = str_pad($item_no,6,"0",STR_PAD_LEFT);

                                    $conv_data = array
                                        (
                                            'uom' => $list_item[$i]['target_qu']
                                        );

                                    $conv_result = $this->globalController->conversion($conv_data);

                                    $order_items_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad, // "000010",
                                        "PO_ITM_NO" => strval($item_no),
                                        "HG_LV_ITEM" => $list_item[$i]['hg_lv_item'],
                                        "MATERIAL" => $list_item[$i]['material'], // "RC1790625", // isian
                                        "PLANT" => $list_item[$i]['plant'], // "1005", // isian
                                        "STORE_LOC" => $list_item[$i]['store_loc'], // "BL01", // isian
                                        "TARGET_QU" => $conv_result['uom'], // "PC", // isian
                                        "ITEM_CATEG" => $list_item[$i]['item_categ'], // "ZSSW", // isian
                                        "PURCH_NO_S" => $list_item[$i]['purch_no_s'] // "ORT230014523" // isian
                                    );
        
                                    $order_items_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "PO_ITM_NO" => "X",
                                        "HG_LV_ITEM" => "X",
                                        "MATERIAL" => "X",
                                        "CUST_MAT22" => "X",
                                        "PLANT" => "X",
                                        "STORE_LOC" => "X",
                                        "TARGET_QU" => "X",
                                        "ITEM_CATEG" => "X",
                                        "PURCH_NO_S" => "X"
                                    );
                                    
                                    $order_schedules_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => $list_item[$i]['req_date'], // "20230926", // isian
                                        "REQ_QTY" => $list_item[$i]['req_qty'] // 1 // isian
                                    );
                                    
                                    $order_schedules_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_DATE" => "X",
                                        "REQ_QTY" => "X"
                                    );
        
                                    $order_conditions_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "COND_TYPE" => $list_item[$i]['cond_type_1'], // "ZPWR", // isian
                                        "COND_VALUE" => $list_item[$i]['value_cond_type_1'] // 3 // isian
                                    );
            
                                    $order_conditions_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "COND_TYPE" => $list_item[$i]['cond_type_1'], // isian
                                        "COND_VALUE" => "X",
                                        "CURRENCY" => "X"
                                    );
            
                                    $order_conditions_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "COND_TYPE" => $list_item[$i]['cond_type_2'], // isian
                                        "COND_VALUE" => "X",
                                        "CURRENCY" => "X"
                                    );

                                    if ($list_item[$i]['value_cond_type_3'] != '0') {
                                        $order_conditions_in[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "COND_TYPE" => $list_item[$i]['cond_type_3'], // "ZPAM/ZIDM", // isian
                                            "COND_VALUE" => floatval($list_item[$i]['value_cond_type_3'])/1000 // 3 // isian
                                        );
                                        
                                        $order_conditions_inx[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "COND_TYPE" => $list_item[$i]['cond_type_3'], // isian
                                            "COND_VALUE" => "X",
                                            "CURRENCY" => "X"
                                        );
                                    }
        
                                    // Sold to Party
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "AG",
                                        "PARTN_NUMB" => str_pad($response['sold_to_party'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                    );
                                    // Sales Emp 1
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "VE",
                                        "PARTN_NUMB" => $response['sales_emp_1']// "10117050" // isian
                                    );
        
                                    // Ship to Party
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "WE",
                                        "PARTN_NUMB" => str_pad($response['ship_to_party'],10,"0",STR_PAD_LEFT) // "72003289" // isian
                                    );
        
                                    // End Cust / Ship to Party
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "ZC",
                                        "PARTN_NUMB" => str_pad($response['end_customer'],10,"0",STR_PAD_LEFT) // "72001179" // isian
                                    );
                                    
                                    // Sold to Party
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "ZG",
                                        "PARTN_NUMB" => str_pad($response['customer_group'],10,"0",STR_PAD_LEFT) // "71000081" // isian
                                    );
        
                                    // MKT Representative
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "ZM",
                                        "PARTN_NUMB" => $response['mkt_rep']// "10114033" // isian
                                    );
        
                                    // Sales Emp 2
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => "S2",
                                        "PARTN_NUMB" => $response['sales_emp_2']// "10117050" // isian
                                    );

                                    $item_no = $item_no + 10;
                                }
                            }
                            

                            // ketika ZSC maka harus ada 2 line item dimana RC dan DC (qty informasinya kosong), ZPWR - ZFR1
                            // ketika ZST bebas bisa multiple qty & item namun informasi data harus lengkap, ZPWR - ZFXR 
                            $query = array(
                                'ORDER_HEADER_IN' => [
                                    "DOC_TYPE" => $response['doc_type'], // "ZSC", // isian
                                    "SALES_ORG" => $response['sales_org'], // "2000", // isian
                                    "DISTR_CHAN" => $response['distr_chan'], // "10", // isian
                                    "DIVISION" => $response['division'], // "07", // isian
                                    "SALES_GRP" => $response['sales_grp'], // "BL1", // isian
                                    "SALES_OFF" => $response['sales_off'], // "1005", // isian
                                    "PURCH_DATE" => $response['purch_date'], // "20230920", // isian
                                    "PRICE_GRP" => $response['price_grp'], // "UT", // isian
                                    "CUST_GROUP" => $response['cust_group'], // "Y1", // isian
                                    "PRICE_LIST" => $response['price_list'], // "Z2", // isian
                                    "INCOTERMS1" => $response['incoterms1'], // "LOC", // isian
                                    "INCOTERMS2" => $response['incoterms2'], // "SUNGAI DANAU", // isian
                                    "PMNTTRMS" => $response['pmnttrms'], // "C030", // isian
                                    "ORD_REASON" => $response['ord_reason'], // "Z05", // isian
                                    "PRICE_DATE" => $response['price_date'], // "20230926", // isian
                                    "CUST_GRP1" => $response['cust_grp1'], // "NCO", // isian
                                    "PURCH_NO_C" => $response['purch_no_c'], // "72003289", // isian
                                    "PURCH_NO_S" => $response['purch_no_s'], // "ORT230014523", // isian
                                    "CURRENCY" => $response['currency'] // "IDR" // isian
                                ],
                                'ORDER_HEADER_INX' => [
                                    "UPDATEFLAG" => "I",
                                    "DOC_TYPE" => "X",
                                    "SALES_ORG" => "X",
                                    "DISTR_CHAN" => "X",
                                    "DIVISION" => "X",
                                    "SALES_GRP" => "X",
                                    "SALES_OFF" => "X",
                                    "PURCH_DATE" => "X",
                                    "PRICE_GRP" => "X",
                                    "CUST_GROUP" => "X",
                                    "PRICE_LIST" => "X",
                                    "INCOTERMS1" => "X",
                                    "INCOTERMS2" => "X",
                                    "PMNTTRMS" => "X",
                                    "ORD_REASON" => "X",
                                    "PRICE_DATE" => "X",
                                    "CUST_GRP1" => "X",
                                    "PURCH_NO_C" => "X",
                                    "PURCH_NO_S" => "X",
                                    "CURRENCY" => "X"
                                ],
                                'ORDER_ITEMS_IN' => $order_items_in,
                                'ORDER_ITEMS_INX' => $order_items_inx,
                                'ORDER_PARTNERS' => $order_partners,
                                'ORDER_SCHEDULES_IN' => $order_schedules_in,
                                'ORDER_SCHEDULES_INX' => $order_schedules_inx,
                                'ORDER_CONDITIONS_IN' => $order_conditions_in,
                                'ORDER_CONDITIONS_INX' => $order_conditions_inx
                            );

                            // dd($order_items_in);
                            $result_query = $f->invoke($query);

                            // print_r($result_query['SALESDOCUMENT']);exit();
                            $error_log = "error:processing results";
                            if (trim($result_query['SALESDOCUMENT']) != '' && $result_query['SALESDOCUMENT'] != null) {
                                $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                $f_commit->invoke();
                                
                                $data['result'] = $result_query['SALESDOCUMENT'];
                                $data['message'] = 'Successfully processed!';
                            } else {
                                $return = $result_query['RETURN'];
                                $result_test = '';
                                //untuk dapetin list error message
                                for ($i=0; $i < count($return) ; $i++) { 
                                    if($return[$i]['TYPE'] == 'E'){
                                        $result_test .= $return[$i]['MESSAGE'].'-';
                                    }   
                                }
                                $data['result'] = $result_test;
                                $data['message'] = $error_log;
                            }
                        
                        } catch(SapException $ex) {
                            // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                            $data['result'] = $error_log;
                            $data['message'] = $ex->getMessage();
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

        function getPriceList($data_array) {
            $payload = array(
                'nrp' => "EKT7A5XZ",
                'source' => "EXT - CRM - MII"
            );
            $payload = json_encode($payload);
    
            $url = env('API1') . '/auth/ext-login';
            $ch = curl_init();
    
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-type: application/json'));
    
            $response3 = curl_exec($ch);
            curl_close($ch);
            $decode3 = json_decode($response3);

            $payload = json_encode($data_array);
    
            $url = env('API2') . '/pricelists';
            $ch = curl_init();
    
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-type: application/json',
                'Authorization: Bearer ' . $decode3->values->accessToken,
            ));

            // print_r($payload); exit();
    
            $response3 = curl_exec($ch);
            curl_close($ch);
            $decode3 = json_decode($response3);

            return $decode3;
        }
    }
    
?>