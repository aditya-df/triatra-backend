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

 
class MtcTechCancel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Mtc:mtc-tech-cancel';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cancel MTC Tech from Temp to Table';
    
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
        $successCount = 0;
        $errorCount = 0;
        $data_approval = TempApproval::where('type', '=', 'MTC Tech Cancel')
                                     ->where('error_status', '=', null)
                                     ->limit(50)
                                     ->get()->toArray();
        
        $data_to_save = array();
        $data_created_by = array();
        for ($i=0; $i < count($data_approval); $i++) { 
            $data_to_save[] = $data_approval[$i]['approval_id'];
            $data_created_by[$data_approval[$i]['approval_id']] = $data_approval[$i]['created_by'];
        }

        if (count($data_to_save) > 0) {
            for ($k = 0; $k < count($data_to_save); $k++) {
                try {
                    $get_mtc_detail_id = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k])->first();
                    $data_counter = explode(',', $get_mtc_detail_id->counter);
                    $status_process = 'success';
                    $userId = $data_created_by[$data_to_save[$k]];


                    for ($i = 0; $i < count($data_counter); $i++) {
                        if (intval($data_counter[$i]) != 0) {
                            $config = [
                                'ashost' => env('SAP_AHOST'),
                                'sysnr' => env('SAP_SYSNR'),
                                'client' => env('SAP_CLIENT'),
                                'user' => env('SAP_USER'),
                                'passwd' => env('SAP_PASSWORD'),
                                'trace' => SapConnection::TRACE_LEVEL_OFF,
                            ];

                            try {
                                $temp_status = 'on_process';
                                $count_process = 0;

                                while ($temp_status == 'on_process' && $count_process != 5) {
                                    $options = [
                                        'use_function_desc_cache' => false,
                                    ];
                                    $c = new SapConnection($config, $options);
                                    $f = $c->getFunction('BAPI_ALM_CONF_CANCEL');

                                    $result_query = $f->invoke([
                                        'CONFIRMATION' => $get_mtc_detail_id->confirmation_number,
                                        'CONFIRMATIONCOUNTER' => $data_counter[$i],
                                        'POSTGDATE' => date('Ymd'),
                                        'CONFTEXT' => $get_mtc_detail_id->cancellation_reason
                                    ]);


                                    if (trim($result_query['RETURN']['NUMBER']) != 000) {
                                        $c->close();
                                        // return response()->json(['status' => 500, 'values' => array('message' => $result_query['RETURN']['NUMBER'].' | '.$result_query['RETURN']['MESSAGE'])]);
                                    } else {
                                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                                        $f_commit->invoke();

                                        $c->close();

                                        $temp_status = 'success';

                                    }

                                    $count_process++;
                                }

                                if ($temp_status == 'on_process') {
                                    $status_process = 'error';
                                    $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error Process SAP : ' . $result_query['RETURN']]);
                                    $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                                    $errorCount++;
                            
                                }
                            } catch (\Exception $error) {
                                $status_process = 'error';
                                $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error Process Saving : ' . $error]);
                                $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);
                                $errorCount++;
                            }
                        }
                    }

                    // print_r($get_mtc_detail_id->counter); exit();

                    if ($status_process == 'success') {
                        $update_mtc_det = MtcTechnicalDetail::find($get_mtc_detail_id->id);
                        $update_mtc_det->status = 'Canceled';
                        $update_mtc_det->updated_by = $userId;
                        
                        if ($get_mtc_detail_id->counter != 0) {
                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'substracted']);
                        } else {
                            $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'canceled']);
                        }

                        $update_mtc_det->save();

                        $updated_apv = Approval::find($get_mtc_detail_id->approval_id);
                        $updated_apv->processed = 'approved';
                        $updated_apv->updated_by = $userId;
                        $updated_apv->save();
                        $successCount++;
                        
                        $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k])->delete();
                        
                    }
                    
                } catch (\Exception $error) {
                    $errorCount++;
                    $update_data_temp = TempApproval::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['error_status' => 'Error Process Saving : ' . $error]);
                    $update_approval = MtcTechnicalDetail::where('approval_id', '=', $data_to_save[$k]['approval_id'])->update(['status_reason' => 'failed']);

                }
            }
        }

        echo 'success : '.$successCount.' | error : '.$errorCount;


        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'Mtc:mtc-tech-cancel';
        $command_log->save();
    }
}