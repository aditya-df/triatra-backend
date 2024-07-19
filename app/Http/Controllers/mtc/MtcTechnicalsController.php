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
use App\Http\Models\Customer;
use App\Http\Models\OrderNumber;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Models\MtcTechnicalWorkHour;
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
                                            'trx_mtc_technical_details.actual_cost',
                                            'trx_order_numbers.order_number',
                                            'trx_order_numbers.description',
                                            'trx_order_numbers.order_type'
                                            )
                                     ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                     ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
                                     ->where('trx_mtc_technical_details.work_date', '=', $mtc_date)
                                     ->where('trx_mtc_technicals.employee_id', '=', $data_user['findEmp']->id)
                                     ->orderBy('trx_mtc_technical_details.id', 'desc')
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
        // $userId = $request->attributes->get('userAuth');
        $userId = 434;
        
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

        // foreach ($get_work_hour as $key => $value) {
        //     $get_work_hour[$key]['date'] = $data['date'];
        // }

        $return_value = array();
        $check_time = '';
        foreach ($get_work_hour as $key => $value) {
            $return_data = array();
            if ($check_time == '') {
                $return_data['id'] = $value['id'];
                $return_data['time_start'] = $value['time_start'];
                $return_data['time_stop'] = $value['time_stop'];
                $return_data['date'] = $data['date'];
                $return_value[] = $return_data;
                $check_time = $value['time_stop'];
            } else {
                if ($value['time_start'] == $check_time) {
                    $return_data['id'] = $value['id'];
                    $return_data['time_start'] = $value['time_start'];
                    $return_data['time_stop'] = $value['time_stop'];
                    $return_data['date'] = $data['date'];
                    $return_value[] = $return_data;
                    $check_time = $value['time_stop'];
                } else {
                    $get_last_hour = WorkHour::select('trx_work_hour_details.id', 'trx_work_hour_details.time_start','trx_work_hour_details.time_stop')
                                            ->join('trx_work_hour_details', 'ms_work_hours.id', '=', 'trx_work_hour_details.work_hour_id')
                                            ->where('ms_work_hours.type', '=', 'mtc')
                                            ->where('work_location_id', '=', $data_user['findOra']->work_location_id)
                                            ->where('time_start', '=', $check_time)
                                            ->first();

                    $return_data['id'] = $get_last_hour->id;
                    $return_data['time_start'] = $get_last_hour->time_start;
                    $return_data['time_stop'] = $get_last_hour->time_stop;
                    $return_data['date'] = $data['date'];
                    $return_value[] = $return_data;
                    $return_data = array();

                    $return_data['id'] = $value['id'];
                    $return_data['time_start'] = $value['time_start'];
                    $return_data['time_stop'] = $value['time_stop'];
                    $return_data['date'] = $data['date'];
                    $return_value[] = $return_data;
                    $check_time = '';
                }
                
            }
            
        }

        return response()->json(['status' => 200, 'values' => $return_value, 'message' => 'Successfully processed!']);
    }

    public function getDetailMtc(Request $request) {
        $data = $request->all();
        $array_keys = array_keys($data);
        $value_return = array();

        $userId = $request->attributes->get('userAuth');
        // $userId = 434;
        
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
                            if ($value != 'All') {
                                $get_detail_mtc = $get_detail_mtc->whereIn('trx_mtc_technical_details.status', explode(',', $value));
                            }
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
                $get_header_mtc = MtcTechnical::select(
                                                    'trx_mtc_technicals.id',
                                                    'trx_mtc_technicals.created_by',
                                                    'trx_mtc_technicals.latest_status',
                                                    'trx_order_numbers.order_number',
                                                    'trx_order_numbers.description',
                                                    'trx_order_numbers.order_type'

                                                )
                                              ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
                                              ->where('trx_mtc_technicals.id', '=', $get_detail_mtc[$i]['mtc_technical_id'])
                                              ->first();

                $get_submitter = User::select('username', 'sname')->where('id', '=', $get_header_mtc->created_by)->first()->toArray();
                $get_header_mtc = $get_header_mtc->toArray();

                $get_time_start = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_start`, `trx_mtc_technical_work_hours`.`actual_date`
                                                                FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                                JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                                WHERE `mtc_technical_detail_id` = '. $get_detail_mtc[$i]['id'].'
                                                                ORDER BY `actual_date`, `time_start` asc
                                                                limit 1'
                                                            );

                $get_time_stop = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_stop`, `trx_mtc_technical_work_hours`.`actual_date`
                                                                FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                                JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                                WHERE `mtc_technical_detail_id` = '. $get_detail_mtc[$i]['id'].'
                                                                ORDER BY `actual_date`, `time_start` desc
                                                                limit 1'
                                                            );
                                                      
                $value_return[] = array(
                    'mtc_tech_header' => $get_header_mtc,
                    'mtc_tech_detail' => $get_detail_mtc[$i],
                    'submitter' => $get_submitter,
                    'get_time_start' => $get_time_start,
                    'get_time_stop' => $get_time_stop
                );
            }

            return response()->json(['status' => 200, 'values' => $value_return, 'message' => 'Successfully processed!']);
        } catch (\Exception $error) {
            return response()->json(['status' => 500, 'values' => $error, 'message' => 'Somethings Error!']);
        }
        
    }

    public function deleteMtc(Request $request, $id) {
        try {
            $mtc_detail = MtcTechnicalDetail::find($id);

            if ($mtc_detail) {
                $mtc_technical_id = $mtc_detail->mtc_technical_id;
                $mtc_detail->delete();

                $check_mtc_detail = MtcTechnicalDetail::where('mtc_technical_id', '=', $mtc_technical_id)->first();

                if (!$check_mtc_detail) {
                    $mtc_tech = MtcTechnical::find($mtc_technical_id);
                    if ($mtc_tech) {
                        $mtc_tech->delete();
                    }
                }
            } else {
                return response()->json(['status' => 200, 'values' => 'Detail not found.', 'message' => 'Somethings Error!']);
            }
            
            return response()->json(['status' => 200, 'values' => 'Success Delete Record!', 'message' => 'Successfully processed!']);
        } catch (\Exception $error) {
            return response()->json(['status' => 500, 'values' => $error, 'message' => 'Somethings Error!']);
        }
    }

    public function submitMtcTech(Request $request) {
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
        $check_mtc_tech_header = MtcTechnical::select('trx_mtc_technicals.*')
                                             ->where('ora_id', '=', $data_user['findOra']->id)
                                             ->where('order_number_id', '=', $data['order_number_id'])
                                             ->get();
        // print_r($check_mtc_tech_header->toArray()); exit();

        $mtc_tech_header_id = '';
        if(count($check_mtc_tech_header) > 0){
            $mtc_tech_header_id = $check_mtc_tech_header[0]['id'];
        } else {
            $new_mtc_tech = new MtcTechnical;
            $new_mtc_tech->created_by = $userId;
            $new_mtc_tech->employee_id = $data_user['findEmp']->id;
            $new_mtc_tech->ora_id = $data_user['findOra']->id;
            $new_mtc_tech->order_number_id = $data['order_number_id'];
            $new_mtc_tech->latest_status = 'On Process';
            $new_mtc_tech->save();

            $mtc_tech_header_id = $new_mtc_tech->id;
        }

        // return $mtc_tech_header_id;
            

        if($mtc_tech_header_id != '') {

            $get_data_order_number = OrderNumber::where('id', '=', $data['order_number_id'])->first();

            $get_work_hour = WorkHour::select('trx_work_hour_details.id', 'time_start', 'time_stop')
                                     ->join('trx_work_hour_details', 'ms_work_hours.id', '=', 'trx_work_hour_details.work_hour_id')
                                     ->where('work_location_id', '=', $data_user['findOra']->work_location_id)
                                     ->orderBy('time_start', 'asc')
                                     ->get()->toArray();

            $time_start = date('H:i:s', strtotime($data['time_start']));
            $time_stop = date('H:i:s', strtotime($data['time_stop']));
            
            $selected_work_hour = array();
            $total_minutes = 0;
            $act_date = date('Y-m-d', strtotime($data['time_start']));

            if ($time_start < $time_stop) {
                foreach ($get_work_hour as $time_range) {
                    if ($time_range['time_start'] >= $time_start && $time_range['time_stop'] <= $time_stop) {
                        $selected_work_hour[] = array(
                            'work_hour_detail_id' => $time_range['id'],
                            'duration' => $time_range['time_start'].' - '.$time_range['time_stop'],
                            'actual_date' => date('Y-m-d', strtotime($data['time_start']))
                        );
                        
                        if ($time_range['time_stop'] == '23:59:59') {
                            $act_date = date('Y-m-d', strtotime($act_date.'+1 day'));
                        }
                        
                        $total_minutes = $total_minutes + 15;
                    }
                }
            } else {
                foreach ($get_work_hour as $time_range) {
                    if ($time_range['time_start'] >= $time_start && $time_range['time_stop'] <= '23:59:59') {
                        $selected_work_hour[] = array(
                            'work_hour_detail_id' => $time_range['id'],
                            'duration' => $time_range['time_start'].' - '.$time_range['time_stop'],
                            'actual_date' => date('Y-m-d', strtotime($data['time_start']))
                        );
                        
                        if ($time_range['time_stop'] == '23:59:59') {
                            $act_date = date('Y-m-d', strtotime($act_date.'+1 day'));
                        }
                        
                        $total_minutes = $total_minutes + 15;
                    }

                    if ($time_range['time_start'] >= '00:00:00' && $time_range['time_stop'] <= $time_stop) {
                        $selected_work_hour[] = array(
                            'work_hour_detail_id' => $time_range['id'],
                            'duration' => $time_range['time_start'].' - '.$time_range['time_stop'],
                            'actual_date' => date('Y-m-d', strtotime($data['time_stop']))
                        );
                        
                        if ($time_range['time_stop'] == '23:59:59') {
                            $act_date = date('Y-m-d', strtotime($act_date.'+1 day'));
                        }
                        
                        $total_minutes = $total_minutes + 15;
                    }
                }
            }

            $total_hours = $total_minutes/60;

            if (is_float($total_hours) || strpos($total_hours, '.') !== false) {
                // Format bilangan menjadi 2 angka di belakang koma
                $total_hours = number_format((float)$total_hours, 2, '.', '');
            }

            // return $selected_work_hour; exit();

            $new_detail_mtc_tech = new MtcTechnicalDetail;
            $new_detail_mtc_tech->created_by = $userId;
            $new_detail_mtc_tech->mtc_technical_id = $mtc_tech_header_id;
            $new_detail_mtc_tech->activity = $data['activity'];
            $new_detail_mtc_tech->status = 'Submitted';
            $new_detail_mtc_tech->final_confirmation = 'yes';
            $new_detail_mtc_tech->confirmation_number = '0001';
            $new_detail_mtc_tech->counter = '0001';
            $new_detail_mtc_tech->work_date = date('Y-m-d', strtotime($data['work_date']));
            $new_detail_mtc_tech->tagging_process = 'self_service';
            $new_detail_mtc_tech->hours_duration = $total_hours;
            $new_detail_mtc_tech->cancellation_reason = '-';
            $new_detail_mtc_tech->actual_cost = 0;
            $new_detail_mtc_tech->save();

            $bodyMail = "
                    <div " . 'style="margin: 20px"' . ">
                    Dengan hormat,
                    <br>
                    <br>
                    <strong>".$data_user['findEmp']->full_name." </strong> telah mengajukan permintaan persetujuan MTC Technical <strong>".$get_data_order_number->order_number." | ".$data['activity']."</strong> untuk tanggal <strong>".date('Y-m-d', strtotime($data['work_date']))."</strong>
                    </p>
                    <br>
                    <br> 
                    Terima kasih dan Salam Hormat,
                    <br>
                    </div>
                ";

            $san = $this->addnewApproval('MTC TECHNICAL', $userId, $data_user['findOra']->id,  $data_user['findEmp']->id, $data_user['findOra']->work_location_id, date('Y-m-d'), $new_detail_mtc_tech->id, 1, $bodyMail);
            
            if (!$san['status']) {
                $deleteRecord = SpbHeader::where('id', $new_detail_mtc_tech->id)->delete();
                return response()->json(['status' => 500, 'values' => $san]);
            }

            $existingData = MtcTechnicalDetail::findOrFail($new_detail_mtc_tech->id);
            $existingData->approval_id = $san['values']->id;
            $existingData->save();

            // print_r($san);exit();

            for ($i=0; $i < count($selected_work_hour); $i++) { 
                $new_mtc_work_hour = new MtcTechnicalWorkHour;
                $new_mtc_work_hour->created_by = $userId;
                $new_mtc_work_hour->mtc_technical_detail_id = $new_detail_mtc_tech->id;
                $new_mtc_work_hour->work_hour_detail_id = $selected_work_hour[$i]['work_hour_detail_id'];
                $new_mtc_work_hour->actual_date = $selected_work_hour[$i]['actual_date'];
                $new_mtc_work_hour->save();
            }
            return response()->json(['status' => 200, 'values' => 'Success Created']);
        } else {
            return response()->json(['status' => 500, 'values' => 'Failed Created Header']);
        }
    }

}
