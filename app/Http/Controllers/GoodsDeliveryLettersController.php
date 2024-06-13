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
    use App\Http\Models\DeliveryProcess;
    use App\Http\Models\SpbLog;
    use App\Http\Controllers\TransactionApprovalTrait;
    use App\Http\Models\Employee;
    use App\Http\Models\OrganizationAssignment;
    use App\Http\Models\Approval;
    use App\Http\Models\SystemConfig;
    use PhpOffice\PhpSpreadsheet\Spreadsheet;
    use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
    use PhpOffice\PhpSpreadsheet\IOFactory;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;
    use Illuminate\Support\Facades\DB;
    use Laravel\Lumen\Routing\Controller;
    use SimpleSoftwareIO\QrCode\Facades\QrCode;
    use Illuminate\Http\Response;
    use Dompdf\Dompdf;

    class GoodsDeliveryLettersController extends Controller
    {
        public $globalController;
        use TransactionApprovalTrait;

        public function __construct(GlobalController $globalController) {
            $this->globalController = $globalController;
        }

        private function buildCustomWhereClause($filterObj) {
            $rules = $filterObj['rules'];
            $combinator = $filterObj['combinator'];

            $conditions = collect($rules)->map(function ($rule) {
                if (isset($rule['rules'])) {
                    // Handle nested rules
                    $nestedConditions = $this->buildCustomWhereClause($rule);
                    return "($nestedConditions)";
                } else {
                    $field = $rule['field'];
                    $value = $rule['value'];
                    $operator = $rule['operator'];
                    $condition = '';

                    switch ($operator) {
                        case '=':
                            $operatorValue = '=';
                            break;
                        case '!=':
                            $operatorValue = '!=';
                            break;
                        case '>':
                            $operatorValue = '>';
                            break;
                        case '<':
                            $operatorValue = '<';
                            break;
                        case '>=':
                            $operatorValue = '>=';
                            break;
                        case '<=':
                            $operatorValue = '<=';
                            break;
                        case 'contains':
                            $operatorValue = 'LIKE';
                            if ($field == 'forwarder_name') {
                                $condition = "forwarder.forwarder_name LIKE '%$value%'";
                            } elseif ($field == 'service_name') {
                                $condition = "forwarderService.service_name LIKE '%$value%'";
                            } else { 
                                $condition = "trx_spb_headers.$field LIKE '%$value%'";
                            }
                            break;
                        case 'beginsWith':
                            $operatorValue = 'ILIKE';
                            if ($field == 'forwarder_name') {
                                $condition = "forwarder.forwarder_name ILIKE '$value%'";
                            } elseif ($field == 'service_name') {
                                $condition = "forwarderService.service_name ILIKE '$value%'";
                            } else {
                                $condition = "trx_spb_headers.$field ILIKE '$value%'";
                            }
                            break;
                        case 'endsWith':
                            $operatorValue = 'ILIKE';
                            if ($field == 'forwarder_name') {
                                $condition = "forwarder.forwarder_name ILIKE '%$value'";
                            } elseif ($field == 'service_name') {
                                $condition = "forwarderService.service_name ILIKE '%$value'";
                            } else {
                                $condition = "trx_spb_headers.$field ILIKE '%$value'";
                            }
                            break;
                        case 'null':
                            $operatorValue = 'IS';
                            if ($field == 'forwarder_name') {
                                $condition = "forwarder.forwarder_name IS NULL";
                            } elseif ($field == 'service_name') {
                                $condition = "forwarderService.service_name IS NULL";
                            } else {
                                $condition = "trx_spb_headers.$field IS NULL";
                            }
                            break;
                        case 'notNull':
                            $operatorValue = 'IS NOT';
                            if ($field == 'forwarder_name') {
                                $condition = "forwarder.forwarder_name IS NOT NULL";
                            } elseif ($field == 'service_name') {
                                $condition = "forwarderService.service_name IS NOT NULL";
                            } else {
                                $condition = "trx_spb_headers.$field IS NOT NULL";
                            }
                            break;
                        // Add more cases for other operators as needed
                    }

                    if ($condition) {
                        return $condition;
                    } else {
                        if ($field == 'forwarder_name') {
                            return "forwarder.forwarder_name $operatorValue '$value'";
                        } elseif ($field == 'service_name') {
                            return "forwarderService.service_name $operatorValue '$value'";
                        } else {
                            return "trx_spb_headers.$field $operatorValue '$value'";
                        }
                    }
                }
            });

            return $conditions->implode(" $combinator ");
        }

        public function showAllTableESpb(Request $request) {
            $userId = $request->attributes->get('userAuth');
            // $userId = 2965;
            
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
    
            // Extract request data
            $requestData = $request->all();
            $page = $requestData['page'] ? $requestData['page'] : 1;
            $pageSize = $requestData['pageSize'] ??  10;
            $sortCol = $requestData['sortCol'] ?? 'id';
            $sortVal = $requestData['sortVal'] ?? 'asc';
            $filters = $requestData['filters'] ?? null;
    
            $offset = ($page - 1) * $pageSize;
    
            $paginationEmpty = [
                'currentPage' => (int)$page,
                'pageSize' => (int)$pageSize,
                'totalPages' => 1,
                'totalRecord' => 0,
            ];
    
            $dataNull = [
                'id' => null,
                'spb_type' => null,
                'spb_date' => null,
                'forwarder_id' => null,
                'forwarder_service_id' => null,
                'ordered_by' => null,
                'delivery_from' => null,
                'destination' => null,
                'created_at' => null,
                'latest_status' => null,
            ];
    
            $related = [
                [
                    'model' => 'forwarder',
                    'fields' => ['forwarder_name'],
                ],
                [
                    'model' => 'forwarderService',
                    'fields' => ['service_name'],
                ],
                // Add more related models and fields as needed
            ];
    
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
            }
    
            // Build the custom SQL query for count
            $countQuery = "
                SELECT
                    COUNT(*) AS total
                FROM
                    trx_spb_headers
                LEFT JOIN
                    ms_forwarders AS forwarder ON trx_spb_headers.forwarder_id = forwarder.id
                LEFT JOIN
                    ms_forwarder_services AS forwarderServices ON trx_spb_headers.forwarder_service_id = forwarderServices.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
            ";
    
            // Get the total count of records that match the filter criteria
            $totalCount = DB::connection('vicon')->select($countQuery)[0]->total;
    
            // echo $findOra->id; exit();
    
            // Build the custom SQL query for data retrieval
            $dataQuery = "
                SELECT
                    trx_spb_headers.*, forwarder.forwarder_name, forwarderServices.service_name
                FROM
                    trx_spb_headers
                LEFT JOIN
                    ms_forwarders AS forwarder ON trx_spb_headers.forwarder_id = forwarder.id
                LEFT JOIN
                    ms_forwarder_services AS forwarderServices ON trx_spb_headers.forwarder_service_id = forwarderServices.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
                ORDER BY
                    $sortCol $sortVal
                LIMIT
                    $pageSize
                OFFSET
                    $offset;
            ";
    
            $data = DB::connection('vicon')->select($dataQuery);
    
            $pagination = [
                'currentPage' => $page,
                'pageSize' => $pageSize,
                'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
                'totalRecord' => $totalCount,
            ];
    
            if (count($data) > 0) {
                $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
                return response()->json(['status' => 200, 'values' => $connectionRespond]);
            } else {
                $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
                return response()->json(['status' => 200, 'values' => $connectionRespond]);
            }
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

            $getlastspb = SpbHeader::orderBy('id', 'desc')->first();
            // print_r($data); exit();
            
            if (!$getlastspb) {
                $sequence = 1;
            } else {
                $lastRecord = intval(substr($getlastspb->spb_no, 0, 4));
                $sequence = $lastRecord + 1;
            }
            
            $spb_no = $this->generateSpbNo($sequence);

            $new_spb = new SpbHeader;
            $new_spb->created_by = $userId;
            $new_spb->spb_type = $data['spb_type'];
            $new_spb->spb_no = $spb_no;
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
            $new_spb->qr_code_tracking = '-';
            $new_spb->qr_code_gr = '-';
            $new_spb->latest_status = 'created';
            $new_spb->approval_id = 0;

            if($new_spb->save()) {

                $bodyMail = "
                            <div " . 'style="margin: 20px"' . ">
                            Dengan hormat Trial System,
                            <br>
                            <br>
                            <b>  ".$findEmployee->full_name."  </b> telah mengajukan permintaan persetujuan E-SPB dengan nomor $new_spb->spb_no,
                            Mohon segera melakukan proses pengecekkan.
                            <br>
                            <br> 
                            Terima kasih dan Salam Hormat,
                            <br>
                            </div>
                        ";

                $san = $this->addnewApproval('E-SPB', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, date('Y-m-d'), $new_spb->id, 1, $bodyMail);
                
                if (!$san['status']) {
                    $deleteRecord = SpbHeader::where('id', $new_spb->id)->delete();
                    return response()->json(['status' => 500, 'values' => $san]);
                }

                // print_r($san);exit();

                $update_spb = SpbHeader::find($new_spb->id);
                $update_spb->qr_code_tracking = env('QRCODE_TRACKING_LINK').$new_spb->id;
                $update_spb->qr_code_gr = env('URL_DIKANTOR_DESKTOP').'whs/incoming-process/purchase-order-receipt/227?spb_id='.$new_spb->id;
                $update_spb->save();
    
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
                    if (isset($data['remark'])) {
                        $new_detail_spb->remark = $data['remark'];
                    }
                    if($new_detail_spb->save()){
                        $update_gr_history = PoGrHistory::find($new_detail_spb->ref_gr_id);
                        $update_gr_history->qty_delivery = intval($update_gr_history->qty_delivery) + intval($new_detail_spb->qty_delivery);
                        $update_gr_history->updated_by = 1;
                        $update_gr_history->save();


                    }
                }

                $existingData = SpbHeader::findOrFail($new_spb->id);
                $existingData->approval_id = $san['values']->id;
                $existingData->latest_status = 'Created';
                $existingData->save();

                $addSpbLog = new SpbLog;
                $addSpbLog->created_by = $new_spb->created_by;
                $addSpbLog->spb_header_id = $new_spb->id;
                $addSpbLog->status = $existingData->latest_status;
                $addSpbLog->save();
                
                return response()->json(['status' => 200, 'values' => 'Success Created']);
            } else {
                return response()->json(['status' => 500, 'values' => 'Failed Created Header']);
            }
            

        }

        public function getDetail(Request $request, $id) { // untuk data detail SPB beserta timeline tracking
            $result = array();
            $detailItem = array();
            $detailTimeline = array();

            try {
                $detailItem = SpbDetail::select(
                                                'trx_spb_details.*',
                                                'trx_po_gr_histories.material_doc_no',
                                                'trx_po_gr_histories.po_no',
                                                'trx_po_gr_histories.po_item',
                                                'trx_po_gr_histories.uom'
                                                )
                                       ->leftJoin('trx_po_gr_histories', 'trx_spb_details.ref_gr_id', '=', 'trx_po_gr_histories.id')
                                       ->where('spb_header_id', '=', $id)
                                       ->get()->toArray();
    
                $result = SpbHeader::select(
                                            'trx_spb_headers.*',
                                            'ms_forwarders.forwarder_name',
                                            'ms_forwarders.contact_person_no',
                                            'ms_forwarders.contact_person_name',
                                            'ms_forwarder_services.service_name'
                                            )
                                    ->leftJoin('ms_forwarders', 'forwarder_id', '=', 'ms_forwarders.id')
                                    ->leftJoin('ms_forwarder_services', 'forwarder_service_id', '=', 'ms_forwarder_services.id')
                                    ->where('trx_spb_headers.id', '=', $id)
                                    ->get()->toArray();

                $getLog = SpbLog::select('updated_at')
                                ->where('spb_header_id', '=', $id)
                                ->where('status', '=', 'Released')
                                ->orderBy('id', 'desc')
                                ->first();

                $detailTimeline = DeliveryProcess::select('trx_delivery_processes.*', 'ms_delivery_stages.stage_name')
                                                 ->join('ms_delivery_stages', 'trx_delivery_processes.delivery_stage_id', '=', 'ms_delivery_stages.id')
                                                 ->where('spb_header_id', '=', $id)
                                                 ->orderBy('trx_delivery_processes.created_at', 'desc')
                                                 ->get()->toArray();
                
                if ($getLog) {
                    $result['release_date'] = $getLog->updated_at;
                } else {
                    // $resultbaru = array_splice($result, 1, 0, array('release_date' => '-'));
                    $result['release_date'] = null;
                }
                

                $result[] = $detailItem;
                $result[] = $detailTimeline;
    
                return response()->json(['status' => 200, 'values' => $result]);
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                return response()->json(['status' => 200, 'values' => 'Somethings error '.$ex]);
            }
        }

        function generateSpbNo($queue) {
            $getFormat = SystemConfig::where('id', '=', 33)->first();
            $format = explode('/', $getFormat->value);
            $temp = array();
            for ($i=0; $i < count($format); $i++) { 
                $getValue = SystemConfig::where('id', '=', $format[$i])->first();
                switch ($getValue->name_space) {
                    case 'SPB No Format Count':
                        $temp[] = sprintf("%0".strlen($getValue->value)."d", $queue);
                        break;
                    case 'SPB No Format Desc':
                        $temp[] = $getValue->value;
                        break;
                    case 'SPB No Format Month':
                        $monthNumber = date('n');
                        $romanMonths = explode(', ',$getValue->value);
                        $temp[] = $romanMonths[$monthNumber];
                        break;
                    case 'SPB No Format Year':
                        $temp[] = date($getValue->value);
                        break;
                    default:
                        # code...
                        break;
                }
            }

            $result = '';

            for ($j=0; $j < count($temp); $j++) { 
                if ($j == 0) {
                    $result .= $temp[$j];
                } else {
                    $result .= '/'.$temp[$j];
                }
                
            }

            return $result;
        }

        public function deleteData(Request $request, $id) {
            try {
                // If the code is not in use, proceed with deletion
                DB::beginTransaction();
                try {
                    $getSpbDetail = SpbDetail::select('ref_gr_id', 'qty_delivery')
                                             ->where('spb_header_id', '=', $id)
                                             ->get();
                    
                    foreach ($getSpbDetail as $dataSpbDetail) {
                        $updatePoHistory = PoGrHistory::find($dataSpbDetail->ref_gr_id);
                        $updatePoHistory->qty_delivery = intval($updatePoHistory->qty_delivery) - intval($dataSpbDetail->qty_delivery);
                        $updatePoHistory->save();
                    }
                    
                    $deleteRecordApproval = Approval::where('trx_id', $id)->where('flow_name', '=', 'E-SPB')->delete();
                    $deleteRecord = SpbHeader::where('id', $id)->delete();
                    DB::commit();
    
                    if ($deleteRecord > 0) {
                        return response()->json(['status' => 200, 'values' => 'Data successfully Delete!']);
                    } else {
                        return response()->json(['status' => 200, 'values' => 'Data not found']);
                    }
                } catch (\Exception $e) {
                    DB::rollback();
                    return response()->json(['message' => 'Failed to delete code: ' . $e->getMessage()], 500);
                }
            } catch (\Exception $e) {
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        }

        public function generateQRCode($data) {
            // Data yang ingin Anda sisipkan ke dalam QR code
            // $data = "Contoh data QR Code";

            // $qrcode = QrCode::size(150)->generate($data);
            // return view('qrcode',compact('qrcode'));
            // return $qrcode;

            // Data yang ingin Anda sisipkan ke dalam QR code
            // $data = "Contoh data QR Code";

            // Generate QR Code SVG
            $qrcode = QrCode::size(50)->generate($data);

            // Encode QR Code sebagai base64
            $base64 = base64_encode($qrcode);
        
            return $base64;
        }

        public function printSpb(Request $request, $id) {
            $path = '<img src="data:image/png;base64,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AAAAAAAAAAAAAAAAAIBKiY8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABApcRHAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoFLiIwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFAp8REAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVEp8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACVEh8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACASomPAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQKXERwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKBS4iMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABQKfERAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFRKfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlRIfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAgEqJjwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAEClxEcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACgUuIjAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAUCnxEQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABUSnwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAJUSHwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAIBKiY8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABApcRHAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoFLiIwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFAp8REAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVEp8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACVEh8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACASomPAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQKXERwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKBS4iMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABQKfERAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFRKfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlRIfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAgEqJjwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAEClxEcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACgUuIjAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAUCnxEQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABUSnwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAJUSHwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAIBKiY8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABApcRHAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoFLiIwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFAp8REAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVEp8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACVEh8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACASomPAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQKXERwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKBS4iMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABQKfERAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFRKfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlRIfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAgEqJjwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAEClxEcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACgUuIjAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAUCnxEQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABUSnwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAJUSHwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAIBKiY8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABApcRHAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoFLiIwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFAp8REAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVEp8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAColPgIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACVEh8BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACASomPAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQKXERwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKBS4iMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABQKfERAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFRKfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAqJT4CAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlRIfAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAgEqJjwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAEClxEcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACgUuIjAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAUCnxEQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABUSnwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAKiU+AgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAJUSHwEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAIBKiY8AAAAAAAAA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" style="height:35px; width:auto" />';

            $getData = SpbHeader::select('trx_spb_headers.*', 'ms_forwarders.forwarder_name')
                                ->join('ms_forwarders', 'forwarder_id', '=', 'ms_forwarders.id')
                                ->where('trx_spb_headers.id', '=', $id)
                                ->first();

            $url1 = $getData->qr_code_tracking;
            $url2 = $getData->qr_code_gr;
            $qrCode1 = $this->generateQRCode($url1);
            $qr_code_1 = '<img src="data:image/svg+xml;base64,'.$qrCode1.'">';
            $qrCode2 = $this->generateQRCode($url2);
            $qr_code_2 = '<img src="data:image/svg+xml;base64,'.$qrCode2.'">';

            $spb_no = $getData->spb_no;
            $spb_date = $getData->spb_date;
            $inv_no = $getData->invoice_no;
            $inv_date = $getData->invoice_date;
            $order_by = $getData->ordered_by;
            $delivery_to = $getData->destination;
            $so_no = $getData->sales_order_no;
            $cust_po = $getData->po_customer_no;
            $forwarding = $getData->forwarder_name;
            $cust_order_date = $getData->po_customer_date;
            $recipient_name = $getData->recipient_name;
            $recipient_phone_number = $getData->recipient_phone_number;
            $total_bale = $getData->total_bale.' KOLI';
            $total_weight = $getData->total_weight.' '.$getData->uom_weight;
            $date_generated = date('d F Y');

            $html = '<head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title></title>
                <style>
                    html {
                        margin:40px 90px;
                    }
                </style>
            </head>

            <table border="0" cellpadding="1" cellspacing="0" style="font-family:Trebuchet MS,Helvetica,sans-serif; font-size:10px; width:975px">
                <tbody>
                    <tr>
                        <td>'.$path.'<br />
                        <br />
                        PT. TRIATRA SINERGIA PRATAMA<br />
                        Jl. Raya Bekasi Km.22, Cakung Barat, Cakung, Kota Adm. Jakarta Timur - Indonesia<br />
                        <br />
                        Ph. 021-24576818 Fax. 021-4622748</td>
                        <td style="text-align:center"><strong><span style="font-size:18px">SURAT PENGIRIMAN BARANG<br />
                        (TRANSIT/MANUAL) </span></strong></td>
                        <td colspan="4" rowspan="1">S.P.B/D.O/P.O.NO :&nbsp; '.$spb_no.'<br />
                        TANGGAL (DATE) :&nbsp; '.$spb_date.'<br />
                        NO.INVOICE (INVOICE NO.) : '.$inv_no.'<br />
                        TANGGAL INV. (INV. DATE) : '.$inv_date.'</td>
                        <td rowspan="1" style="text-align:right; width:75px">Tracking<br />'.$qr_code_1.'</td>
                    </tr>
                    <tr>
                        <td colspan="2" rowspan="2">DIPESAN OLEH (ORDERED BY):&nbsp; '.$order_by.'<br />
                        DIKIRIM KE (SHIP TO):&nbsp; '.$delivery_to.'<br/> '.$recipient_name.' - '.$recipient_phone_number.'</td>
                        <td colspan="2" rowspan="1" style="text-align:center">SALES ORDER<br />
                        '.$so_no.'</td>
                        <td colspan="3" rowspan="1" style="text-align:center">CUSTOMER PO NUMBER<br />
                        '.$cust_po.'</td>
                    </tr>
                    <tr>
                        <td colspan="2" rowspan="1" style="text-align:center">FORWARDING AGENT<br />
                        '.$forwarding.'</td>
                        <td colspan="3" rowspan="1" style="text-align:center">CUST ORDER DATE<br />
                        '.$cust_order_date.'</td>
                    </tr>
                </tbody>
            </table>
        
                    
                    <p>&nbsp;</p>
                    
                    <table border="1" cellpadding="1" cellspacing="0" style="font-family:Trebuchet MS,Helvetica,sans-serif; font-size:10px; width:975px">
                        <tbody>
                            <tr>
                                <td>NO</td>
                                <td>QTY</td>
                                <td>NOMOR SUKU CADANG<br />
                                (PART NUMBER)</td>
                                <td>PENJELASAN<br />
                                (DESCRIPTION)</td>
                                <td>NOMOR PEMESANAN<br />
                                (PURCHASE ORDER NUMBER)</td>
                                <td>PO ITEM<br />
                                (PO ITEM)</td>
                                <td>NOMOR SERI CUST<br />
                                (CUST PART NUMBER)</td>
                                <td>CATATAN LAIN-LAIN<br />
                                (REMARKS)</td>
                            </tr>';

            $getDetail = SpbDetail::select('trx_spb_details.*', 'trx_po_gr_histories.po_no', 'trx_po_gr_histories.po_item')
                                  ->join('trx_po_gr_histories', 'ref_gr_id', '=', 'trx_po_gr_histories.id')
                                  ->where('spb_header_id', '=', $id)
                                  ->get();
            $no = 1;
            $rowspan = count($getDetail);
            foreach ($getDetail as $detail) {
                if ($no == 1) {
                    $html .= '<tr>
                            <td>'.$no++.'</td>
                            <td>'.$detail->qty_delivery.'</td>
                            <td>'.$detail->material_no.'</td>
                            <td>'.$detail->material_desc.'</td>
                            <td>'.$detail->po_no.'</td>
                            <td>'.$detail->po_item.'</td>
                            <td>'.$detail->customer_material_no.'</td>
                            <td style="text-align: center" colspan="1" rowspan="'.$rowspan.'">'
                                .$detail->remark.'<br/>'
                                .$total_bale.'<br/>'
                                .$total_weight.
                            '</td>
                            </tr>';
                } else {
                    $html .= '<tr>
                            <td>'.$no++.'</td>
                            <td>'.$detail->qty_delivery.'</td>
                            <td>'.$detail->material_no.'</td>
                            <td>'.$detail->material_desc.'</td>
                            <td>'.$detail->po_no.'</td>
                            <td>'.$detail->po_item.'</td>
                            <td>'.$detail->customer_material_no.'</td>
                            </tr>';
                }
                
                        
            }


            $html .= '</tbody>
                    </table>
                    
                    <p>&nbsp;</p>
                    
                    <table border="0" cellpadding="1" cellspacing="0" style="font-family:Trebuchet MS,Helvetica,sans-serif; font-size:10px; width:975px">
                        <tbody>
                            <tr>
                                <td style="text-align:center">Pengangkut:</td>
                                <td style="text-align:center">Diterima oleh:</td>
                                <td style="text-align:center">Jakarta, '.$date_generated.'<br />
                                WAREHOUSE TRIATRA</td>
                            </tr>
                            <tr>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                            </tr>
                            <tr>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                            </tr>
                            <tr>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                            </tr>
                            <tr>
                                <td style="text-align:center">(&hellip;......................)</td>
                                <td style="text-align:center">(&hellip;......................)</td>
                                <td style="text-align:center">(&hellip;......................)</td>
                            </tr>
                            <tr>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:center">&nbsp;</td>
                            </tr>
                            <tr>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:center">&nbsp;</td>
                            </tr>
                            <tr>
                                <td><span style="font-style:italic">DOKUMEN INI SUDAH DISETUJUI SECARA ELEKTRONIK!</span></td>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:right">GR 109<br />'.$qr_code_2.'</td>
                            </tr>
                        </tbody>
                    </table>';

            // return $html;

            $dompdf = new Dompdf();

            // Mendefinisikan opsi
            $options = $dompdf->getOptions();
            // $options->set('isPhpEnabled', true); // Mengaktifkan PHP
            // $options->set('defaultFont', 'Verdana'); // Mengatur font default (opsional)

            // // Mengatur ukuran kertas dan orientasi
            // $options->set('paperSize', 'letter'); // Ukuran kertas
            // $options->set('paperOrientation', 'landscape'); // Orientasi kertas

            // // Mengatur ukuran kertas kustom (9.5x11 inch)
            // $options->set('paperWidth', '9.5in');
            // $options->set('paperHeight', '11in');

            // $dompdf->setOptions($options);

            // Memuat HTML ke Dompdf
            $dompdf->loadHtml($html);
            $dompdf->setPaper(array(0,0,816,1056), 'landscape');
        
            // Render PDF
            $dompdf->render();
        
            // Mengirim file PDF sebagai respons
            return $dompdf->stream('generated-pdf.pdf');
        }

        public function searchNoSpb(Request $request) {
            try{
                $result = SpbHeader::select('id', 'spb_no')
                                   ->where('latest_status', '=', 'Delivered')
                                   ->get()->toArray();

                return response()->json(['status' => 200, 'values' => $result]);
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                return response()->json(['status' => 200, 'values' => 'Somethings error '.$ex]);
            }
        }

        public function getListDataSpb(Request $request, $id) {
            try {
                $getHeader = SpbHeader::where('id', '=', $id)->get()->toArray();
                $getDetail = SpbDetail::select('trx_spb_details.*',
                                               'trx_po_gr_histories.po_no',
                                               'trx_po_gr_histories.po_item',
                                               'trx_po_gr_histories.work_location_id',
                                               'trx_po_gr_histories.qty_gr',
                                               'trx_po_gr_histories.uom',
                                               'trx_po_gr_histories.storage_location',
                                               'trx_po_gr_histories.material_doc_no',
                                               'trx_po_gr_histories.material_doc_item',
                                               'trx_po_gr_histories.material_doc_year',
                                               'trx_po_gr_histories.batch',

                                            )
                                        ->join('trx_po_gr_histories', 'trx_spb_details.ref_gr_id', '=', 'trx_po_gr_histories.id')
                                        ->where('trx_spb_details.spb_header_id', '=', $id)
                                        ->where('qty_gr_109', '=', null)
                                        ->get();

                $dataDetail = array();
                if (count($getDetail) == 0) {
                } else {
                    foreach ($getDetail as $detail) {
                        $get_work_location = WorkLocation::select('sname')->where('id', '=', $detail->work_location_id)->first();

                        $dataDetail[] = ([
                            'detail_id' => $detail->id,
                            'qty_delivery' => $detail->qty_delivery,
                            'po_no' => $detail->po_no,
                            'move_type' => '109',
                            'po_item' => $detail->po_item,
                            'material_no' => $detail->material_no,
                            'material_desc' => $detail->material_desc,
                            'customer_material_no' => $detail->customer_material_no,
                            'plant' => substr($get_work_location->sname, 0, 4),
                            'qty_gr' => $detail->qty_gr,
                            'qty_delivery' => $detail->qty_delivery,
                            'uom' => $detail->uom,
                            'storage_location' => $detail->storage_location,
                            'material_doc_no' => $detail->material_doc_no,
                            'material_doc_item' => $detail->material_doc_item,
                            'material_doc_year' => $detail->material_doc_year,
                            'batch' => $detail->batch,
                            'remark' => $detail->remark

                        ]);
                    }
                }


                $result = $getHeader;
                $result['detail_data'] = $dataDetail;
                return response()->json(['status' => 200, 'values' => $result]);
            } catch (\Throwable $th) {
                throw $th;
            }
        }

        public function exportData(Request $request){
            try {
                $userId = $request->attributes->get('userAuth');
                $pagination = $request->input('pagination');
                $columns = $pagination['columns'];
                $sortCol = $pagination['sortCol'] ?? 'id';
                $sortVal = $pagination['sortVal'] ??'asc';
                $filters = $pagination['filters'] ?? null;
        
                $specialWhere = null;

                // Build your where condition based on filters
                $whereCondition = '';
                if ($filters) {
                    $filterObj = json_decode($filters, true);
                    $whereCondition = buildCustomWhereClause($filterObj);
                }

                // Build your select statement dynamically based on fieldValues
                $fieldValues = array_column($columns, 'field');
                // print_r($fieldValues);
                // return response()->json(['status' => 200, 'values' => $fieldValues]);
                $select = '';
                foreach ($fieldValues as $key => $fieldValue) {
                    if ($fieldValue === 'forwarder_name') {
                        $select .= 'forwarder.forwarder_name as forwarder_name';
                    } else if ($fieldValue === 'service_name') {
                        $select .= 'forwarderServices.service_name as service_name';
                    } else {
                        $select .= 'trx_spb_headers.' . $fieldValue;
                    }

                    if ($key < count($fieldValues) - 1) {
                        $select .= ', '; // Add comma unless it's the last element
                    }
                }

                // Construct your query
                $dataQuery = "
                    SELECT
                        $select
                    FROM
                        trx_spb_headers
                    LEFT JOIN
                        ms_forwarders AS forwarder ON trx_spb_headers.forwarder_id = forwarder.id
                    LEFT JOIN
                        ms_forwarder_services AS forwarderServices ON trx_spb_headers.forwarder_service_id = forwarderServices.id
                        " . ($whereCondition ? 'WHERE ' . $whereCondition . " AND " . ($specialWhere ? $specialWhere : '') : ($specialWhere ?  'WHERE ' . $specialWhere : '')) . "
                    ORDER BY
                        $sortCol $sortVal
                ";

                // Execute your query
                $BackdatesData = DB::connection('vicon')->select($dataQuery);

                // Create a new Excel workbook and worksheet
                $workbook = new Spreadsheet();
                $worksheet = $workbook->getActiveSheet();

                // Set headers and populate the Excel file with data similar to your logic
                $headerRow = []; // Array to hold headers

                foreach ($fieldValues as $column) {
                    $headerRow[] = $column; // Assuming 'label' represents column headers
                }

                $dataRows = [];
                $dataRows[] = $headerRow;
                // Add data rows to the worksheet
                foreach ($BackdatesData as $data) {
                    $rowData = []; // Array to hold row data
                    foreach ($fieldValues as $column) {
                        $rowData[] = $data->{$column}; // Assuming 'field' represents column data
                    }
                    $dataRows[] = $rowData;
                }

                $worksheet->fromArray($dataRows);

                // Apply styles to the first row (header row)
                $headerStyle = [
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => 'solid',
                        'startColor' => ['argb' => '87CEEB'], // Sky background color
                    ],
                ];
                $worksheet->getStyle('A1:' . $worksheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

                // Generate the Excel file buffer
                ob_start(); // Start output buffering
                $writer = IOFactory::createWriter($workbook, 'Xlsx');
                $writer->save('php://output');
                $excelData = ob_get_clean(); // Get the buffered output and clean the buffer

                // Set the response headers for file download
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename=Delivery Stages Data.xlsx');
                header('Cache-Control: max-age=0');

                // Send the Excel file buffer in the response
                return response($excelData);
            } catch (\Exception $error) {
                // Handle any errors that might occur during export
                return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
            }
        }

        public function stageUpdate(Request $request)
        {
            $params = $request->all();
            $data = array();
            if($params['delivery_stage_id'] == 10){
                $update_spb = SpbHeader::where('id', $params['spb_header_id'])->update(['latest_status' => 'Delivered', 'updated_by' => 1 ]); 
                $create_log = new SpbLog;
                $create_log->spb_header_id = $params['spb_header_id'];
                $create_log->status = 'Delivered';
                $create_log->created_by = 1;
                $create_log->save();
            }

            if($params['delivery_stage_id'] == 3){
                $update_spb = SpbHeader::where('id', $params['spb_header_id'])->update(['latest_status' => 'Picked Up', 'updated_by' => 1 ]);
                $create_log = new SpbLog;
                $create_log->spb_header_id = $params['spb_header_id'];
                $create_log->status = 'Picked Up';
                $create_log->created_by = 1;
                $create_log->save();   
            }
            if($update_spb){
                $data['result'] = "true";
                $data['message'] = 'Successfully processed!';   
            }else{
                $data['result'] = "false";
                $data['message'] = 'Failed to be updated!'; 
            }

             return response()->json([
                'data'    => $data
            ], 200);
        }

        public function gr_spb(Request $request) {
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
                    if (intval($data['items'][$i]['qty_delivery']) > 0 ) {
                        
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
                                if (intval($data['items'][$i]['qty_delivery']) > 0 ) {
                                    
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
    }
    
?>