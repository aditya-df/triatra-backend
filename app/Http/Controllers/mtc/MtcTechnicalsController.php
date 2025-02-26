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
use App\Http\Models\MtcTechnicalBackdate;
use App\Http\Models\TempMtcUpload;
use App\Http\Models\TempApproval;
use App\Http\Models\WorkHour;
use App\Http\Models\WorkHourDetail;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\Approval;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Dompdf\Dompdf;
    
class MtcTechnicalsController extends BaseController
{
    
    public $globalController;
    use TransactionApprovalTrait;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

/* Mobile MTC */

    public function getSroList(Request $request) {
        $data = $request->all();
        $array_keys = array_keys($data);
        // print_r($array_keys); exit();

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


        $get_order_number = OrderNumber::select('*');
        $get_order_number = $get_order_number->where('status', '=', 'REL');
        $get_order_number = $get_order_number->where('work_location_id', '=', $data_user['findOra']->work_location_id);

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
                        "TYPE" => "C",
                        "FIELDTEXT" => "OPERATION SHORT TEXT"
                    ],
                    [
                        "FIELDNAME" => "STEUS",
                        "TYPE" => "C",
                        "FIELDTEXT" => "CONTROL KEY"
                    ],
                    [
                        "FIELDNAME" => "VORNR",
                        "TYPE" => "C",
                        "FIELDTEXT" => "OPERATION"
                    ],
                    [
                        "FIELDNAME" => "RUECK",
                        "TYPE" => "N",
                        "FIELDTEXT" => "Completion confirmation number for the operation"
                    ]
                ]
            ]);
            
            $array_result = $result_query['DATA'];
            $data = array();
            for ($i=0; $i < count($array_result); $i++) { 
                $exp_result = explode('|', $array_result[$i]['WA']);
                
                $f = $c->getFunction('RFC_READ_TABLE');
                $query_confirm = array(
                    'QUERY_TABLE' => 'AFRU',
                    'DELIMITER' => '|',
                    'OPTIONS' => [
                        [
                            "TEXT" => "AUFNR = '$order_no' AND RUECK = '".trim($exp_result[3])."' AND AUERU = 'X'"
                        ] 
                    ],
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "LTXA1",
                            "TYPE" => "C",
                            "FIELDTEXT" => "OPERATION SHORT TEXT"
                        ]
                    ]
                );

                // print_r($query_confirm); exit();
                $result_query_confirm = $f->invoke($query_confirm);
                
                $array_result_confirm = $result_query_confirm['DATA'];
                
                if (count($array_result_confirm) == 0) {
                    $data[] = array(
                        'activity' => trim($exp_result[2]).' - '.trim($exp_result[0])
                    );
                    
                    usort($data, function ($a, $b) {
                        return $a['activity'] <=> $b['activity'];
                    });
                }
            }

            return response()->json(['status' => 200, 'values' => $data, 'message' => 'Successfully processed!']);
        }
    }

    public function getWorkHour(Request $request) {
        $data = $request->all();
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

        /* dipake ketika ambil semua data work hour termasuk dibelakang yang sudah tersimpan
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
        */

        /* dipakai ketika hanya ambil work hour setelah dilakukan penyimpanan */
        $get_mtc_data = MtcTechnical::select('work_hour_detail_id')
                                    ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                    ->join('trx_mtc_technical_work_hours', 'trx_mtc_technical_details.id', '=', 'trx_mtc_technical_work_hours.mtc_technical_detail_id')
                                    ->where('trx_mtc_technicals.ora_id', '=', $data_user['findOra']->id)
                                    ->where('trx_mtc_technical_work_hours.actual_date', '=', date('Y-m-d', strtotime($data['date'])))
                                    ->orderBy('work_hour_detail_id', 'asc')
                                    ->get();

        $list_exclude = '';
        foreach ($get_mtc_data as $mtc_data) {
            $list_exclude = $mtc_data->work_hour_detail_id;
        }
        
        $get_work_hour = WorkHour::select('trx_work_hour_details.id', 'trx_work_hour_details.time_start','trx_work_hour_details.time_stop')
                                 ->join('trx_work_hour_details', 'ms_work_hours.id', '=', 'trx_work_hour_details.work_hour_id')
                                 ->where('ms_work_hours.type', '=', 'mtc')
                                 ->where('work_location_id', '=', $data_user['findOra']->work_location_id);
        if ($list_exclude != '') {
            $find_work_hour = WorkHourDetail::find($list_exclude);
            $get_work_hour = $get_work_hour->where('trx_work_hour_details.time_stop', '>', $find_work_hour->time_stop);
        }

        $get_work_hour = $get_work_hour->orderBy('trx_work_hour_details.time_start', 'asc')->get()->toArray();
        /* -------------------------------------------------- */
        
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

        $check_workflow = $this->globalController->check_workflow_area('MTC TECHNICAL', $data_user['findOra']->work_location_id);

        if ($check_workflow['status'] == false) {
            return response()->json(['status' => 500, 'values' => $check_workflow['values']]);
        }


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
            $new_detail_mtc_tech->final_confirmation = 'no';
            $new_detail_mtc_tech->confirmation_number = '0';
            $new_detail_mtc_tech->counter = '0';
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
                    <strong>".$data_user['findEmp']->full_name." </strong> telah mengajukan permintaan persetujuan MTC Technical <strong>".$get_data_order_number->order_number." | ".$data['activity']."</strong> untuk tanggal <strong>".date('d F Y', strtotime($data['work_date']))."</strong>
                    </p>
                    <br>
                    <br> 
                    Terima kasih dan Salam Hormat,
                    <br>
                    </div>
                ";

            $san = $this->addnewApproval('MTC TECHNICAL', $userId, $data_user['findOra']->id,  $data_user['findEmp']->id, $data_user['findOra']->work_location_id, date('Y-m-d'), $new_detail_mtc_tech->id, 1, $bodyMail);
            
            if (!$san['status']) {
                MtcTechnicalDetail::find($new_detail_mtc_tech->id)->delete();
                $check_data_mtc_det = MtcTechnicalDetail::where('mtc_technical_id', '=', $mtc_tech_header_id)->get();

                if (count($check_data_mtc_det) == 0 ) {
                    MtcTechnical::find($mtc_tech_header_id)->delete();
                }

                return response()->json(['status' => 500, 'values' => 'Something error in Workflow, Please check Superior, Location, etc!']);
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

    public function checkStatusToCancel(Request $request) {
        $requestData = $request->all();
        $array_mtc_det_id = explode(',', $requestData['mtc_detail_id']);
        $get_data_status = MtcTechnicalDetail::select('status')->distinct()
                                             ->whereIn('id', $array_mtc_det_id)
                                             ->get();
        if (count($get_data_status) == 1) {
            if ($get_data_status[0]->status == 'Approved') {
                return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Can be process')]);
            } else {
                return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Sorry, Please select MTC with status Approved')]);
            }
        } else {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Sorry, Please select MTC with status Approved')]);
        }
    }

    public function cancelMtcTech(Request $request) {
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
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'])]);

        }
        /*------------------------------------------------------------------*/

        $mtc_detail_id = explode(',', $data['mtc_detail_id']);
        $data_error = array();
        $success_count = 0;

        for ($i=0; $i < count($mtc_detail_id); $i++) { 
            $update_mtc_tech_detail = MtcTechnicalDetail::find($mtc_detail_id[$i]);
            $update_mtc_tech_detail->status = 'Request Cancel';
            $update_mtc_tech_detail->cancellation_reason = $data['cancellation_reason'];
            $update_mtc_tech_detail->updated_by = $userId;
            
            $update_mtc_tech = MtcTechnical::find($update_mtc_tech_detail->mtc_technical_id);
            $update_mtc_tech->latest_status = 'On Process';
            $update_mtc_tech->updated_by = $userId;
            // print_r($check_mtc_tech_header->toArray()); exit();
    
            $get_order_no = OrderNumber::where('id', '=', $update_mtc_tech->order_number_id)->first();
    
            $bodyMail = "
                    <div " . 'style="margin: 20px"' . ">
                    Dengan hormat,
                    <br>
                    <br>
                    <strong>".$data_user['findEmp']->full_name." </strong> telah mengajukan permintaan pembatalan MTC Technical <strong>".$get_order_no->order_number." | ".$update_mtc_tech_detail->activity."</strong> untuk tanggal <strong>".date('d F Y', strtotime($update_mtc_tech_detail->work_date))."</strong>
                    </p>
                    <br>
                    <br> 
                    Terima kasih dan Salam Hormat,
                    <br>
                    </div>
                ";
    
            $san = $this->addnewApproval('MTC TECHNICAL', $userId, $data_user['findOra']->id,  $data_user['findEmp']->id, $data_user['findOra']->work_location_id, date('Y-m-d'), $update_mtc_tech_detail->id, 1, $bodyMail);
            
            if (!$san['status']) {
                $data_error[] = 'MTC ID : '.$mtc_detail_id[$i].' = Something error in Workflow, Please check Superior, Location, etc!';
                // return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => )]);
            } else {
                $update_mtc_tech_detail->save();
                $update_mtc_tech->save();
    
                $existingData = MtcTechnicalDetail::findOrFail($update_mtc_tech_detail->id);
                $existingData->approval_id = $san['values']->id;
                $existingData->save();
                $success_count++;
            }
    
        }


        if ($success_count == 0) {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => 'Somethings error to execute process!')]);
        } else {
            if(count($data_error) > 0){
                return response()->json(['status' => 200, 'values' => array('status_process' => 'warning', 'message' => 'Success with error!', 'warning_data' => $data_error)]);
            } else {
                return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Success Updated!')]);
            }
        }
    }

    public function countPendingMtcTech(Request $request) {
        $userId = $request->attributes->get('userAuth');
        // $data = $request->all();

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

        $ora_id = $data_user['findOra']->id;
        $count_posting = DB::connection('main')->select("
                                SELECT count(*) as count_posting 
                                FROM `main-db`.`trx_approvals` as apv
                                JOIN `mtc-db`.`trx_mtc_technical_details` as mtc_det on apv.id = mtc_det.approval_id
                                WHERE mtc_det.status = 'Submitted' 
                                AND `apv`.ora_id = $ora_id 
                                AND `apv`.flow_name = 'MTC TECHNICAL'
                            ");
        
        $sum_hour_posting = 0;
        $count_ord_no_posting = 0;
        $count_emp_posting = 0;
        $date_range_posting = '';
        $data_posting = array();

        if ($count_posting[0]->count_posting > 0) {
            $query_data_posting = "
                                select
                                    apv.id as approval_id,
                                    mtc_det.id as mtc_tech_detail_id,
                                    ord_no.order_number,
                                    mtc_det.activity,
                                    mtc_det.work_date,
                                    mtc_det.hours_duration,
                                    emp.nrp,
                                    emp.full_name,
                                    apv.processed as approval_status,
                                    mtc_det.status as mtc_tech_detail_status
                                FROM `main-db`.`trx_approvals` as apv
                                join `mtc-db`.`trx_mtc_technical_details` as mtc_det on apv.id = mtc_det.approval_id
                                join `mtc-db`.`trx_mtc_technicals` as mtc_tech on mtc_det.mtc_technical_id = mtc_tech.id
                                join `mtc-db`.`trx_order_numbers` as ord_no on mtc_tech.order_number_id = ord_no.id
                                join `main-db`.`ms_employees` as emp on mtc_tech.employee_id = emp.id
                                where mtc_det.status = 'Submitted' and `apv`.ora_id = ".$ora_id." and `apv`.flow_name = 'MTC TECHNICAL'
                            ";

            $data_posting = DB::connection('main')->select($query_data_posting);
            
            foreach ($data_posting as $key) {
                $sum_hour_posting = $sum_hour_posting+$key->hours_duration;
            }
            
            $query_ord_no_posting = DB::connection('main')->select($query_data_posting."Order By order_number asc");
            $temp_ord_no = '';
            foreach ($query_ord_no_posting as $key) {
                if ($key->order_number != $temp_ord_no) {
                    $count_ord_no_posting++;
                }
                $temp_ord_no = $key->order_number;
            }

            $query_emp_posting = DB::connection('main')->select($query_data_posting."Order By nrp asc");
            $temp_emp = '';
            foreach ($query_emp_posting as $key) {
                if ($key->nrp != $temp_emp) {
                    $count_emp_posting++;
                }
                $temp_emp = $key->nrp;
            }
            
            $query_date_start_posting = DB::connection('main')->select($query_data_posting."Order By work_date asc LIMIT 1");
            $query_date_stop_posting = DB::connection('main')->select($query_data_posting."Order By work_date desc LIMIT 1");

            $date_range_posting = date('d F Y', strtotime($query_date_start_posting[0]->work_date)).' - '.date('d F Y', strtotime($query_date_stop_posting[0]->work_date));
        }

        $count_cancel = DB::connection('main')->select("
                            SELECT count(*) as count_cancel 
                            FROM `main-db`.`trx_approvals` as apv
                            JOIN `mtc-db`.`trx_mtc_technical_details` as mtc_det on apv.id = mtc_det.approval_id
                            WHERE mtc_det.status = 'Request Cancel' 
                            AND `apv`.ora_id = $ora_id 
                            AND `apv`.flow_name = 'MTC TECHNICAL'
                        ");

        $sum_hour_cancel = 0;
        $count_ord_no_cancel = 0;
        $count_emp_cancel = 0;
        $date_range_cancel = '';
        $data_cancel = array();

        if ($count_cancel[0]->count_cancel > 0) {
            $query_data_cancel = "
                            select
                                apv.id as approval_id,
                                mtc_det.id as mtc_tech_detail_id,
                                ord_no.order_number,
                                mtc_det.activity,
                                mtc_det.work_date,
                                mtc_det.hours_duration,
                                emp.nrp,
                                emp.full_name,
                                apv.processed as approval_status,
                                mtc_det.status as mtc_tech_detail_status
                            FROM `main-db`.`trx_approvals` as apv
                            join `mtc-db`.`trx_mtc_technical_details` as mtc_det on apv.id = mtc_det.approval_id
                            join `mtc-db`.`trx_mtc_technicals` as mtc_tech on mtc_det.mtc_technical_id = mtc_tech.id
                            join `mtc-db`.`trx_order_numbers` as ord_no on mtc_tech.order_number_id = ord_no.id
                            join `main-db`.`ms_employees` as emp on mtc_tech.employee_id = emp.id
                            where mtc_det.status = 'Request Cancel' and `apv`.ora_id = $ora_id and `apv`.flow_name = 'MTC TECHNICAL'
                        ";

            $data_cancel = DB::connection('main')->select($query_data_cancel);

            foreach ($data_cancel as $key) {
                $sum_hour_cancel = $sum_hour_cancel+$key->hours_duration;
            }
            
            $query_ord_no_cancel = DB::connection('main')->select($query_data_cancel."Order By order_number asc");
            $temp_ord_no = '';
            foreach ($query_ord_no_cancel as $key) {
                if ($key->order_number != $temp_ord_no) {
                    $count_ord_no_cancel++;
                }
                $temp_ord_no = $key->order_number;
            }

            $query_emp_cancel = DB::connection('main')->select($query_data_cancel."Order By nrp asc");
            $temp_emp = '';
            foreach ($query_emp_cancel as $key) {
                if ($key->nrp != $temp_emp) {
                    $count_emp_cancel++;
                }
                $temp_emp = $key->nrp;
            }
            
            $query_date_start_cancel = DB::connection('main')->select($query_data_cancel."Order By work_date asc LIMIT 1");
            $query_date_stop_cancel = DB::connection('main')->select($query_data_cancel."Order By work_date desc LIMIT 1");

            $date_range_cancel = date('d F Y', strtotime($query_date_start_cancel[0]->work_date)).' - '.date('d F Y', strtotime($query_date_stop_cancel[0]->work_date));
        }

        $value_return = array(
            'count_posting' => $count_posting[0]->count_posting,
            'summary_posting' => array(
                'sum_hour_posting' => $sum_hour_posting,
                'count_ord_no_posting' => $count_ord_no_posting,
                'count_emp_posting' => $count_emp_posting,
                'date_range_posting' => $date_range_posting
            ),
            'data_posting' => $data_posting,
            'count_cancel' => $count_cancel[0]->count_cancel,
            'summary_cancel' => array(
                'sum_hour_cancel' => $sum_hour_cancel,
                'count_ord_no_cancel' => $count_ord_no_cancel,
                'count_emp_cancel' => $count_emp_cancel,
                'date_range_cancel' => $date_range_cancel
            ),
            'data_cancel' => $data_cancel
        );

        // print_r($count_posting[0]->count_posting);
        // exit();
        
        return response()->json(['status' => 200, 'values' => $value_return, 'message' => 'Successfully processed!']);
    }

    public function downloadMtcTechnical(Request $request) {
        $userId = $request->attributes->get('userAuth');
        $data = $request->all();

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

        $get_work_location = WorkLocation::find($data_user['findOra']->work_location_id);

        $data_mtc_tech = MtcTechnical::select(
                                                'trx_order_numbers.order_number',
                                                'trx_order_numbers.description',
                                                'trx_mtc_technical_details.id',
                                                'trx_mtc_technical_details.activity',
                                                'trx_mtc_technical_details.created_at',
                                                'trx_mtc_technical_details.updated_at',
                                                'trx_mtc_technical_details.hours_duration',
                                            )
                                     ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
                                     ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                     ->where('trx_mtc_technical_details.work_date', '>=', $data['start_date'])
                                     ->where('trx_mtc_technical_details.work_date', '<=', $data['end_date'])
                                     ->where('trx_mtc_technicals.employee_id', '<=', $data_user['findEmp']->id)
                                     ->get();

        // return $data_mtc_tech;

        $dompdf = new Dompdf();
        
        // Mengambil HTML yang akan diubah menjadi PDF
        $html = '<head>
                            <style type="text/css">
                            html{
                                font-size:12px;
                            }

                            table {
                              border-collapse: collapse;
                              table-layout: auto;
                              width: 700px !important;
                              line-height: 1.5;
                            }

                            .bordered {
                              border: 1px dashed #d0d0d0;
                            }

                            .bottom_border{
                                border: 1px dashed #d0d0d0;
                                border-top-style: none;
                                border-right-style: none;
                                border-left-style: none;
                            }

                            .border_default tr td{
                                border: 1px solid #d0d0d0;
                            }

                            .center{
                                text-align: center !important;
                            }

                            .left{
                                text-align: left !important;
                            }

                            .right{
                                text-align: right !important;
                            }

                            img {
                              position: absolute;
                              width: 700px;
                              height: auto;
                              left: 0px;
                              top: 0px;
                              z-index: 99;
                              opacity : 0.4;
                            }
                            </style>
                        </head>
                        <table border="0" cellpadding="3" style="font-family:arial; font-size:11px; width:450px">
                            <tbody>
                                <tr>
                                    <td><strong>NRP</strong></td>
                                    <td>:</td>
                                    <td>'.$data_user['findEmp']->nrp.'</td>
                                </tr>
                                <tr>
                                    <td><strong>Technician</strong></td>
                                    <td>:</td>
                                    <td>'.$data_user['findEmp']->full_name.'</td>
                                </tr>
                                <tr>
                                    <td><strong>Site</strong></td>
                                    <td>:</td>
                                    <td>'.$get_work_location->sname.'</td>
                                </tr>
                                <tr>
                                    <td><strong>Date Range</strong></td>
                                    <td>:</td>
                                    <td>'.$data['start_date'].' - '.$data['end_date'].'</td>
                                </tr>
                            </tbody>
                        </table>

                        <p>&nbsp;</p>

                        <table cellpadding="5" cellspacing="0" style="border-collapse:collapse; font-family:arial; font-size:11px;">
                            <tbody>
                                <tr>
                                    <td><strong>No</strong></td>
                                    <td><strong>Order Number</strong></td>
                                    <td><strong>Description</strong></td>
                                    <td><strong>Activity</strong></td>
                                    <td><strong>Created at</strong></td>
                                    <td><strong>Approved at</strong></td>
                                    <td><strong>Start at</strong></td>
                                    <td><strong>End at</strong></td>
                                    <td><strong>Duration (H)</strong></td>
                                </tr>
                            ';
        $no = 1;
        foreach ($data_mtc_tech as $key) {
            $get_time_start = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_start`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id.'
                                                            ORDER BY `actual_date`, `time_start` asc
                                                            limit 1'
                                                        );

            $get_time_stop = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_stop`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id.'
                                                            ORDER BY `actual_date`, `time_start` desc
                                                            limit 1'
                                                        );

            $html .= '<tr>';
            $html .= '<td>'.$no++.'</td>';
            $html .= '<td>'.$key->order_number.'</td>';
            $html .= '<td>'.$key->description.'</td>';
            $html .= '<td>'.$key->activity.'</td>';
            $html .= '<td>'.date('d F Y', strtotime($key->created_at)).'</td>';
            $html .= '<td>'.date('d F Y', strtotime($key->updated_at)).'</td>';
            $html .= '<td>'.$get_time_start[0]->time_start.'</td>';
            $html .= '<td>'.$get_time_stop[0]->time_stop.'</td>';
            $html .= '<td>'.$key->hours_duration.'</td>';
            $html .= '</tr>';
        }

        $html .= '      </tbody>
                    </table>
                    </br></br></br></br>
                    <table border="0" cellpadding="3" style="font-family:arial; font-size:11px; width:450px">
                    <tbody>
                        <tr>
                            <td>Mengetahui,</td>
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
                            <td>______________________</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                        </tr>
                        <tr>
                            <td>SPV/PH</td>
                        </tr>
                    </tbody>
                </table>
            ';

        
        // Memuat HTML ke Dompdf
        $dompdf->loadHtml($html);
    
        // Render PDF
        $dompdf->render();
    
        // Mengirim file PDF sebagai respons
        return $dompdf->stream('generated-pdf.pdf');
        
    }
/* -------- */

/* Desktop MTC */

    private function buildCustomWhereClause($filterObj, $fieldFilter) {
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        // return $filterObj; exit();
        $conditions = collect($rules)->map(function ($rule) use ($fieldFilter){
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
                        if ($field == 'user_create') {
                            $condition = "usr.sname LIKE '%".$value."%'";
                        } else if ($field == 'site_name'){
                            $condition = "workloc.sname LIKE '%".$value."%'";
                        } else {
                            $condition = $fieldFilter[$field]." LIKE '%".$value."%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'user_create') {
                            $condition = "usr.sname LIKE '".$value."%'";
                        } else if ($field == 'site_name'){
                            $condition = "workloc.sname LIKE '".$value."%'";
                        } else {
                            $condition = $fieldFilter[$field]." LIKE '".$value."%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'user_create') {
                            $condition = "usr.sname LIKE '%".$value."'";
                        } else if ($field == 'site_name'){
                            $condition = "workloc.sname LIKE '%".$value."'";
                        } else {
                            $condition = $fieldFilter[$field]." LIKE '%".$value."'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "usr.sname IS NULL";
                        } else if ($field == 'site_name'){
                            $condition = "workloc.sname IS NULL";
                        } else {
                            $condition = $fieldFilter[$field]." IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "usr.sname LIKE '%".$value."'";
                        } else if ($field == 'site_name'){
                            $condition = "workloc.sname LIKE '%".$value."'";
                        } else {
                            $condition = $fieldFilter[$field]." IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'user_create') {
                        return "usr.sname ".$operatorValue." '".$value."'";
                    } else if ($field == 'site_name') {
                        return "workloc.sname ".$operatorValue." '".$value."'";
                    } else {
                        return $fieldFilter[$field]." ".$operatorValue." '".$value."'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function getDataTable(Request $request) {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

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
        
        $offset = ($page - 1) * $pageSize;
    
        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];
    
        $dataNull = [
            'id' => null,
            'order_number' => null,
            'work_date' => null,
            'description' => null,
            'activity' => null,
            'hours_duration' => null,
            'created_at' => null,
            'employee_id' => null,
            'tagging_process' => null,
            'status' => null,
            'cancellation_reason' => null,
            'reject_reason' => null,
            'full_name' => null,
            'nrp' => null,
            'user_create' => null,
            'site' => null,
            'approver' => null
        ];
    
        $related = [
            [
                'model' => 'users',
                'fields' => ['user_create']
            ],
            [
                'model' => 'sites',
                'fields' => ['site_name']
            ]
        ];

        $fieldFilter = [
            'id' => 'mtc_tech_det.id',
            'order_number' => 'ord_no.order_number',
            'work_date' => 'mtc_tech_det.work_date',
            'description' => 'ord_no.description',
            'activity' => 'mtc_tech_det.activity',
            'hours_duration' => 'mtc_tech_det.hours_duration',
            'created_at' => 'mtc_tech_det.created_at',
            'employee_id' => 'mtc_tech.employee_id',
            'tagging_process' => 'mtc_tech_det.tagging_process',
            'status' => 'mtc_tech_det.status',
            'cancellation_reason' => 'mtc_tech_det.cancellation_reason',
            'reject_reason' => 'mtc_tech_det.reject_reason',
            'full_name' => 'emp.full_name',
            'nrp' => 'emp.nrp',
            'user_create' => 'usr.sname',
            'site_name' => 'workloc.sname'
        ];

        $whereCondition = '';
        // print_r($filters); exit();
        if (isset($requestData['filters'])) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj, $fieldFilter);
        }

        if ($data_user['findOra']->work_location_id == 25) {
            $countQuery = "
                            SELECT COUNT(*) AS total
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id";
                
            $dataQuery = "
                            SELECT 
                                mtc_tech_det.id,
                                ord_no.order_number,
                                mtc_tech_det.work_date,
                                ord_no.description,
                                mtc_tech_det.activity,
                                mtc_tech_det.hours_duration,
                                mtc_tech_det.created_at,
                                mtc_tech.employee_id,
                                mtc_tech_det.tagging_process,
                                mtc_tech_det.status,
                                mtc_tech_det.cancellation_reason,
                                mtc_tech_det.reject_reason,
                                mtc_tech_det.approval_id,
                                emp.full_name,
                                emp.nrp,
                                usr.sname as user_create,
                                workloc.sname as site_name
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            JOIN
                                `main-db`.ms_employees as emp
                                ON
                                    mtc_tech.employee_id =  emp.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id";
        } else {
            $countQuery = "
                            SELECT COUNT(*) AS total
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id
                            WHERE
                                ord_no.work_location_id = ".$data_user['findOra']->work_location_id;

            $dataQuery = "
                            SELECT 
                                mtc_tech_det.id,
                                ord_no.order_number,
                                mtc_tech_det.work_date,
                                ord_no.description,
                                mtc_tech_det.activity,
                                mtc_tech_det.hours_duration,
                                mtc_tech_det.created_at,
                                mtc_tech.employee_id,
                                mtc_tech_det.tagging_process,
                                mtc_tech_det.status,
                                mtc_tech_det.cancellation_reason,
                                mtc_tech_det.reject_reason,
                                mtc_tech_det.approval_id,
                                emp.full_name,
                                emp.nrp,
                                usr.sname as user_create,
                                workloc.sname as site_name
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            JOIN
                                `main-db`.ms_employees as emp
                                ON
                                    mtc_tech.employee_id =  emp.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id
                            WHERE
                                ord_no.work_location_id = ".$data_user['findOra']->work_location_id;
        }
        
        // Build the custom SQL query for count
        
    
        if ($whereCondition) {
            if ($data_user['findOra']->work_location_id == 25) {
                $countQuery .= " WHERE $whereCondition";
            } else {
                $countQuery .= " AND $whereCondition";
            }
            // $dataQuery .= " WHERE $whereCondition";
            // $dataQuery .= " ORDER BY $sortCol $sortVal LIMIT $pageSize OFFSET $offset;";
            // $data_query = DB::connection('mtc')->select($dataQuery);


        }
        
        $totalCount = DB::connection('mtc')->select($countQuery)[0]->total;
        
        // Build the custom SQL query for data retrieval
        
        
        if ($whereCondition) {
            if ($data_user['findOra']->work_location_id == 25) {
                $dataQuery .= " WHERE $whereCondition";
            } else {
                $dataQuery .= " AND $whereCondition";
            }
        }

    
        $dataQuery .= " ORDER BY $sortCol $sortVal LIMIT $pageSize OFFSET $offset;";
    
        $data_query = DB::connection('mtc')->select($dataQuery);
        $data = array();

        foreach ($data_query as $key) {
            $get_time_start = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_start`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id .'
                                                            ORDER BY `actual_date`, `time_start` asc
                                                            limit 1'
                                                        );

            $get_time_stop = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_stop`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id .'
                                                            ORDER BY `actual_date`, `time_start` desc
                                                            limit 1'
                                                        );

            $data_approver = Approval::select('full_name')
                                    ->join('ms_employees', 'employee_id', '=', 'ms_employees.id')
                                    ->where('trx_approvals.id', '=', $key->approval_id)
                                    ->first();

            $data[] = array(
                "id" => $key->id,
                "order_number" => $key->order_number,
                "work_date" => $key->work_date,
                "description" => $key->description,
                "activity" => $key->activity,
                "hours_duration" => $key->hours_duration,
                "time_start" => $get_time_start[0]->time_start,
                "time_stop" => $get_time_stop[0]->time_stop,
                "created_at" => $key->created_at,
                "employee_id" => $key->employee_id,
                "full_name" => $key->full_name,
                "approval_id" => $key->approval_id,
                "nrp" => $key->nrp,
                "tagging_process" => $key->tagging_process,
                "status" => $key->status,
                "user_create" => $key->user_create,
                "site_name" => $key->site_name,
                "approver" => $data_approver->full_name

            );
        }
    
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

    public function getTokenUploadMtcTech(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $data = $request->all();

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

        $get_data_backdate = MtcTechnicalBackdate::where('work_location_id', '=', $data_user['findOra']->work_location_id)->where('status', '=', 'active')->get();

        return response()->json(['status' => 200, 'values' => $get_data_backdate, 'message' => 'Successfully processed!']);
    }

    public function downloadTemplate(Request $request) {
        // Create a new Spreadsheet instance
        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();
        
        // Add data to the worksheet
        $worksheet->fromArray([
            ['Order No', 'Site Code', 'NRP', 'Activity Code', 'Activity Desc', 'Work Date', 'Time Start', 'Time Finish'],
            ['2100000000', '9001', '10110000', '10', 'Operation 1', '2024-01-01', '08:00', '09:00', '<- Example'],
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:H1')->applyFromArray($headerStyle);

        // Create another worksheet for explanation
        $worksheetX = $workbook->createSheet();
        $worksheetX->setTitle('Explanation');
        $worksheetX->fromArray([
            ['Site Code', 'Diisi dengan kode masing-masing Site'],
            ['NRP', 'Diisikan NRP Teknisi/Mekanik'],
            ['Activity Code', 'Diisikan Nomor urut Activity/Operation di dalam SAP'],
            ['Work Date', 'Diisikan Tanggal MTC dengan format dd/mm/yyyy'],
            ['Time Start & Time Finish', 'Diisikan waktu MTC dengan kelipatan per 15 menit (ex: 00:00, 00:15, 16:30)']
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=MTC Technical Upload Template.xlsx');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;
        } catch (Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
        return response()->json(['status' => 200, 'values' => 'Excel file generated successfully']);
    }

    public function uploadFile(Request $request) {
        try {
            $userId = $request->attributes->get('userAuth');
            $date = date('Y-m-d H:i:s');
            $filePath = $request->file('file')->getRealPath();
            $data = $request->all();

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
                return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'], 'warning_data' => $errMsg)]);
            }
            /*------------------------------------------------------------------*/


            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $values = [];

            foreach ($worksheet->getRowIterator() as $row) {
                $rowValues = [];
                foreach ($row->getCellIterator() as $cell) {
                    $rowValues[] = $cell->getValue();
                }
                $values[] = $rowValues;
            }

            
            $successCount = 0;
            $errorCount = 0;
            $errMsg = array();
            
            $get_data_token = MtcTechnicalBackdate::where('_token', '=', $data['token'])->where('status', '=', 'active')->first();
            $start_date_allow = date("Y-m-d", strtotime($get_data_token->start_date));
            $finish_date_allow = date("Y-m-d", strtotime($get_data_token->finish_date));

            foreach (array_slice($values, 1) as $row) {
                $order_no = $row[0];
                $site_code = $row[1];
                $nrp = $row[2];
                $activity_code = str_pad($row[3],4,"0",STR_PAD_LEFT);
                $activity_desc = $row[4];

                if (date("Y-m-d", strtotime($row[5])) == "1970-01-01") {
                    $work_date = $this->globalController->convert_date_from_excel($row[5]);
                } else {
                    $work_date = date("Y-m-d", strtotime($row[5]));
                }

                if(strpos($row[6],":") === false){
                    $time_start = $this->globalController->convert_time_from_excel($row[6]);;
                } else {
                    $time_start = date("H:i:s", strtotime($row[6].':00'));
                }
                
                if(strpos($row[7],":") === false){
                    $time_finish = $this->globalController->convert_time_from_excel($row[7]);;
                } else {
                    $time_finish = date("H:i:s", strtotime($row[7].':00'));
                }

                if ($order_no == '2100000000') {
                } else {
                    if ($order_no != null && $order_no != '') {
                        $create_data_temp = new TempMtcUpload;
                        $create_data_temp->created_by = $userId;
                        $create_data_temp->order_no = $order_no;
                        $create_data_temp->site_code = $site_code;
                        $create_data_temp->nrp = $nrp;
                        $create_data_temp->activity_code = $activity_code;
                        $create_data_temp->activity_desc = $activity_desc;
                        $create_data_temp->work_date = $work_date;
                        $create_data_temp->time_start = $time_start;
                        $create_data_temp->time_finish = $time_finish;
                        $create_data_temp->type = 'MTC Tech';
                        $create_data_temp->used_token = $data['token'];
                        $create_data_temp->save();
                    }
                }
            }

            // Delete the uploaded file
            unlink($filePath);

            $update_data_token = MtcTechnicalBackdate::where('_token', '=', $data['token'])->update(['status' => 'inactive', 'updated_by' => $userId]);

            return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => "Success upload MTC Technical. Please check MTC status in menu History MTC gradually.")]);
            exit();

            /* OLD Script may be will be delete
                // return count($values); exit();
                if (count($values) <= 301) {
                    foreach (array_slice($values, 1) as $row) {
                        // return $row; exit();
                        
                        try {
                            $order_no = $row[0];
                            $site_code = $row[1];
                            $nrp = $row[2];
                            $activity_code = str_pad($row[3],4,"0",STR_PAD_LEFT);
                            $activity_desc = $row[4];
        
                            if (date("Y-m-d", strtotime($row[5])) == "1970-01-01") {
                                $work_date = $this->globalController->convert_date_from_excel($row[5]);
                            } else {
                                $work_date = date("Y-m-d", strtotime($row[5]));
                            }
                            
                            if(strpos($row[6],":") === false){
                                $time_start = $this->globalController->convert_time_from_excel($row[6]);;
                            } else {
                                $time_start = date("H:i:s", strtotime($row[6].':00'));
                            }
                            
                            if(strpos($row[7],":") === false){
                                $time_stop = $this->globalController->convert_time_from_excel($row[7]);;
                            } else {
                                $time_stop = date("H:i:s", strtotime($row[7].':00'));
                            }
                            
                            if ($order_no == '2100000000') {
                                // do nothing
                            } else {
                                // return $time_stop; exit();
                                if (date("Y-m-d", strtotime($work_date)) >= $start_date_allow && date("Y-m-d", strtotime($work_date)) <= $finish_date_allow) {
                                    $check_ord_no = OrderNumber::where('order_number', '=', $order_no)
                                                            ->where('status', '=', 'REL')
                                                            ->get();
                                                            
                                    if (count($check_ord_no) == 0) {
                                        $errorCount++;
                                        $errMsg[] = array(
                                            'order_no' => $order_no,
                                            'site' => $site_code,
                                            'nrp' => $nrp, 
                                            'activity_code' => $activity_code, 
                                            'activity_desc' => $activity_desc, 
                                            'work_date' => $work_date, 
                                            'time_start' => $time_start, 
                                            'time_finish' => $time_stop, 
                                            'system_note' => 'Order Number not syncronized yet'
                                        );
                                    } else {
                                    $check_emp = DB::connection('main')->select("
                                                                    select `ms_employees`.`id` as `emp_id`, `ms_employees`.`full_name`, `trx_organization_assignments`.`id` as `ora_id`, `trx_organization_assignments`.`work_location_id`
                                                                    from `ms_employees` 
                                                                    inner join `trx_organization_assignments` on `ms_employees`.`id` = `employee_id` 
                                                                    inner join `ms_work_locations` on `work_location_id` = `ms_work_locations`.`id` 
                                                                    where `nrp` = '".$nrp."' and `ms_work_locations`.`sname` LIKE '".$site_code."%'
                                                                ");
                                        // return $check_emp; exit();
                                        if (count($check_emp) == 0) {
                                            $errorCount++;
                                            $errMsg[] = array(
                                                'order_no' => $order_no,
                                                'site' => $site_code,
                                                'nrp' => $nrp, 
                                                'activity_code' => $activity_code, 
                                                'activity_desc' => $activity_desc, 
                                                'work_date' => $work_date, 
                                                'time_start' => $time_start, 
                                                'time_finish' => $time_stop, 
                                                'system_note' => 'Employee not yet set in choosen Site'
                                            );
                                        } else {
                                            $check_work_hour = WorkHour::join('trx_work_hour_details', 'ms_work_hours.id', '=', 'work_hour_id')
                                                                    ->where('work_location_id', '=', $check_emp[0]->work_location_id)
                                                                    ->where(function ($query) use ($time_start, $time_stop) {
                                                                            $query->where('time_start', '=', $time_start)
                                                                                ->orWhere('time_stop', '=', $time_stop);
                                                                        })
                                                                    ->get();
            
                                            if (count($check_work_hour) == 0) {
                                                $errorCount++;
                                                $errMsg[] = array(
                                                    'order_no' => $order_no,
                                                    'site' => $site_code,
                                                    'nrp' => $nrp, 
                                                    'activity_code' => $activity_code, 
                                                    'activity_desc' => $activity_desc, 
                                                    'work_date' => $work_date, 
                                                    'time_start' => $time_start, 
                                                    'time_finish' => $time_stop, 
                                                    'system_note' => "Work Hour doesn't set in choosen Site"
                                                );
                                            } else {
                                                $check_mtc_tech_header = MtcTechnical::select('trx_mtc_technicals.*')
                                                                                    ->where('order_number_id', '=', $check_ord_no[0]['id'])
                                                                                    ->get();
                                                $check_header_data = array();
                                                foreach ($check_mtc_tech_header as $key_header) {
                                                    $check_header_data[$key_header->ora_id] = array(
                                                        'mtc_header_id' => $key_header->id
                                                    );
                                                }
            
                                                $mtc_tech_header_id = '';
                                                if(isset($check_header_data[$check_emp[0]->ora_id])){
                                                    $mtc_tech_header_id = $check_header_data[$check_emp[0]->ora_id]['mtc_header_id'];

                                                    $update_mtc_tech = MtcTechnical::find($mtc_tech_header_id);
                                                    $update_mtc_tech->latest_status = 'On Process';
                                                    $update_mtc_tech->updated_by = $userId;
                                                    $update_mtc_tech->save();

                                                } else {
                                                    $new_mtc_tech = new MtcTechnical;
                                                    $new_mtc_tech->created_by = $userId;
                                                    $new_mtc_tech->employee_id = $check_emp[0]->emp_id;
                                                    $new_mtc_tech->ora_id = $check_emp[0]->ora_id;
                                                    $new_mtc_tech->order_number_id = $check_ord_no[0]['id'];
                                                    $new_mtc_tech->latest_status = 'On Process';
                                                    $new_mtc_tech->save();
            
                                                    $mtc_tech_header_id = $new_mtc_tech->id;
                                                }
            
                                                if($mtc_tech_header_id != '') {
            
                                                $get_work_hour = WorkHour::select('trx_work_hour_details.id', 'time_start', 'time_stop')
                                                                            ->join('trx_work_hour_details', 'ms_work_hours.id', '=', 'trx_work_hour_details.work_hour_id')
                                                                            ->where('work_location_id', '=', $check_emp[0]->work_location_id)
                                                                            ->orderBy('time_start', 'asc')
                                                                            ->get()->toArray();
                                
                                                    $selected_work_hour = array();
                                                    $total_minutes = 0;
                                                    $act_date = date('Y-m-d', strtotime($work_date));
                                        
                                                    if ($time_start < $time_stop) {
                                                        foreach ($get_work_hour as $time_range) {
                                                            if ($time_range['time_start'] >= $time_start && $time_range['time_stop'] <= $time_stop) {
                                                                $selected_work_hour[] = array(
                                                                    'work_hour_detail_id' => $time_range['id'],
                                                                    'duration' => $time_range['time_start'].' - '.$time_range['time_stop'],
                                                                    'actual_date' => date('Y-m-d', strtotime($work_date))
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
                                                                    'actual_date' => date('Y-m-d', strtotime($work_date))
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
                                                                    'actual_date' => date('Y-m-d', strtotime($act_date.'+1 day'))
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
                                                    $new_detail_mtc_tech->activity = $activity_code.' - '.$activity_desc;
                                                    $new_detail_mtc_tech->status = 'Submitted';
                                                    $new_detail_mtc_tech->final_confirmation = 'no';
                                                    $new_detail_mtc_tech->confirmation_number = '0';
                                                    $new_detail_mtc_tech->counter = '0';
                                                    $new_detail_mtc_tech->work_date = date('Y-m-d', strtotime($work_date));
                                                    $new_detail_mtc_tech->tagging_process = 'bulk_upload';
                                                    $new_detail_mtc_tech->hours_duration = $total_hours;
                                                    $new_detail_mtc_tech->cancellation_reason = '-';
                                                    $new_detail_mtc_tech->actual_cost = 0;
                                                    $new_detail_mtc_tech->save();
                                        
                                                    $bodyMail = "
                                                            <div " . 'style="margin: 20px"' . ">
                                                            Dengan hormat,
                                                            <br>
                                                            <br>
                                                            <strong>".$check_emp[0]->full_name." </strong> telah diajukan permintaan oleh <strong>".$data_user['findEmp']->full_name." </strong> persetujuan MTC Technical <strong>".$order_no." | ".$activity_desc."</strong> untuk tanggal <strong>".date('d F Y', strtotime($work_date))."</strong>
                                                            </p>
                                                            <br>
                                                            <br> 
                                                            Terima kasih dan Salam Hormat,
                                                            <br>
                                                            </div>
                                                        ";
                                        
                                                    $san = $this->addnewApproval('MTC TECHNICAL', $userId, $data_user['findOra']->id,  $data_user['findEmp']->id, $data_user['findOra']->work_location_id, date('Y-m-d'), $new_detail_mtc_tech->id, 1, $bodyMail);
                                                    
                                                    if (!$san['status']) {
                                                        MtcTechnicalDetail::find($new_detail_mtc_tech->id)->delete();
                                                        $check_data_mtc_det = MtcTechnicalDetail::where('mtc_technical_id', '=', $mtc_tech_header_id)->get();
                                        
                                                        if (count($check_data_mtc_det) == 0 ) {
                                                            MtcTechnical::find($mtc_tech_header_id)->delete();
                                                        }
                                        
                                                        return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => 'Something error in Workflow, Please check Superior, Location, etc!', 'warning_data' => $errMsg)]);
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
            
                                                    $successCount++;
                                                } else {
                                                    return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => 'Failed Created Header', 'warning_data' => $errMsg)]);
                                                }
                                            }
                                            
                                        }
                                        
                                    }
                                    
                                } else {
                                    $errMsg[] = array(
                                        'order_no' => $order_no,
                                        'site' => $site_code,
                                        'nrp' => $nrp, 
                                        'activity_code' => $activity_code, 
                                        'activity_desc' => $activity_desc, 
                                        'work_date' => $work_date, 
                                        'time_start' => $time_start, 
                                        'time_finish' => $time_stop, 
                                        'system_note' => 'Work Date is out of range permit from Head Office'
                                    );
                                    $errorCount++;
                                }
        
                            }
                            
                        } catch (\Exception $err) {
                            $errorCount++;
                            $errMsg = $err->getMessage();
                        }
                    }

                    unlink($filePath);

                    $update_data_token = MtcTechnicalBackdate::find($get_data_token->id);
                    $update_data_token->status = 'inactive';
                    $update_data_token->updated_by = $userId ;
                    $update_data_token->save();

                    $count_process = $successCount+$errorCount;
                    if ($errorCount === 0) {
                        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => $successCount." from " .$count_process. " MTC Technical success uploaded.", 'warning_data' => $errMsg)]);
                    } else {

                        // // Buat worksheet baru
                        // $newSheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Sheet Baru');
                        
                        // // Tambahkan worksheet baru ke dalam spreadsheet
                        // $spreadsheet->addSheet($newSheet);

                        // // Pilih worksheet baru sebagai aktif
                        // $spreadsheet->setActiveSheetIndexByName('Sheet Baru');
                        
                        // // Tambahkan data ke worksheet baru
                        // $newSheet->setCellValue('A1', 'Data baru di Sheet Baru');

                        // // Set header untuk file download
                        // header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                        // header('Content-Disposition: attachment;filename="file_baru.xlsx"');
                        // header('Cache-Control: max-age=0');

                        // // Buat writer untuk output file
                        // $writer = new Xlsx($spreadsheet);

                        // // Simpan ke PHP output untuk langsung didownload
                        // $writer->save('php://output');

                        return response()->json(['status' => 200, 'values' => array('status_process' => 'warning', 'message' => $successCount." from " .$count_process. " MTC Technical success uploaded.", 'warning_data' => $errMsg)]);
                    }
                
                } else {
                    unlink($filePath);
                    return response()->json(['status' => 200, 'values' => array('status_process' => 'error', 'message' => "Please submit data Max 300 data(s) only", 'warning_data' => $errMsg)]);

                }
            */

            
            
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' =>'Failed to process Excel file'.$error->getMessage(), 'warning_data' => $errMsg)]);            
        }
    }

    public function exportDataExcel(Request $request) {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->input('pagination');
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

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
        
        $offset = ($page - 1) * $pageSize;

        $fieldFilter = [
            'id' => 'mtc_tech_det.id',
            'order_number' => 'ord_no.order_number',
            'work_date' => 'mtc_tech_det.work_date',
            'description' => 'ord_no.description',
            'activity' => 'mtc_tech_det.activity',
            'hours_duration' => 'mtc_tech_det.hours_duration',
            'created_at' => 'mtc_tech_det.created_at',
            'employee_id' => 'mtc_tech.employee_id',
            'tagging_process' => 'mtc_tech_det.tagging_process',
            'status' => 'mtc_tech_det.status',
            'cancellation_reason' => 'mtc_tech_det.cancellation_reason',
            'reject_reason' => 'mtc_tech_det.reject_reason',
            'full_name' => 'emp.full_name',
            'nrp' => 'emp.nrp',
            'user_create' => 'usr.sname',
            'site_name' => 'workloc.sname'
        ];

        $whereCondition = '';
        // print_r($filters); exit();
        if (isset($requestData['filters'])) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj, $fieldFilter);
        }

        // return $requestData['filters'];

        if ($data_user['findOra']->work_location_id == 25) {
            $dataQuery = "
                            SELECT 
                                mtc_tech_det.id,
                                ord_no.order_number,
                                mtc_tech_det.work_date,
                                ord_no.description,
                                mtc_tech_det.activity,
                                mtc_tech_det.hours_duration,
                                mtc_tech_det.created_at,
                                mtc_tech.employee_id,
                                mtc_tech_det.tagging_process,
                                mtc_tech_det.status,
                                mtc_tech_det.cancellation_reason,
                                mtc_tech_det.reject_reason,
                                mtc_tech_det.approval_id,
                                emp.full_name,
                                emp.nrp,
                                usr.sname as user_create,
                                workloc.sname as site_name
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            JOIN
                                `main-db`.ms_employees as emp
                                ON
                                    mtc_tech.employee_id =  emp.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id";
            if ($whereCondition) {
                $dataQuery .= " WHERE $whereCondition";
            }
        } else {
            $dataQuery = "
                            SELECT 
                                mtc_tech_det.id,
                                ord_no.order_number,
                                mtc_tech_det.work_date,
                                ord_no.description,
                                mtc_tech_det.activity,
                                mtc_tech_det.hours_duration,
                                mtc_tech_det.created_at,
                                mtc_tech.employee_id,
                                mtc_tech_det.tagging_process,
                                mtc_tech_det.status,
                                mtc_tech_det.cancellation_reason,
                                mtc_tech_det.reject_reason,
                                mtc_tech_det.approval_id,
                                emp.full_name,
                                emp.nrp,
                                usr.sname as user_create,
                                workloc.sname as site_name
                            FROM
                                `mtc-db`.trx_mtc_technical_details as mtc_tech_det
                            JOIN
                                `mtc-db`.trx_mtc_technicals as mtc_tech
                                ON
                                    mtc_tech_det.mtc_technical_id = mtc_tech.id
                            JOIN
                                `mtc-db`.trx_order_numbers as ord_no
                                ON
                                    mtc_tech.order_number_id =  ord_no.id
                            JOIN
                                `main-db`.ms_employees as emp
                                ON
                                    mtc_tech.employee_id =  emp.id
                            LEFT JOIN
                                `main-db`.ms_users as usr
                                ON
                                    mtc_tech_det.created_by = usr.id
                            LEFT JOIN
                                `main-db`.ms_work_locations as workloc
                                ON
                                    ord_no.work_location_id = workloc.id
                            WHERE
                                ord_no.work_location_id = ".$data_user['findOra']->work_location_id;

            if ($whereCondition) {
                $dataQuery .= " AND $whereCondition";
            }
        }
        
        // Build the custom SQL query for count
        
        
        
    
        // $dataQuery .= " ORDER BY $sortCol $sortVal LIMIT $pageSize OFFSET $offset;";
        $dataQuery .= " ORDER BY $sortCol $sortVal;";
        // return $dataQuery;
    
        $data_query = DB::connection('mtc')->select($dataQuery);
        $data = array();

        foreach ($data_query as $key) {
            $get_time_start = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_start`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id .'
                                                            ORDER BY `actual_date`, `time_start` asc
                                                            limit 1'
                                                        );

            $get_time_stop = DB::connection('mtc')->select('SELECT `trx_work_hour_details`.`time_stop`, `trx_mtc_technical_work_hours`.`actual_date`
                                                            FROM `mtc-db`.`trx_mtc_technical_work_hours`
                                                            JOIN `main-db`.`trx_work_hour_details` on `trx_mtc_technical_work_hours`.`work_hour_detail_id` = `trx_work_hour_details`.`id`
                                                            WHERE `mtc_technical_detail_id` = '. $key->id .'
                                                            ORDER BY `actual_date`, `time_start` desc
                                                            limit 1'
                                                        );

            $data_approver = Approval::select('full_name')
                                     ->join('ms_employees', 'employee_id', '=', 'ms_employees.id')
                                     ->where('trx_approvals.id', '=', $key->approval_id)
                                     ->first();
            $data[] = array(
                "id" => $key->id,
                "order_number" => $key->order_number,
                "work_date" => $key->work_date,
                "description" => $key->description,
                "activity" => $key->activity,
                "hours_duration" => $key->hours_duration,
                "time_start" => $get_time_start[0]->time_start,
                "time_stop" => $get_time_stop[0]->time_stop,
                "created_at" => $key->created_at,
                "employee_id" => $key->employee_id,
                "full_name" => $key->full_name,
                "approval_id" => $key->approval_id,
                "nrp" => $key->nrp,
                "tagging_process" => $key->tagging_process,
                "status" => $key->status,
                "user_create" => $key->user_create,
                "site_name" => $key->site_name,
                "approver" => $data_approver->full_name
            );
        }

        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();

        // Add data to the worksheet
        $worksheet->fromArray([
            [
                "id",
                "order_number",
                "work_date",
                "description",
                "activity",
                "hours_duration",
                "time_start",
                "time_stop",
                "created_at",
                "employee_id",
                "full_name",
                "approval_id",
                "nrp",
                "tagging_process",
                "status",
                "user_create",
                "site_name",
                "approver"],
            ...$data,
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:R1')->applyFromArray($headerStyle);

        $writer = new Xlsx($workbook);  

        // Set headers to force download the Excel file
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename=Employee Worktime Template.xlsx');
        header('Cache-Control: max-age=0');

        $writer->save('php://output');
        exit;
        
        return $data; 
    }

    public function tempDataUpload(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $data = $request->all();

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
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'], 'warning_data' => $errMsg)]);
        }
        /*------------------------------------------------------------------*/

        $get_area = WorkLocation::where('id', '=', $data_user['findOra']->work_location_id)
                                ->first();
        $explode_work_loc = explode(' - ', $get_area->sname);

        $get_data_error = TempMtcUpload::select('used_token', 'created_at', 'created_by', 'error_status')->distinct()->where('site_code', '=', $explode_work_loc[0])->get();
        // $array_data = $get_data_error->toArray();
        // return $array_data;
        $return_value = array();
        foreach ($get_data_error as $data) {
            $data_count_error = TempMtcUpload::where('used_token', '=', $data->used_token)->where('error_status', '<>', null)->get();
            $data_count_process = TempMtcUpload::where('used_token', '=', $data->used_token)->where('error_status', '=', null)->get();
            $count_error = count($data_count_error);
            $count_process = count($data_count_process);
            // $count_null = count(array_filter($array_data, function ($item) {
            //     return is_null($item['error_status']);
            // }));

            if (isset($return_value[$data->used_token]) === false) {
                $uploader = User::find($data->created_by);
                $return_value[$data->used_token] = array(
                    'used_token' => $data->used_token,
                    'created_at' => date('Y-m-d', strtotime($data->created_at)),
                    'created_by' => $uploader->sname,
                    'count_error' => $count_error,
                    'count_process' => $count_process
                );
            }
        }

        $return_value = array_values($return_value);
        if (count($return_value) == 0) {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'No data found!', 'data' => $return_value)]);
        } else {
            return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Data found!', 'data' => $return_value)]);
        }
        
    }

    public function tempDataErrorUpload(Request $request) {
        $data = $request->all();

        $data_error_upload = TempMtcUpload::where('used_token', '=', $data['used_token'])->where('error_status', '<>', null)->get();
        $return_value = array();
        foreach ($data_error_upload as $data_error) {
            $submitter = User::find($data_error->created_by);
            $return_value[] = array(
                "id" => $data_error->id,
                "created_by" => $submitter->sname,
                "created_at" => $data_error->created_at,
                "order_no" => $data_error->order_no,
                "site_code" => $data_error->site_code,
                "nrp" => $data_error->nrp,
                "activity_code" => $data_error->activity_code,
                "activity_desc" => $data_error->activity_desc,
                "work_date" => $data_error->work_date,
                "time_start" => $data_error->time_start,
                "time_finish" => $data_error->time_finish,
                "used_token" => $data_error->used_token,
                "error_status" => $data_error->error_status
            );
        }

        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Data found!', 'data' => $return_value)]);
    }

    public function tempDataErrorApproval(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $data = $request->all();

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
            return response()->json(['status' => 500, 'values' => array('status_process' => 'error', 'message' => $data_user['values'], 'warning_data' => $errMsg)]);
        }
        /*------------------------------------------------------------------*/

        if ($data['type'] == 'posting') {
            $type = 'MTC Tech';
        } else {
            $type = 'MTC Tech Cancel';
        }
        

        $data_error_upload = TempApproval::where('type', '=', $type)->where('error_status', '<>', null)->get();
        // return $data_error_upload;
        $return_value = array();
        foreach ($data_error_upload as $data_error) {
            $data_summary = MtcTechnicalDetail::select('activity', 'trx_mtc_technicals.employee_id', 'order_number', 'work_date', 'work_location_id')
                            ->join('trx_mtc_technicals', 'trx_mtc_technical_details.mtc_technical_id', '=', 'trx_mtc_technicals.id')
                            ->join('trx_order_numbers', 'trx_mtc_technicals.order_number_id', '=', 'trx_order_numbers.id')
                            ->where('trx_mtc_technical_details.approval_id', '=', $data_error->approval_id);
            
            if ($data_user['findOra']->work_location_id == 25) {
                # code...
                $data_summary = $data_summary->first();
            } else {
                # code...
                $data_summary = $data_summary->where('trx_order_numbers.work_location_id', '=', $data_user['findOra']->work_location_id)->first();
            }
            
            if ($data_summary) {
                $submitter = Employee::find($data_summary->employee_id);
                $approver = Employee::join('trx_approvals', 'ms_employees.id', '=', 'trx_approvals.employee_id')
                                     ->where('trx_approvals.id', '=', $data_error->approval_id)
                                     ->first();
                $location = WorkLocation::find($data_summary->work_location_id);
    
                $return_value[] = array(
                    "approval_id" => $data_error->id,
                    "approval_date" => $data_error->created_at,
                    "approver" => $approver->full_name,
                    "nrp" => $submitter->nrp,
                    "employee_name" => $submitter->full_name,
                    "order_no" => $data_summary->order_number,
                    "work_date" => $data_summary->work_date,
                    "site" => $location->sname,
                    "nrp" => $submitter->nrp,
                    "error_status" => $data_error->error_status
                );
            }
        }

        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Data found!', 'data' => $return_value)]);
    }

    public function tempDataReprocess(Request $request) {
        $data = $request->all();

        $id_list = explode(',',$data['id']);

        $update_data = TempApproval::whereIn('id', $id_list)->update(['error_status' => null]);
        
        return response()->json(['status' => 200, 'values' => array('status_process' => 'success', 'message' => 'Successfully re-running the approval. Your request is in the queue. Please wait.')]);
    }
/* -------- */
}
