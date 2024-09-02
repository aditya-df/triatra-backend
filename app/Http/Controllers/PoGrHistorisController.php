<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;
    use App\Http\Controllers\GlobalController;

    use App\Http\Models\PoGrHistory;
    use App\Http\Models\WorkLocation;
    use App\Http\Models\User;
    use App\Http\Models\SpbHeader;
    use App\Http\Models\SpbDetail;
    use App\Http\Models\SpbLog;
    use App\Http\Controllers\TransactionApprovalTrait;
    use App\Http\Models\Employee;
    use App\Http\Models\OrganizationAssignment;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;
    use Illuminate\Support\Facades\DB;

    class PoGrHistorisController extends Controller
    {
        protected $globalController;
        use TransactionApprovalTrait;

        public function __construct(GlobalController $globalController){
            $this->globalController = $globalController;
        }
        
        public function search_po(Request $request){
            $error_log = "error:configuration SAP";
            $result = array();

            // echo $_POST['no_po']; exit();
            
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
                $f = $c->getFunction('BAPI_PO_GETITEMS');
                
                $result_query = $f->invoke([
                                    'PURCHASEORDER' => $_POST['no_po']
                                ]);
                
                // print_r($result_query['PO_ITEMS']); exit();
                $error_log = "error:processing results";
                if (count($result_query['PO_ITEMS']) > 0) {
                    $datas = $result_query['PO_ITEMS'];
                    for ($i=0; $i < count($datas); $i++) { 
                        $check_data = PoGrHistory::where('po_no', '=', $datas[$i]['PO_NUMBER'])
                                                 ->where('po_item', '=', intval($datas[$i]['PO_ITEM']))
                                                //  ->where('movement_type', '=', '107')
                                                 ->orderBy('id', 'desc')
                                                 ->limit(1)
                                                 ->get();

                        // print_r($check_data); exit();
                        if (count($check_data) == 0) {
                            $conv_data = array
                                (
                                    'uom' => trim($datas[$i]['UNIT'])
                                );
                                
                            $conv_result = $this->globalController->conversion($conv_data);
                                
                            $result[] = ([
                                'po_number' => $datas[$i]['PO_NUMBER'],
                                'po_item' => intval($datas[$i]['PO_ITEM']),
                                'material' => trim($datas[$i]['MATERIAL']),
                                'short_text' => trim($datas[$i]['SHORT_TEXT']),
                                'plant' => $datas[$i]['PLANT'],
                                'storage_location' => $datas[$i]['STORE_LOC'],
                                'unit' => $conv_result['uom'],
                                'disp_quan' => intval($datas[$i]['DISP_QUAN']),
                                'qty_gr' => intval($datas[$i]['DISP_QUAN']),
                                'move_type' => '107',
                                'qty_on_hand' => '0',
                                'queue' => '0',
                            ]);
                        } else {
                            foreach ($check_data as $value) {
                                $get_work_location = WorkLocation::select('sname')->where('id', '=', $value->work_location_id)->first();

                                $result[] = ([
                                    'po_number' => $value->po_no,
                                    'po_item' => $value->po_item,
                                    'material' => $value->material_no,
                                    'short_text' => $value->material_desc,
                                    'plant' => substr($get_work_location->sname, 0, 4),
                                    'storage_location' => $value->storage_location,
                                    'unit' => $value->uom,
                                    'disp_quan' => $value->qty_po,
                                    'qty_gr' => intval($value->qty_po)-intval($value->qty_on_hand),
                                    'move_type' => '107',
                                    'qty_on_hand' => $value->qty_on_hand,
                                    'queue' => $value->queue,
                                ]);
                            }
                        }
                    }
                    // $data['result'] = $result;
                    // $data['message'] = 'Successfully processed!';
                    return response()->json(['status' => 200, 'values' => $result, 'message' => 'Successfully processed!']);
                } else {
                    // $data['result'] = 'PO invalid!';
                    // $data['message'] = $error_log;
                    return response()->json(['status' => 200, 'values' => 'PO invalid!', 'message' => $error_log]);
                }
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                // $data['result'] = $error_log;
                // $data['message'] = $ex->getMessage();
                return response()->json(['status' => 500, 'values' => $error_log, 'message' => $ex->getMessage()]);
            }

            // return response()->json([
            //     'data'    => $data
            // ], 200);
        }

        public function gr_po(Request $request) {
            $error_log = "error:configuration SAP";
            $data = $request->all();
            $userId = $request->attributes->get('userAuth');
            $find_user = User::where('id', $userId)->first();
            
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
                $f = $c->getFunction('BBP_INB_DELIVERY_CREATE');

                $good_item = array();
                $good_item_gr = array();
                $deliv_item = 0;

                for ($i=0; $i < count($data['items']); $i++) { 
                    $conv_data = array
                        (
                            'uom' => $data['items'][$i]['uom']
                        );
                    $uom_send = $this->globalController->conversion($conv_data);
                    
                    if (intval($data['items'][$i]['qty_gr']) > 0 ) {
                        $deliv_item = $deliv_item + 10;
                        $good_item[] = array(
                            "MATERIAL" => $data['items'][$i]['material_no'],
                            "MATL_DESC" => $data['items'][$i]['material_desc'],
                            "PO_NUMBER" => $data['items'][$i]['no_po'],
                            "PO_ITEM" => $data['items'][$i]['po_item'],
                            "DELIV_QTY" => $data['items'][$i]['qty_gr'],
                            "UNIT" => $uom_send['uom']
                        );
                        $good_item_gr[] = array(
                            "plant" => $data['items'][$i]["plant"],
                            "storage_location" => $data['items'][$i]["storage_location"],
                            "move_type" => $data['items'][$i]["move_type"],
                            "no_po" => $data['items'][$i]["no_po"],
                            "po_item" => $data['items'][$i]["po_item"],
                            "qty_gr" => $data['items'][$i]["qty_gr"],
                            "qty_po" => $data['items'][$i]["qty_po"],
                            "qty_on_hand" => $data['items'][$i]["qty_on_hand"],
                            "uom" => $uom_send['uom'],
                            "material_no" => $data['items'][$i]["material_no"],
                            "material_desc" => $data['items'][$i]["material_desc"],
                            "queue" => $data['items'][$i]["queue"],
                            "deliv_item_to_search" => $deliv_item
                        );
                    }
                }

                $date = date("Ymd");
                $time = date("His");

                if (count($good_item) > 0) {
                    $result_query = $f->invoke([
                        'IS_INB_DELIVERY_HEADER' => ["DELIV_DATE" => $date,
                                                     "DELIV_TIME" => $time
                                                    ],

                        'IT_INB_DELIVERY_DETAIL' => $good_item
                    ]);
                }

                $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                $f_commit->invoke();

                if ($result_query['EF_DELIVERY'] != '' && $result_query['EF_DELIVERY'] != null) {
                    $deliv_numb_to_search = $result_query['EF_DELIVERY'];
                } else {
                    $result['data'] = 'Error Create Inbound Doc!';
                    $result['message'] = 'error';
                    return response()->json(['status' => 200, 'values' => $result]);
                }
                


                $f = $c->getFunction('BAPI_GOODSMVT_CREATE');

                $good_item_commit_gr = array();
                $good_header = array();
                $good_code = array();
                $list_ekbe = array();

                for ($i=0; $i < count($good_item_gr); $i++) { 
                    if (intval($data['items'][$i]['qty_gr']) > 0 ) {
                        $good_item_commit_gr[] = array(
                            "PLANT" => $good_item_gr[$i]['plant'],
                            "MOVE_TYPE" => $good_item_gr[$i]['move_type'],
                            "DELIV_NUMB_TO_SEARCH" => $deliv_numb_to_search, // nomor inbound
                            "DELIV_ITEM_TO_SEARCH" => strval($good_item_gr[$i]['deliv_item_to_search']), // nomot item di inbound
                            "ENTRY_QNT" => $good_item_gr[$i]['qty_gr'],
                            "ENTRY_UOM" => $good_item_gr[$i]['uom'],
                            "MVT_IND" => "B"
                        );
                    }
                }

                
                $no_po = $data['no_po'];
                $invoice_no = $data['invoice_number'];
                $username = substr($find_user->sname,0,25);

                if (count($good_item_commit_gr) > 0) {
                    
                    $result_query = $f->invoke([
                                    'GOODSMVT_HEADER' => ["PSTNG_DATE" => $date,
                                                            "DOC_DATE" => $date,
                                                            "REF_DOC_NO" => $invoice_no, //untuk  invoice
                                                            "HEADER_TXT" => $username //untuk save nama user
                                                        ],
    
                                    'GOODSMVT_CODE' => ["GM_CODE" => "01"],
                                    'GOODSMVT_ITEM' => $good_item_commit_gr
                                ]);
    
                    $materialDoc = trim($result_query['MATERIALDOCUMENT']);
                    $matDocYear = $result_query['MATDOCUMENTYEAR'];
                    
                    
                    if ($materialDoc != '' && $matDocYear != '0000') {
                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                        $f_commit->invoke();
    
                        try {
                            sleep(1);
                            $data_ekbe = $this->getDataEkbe($no_po, $materialDoc);
                            for ($i=0; $i < count($good_item_gr); $i++) { 
                                if (intval($good_item_gr[$i]['qty_gr']) > 0 ) {
                                        
                                    $po_item = intval($good_item_gr[$i]['po_item']);
                                    // return $data_ekbe[$po_item]['batch'];
    
                                    $new_gr_history = new PoGrHistory;
                                    $new_gr_history->po_no = $good_item_gr[$i]['no_po'];
                                    
                                    $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($good_item_gr[$i]['plant']).'%')->first();
                                    $new_gr_history->work_location_id = $get_work_location->id;
                                    
                                    $new_gr_history->storage_location = $good_item_gr[$i]['storage_location'];
                                    $new_gr_history->po_item = $po_item;
                                    $new_gr_history->material_no = $good_item_gr[$i]['material_no'];
                                    $new_gr_history->material_desc = $good_item_gr[$i]['material_desc'];
                                    $new_gr_history->material_doc_item = $data_ekbe[$po_item]['gr_item'];
                                    $new_gr_history->batch = $data_ekbe[$po_item]['batch'];
                                    $new_gr_history->qty_po = $good_item_gr[$i]['qty_po'];
                                    $new_gr_history->qty_gr = $good_item_gr[$i]['qty_gr'];
                                    $new_gr_history->qty_on_hand = intval($good_item_gr[$i]['qty_on_hand']) + intval($good_item_gr[$i]['qty_gr']);
                                    
                                    if ($good_item_gr[$i]['uom'] == "ST") {
                                        $conv_data_save = array
                                            (
                                                'uom' => $good_item_gr[$i]['uom']
                                            );
                                        $uom_to_save = $this->globalController->conversion($conv_data_save);
                                        $new_gr_history->uom = $uom_to_save['uom'];
                                    } else {
                                        $new_gr_history->uom = $good_item_gr[$i]['uom'];
                                    }
                                    
                                    $new_gr_history->material_doc_no = $materialDoc;
                                    $new_gr_history->material_doc_year = $matDocYear;
                                    $new_gr_history->movement_type = $good_item_gr[$i]['move_type'];
                                    $new_gr_history->delivery_inbound = $deliv_numb_to_search;
                                    $new_gr_history->delivery_inbound_item = $good_item_gr[$i]['deliv_item_to_search'];
                                    $new_gr_history->queue = intval($good_item_gr[$i]['queue'])+1;
                                    $new_gr_history->created_by = $userId;
                                    $new_gr_history->save();
                                }
                            
                            }
                        } catch (\Throwable $th) {
                            return $th;
                        }
                        
        
                        $result['data'] = $materialDoc.'|'.$matDocYear;
                        $result['message'] = 'Successfully Processed';
                    }else{
                        $error_message = array();
                        
                        foreach ($result_query['RETURN'] as $item) {
                            $error_message[] = $item['MESSAGE'];
                        }

                        $result['data'] = $error_message;
                        $result['message'] = 'Exception 2';
                    }
                } else {
                    $result['data'] = 'No item selected or Qty GR 0';
                    $result['message'] = 'error';
                }
                
                
                // print_r($result); exit();
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $result['result'] = $error_log;
                $result['message'] = $ex->getMessage();
            }

            return response()->json(['status' => 200, 'values' => $result]);
        }

        public function getDataEkbe($no_po, $gr_no) {
            // $no_po = '8120000337';
            // $gr_no = '5000010255';

            $config = [
                'ashost' => env('SAP_AHOST'),
                'sysnr'  => env('SAP_SYSNR'),
                'client' => env('SAP_CLIENT'),
                'user'   => env('SAP_USER'),
                'passwd' => env('SAP_PASSWORD'),
                'trace'  => SapConnection::TRACE_LEVEL_OFF,
                // 'saprouter' => env('SAP_SAPROUTER'),
            ];
            $options = [
                        'use_function_desc_cache' => false,
                       ];

            try {
                $c = new SapConnection($config, $options);
                $final_result = array();
                $f_ekbe = $c->getFunction('RFC_READ_TABLE');
                $result_ekbe = $f_ekbe->invoke([
                                'QUERY_TABLE' => 'EKBE',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "BELNR = '$gr_no'"
                                    ]
                                ],
                                'FIELDS' => [
                                    [
                                        "FIELDNAME" => "EBELP",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000005",
                                        "TYPE" => "N",
                                        "FIELDTEXT" => "Item Number of Purchasing Document"
                                    ],
                                    [
                                        "FIELDNAME" => "EBELN",
                                        "OFFSET" => "000027",
                                        "LENGTH" => "000010",
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Purchasing Document Number"
                                    ],
                                    [
                                        "FIELDNAME" => "BELNR",
                                        "OFFSET" => "000016",
                                        "LENGTH" => "000010",
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Number of Material Document"
                                    ],
                                    [
                                        "FIELDNAME" => "CHARG",
                                        "OFFSET" => "000005",
                                        "LENGTH" => "000010",
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Batch Number"
                                    ],
                                    [
                                        "FIELDNAME" => "BUZEI",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000004",
                                        "TYPE" => "N",
                                        "FIELDTEXT" => "Item in Material Document"
                                    ]
                                ]
                            ]);
                // print_r($result_ekbe['DATA']);exit();
                $data = array();

                for ($i=0; $i < count($result_ekbe['DATA']); $i++) { 
                    $exp = explode('|', trim($result_ekbe['DATA'][$i]['WA']));
                    $data[intval($exp[0])] = ([
                        'no_po' => $exp[1],
                        'gr_po' => $exp[2],
                        'batch' => $exp[3],
                        'gr_item' => intval($exp[4]),
                    ]);
                }

                return $data;
            } catch (\Throwable $th) {
                return 'error';
            }
        }

        public function get_detail_po(Request $request) {
            $get_details = PoGrHistory::where('po_no', '=', $_POST['no_po'])
                                      ->where('po_item', '=', $_POST['po_item'])
                                      ->orderBy('id', 'Asc')
                                      ->get();

            $result = array();
            $detail_gr = array();

            foreach ($get_details as $detail) {
                $po_no  = $detail->po_no ;
                $po_item = $detail->po_item;
                $material_no = $detail->material_no;
                $material_desc = $detail->material_desc;
                $work_location_id = $detail->work_location_id;
                $qty_po = $detail->qty_po;
                $qty_on_hand = $detail->qty_on_hand;
                $uom = $detail->uom;

                $get_submitter = User::find($detail->created_by);


                $detail_gr[] = ([
                    'material_doc_no' => $detail->material_doc_no,
                    'material_doc_year' => $detail->material_doc_year,
                    'movement_type' => $detail->movement_type,
                    'qty_gr' => $detail->qty_gr,
                    'created_at' => date("d F Y H:i:s", strtotime($detail->created_at)),
                    'created_by' => $get_submitter->username.' - '.$get_submitter->sname
                ]);
            }

            
            
            if (count($detail_gr) > 0) {
                $get_work_location = WorkLocation::select('sname')->where('id', '=', $work_location_id)->first();
                $result = ([
                    'po_no' => $po_no,
                    'po_item' => $po_item,
                    'material_no' => $material_no,
                    'material_desc' => $material_desc,
                    'work_location_id' => $get_work_location->sname,
                    'qty_po' => $qty_po,
                    'qty_on_hand' => $qty_on_hand,
                    'uom' => $uom,
                    'detail_gr' => $detail_gr
                ]);

                $data['result'] = $result;
                $data['message'] = 'Successfully processed!';
            } else {
                $data['result'] = $result;
                $data['message'] = 'Detail not found';
            }

            return $data;

        }

        public function get_po_to_spb(Request $request) {
            $get_details = PoGrHistory::where('po_no', '=', $_POST['no_po'])
                                      ->orderBy('id', 'Asc')
                                      ->get();
            
            $result = array();
            foreach ($get_details as $detail) {
                $qty_delivery = intval($detail->qty_gr)-intval($detail->qty_delivery);

                if ($qty_delivery > 0) {
                    $result[] = ([
                        'id' => $detail->id,
                        'material_doc_no' => $detail->material_doc_no,
                        'po_no' => $detail->po_no,
                        'po_item' => $detail->po_item,
                        'material_no' => $detail->material_no,
                        'material_desc' => $detail->material_desc,
                        'qty_gr' => $detail->qty_gr,
                        'qty_delivery' => $qty_delivery,
                        'uom' => $detail->uom
                    ]);
                }
            
            }

            // print_r($result); exit();

            if (count($result) > 0) {
                $data['result'] = $result;
                $data['message'] = 'Successfully processed!';
            } else {
                $data['result'] = $result;
                $data['message'] = 'Data not found';
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>