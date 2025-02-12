<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use App\Models\SystemConfig;
use App\Models\CommandLog;
use App\Http\Controllers\GlobalController;
use Carbon\Carbon;
use App\Http\Models\TempMtcUpload;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Models\MtcTechnicalWorkHour;
use App\Http\Models\MtcTechnicalBackdate;
use App\Http\Models\WorkHour;
use App\Http\Models\WorkHourDetail;
use App\Http\Models\WorkLocation;
use App\Http\Models\OrderNumber;
use App\Http\Controllers\TransactionApprovalTrait;

use Illuminate\Support\Facades\DB;

class MtcTechUpload extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Mtc:mtc-tech-upload';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Upload MTC Tech from Temp to Table';

    protected $globalController;
    use TransactionApprovalTrait;

    public function __construct(GlobalController $globalController)
    {
        parent::__construct();

        // Your constructor logic here
        $this->globalController = $globalController;
    }
 
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $errorCount = 0;
        $successCount = 0;
        $data_upload_mtc = TempMtcUpload::where('type', '=', 'MTC Tech')
                                        ->where('error_status', '=', null)
                                        ->limit(50)
                                        ->orderBy('id', 'asc')
                                        ->get()->toArray();
        
        for ($m=0; $m < count($data_upload_mtc); $m++) { 
            // return $row; exit();
            $get_data_token = MtcTechnicalBackdate::where('_token', '=', $data_upload_mtc[$m]['used_token'])->first();
            $start_date_allow = date("Y-m-d", strtotime($get_data_token->start_date));
            $finish_date_allow = date("Y-m-d", strtotime($get_data_token->finish_date));

            try {
                $userId = $data_upload_mtc[$m]['created_by'];
                $order_no = $data_upload_mtc[$m]['order_no'];
                $site_code = $data_upload_mtc[$m]['site_code'];
                $nrp = $data_upload_mtc[$m]['nrp'];
                $activity_code = $data_upload_mtc[$m]['activity_code'];
                $activity_desc = $data_upload_mtc[$m]['activity_desc'];
                $work_date = $data_upload_mtc[$m]['work_date'];
                $time_start = $data_upload_mtc[$m]['time_start'];
                $time_stop = $data_upload_mtc[$m]['time_finish'];

                $data_user = $this->globalController->get_info_user($userId);
                
                if ($order_no == '2100000000') {
                    // do nothing
                } else {
                    // return $time_stop; exit();
                    if (date("Y-m-d", strtotime($work_date)) >= $start_date_allow && date("Y-m-d", strtotime($work_date)) <= $finish_date_allow) {
                        $get_location_id = WorkLocation::where('sname', 'LIKE', "'".$site_code."%'")->first();

                        $check_ord_no = OrderNumber::where('order_number', '=', $order_no)
                                                   ->where('status', '=', 'REL')
                                                   ->where('work_location_id', '=', $get_location_id->id)
                                                   ->get();
                                                   
                        if (count($check_ord_no) == 0) {
                            $errorCount++;
                            $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => 'Order Number not syncronized yet']);
                        } else {
                           $check_emp = DB::connection('main')->select("
                                                        select `ms_employees`.`id` as `emp_id`, `ms_employees`.`full_name`, `trx_organization_assignments`.`id` as `ora_id`, `trx_organization_assignments`.`work_location_id`
                                                        from `ms_employees` 
                                                        inner join `trx_organization_assignments` on `ms_employees`.`id` = `employee_id` 
                                                        inner join `ms_work_locations` on `work_location_id` = `ms_work_locations`.`id` 
                                                        where `nrp` = '".$nrp."' and `ms_work_locations`.`sname` LIKE '".$site_code."%'
                                                    ");
                            
                            if (count($check_emp) == 0) {
                                $errorCount++;
                                $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => 'Employee not yet set in choosen Site']);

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
                                    $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => 'Work Hour doesnt set in choosen Site']);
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
                                        $existingData->status_reason = 'Submitted';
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
                                        $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->delete();
                                        
                                    } else {
                                        $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => 'Failed Created Header']);
                                    }
                                }
                                
                            }
                            
                        }
                        
                    } else {
                        $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => 'Work Date is out of range permit from Head Office']);

                        $errorCount++;
                    }

                }
                
            } catch (\Exception $err) {
                $errorCount++;
                $update_data_temp = TempMtcUpload::where('id', '=', $data_upload_mtc[$m]['id'])->update(['error_status' => $err->getMessage()]);
            }
        }

        echo 'success : '.$successCount.' | error : '.$errorCount;


        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'Mtc:mtc-tech-upload';
        $command_log->save();
        
    }
}