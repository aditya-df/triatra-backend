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
    use App\Http\Models\SystemConfig;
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
            // $userId = $request->attributes->get('userAuth');
            $userId = 2965;
            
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
            $totalCount = DB::connection('vip')->select($countQuery)[0]->total;
    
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
    
            $data = DB::connection('vip')->select($dataQuery);
    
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
            $new_spb->qr_code_tracking = 'spb_dikantor/tracking/';
            $new_spb->qr_code_gr = 'spb_dikantor/gr109/';
            $new_spb->latest_status = 'created';
            $new_spb->approval_id = 0;
            if($new_spb->save()){
                $update_spb = SpbHeader::find($new_spb->id);
                $update_spb->qr_code_tracking = 'spb_dikantor/tracking/'.$new_spb->id;
                $update_spb->qr_code_gr = 'spb_dikantor/gr109/'.$new_spb->id;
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

                $addSpbLog = new SpbLog;
                $addSpbLog->created_by = $new_spb->created_by;
                $addSpbLog->spb_header_id = $new_spb->id;
                $addSpbLog->status = $existingData->latest_status;
                $addSpbLog->save();
            }

            echo "success";
        }

        function getDetail(Request $request, $id) {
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
                                       ->join('trx_po_gr_histories', 'trx_spb_details.ref_gr_id', '=', 'trx_po_gr_histories.id')
                                       ->where('spb_header_id', '=', $id)
                                       ->get()->toArray();
    
                $result = SpbHeader::select(
                                            'trx_spb_headers.*',
                                            'ms_forwarders.forwarder_name',
                                            'ms_forwarders.contact_person_no',
                                            'ms_forwarder_services.service_name'
                                            )
                                    ->leftJoin('ms_forwarders', 'forwarder_id', '=', 'ms_forwarders.id')
                                    ->leftJoin('ms_forwarder_services', 'forwarder_service_id', '=', 'ms_forwarder_services.id')
                                    ->where('trx_spb_headers.id', '=', $id)
                                    ->get()->toArray();

                $getLog = SpbLog::select('updated_at as release_date')->where('spb_header_id', '=', $id)->where('status', '=', 'Released')->get()->toArray();
                
                if (count($getLog) > 0) {
                    $result = array_merge($result, $getLog);
                } else {
                    // $resultbaru = array_splice($result, 1, 0, array('release_date' => '-'));
                    $result['release_date'] = '-';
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

            $qrcode = QrCode::size(150)->generate($data);
            // return view('qrcode',compact('qrcode'));
            return $qrcode;
        }

        function printSpb(Request $request, $id) {
            $getData = SpbHeader::select('trx_spb_headers.*', 'ms_forwarders.forwarder_name')
                                ->join('ms_forwarders', 'forwarder_id', '=', 'ms_forwarders.id')
                                ->where('trx_spb_headers.id', '=', $id)
                                ->first();
            $dompdf = new Dompdf();

            $url1 = $getData->qr_code_tracking;
            $url2 = $getData->qr_code_gr;
            $qrCode1 = $this->generateQRCode($url1);
            $qr_code_2 = $this->generateQRCode($url2);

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
            $date_generated = date('d F Y');

            $html = '<table border="0" cellpadding="1" cellspacing="0" style="font-family:Arial">
                        <tbody>
                            <tr>
                                <td><img src="../resources/img_spb/logo.png"><br />
                                <br />
                                PT. TRIATRA SINERGIA PRATAMA<br />
                                Jl. Raya Bekasi Km.22, Cakung Barat, Cakung, Kota Adm. Jakarta Timur - Indonesia<br />
                                <br />
                                Ph. 021-24576818 Fax. 021-4622748</td>
                                <td style="text-align:center"><strong><span style="font-size:18px">SURAT PENGIRIMAN BARANG<br />
                                (TRANSIT/MANUAL) </span></strong></td>
                                <td>S.P.B/D.O/P.O.NO :&nbsp; '.$spb_no.'<br />
                                TANGGAL (DATE) :&nbsp; '.$spb_date.'<br />
                                NO.INVOICE (INVOICE NO.) : '.$inv_no.'<br />
                                TANGGAL INV. (INV. DATE) : '.$inv_date.'</td>
                                <td colspan="3" rowspan="1">'.$qrCode1.'</td>
                            </tr>
                            <tr>
                                <td colspan="2" rowspan="2">DIPESAN OLEH (ORDERED BY)&nbsp; '.$order_by.'<br />
                                DIKIRIM KE (SHIP TO)&nbsp; '.$delivery_to.'</td>
                                <td colspan="2" rowspan="1" style="text-align:center">NO. PESANAN (SALES ORDER)<br />
                                '.$so_no.'</td>
                                <td colspan="2" rowspan="1" style="text-align:center">NO. PO PELANGGAN (CUSTOMER PO NUMBER)<br />
                                '.$cust_po.'</td>
                            </tr>
                            <tr>
                                <td colspan="2" rowspan="1" style="text-align:center">PENGANGKUT (FORWARDING AGENT)<br />
                                '.$forwarding.'</td>
                                <td colspan="2" rowspan="1" style="text-align:center">TGL. ORDER CUST (CUST ORDER DATE)<br />
                                '.$cust_order_date.'</td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <p>&nbsp;</p>
                    
                    <table border="1" cellpadding="1" cellspacing="0" style="font-family:Arial; height:64px; width:1230px">
                        <tbody>
                            <tr>
                                <td>NO</td>
                                <td>QTY</td>
                                <td>NOMOR SUKU CADANG<br />
                                (PART NUMBER)</td>
                                <td>PENJELASAN<br />
                                (DESCRIPTION)</td>
                                <td>NOMOR SERI CUST<br />
                                (CUST PART NUMBER)</td>
                                <td>CATATAN LAIN-LAIN<br />
                                (REMARKS)</td>
                            </tr>';

            $getDetail = SpbDetail::where('spb_header_id', '=', $id)->get();
            $no = 1;
            foreach ($getDetail as $detail) {
                $html .= '<tr>
                        <td>'.$no++.'</td>
                        <td>'.$detail->qty_delivery.'</td>
                        <td>'.$detail->material_no.'</td>
                        <td>'.$detail->material_desc.'</td>
                        <td>'.$detail->customer_material_no.'</td>
                        <td>'.$detail->remark.'</td>
                    </tr>';
                
            }


            $html .= '</tbody>
                    </table>
                    
                    <p>&nbsp;</p>
                    
                    <table border="0" cellpadding="1" cellspacing="0" style="font-family:Arial; height:86px; width:1231px">
                        <tbody>
                            <tr>
                                <td style="text-align:center">Pengangkut:</td>
                                <td style="text-align:center">Diterima oleh:</td>
                                <td style="text-align:center">Jakarta, '.$date_generated.'<br />
                                WAREHOUSE TSP JKT</td>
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
                                <td><span style="color:#c0392b">1. Kembali ke Triatra setelah tanda tangan Penerima</span></td>
                                <td style="text-align:center">&nbsp;</td>
                                <td style="text-align:right">'.$qr_code_2.'</td>
                            </tr>
                        </tbody>
                    </table>';

            // return $html;
            // Memuat HTML ke Dompdf
            $dompdf->loadHtml($html);
        
            // Render PDF
            $dompdf->render();
        
            // Mengirim file PDF sebagai respons
            return $dompdf->stream('generated-pdf.pdf');
        }
    }
    
?>