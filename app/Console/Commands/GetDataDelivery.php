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
use Illuminate\Support\Facades\DB;
use App\Models\SystemConfig;
use App\Http\Models\DeliveryGood;
use App\Http\Models\WorkLocation;
use App\Http\Models\UTSite;
use App\Http\Controllers\GlobalController;
 
class GetDataDelivery extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'CP:get-data-delivery';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get Data Delivery for Customer Portal';

    protected $globalController;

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
        // $status_token = 'on_process';
        // $limit_loop = 0;
        // while ($status_token == 'on_process' && $limit_loop < 10) {
        //     $get_token_crm = $this->globalController->get_token_crm();
        //     if (trim($get_token_crm != 'failed get token') {
        //         $status_token = 'finish';
        //         // break;
        //     }
        //     $limit_loop++;
        // }
        

        // if (trim($status_token == 'finish') {
        //     $token = $get_token_crm;

            // echo $token;
            // exit();

            // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
            // include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development
            include_once 'IT_SUPPORT_QA.php'; //untuk development
            $config = [
                    'ashost' => AHOST,
                    'sysnr'  => SYSNR,
                    'client' => CLIENT,
                    'user'   => USER,
                    'passwd' => PASSWORD,
                    'trace'  => SapConnection::TRACE_LEVEL_OFF,
                ];
            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);
                
                $error_log = "error_05";
                $f = $c->getFunction('ZTSPFM_SD001');
                
                $query = $f->invoke([
                    'FI_FROMDATE' => '20230101',
                    'FI_TODATE' => '20240101'
                ]);

                $c->close();

                // print_r($query['FT_DELCOMP']);
                // $data['message'] = 'Successfully processed!';

                for ($i=0; $i < count($query['FT_DELCOMP']); $i++) { 
                    $value = $query['FT_DELCOMP'][$i];
                    $new_data = new DeliveryGood;
                    if (trim($value['SERIAL_NUMBERS']) != null && trim($value['SERIAL_NUMBERS'] != '')) {
                        $new_data->serial_numbers = trim($value['SERIAL_NUMBERS']);
                    } else {
                        $new_data->serial_numbers = '-';
                    }

                    if (trim($value['MATERIAL_NUMBER']) != null && trim($value['MATERIAL_NUMBER'] != '')) {
                        $new_data->material_number = trim($value['MATERIAL_NUMBER']);
                    } else {
                        $new_data->material_number = '-';
                    }

                    if (trim($value['MATERIAL_DESC']) != null && trim($value['MATERIAL_DESC'] != '')) {
                        $new_data->material_desc = trim($value['MATERIAL_DESC']);
                    } else {
                        $new_data->material_desc = '-';
                    }
                    
                    if (trim($value['BATCH']) != null && trim($value['BATCH'] != '')) {
                        $new_data->batch = trim($value['BATCH']);
                    } else {
                        $new_data->batch = '-';
                    }
                    
                    

                    // $new_data->transaction_type = trim($value['LOCATION_ID']);
                    $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($value['LOCATION_ID']).'%')->first();
                    $new_data->work_location_id = $get_work_location->id;


                    if (trim($value['TRANSACTION_TYPE']) != null && trim($value['TRANSACTION_TYPE'] != '')) {
                        $new_data->transaction_type = trim($value['TRANSACTION_TYPE']);
                    } else {
                        $new_data->transaction_type = '-';
                    }

                    if ($value['RFU_DATE'] != '00000000') {
                        $new_data->rfu_date = date('Y-m-d', strtotime($value['RFU_DATE']));
                    } else {
                        $new_data->rfu_date = '2099-01-01';
                    }

                    if (trim($value['SO_NO']) != null && trim($value['SO_NO'] != '')) {
                        $new_data->sales_order = trim($value['SO_NO']);
                    } else {
                        $new_data->sales_order = '-';
                    }

                    if (trim($value['PO_CUSTOMER']) != null && trim($value['PO_CUSTOMER'] != '')) {
                        $new_data->po_customer = trim($value['PO_CUSTOMER']);
                    } else {
                        $new_data->po_customer = '-';
                    }

                    if ($value['PO_CUSTOMER_DATE'] != '00000000') {
                        $new_data->po_customer_date = date('Y-m-d', strtotime($value['PO_CUSTOMER_DATE']));
                    } else {
                        $new_data->po_customer_date = '2099-01-01';
                    }

                    if (trim($value['DELIVERY_ORDER']) != null && trim($value['DELIVERY_ORDER'] != '')) {
                        $new_data->delivery_order = trim($value['DELIVERY_ORDER']);
                    } else {
                        $new_data->delivery_order = '-';
                    }

                    if ($value['GI_DATE'] != '00000000') {
                        $new_data->gi_date = date('Y-m-d', strtotime($value['GI_DATE']));
                    } else {
                        $new_data->gi_date = '2099-01-01';
                    }

                    if (trim($value['SHIPMENT_NO']) != null && trim($value['SHIPMENT_NO'] != '')) {
                        $new_data->shipment_no = trim($value['SHIPMENT_NO']);
                    } else {
                        $new_data->shipment_no = '-';
                    }

                    if (trim($value['SOLD_TO_PARTY']) != null && trim($value['SOLD_TO_PARTY'] != '')) {
                        $new_data->sold_to_party = trim($value['SOLD_TO_PARTY']);
                    } else {
                        $new_data->sold_to_party = '-';
                    }
                    
                    if (trim($value['SHIP_TO_PARTY']) != null && trim($value['SHIP_TO_PARTY'] != '')) {
                        $new_data->ship_to_party = trim($value['SHIP_TO_PARTY']);
                        $get_ut_site = UTSite::select('id')->where('site_name', '=', trim($value['SHIP_TO_PARTY']))->first();
                        if ($get_ut_site) {
                            $new_data->ut_site_id = $get_ut_site->id;
                        } else {
                            $new_data->ut_site_id = 1;
                        }
                    } else {
                        $new_data->ship_to_party = '-';
                        $new_data->ut_site_id = 1;
                    }

                    if (trim($value['END_CUSTOMER']) != null && trim($value['END_CUSTOMER'] != '')) {
                        $new_data->end_customer = trim($value['END_CUSTOMER']);
                    } else {
                        $new_data->end_customer = '-';
                    }
                    
                    $new_data->latest_stage = 'delivered';
                    $new_data->lifetime = 0;
                    $new_data->created_by = 54;
                    $new_data->created_at = date('Y-m-d H:i:s');
                    $new_data->updated_at = date('Y-m-d H:i:s');
                    
                    $new_data->save();
                }

                echo $i;
            } catch(SapException $ex) {
                
            }
        // }
    }
}