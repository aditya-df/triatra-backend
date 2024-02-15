<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;
    use App\Http\Controllers\GlobalController;

    use App\Http\Models\PoGrHistory;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class PoGrHistorisController extends Controller
    {
        protected $globalController;

        public function __construct(GlobalController $globalController)
        {
            $this->globalController = $globalController;
        }
        
        public function search_po(Request $request)
        {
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
                        $check_data = PoGrHistory::select('qty_gr')
                                                 ->where('po_no', '=', $datas[$i]['PO_NUMBER'])
                                                 ->where('po_item', '=', intval($datas[$i]['PO_ITEM']))
                                                //  ->where('movement_type', '=', '107')
                                                 ->get();
                        if (count($check_data) == 0) {
                            $result[] = ([
                                'po_number' => $datas[$i]['PO_NUMBER'],
                                'po_item' => intval($datas[$i]['PO_ITEM']),
                                'material' => trim($datas[$i]['MATERIAL']),
                                'short_text' => $datas[$i]['SHORT_TEXT'],
                                'plant' => $datas[$i]['PLANT'],
                                'net_price' => $datas[$i]['NET_PRICE'],
                                'unit' => $datas[$i]['UNIT'],
                                'disp_quan' => intval($datas[$i]['DISP_QUAN']),
                                'store_loc' => $datas[$i]['STORE_LOC'],
                                'qty_gr' => intval($datas[$i]['DISP_QUAN']),
                                'type_movement' => 'new'
                            ]);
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
                
                
                if ($materialDoc != '' || $matDocYear != '0') {
                    $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                    $f_commit->invoke();
    
                    $result['data'] = $materialDoc.'|'.$matDocYear;
                    $result['message'] = 'Successfully Processed';
                }else{
                    print_r($result_query['RETURN']);exit();
                    $result['message'] = 'Exception 2';
                }
                
                // print_r($result); exit();
                // $error_log = "error:processing results";
                
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $data['result'] = $error_log;
                $data['message'] = $ex->getMessage();
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>