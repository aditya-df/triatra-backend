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
                    $data['result'] = $result;
                    $data['message'] = 'Successfully processed!';
                } else {
                    $data['result'] = 'PO invalid!';
                    $data['message'] = $error_log;
                }
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $data['result'] = $error_log;
                $data['message'] = $ex->getMessage();
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }

        public function gr_po(Request $request) {
            $error_log = "error:configuration SAP";
            $data = $request->all();
            $userId = $request->attributes->get('userAuth');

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
    
                
    
                for ($i=0; $i < count($data['items']); $i++) { 
                    if ($data['items'][$i]['uom'] == "PC") {
                        $uom_send = "ST";
                    } else {
                        $uom_send = $data['items'][$i]['uom'];
                    }
                    if ($data['items'][$i]['qty_gr'] > 0 ) {
                        $good_item[] = array(
                            "PLANT" => $data['items'][$i]['plant'],
                            "MOVE_TYPE" => $data['items'][$i]['move_type'],
                            "PO_NUMBER" => $data['items'][$i]['no_po'],
                            "PO_ITEM" => $data['items'][$i]['po_item'],
                            "ENTRY_QNT" => $data['items'][$i]['qty_gr'],
                            "ENTRY_UOM" => $uom_send,
                            "MVT_IND" => "B"
                        );
                    }
                }

                $date = date("Ymd");
                $no_po = $data['no_po'];


                
                $result_query = $f->invoke([
                                'GOODSMVT_HEADER' => ["PSTNG_DATE" => $date,
                                                        "DOC_DATE" => $date,
                                                        "REF_DOC_NO" => $no_po,
                                                        "HEADER_TXT" => $no_po
                                                    ],

                                'GOODSMVT_CODE' => ["GM_CODE" => "01"],
                                'GOODSMVT_ITEM' => $good_item
                            ]);

                $materialDoc = $result_query['MATERIALDOCUMENT'];
                $matDocYear = $result_query['MATDOCUMENTYEAR'];
                
                
                if ($materialDoc != '' || $matDocYear != '0000') {
                    $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                    $f_commit->invoke();

                    for ($i=0; $i < count($data['items']); $i++) { 
                        
                        $new_gr_history = new PoGrHistory;
                        $new_gr_history->po_no = $data['items'][$i]['no_po'];
                        
                        $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($data['items'][$i]['plant']).'%')->first();
                        $new_gr_history->work_location_id = $get_work_location->id;
                        
                        $new_gr_history->po_item = $data['items'][$i]['po_item'];
                        $new_gr_history->material_no = $data['items'][$i]['material_no'];
                        $new_gr_history->material_desc = $data['items'][$i]['material_desc'];
                        $new_gr_history->qty_po = $data['items'][$i]['qty_po'];
                        $new_gr_history->qty_gr = $data['items'][$i]['qty_gr'];
                        $new_gr_history->qty_on_hand = intval($data['items'][$i]['qty_on_hand']) + intval($data['items'][$i]['qty_gr']);
                        $new_gr_history->uom = $data['items'][$i]['uom'];
                        $new_gr_history->material_doc_no = $materialDoc;
                        $new_gr_history->material_doc_year = $matDocYear;
                        $new_gr_history->movement_type = $data['items'][$i]['move_type'];
                        $new_gr_history->queue = intval($data['items'][$i]['queue'])+1;
                        // $new_gr_history->created_by = 1;
                        $new_gr_history->created_by = $userId;
                        $new_gr_history->save();

                    
                    }
    
                    $result['data'] = $materialDoc.'|'.$matDocYear;
                    $result['message'] = 'Successfully Processed';
                }else{
                    print_r($result_query['RETURN']);exit();
                    $result['message'] = 'Exception 2';
                }
                
                
                print_r($result); exit();
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $result['result'] = $error_log;
                $result['message'] = $ex->getMessage();
            }

            return response()->json([
                'data'    => $result
            ], 200);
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

        public function save_spb(Request $request) {
            $userId = $request->attributes->get('userAuth');
            // $userId = 60;
            $currentDateTime = date('Y-m-d H:i:s');
            // $today = $requestData['check_date'];

            // find nrp
            $findNrp = User::where('id', $userId)->first();

            if (!$findNrp) {
                return response()->json(['status' => 500, 'values' => 'No User found!']);
            }

            // Find the employee by NRP
            $findEmployee = Employee::where('nrp', $findNrp->username)->first();

            if (!$findEmployee) {
                return response()->json(['status' => 500, 'values' => 'No employee found!']);
            }

            // Check organization assignments
            $findOra = OrganizationAssignment::where([
                'employee_id' => $findEmployee->id,
                'default_ora' => true
            ])->first();

            if (!$findOra) {
                return response()->json(['status' => 500, 'values' => 'No assignment found!']);
            }
            $data = $request->all();

            // print_r($data); exit();

            $new_spb = new SpbHeader;
            $new_spb->created_by = $userId;
            $new_spb->spb_type = $data['spb_type'];
            $new_spb->spb_no = $data['spb_no'];
            $new_spb->spb_date = date('Ymd');
            $new_spb->ordered_by = $data['ordered_by'];
            $new_spb->delivery_from = $data['delivery_from'];
            $new_spb->destination = $data['destination'];
            $new_spb->sender_name = $data['sender_name'];
            $new_spb->sender_phone_number = $data['sender_phone_number'];
            $new_spb->recipient_name = $data['recipient_name'];
            $new_spb->recipient_phone_number = $data['recipient_phone_number'];
            $new_spb->total_bale = $data['total_bale'];
            $new_spb->total_weight = $data['total_weight'];
            $new_spb->uom_weight = $data['uom_weight'];
            $new_spb->total_volume = $data['total_volume'];
            $new_spb->uom_volume = $data['uom_volume'];
            $new_spb->forwarder_id = $data['forwarder_id'];
            $new_spb->forwarder_service_id = $data['forwarder_service_id'];
            $new_spb->qr_code_tracking = $data['qr_code_tracking'];
            $new_spb->qr_code_gr = $data['qr_code_gr'];
            $new_spb->latest_status = 'created';
            $new_spb->approval_id = 0;
            if($new_spb->save()){
                for ($i=0; $i < count($data['items']); $i++) { 
                    $data_detail = $data['items'];

                    $new_detail_spb = new SpbDetail;
                    $new_detail_spb->created_by = $userId;
                    $new_detail_spb->spb_header_id = $new_spb->id;
                    $new_detail_spb->ref_gr_id = $data_detail[$i]['ref_gr_id'];
                    $new_detail_spb->material_no = $data_detail[$i]['material_no'];
                    $new_detail_spb->material_desc = $data_detail[$i]['material_desc'];
                    $new_detail_spb->qty_delivery = $data_detail[$i]['qty_delivery'];
                    $new_detail_spb->customer_material_no = $data_detail[$i]['customer_material_no'];
                    if($new_detail_spb->save()){
                        $update_gr_history = PoGrHistory::find($new_detail_spb->ref_gr_id);
                        $update_gr_history->qty_delivery = intval($update_gr_history->qty_delivery) + intval($new_detail_spb->qty_delivery);
                        $update_gr_history->updated_by = 1;
                        $update_gr_history->save();


                    }
                }

                $bodyMail = "
                            <div " . 'style="margin: 20px"' . ">
                            Dengan hormat Trial System,
                            <br>
                            <br>
                            <b>  -  </b> telah mengajukan permintaan persetujuan E-SPB dengan nomor $new_spb->spb_no,
                            Mohon segera melakukan proses pengecekkan.
                            <br>
                            <br> 
                            Terima kasih dan Salam Hormat,
                            <br>
                            </div>
                        ";

                $san = $this->addnewApproval('E-SPB', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, date('Y-m-d'), $new_spb->id, 1, $bodyMail);
                // $san = $this->addnewApproval('E-SPB', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, date('Y-m-d'), $new_spb->id, 1, $bodyMail);
                
                $existingData = SpbHeader::findOrFail($new_spb->id);
                $existingData->approval_id = $san['values']->id;
                $existingData->latest_status = 'Created';

                $existingData->save();
            }

            echo "success";
        }
    }
    
?>