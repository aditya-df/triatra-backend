<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use App\Models\SystemConfig;
use App\Models\CommandLog;
use App\Http\Models\OrderNumber;
use App\Http\Models\WorkLocation;
use App\Http\Controllers\GlobalController;

use App\Http\Models\Approval;
use App\Http\Models\TempApproval;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Models\MtcTechnicalWorkHour;
use App\Http\Models\MtcTechnicalBackdate;
use App\Http\Models\WorkHour;
use App\Http\Models\WorkHourDetail;
use App\Http\Controllers\TransactionApprovalTrait;

use Illuminate\Support\Facades\DB;

 
class MtcTechApproval extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Mtc:mtc-tech-approval';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Approval MTC Tech from Temp to Table';
    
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
        
        $data_approval = TempApproval::where('type', '=', 'MTC Tech')
                                     ->where('error_status', '=', null)
                                     ->limit(50)
                                     ->orderBy('id', 'asc')
                                     ->get()->toArray();
        
        $data_to_save = array();
        for ($i=0; $i < count($data_approval); $i++) { 
            if ($data_approval[$i]['note'] == 'final_confirmation:yes') {
               $data_to_save[] = array(
                    'created_by' => $data_approval[$i]['created_by'],
                    'approval_id' => $data_approval[$i]['approval_id'],
                    'final_confirmation' => 'yes'
                );
            } else {
                $data_to_save[] = array(
                    'created_by' => $data_approval[$i]['created_by'],
                    'approval_id' => $data_approval[$i]['approval_id'],
                    'final_confirmation' => 'no'
                );
            }
        }

        if (count($data_to_save) > 0) {
            $data_nrp_sap = SystemConfig::where('id', '=', 52)->first();

            $exp_data_nrp_sap = explode('|', $data_nrp_sap->value);

            $array_nrp_sap = array();
            for ($k = 0; $k < count($exp_data_nrp_sap); $k++) {
                $exp_nrp_sap = explode(':', $exp_data_nrp_sap[$k]);
                $array_nrp_sap[$exp_nrp_sap[0]] = $exp_nrp_sap[1];
            }

            $apv_id_to_summary = '';

            for ($k = 0; $k < count($data_to_save); $k++) {
                $userId = $data_to_save[$k]['created_by'];
                $query = "SELECT ord_no.order_number, mtc_det.activity, mtc_det.confirmation_number, apv.created_at, mtc_det.hours_duration, mtc_det.mtc_technical_id, mtc_work_hour.actual_date, emp.nrp, ord_no.work_location_id
                        FROM `main-db`.trx_approvals as apv
                        JOIN `mtc-db`.trx_mtc_technical_details as mtc_det ON apv.trx_id = mtc_det.id
                        JOIN `mtc-db`.trx_mtc_technicals as mtc_tech ON mtc_det.mtc_technical_id = mtc_tech.id
                        JOIN `mtc-db`.trx_order_numbers as ord_no ON mtc_tech.order_number_id = ord_no.id
                        JOIN `mtc-db`.trx_mtc_technical_work_hours as mtc_work_hour ON mtc_det.id = mtc_work_hour.mtc_technical_detail_id
                        JOIN `main-db`.ms_employees as emp ON mtc_tech.employee_id = emp.id
                        WHERE apv.id = " . $data_to_save[$k]['approval_id'] . "
                        LIMIT 1";

                        
                        
                $query_approvals = DB::connection('main')->select($query);

                $result = $query_approvals[0];
                $exp_activity = explode(' - ', $result->activity);

                if ($result->confirmation_number == 0) {
                    $work_order = str_pad($result->order_number, 12, "0", STR_PAD_LEFT);
                    $operation_no = $exp_activity[0];
                    $created_at = date("Ymd", strtotime($result->actual_date));

                    if (isset($array_nrp_sap[$result->work_location_id])) {
                        $personnel_number = $array_nrp_sap[$result->work_location_id];
                    } else {
                        $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Somethings error in NRP for SAP']);
                        $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                    }

                    $operation = $exp_activity[1];
                    $hours_duration = $result->hours_duration;
                    $final_confirmation = "";
                    if ($data_to_save[$k]['final_confirmation'] == "yes") {
                        $final_confirmation = "X";
                    }

                    try {
                        
                        $message = $this->approvalToSAP($result->nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation);

                        $count_process = 0;
                        // return $message;
                        while ($message['status'] == 'already' && $count_process <= 10) {
                            $message = $this->approvalToSAP($result->nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation);
                            $count_process++;
                        }
                        
                        if ($message['status'] == 'failed' || $message['status'] == 'already') {
                            $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => $message['message']]);
                        } else {
                            $get_data_final_conf = MtcTechnicalDetail::where('activity', '=', $result->activity)
                                ->where('mtc_technical_id', '=', $result->mtc_technical_id)
                                ->where('final_confirmation', '=', 'yes')
                                ->get();

                            $confirmation_number = $message['message']['confirm'];
                            $counter = $message['message']['counter'];

                            if (count($get_data_final_conf) == 0) {
                                

                                $update_approval = Approval::find($data_to_save[$k]['approval_id']);
                                $update_approval->processed = 'approved';
                                $update_approval->updated_by = $userId;
                                if ($update_approval->save()) {
                                    $update_mtc_det = MtcTechnicalDetail::find($update_approval->trx_id);
                                    $update_mtc_det->status = 'Approved';
                                    $update_mtc_det->final_confirmation = $data_to_save[$k]['final_confirmation'];
                                    $update_mtc_det->confirmation_number = $confirmation_number;
                                    $update_mtc_det->counter = $counter;
                                    $update_mtc_det->updated_by = $userId;
                                    if ($update_mtc_det->save()) {
                                        if ($apv_id_to_summary == '') {
                                            $apv_id_to_summary .= $update_mtc_det->approval_id;
                                        } else {
                                            $apv_id_to_summary .= ',' . $update_mtc_det->approval_id;
                                        }

                                        $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->delete();
                                        if (substr($result->nrp, 0, 4) != 'PWST') {
                                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'posted']);
                                        } else {
                                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'approved']);
                                        }
                                        echo 'success '.$data_to_save[$k]['approval_id'].' | ';
                                    } else {
                                        $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error to Save MTC']);
                                        $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                                    }
                                } else {
                                    $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error to Save Approval']);
                                    $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                                }
                            } else {
                                $data_for_error[] = $result->activity;
                            }

                        }

                    } catch (\Throwable $th) {
                        $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error process data : '.$th]);
                        $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                        exit();

                    }
                }
            }
        }

        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'Mtc:mtc-tech-approval';
        $command_log->save();
    }

    function approvalToSAP($nrp, $hours_duration, $work_order, $operation_no, $created_at, $personnel_number, $operation, $final_confirmation) {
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
        $c = new SapConnection($config, $options);
        $f = $c->getFunction('BAPI_ALM_CONF_CREATE');

        if (substr($nrp, 0, 1) === "1") {
            $hours_duration_labor = $hours_duration;
            $hours_duration_subcont = 0;
        } else {
            $hours_duration_labor = 0;
            $hours_duration_subcont = $hours_duration;
        }

        $time_ticket = array(
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1001", // labor
                "ACT_WORK" => round($hours_duration_labor, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1002", // subcont
                "ACT_WORK" => round($hours_duration_subcont, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1003", // DEPRE & AMORT
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1004", // INDIRECT CONSUMABLE
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ],
            [
                "ORDERID" => $work_order,
                "OPERATION" => $operation_no,
                "POSTG_DATE" => date("Ymd"),
                "EXEC_START_DATE" => $created_at,
                "EXEC_FIN_DATE" => $created_at,
                "PERS_NO" => $personnel_number,
                "UN_WORK" => 'H',
                "CONF_TEXT" => $operation,
                "ACT_TYPE" => "1005", // OVERHEAD
                "ACT_WORK" => round($hours_duration, 2),
                "FIN_CONF" => $final_confirmation
            ]
        );

        $result_query = $f->invoke([
            'TESTRUN' => '',
            'POST_WRONG_ENTRIES' => '0',
            'TIMETICKETS' => $time_ticket
        ]);

        $message = $result_query['DETAIL_RETURN'][0]['MESSAGE'];
        // return $message;
        if (strpos($message, 'already') !== false) {
            return array('status' => "already", 'message' => $message);
        } else {
            if (strpos($message, 'saved') !== false) {
                $counter = '';
                $confirmation_number = '';
                
                if (substr($nrp, 0, 4) != 'PWST') {
                    $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                    $f_commit->invoke();

                    $confirmation_number = $result_query['DETAIL_RETURN'][0]['CONF_NO'];
                    for ($l = 0; $l < count($result_query['DETAIL_RETURN']); $l++) {
                        if (intval($result_query['DETAIL_RETURN'][$l]['CONF_NO'] != 0)) {
                            if ($counter == '') {
                                $counter .= $result_query['DETAIL_RETURN'][$l]['CONF_CNT'];
                            } else {
                                $counter .= ',' . $result_query['DETAIL_RETURN'][$l]['CONF_CNT'];
                            }
                        }
                    }
                }

                return array('status' => "success", 'message' => array('counter' => $counter, 'confirm' => $confirmation_number));
            } else {
                return array('status' => "failed", 'message' => $message);
            }
        }
        
    }
}