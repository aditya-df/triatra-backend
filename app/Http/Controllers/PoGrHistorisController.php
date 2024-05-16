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

            // echo $data['items'][0]['uom']; exit();
            // echo $data['no_po']; exit();
            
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
                $f = $c->getFunction('BAPI_GOODSMVT_CREATE');

                $good_header = array();
                $good_code = array();
                $good_item = array();
                $list_ekbe = array();

                for ($i=0; $i < count($data['items']); $i++) { 
                    if ($data['items'][$i]['uom'] == "PC") {
                        $uom_send = "ST";
                    } else {
                        $uom_send = $data['items'][$i]['uom'];
                    }
                    if (intval($data['items'][$i]['qty_gr']) > 0 ) {
                        if ($data['items'][$i]['move_type'] == '107') {
                            $good_item[] = array(
                                "PLANT" => $data['items'][$i]['plant'],
                                "MOVE_TYPE" => $data['items'][$i]['move_type'],
                                "PO_NUMBER" => $data['items'][$i]['no_po'],
                                "PO_ITEM" => $data['items'][$i]['po_item'],
                                "ENTRY_QNT" => $data['items'][$i]['qty_gr'],
                                "ENTRY_UOM" => $uom_send,
                                "MVT_IND" => "B"
                            );
                        } else {
                            $no_po = $data['items'][$i]['no_po'];
                            $materialDoc = $data['items'][$i]['material_doc_no'];
                            $po_item = intval($data['items'][$i]['po_item']);

                            $data_ekbe = $this->getDataEkbe($no_po, $materialDoc);

                            if (count($data_ekbe) == 0 ) {
                                return "Get Data EKBE is Failed!";
                            }

                            $list_ekbe[$po_item] = ([
                                'gr_item' => $data_ekbe[$po_item]['gr_item'],
                                'batch' => $data_ekbe[$po_item]['batch']
                            ]);

                            $good_item[] = array(
                                "PLANT" => $data['items'][$i]['plant'],
                                "MOVE_TYPE" => $data['items'][$i]['move_type'],
                                "PO_NUMBER" => $data['items'][$i]['no_po'],
                                "PO_ITEM" => $data['items'][$i]['po_item'],
                                "ENTRY_QNT" => $data['items'][$i]['qty_delivery'],
                                "ENTRY_UOM" => $uom_send,
                                "MVT_IND" => "B",
                                "REF_DOC_YR" => $data['items'][$i]['material_doc_year'],
                                "REF_DOC" => $data['items'][$i]['material_doc_no'],
                                "REF_DOC_IT" => strval($data_ekbe[$po_item]['gr_item']),
                                "STGE_LOC" => $data['items'][$i]['storage_location'],
                                "BATCH" => $data_ekbe[$po_item]['batch']
                            );
                        }
                    }
                }

                $date = date("Ymd");
                $no_po = $data['no_po'];
                $invoice_no = $data['invoice_number'];
                $username = substr($find_user->sname,0,25);

                if (count($good_item) > 0) {
                    
                    $result_query = $f->invoke([
                                    'GOODSMVT_HEADER' => ["PSTNG_DATE" => $date,
                                                            "DOC_DATE" => $date,
                                                            "REF_DOC_NO" => $invoice_no, //untuk  invoice
                                                            "HEADER_TXT" => $username //untuk save nama user
                                                        ],
    
                                    'GOODSMVT_CODE' => ["GM_CODE" => "01"],
                                    'GOODSMVT_ITEM' => $good_item
                                ]);
    
                    $materialDoc = trim($result_query['MATERIALDOCUMENT']);
                    $matDocYear = $result_query['MATDOCUMENTYEAR'];
                    
                    
                    if ($materialDoc != '' && $matDocYear != '0000') {
                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                        $f_commit->invoke();
    
                        try {
                            for ($i=0; $i < count($data['items']); $i++) { 
                                if (intval($data['items'][$i]['qty_gr']) > 0 ) {
                                    if ($data['items'][$i]['move_type'] == '107') {
                                        
                                        $po_item = intval($data['items'][$i]['po_item']);
                                        // return $data_ekbe[$po_item]['batch'];
        
                                        $new_gr_history = new PoGrHistory;
                                        $new_gr_history->po_no = $data['items'][$i]['no_po'];
                                        
                                        $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($data['items'][$i]['plant']).'%')->first();
                                        $new_gr_history->work_location_id = $get_work_location->id;
                                        
                                        $new_gr_history->storage_location = $data['items'][$i]['storage_location'];
                                        $new_gr_history->po_item = $po_item;
                                        $new_gr_history->material_no = $data['items'][$i]['material_no'];
                                        $new_gr_history->material_desc = $data['items'][$i]['material_desc'];
                                        $new_gr_history->material_doc_item = 0;
                                        // $new_gr_history->batch = $data_ekbe[$po_item]['batch'];
                                        $new_gr_history->qty_po = $data['items'][$i]['qty_po'];
                                        $new_gr_history->qty_gr = $data['items'][$i]['qty_gr'];
                                        $new_gr_history->qty_on_hand = intval($data['items'][$i]['qty_on_hand']) + intval($data['items'][$i]['qty_gr']);
                                        $new_gr_history->uom = $data['items'][$i]['uom'];
                                        $new_gr_history->material_doc_no = $materialDoc;
                                        $new_gr_history->material_doc_year = $matDocYear;
                                        $new_gr_history->movement_type = $data['items'][$i]['move_type'];
                                        $new_gr_history->queue = intval($data['items'][$i]['queue'])+1;
                                        $new_gr_history->created_by = $userId;
                                        $new_gr_history->save();
                                    } else {
                                        $po_item = intval($data['items'][$i]['po_item']);
                                        
                                        $update_detail = SpbDetail::find($data['items'][$i]['detail_id']);
                                        $update_detail->qty_gr_109 = $data['items'][$i]['qty_delivery'];
                                        if (isset($data['items'][$i]['problem_reason'])) {
                                            $update_detail->problem_reason = $data['items'][$i]['problem_reason'];
                                        }
                                        $update_detail->updated_by = $userId;
                                        $update_detail->save();
        
                                        $update_gr_history = PoGrHistory::find($update_detail->ref_gr_id);
                                        $update_gr_history->material_doc_item = $list_ekbe[$po_item]['gr_item'];
                                        $update_gr_history->batch = $list_ekbe[$po_item]['batch'];
                                        $update_gr_history->save();
                                        
                                        
                                        $check_count_gr = SpbDetail::where('spb_header_id', '=', $update_detail->spb_header_id)
                                                                ->where('qty_gr_109', '=', null)
                                                                ->get();
        
                                        if (count($check_count_gr) == 0 ) {
                                            $update_header = SpbHeader::find($update_detail->spb_header_id);
                                            $update_header->latest_status = 'Received';
                                            $update_header->updated_by = $userId;
                                            $update_header->save();

                                            $addSpbLog = new SpbLog;
                                            $addSpbLog->created_by = $userId;
                                            $addSpbLog->spb_header_id = $update_header->id;
                                            $addSpbLog->status = $update_header->latest_status;
                                            $addSpbLog->save();
                                        }
        
        
                                        // echo "Success GR 109";
                                    }
                                }
                            
                            }
                        } catch (\Throwable $th) {
                            return $th;
                        }
                        
        
                        $result['data'] = $materialDoc.'|'.$matDocYear;
                        $result['message'] = 'Successfully Processed';
                    }else{
                        print_r($result_query['RETURN']);exit();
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