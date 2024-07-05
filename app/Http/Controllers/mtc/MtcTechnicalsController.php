<?php

namespace App\Http\Controllers\mtc;

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\UTSite;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use App\Http\Models\Access;
use App\Http\Models\OrderNumber;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Models\WorkHour;
use App\Http\Models\WorkHourDetail;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\Approval;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class MtcTechnicalsController extends BaseController
{
    
    public $globalController;
    use TransactionApprovalTrait;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

    public function getSroList(Request $request) {
        $data = $request->all();
        $array_keys = array_keys($data);
        // print_r($array_keys); exit();

        $get_order_number = OrderNumber::select('*');

        foreach ($data as $key => $value) {
            if ($value != null && $value != '') {
                $get_order_number = $get_order_number->whereRaw('LOWER('.$key.') LIKE ?', ['%' . strtolower($value) . '%']);
            }

            // echo $key;
                
        }
        
        $get_order_number = $get_order_number->get()->toArray();
                          
        return response()->json(['status' => 200, 'values' => $get_order_number, 'message' => 'Successfully processed!']);
    }

    public function getMtcData(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 6;
        
        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        
        $mtc_date = date('Y-m-d', strtotime($data['work_date']));

        $mtc_tech_data = MtcTechnical::select(
                                            'trx_mtc_technicals.id as mtc_tech_id',
                                            'trx_mtc_technicals.latest_status',
                                            'trx_mtc_technicals.order_number_id',
                                            'trx_mtc_technical_details.id as mtc_tech_detail_id',
                                            'trx_mtc_technical_details.status',
                                            'trx_mtc_technical_details.final_confirmation',
                                            'trx_mtc_technical_details.confirmation_number',
                                            'trx_mtc_technical_details.counter',
                                            'trx_mtc_technical_details.work_date',
                                            'trx_mtc_technical_details.tagging_process',
                                            'trx_mtc_technical_details.hours_duration',
                                            'trx_mtc_technical_details.cancellation_reason',
                                            'trx_mtc_technical_details.activity',
                                            'trx_mtc_technical_details.actual_cost'
                                            )
                                     ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                     ->where('trx_mtc_technical_details.work_date', '=', $mtc_date)
                                     ->where('trx_mtc_technicals.employee_id', '=', $data_user['findEmp']->id)
                                     ->get()->toArray();

        $values = array(
            'count_technical' => count($mtc_tech_data),
            'data_technical' => $mtc_tech_data
        );

        return response()->json(['status' => 200, 'values' => $values, 'message' => 'Successfully processed!']);
    }

    public function getActivityMtc(Request $request) {
        $data = $request->all();
        
        $config = [
            'ashost' => env('SAP_AHOST'),
            'sysnr'  => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user'   => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace'  => SapConnection::TRACE_LEVEL_OFF,
        ];

        $options = [
            'use_function_desc_cache' => false,
        ];
        $c = new SapConnection($config, $options);

        $order_no = str_pad($data['order_number'],12,"0",STR_PAD_LEFT);
        $order_no_head = substr($data['order_number'], 0, 1);
        if($order_no_head == '2' || $order_no_head == '4' || $order_no_head == '3'){
            $f = $c->getFunction('RFC_READ_TABLE');
            $result_query = $f->invoke([
                'QUERY_TABLE' => 'VIAUF_AFVC',
                'DELIMITER' => '|',
                'OPTIONS' => [
                    [
                        "TEXT" => "AUFNR = '$order_no' AND STEUS <> 'EXT' AND STEUS <> 'SM02'"
                    ] 
                ],
                'FIELDS' => [
                    [
                        "FIELDNAME" => "LTXA1",
                        "OFFSET" => "000263",
                        "LENGTH" => "000040",
                        "TYPE" => "C",
                        "FIELDTEXT" => "OPERATION SHORT TEXT"
                    ],
                    [
                        "FIELDNAME" => "STEUS",
                        "OFFSET" => "000236",
                        "LENGTH" => "000004",
                        "TYPE" => "C",
                        "FIELDTEXT" => "CONTROL KEY"
                    ],
                    [
                        "FIELDNAME" => "VORNR",
                        "OFFSET" => "000231",
                        "LENGTH" => "000004",
                        "TYPE" => "C",
                        "FIELDTEXT" => "OPERATION"
                    ]
                ]
            ]);
            
            $array_result = $result_query['DATA'];
            $data = array();
            for ($i=0; $i < count($array_result); $i++) { 
                $exp_result = explode('|', $array_result[$i]['WA']);
                $data[] = array(
                    'activity' => trim($exp_result[2]).' - '.trim($exp_result[0])
                );
            }

            return response()->json(['status' => 200, 'values' => $data, 'message' => 'Successfully processed!']);
        }
    }

    public function getWorkHour(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 6;
        
        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $get_mtc_data = MtcTechnical::select('work_hour_detail_id')
                                    ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                    ->join('trx_mtc_technical_work_hours', 'trx_mtc_technical_details.id', '=', 'trx_mtc_technical_work_hours.mtc_technical_detail_id')
                                    ->where('trx_mtc_technicals.ora_id', '=', $data_user['findOra']->id)
                                    ->where('trx_mtc_technical_work_hours.actual_date', '=', date('Y-m-d', strtotime($data['date'])))
                                    ->get();

        $list_exclude = array();
        foreach ($get_mtc_data as $mtc_data) {
            $list_exclude[] = $mtc_data->work_hour_detail_id;
        }

        $get_work_hour = WorkHour::select('trx_work_hour_details.id', 'trx_work_hour_details.time_start','trx_work_hour_details.time_stop')
                                 ->join('trx_work_hour_details', 'ms_work_hours.id', '=', 'trx_work_hour_details.work_hour_id')
                                 ->where('ms_work_hours.type', '=', 'mtc')
                                 ->where('work_location_id', '=', $data_user['findOra']->work_location_id)
                                 ->whereNotIn('trx_work_hour_details.id', $list_exclude)
                                 ->orderBy('trx_work_hour_details.time_start', 'asc')
                                 ->get()->toArray();

        foreach ($get_work_hour as $key => $value) {
            $get_work_hour[$key]['date'] = $data['date'];
        }

        return response()->json(['status' => 200, 'values' => $get_work_hour, 'message' => 'Successfully processed!']);
    }

    public function getDetailMtc(Request $request) {
        $data = $request->all();
        $array_keys = array_keys($data);
        $value_return = array();

        $userId = $request->attributes->get('userAuth');
        // $userId = 6;
        
        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        
        try {
            $get_detail_mtc = MtcTechnicalDetail::select('trx_mtc_technical_details.*');
            $get_detail_mtc = $get_detail_mtc->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id');
            $get_detail_mtc = $get_detail_mtc->where('trx_mtc_technicals.employee_id', '=', $data_user['findEmp']->id);
            foreach ($data as $key => $value) {
                if ($value != null && $value != '') {

                    if ($key == 'work_date') {
                        $value = date('Y-m-d', strtotime($value));
                    }
                    
                    switch ($key) {
                        case 'multiple_status':
                            $get_detail_mtc = $get_detail_mtc->whereIn('trx_mtc_technical_details.status', explode(',', $value));
                            break;
                        case 'year_month':
                            $date_start = date('Y-m-d', strtotime($value.'-01'));
                            $date_end = date('Y-m-d', strtotime($date_start.'last day of this month'));
                            
                            $get_detail_mtc = $get_detail_mtc->where('trx_mtc_technical_details.work_date', '>=', $date_start);
                            $get_detail_mtc = $get_detail_mtc->where('trx_mtc_technical_details.work_date', '<=', $date_end);
                            break;
                        default:
                            $get_detail_mtc = $get_detail_mtc->whereRaw('LOWER(trx_mtc_technical_details.'.$key.') LIKE ?', ['%' . strtolower($value) . '%']);
                            break;
                    }
                }
                    
            }
            
            
            $get_detail_mtc = $get_detail_mtc->get()->toArray();
            
            for ($i=0; $i < count($get_detail_mtc); $i++) { 
                $get_header_mtc = MtcTechnical::where('id', '=', $get_detail_mtc[$i]['mtc_technical_id'])->first()->toArray();

                $value_return[] = array(
                    'mtc_tech_header' => $get_header_mtc,
                    'mtc_tech_detail' => $get_detail_mtc[$i]
                );
            }

            return response()->json(['status' => 200, 'values' => $value_return, 'message' => 'Successfully processed!']);
        } catch (\Exception $error) {
            return response()->json(['status' => 500, 'values' => $error, 'message' => 'Somethings Error!']);
        }
        
    }

    public function deleteMtc(Request $request, $id) {
        try {
            MtcTechnical::find($id)->delete();
            
            return response()->json(['status' => 200, 'values' => 'Success Delete Record!', 'message' => 'Successfully processed!']);
        } catch (\Exception $error) {
            return response()->json(['status' => 500, 'values' => $error, 'message' => 'Somethings Error!']);
        }
    }

    public function submitMtcTech(Request $request) {
        $data = $request->all();
        // return $data;
        // $userId = $request->attributes->get('userAuth');
        $userId = 6;
        
        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $check_mtc_tech_header = MtcTechnical::select('trx_mtc_technicals.*')
                                             ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                             ->where('ora_id', '=', $data_user['findOra']->id)
                                             ->where('order_number_id', '=', $data['order_number_id'])
                                             ->first();

        if($check_mtc_tech_header){
            return 'ada data';
        } else {
            // $new_mtc_tech = new MtcTechnical;
            // $new_mtc_tech->created_by = $userId;
            // $new_mtc_tech->employee_id = $data['spb_type'];
            // $new_mtc_tech->ora_id = $spb_no;
            // $new_mtc_tech->status = date('Ymd');
            // $new_mtc_tech->ordered_by = $data['ordered_by'];
            // $new_mtc_tech->delivery_from = $data['delivery_from'];
            // $new_mtc_tech->destination = $data['destination'];
            // $new_mtc_tech->sender_name = $data['sender_name'];
            // $new_mtc_tech->sender_phone_number = $data['sender_phone_number'];
            // $new_mtc_tech->recipient_name = $data['recipient_name'];
            // $new_mtc_tech->recipient_phone_number = $data['recipient_phone_number'];
            // $new_mtc_tech->total_bale = $data['total_bale'];
            // $new_mtc_tech->total_weight = $data['total_weight'];
            // $new_mtc_tech->uom_weight = $data['uom_weight'];
            // $new_mtc_tech->total_volume = $data['total_volume'];
            // $new_mtc_tech->uom_volume = $data['uom_volume'];
            // $new_mtc_tech->forwarder_id = $data['forwarder_id'];
            // $new_mtc_tech->forwarder_service_id = $data['forwarder_service_id'];
            // $new_mtc_tech->qr_code_tracking = '-';
            // $new_mtc_tech->qr_code_gr = '-';
            // $new_mtc_tech->latest_status = 'created';
            // $new_mtc_tech->approval_id = 0;
        }

        return 'exit';
            

            if($new_mtc_tech->save()) {

                $bodyMail = "
                            <div " . 'style="margin: 20px"' . ">
                            Dengan hormat Trial System,
                            <br>
                            <br>
                            <b>  ".$findEmployee->full_name."  </b> telah mengajukan permintaan persetujuan E-SPB dengan nomor $new_mtc_tech->spb_no,
                            Mohon segera melakukan proses pengecekkan.
                            <br>
                            <br> 
                            Terima kasih dan Salam Hormat,
                            <br>
                            </div>
                        ";

                $san = $this->addnewApproval('E-SPB', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, date('Y-m-d'), $new_mtc_tech->id, 1, $bodyMail);
                
                if (!$san['status']) {
                    $deleteRecord = SpbHeader::where('id', $new_mtc_tech->id)->delete();
                    return response()->json(['status' => 500, 'values' => $san]);
                }

                // print_r($san);exit();

                $update_spb = SpbHeader::find($new_mtc_tech->id);
                $update_spb->qr_code_tracking = env('QRCODE_TRACKING_LINK').$new_mtc_tech->id;
                $update_spb->qr_code_gr = env('URL_DIKANTOR_DESKTOP').'whs/incoming-process/purchase-order-receipt/227?spb_id='.$new_mtc_tech->id;
                $update_spb->save();
    
                for ($i=0; $i < count($data['items']); $i++) { 
                    $data_detail = $data['items'];

                    $new_detail_spb = new SpbDetail;
                    $new_detail_spb->created_by = $userId;
                    $new_detail_spb->spb_header_id = $new_mtc_tech->id;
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

                $existingData = SpbHeader::findOrFail($new_mtc_tech->id);
                $existingData->approval_id = $san['values']->id;
                $existingData->latest_status = 'Created';
                $existingData->save();

                $addSpbLog = new SpbLog;
                $addSpbLog->created_by = $new_mtc_tech->created_by;
                $addSpbLog->spb_header_id = $new_mtc_tech->id;
                $addSpbLog->status = $existingData->latest_status;
                $addSpbLog->save();
                
                return response()->json(['status' => 200, 'values' => 'Success Created']);
            } else {
                return response()->json(['status' => 500, 'values' => 'Failed Created Header']);
            }
    }

}
