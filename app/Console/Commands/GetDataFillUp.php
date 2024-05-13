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
use App\Models\CommandLog;
use App\Http\Models\DeliveryGood;
use App\Http\Models\WorkLocation;
use App\Http\Models\UTSite;
use App\Http\Models\ETR;
use App\Http\Controllers\GlobalController;
 
class GetDataFillUp extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'CP:get-data-fill-up';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get Data Fill Up for Customer Portal';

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
        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'CP:get-data-fill-up';
        $command_log->save();
        
        $config = [
                'ashost' => env('SAP_AHOST'),
                'sysnr'  => env('SAP_SYSNR'),
                'client' => env('SAP_CLIENT'),
                'user'   => env('SAP_USER'),
                'passwd' => env('SAP_PASSWORD'),
                'trace'  => SapConnection::TRACE_LEVEL_OFF,
            ];
        try {
            $options = [
                'use_function_desc_cache' => false,
            ];
            $c = new SapConnection($config, $options);
            
            $f = $c->getFunction('ZTSPFM_SD001');
            
            $get_sro_number = ETR::select('id', 'sro_warranty')
                                    ->whereIn('latest_status', array('resolution', 'validated'))
                                    ->where('sro_warranty', '<>', null)
                                    ->where('backup_product_id', '=', null)
                                    ->get();
            $result_status = '';
            $sro_number_array = array();
            foreach ($get_sro_number as $sro_numbers) {
                $sro_number = str_pad($sro_numbers->sro_warranty,12,"0",STR_PAD_LEFT);
                $sro_number_array[] = array(
                    "ETR_ID" => strval($sro_numbers->id),
                    "NUMBER" => $sro_number
                );
    
                            
            }

            $result_status = $f->invoke([
                'SRO_NUMBER' => $sro_number_array
            ]);
            
            // $data['message'] = 'Successfully processed!';
            $c->close();
            $updated_data = 0;
            $created_data = 0;
            $skipted_data = 0;
            // print_r($result_status['SRO_DATA']);exit();
            if ($result_status != '') {
                for ($i=0; $i < count($result_status['SRO_DATA']); $i++) { 
                    $value = $result_status['SRO_DATA'][$i];
    
                    $get_delivery_good = ETR::select(
                                                'trx_etr_forms.id',
                                                'trx_etr_forms.po_backup',
                                                'trx_etr_forms.po_backup_date',
                                                'trx_delivered_goods.transaction_type',
                                                'trx_delivered_goods.business_type',
                                                'trx_delivered_goods.po_customer',
                                                'trx_delivered_goods.po_customer_date',
                                                'trx_delivered_goods.sales_order',
                                                'trx_delivered_goods.delivery_order',
                                                'trx_delivered_goods.shipment_no',
                                                'trx_delivered_goods.sold_to_party',
                                                'trx_delivered_goods.ship_to_party',
                                                'trx_delivered_goods.ut_site_id',
                                                'trx_delivered_goods.end_customer'
                                            )
                                            ->join('trx_installations', 'trx_etr_forms.installation_id', '=', 'trx_installations.id')
                                            ->join('trx_delivered_goods','trx_installations.delivered_good_id', '=', 'trx_delivered_goods.id')
                                            ->where('trx_etr_forms.id', '=', $value['ETR_ID'])
                                            ->first();
                    if($get_delivery_good->po_backup != NULL){
                        $new_data = new DeliveryGood;
                    
                        if (trim($value['SERIAL_NUMBERS']) != null && trim($value['SERIAL_NUMBERS'] != '')) {
                            $serial_numbers = trim($value['SERIAL_NUMBERS']);
                            if (preg_match('/[a-zA-Z]/', $serial_numbers)) {
                                // ketika terdapat karakter huruf SN tidak perlu di convert menjadi int untuk menghilangkan 0 didepan
                                $new_data->serial_numbers = $serial_numbers;
                            } else {
                                $new_data->serial_numbers = intval($serial_numbers);
                            }
                        } else {
                            $new_data->serial_numbers = '-';
                        }
                        
                        if (trim($value['UNIT_MODEL']) != null && trim($value['UNIT_MODEL'] != '')) {
                            $new_data->unit_model = trim($value['UNIT_MODEL']);
                        } else {
                            $new_data->unit_model = '-';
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
                        $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($value['TRIATRA_SITE']).'%')->first();
                        $new_data->work_location_id = $get_work_location->id;
        
                        $new_data->transaction_type = $get_delivery_good->business_type;
                        $new_data->business_type = 'Backup Product';
        
                        $new_data->rfu_date = '9999-12-31';
                        $new_data->po_customer = $get_delivery_good->po_backup; // ambil dari ETR
                        $new_data->po_customer_date = $get_delivery_good->po_backup_date; // ambil dari ETR
                        $new_data->sales_order = '-';
                        $new_data->delivery_order = '-';
                        
                        if ($value['GI_DATE'] != '00000000') {
                            $new_data->gi_date = date('Y-m-d', strtotime($value['GI_DATE']));
                        } else {
                            $new_data->gi_date = '2099-01-01';
                        }
        
                        $new_data->shipment_no = '-';
                        
                        $new_data->sold_to_party = $get_delivery_good->sold_to_party;
                        $new_data->ship_to_party = $get_delivery_good->ship_to_party;
                        $new_data->ut_site_id = $get_delivery_good->ut_site_id;
                        $new_data->end_customer = $get_delivery_good->end_customer;
        
                        $new_data->latest_stage = 'delivered';
                        $new_data->lifetime = 0;
                        $new_data->created_by = 54;
                        $new_data->created_at = date('Y-m-d H:i:s');
                        $new_data->updated_at = date('Y-m-d H:i:s');
                        $new_data->save();
        
                        $new_data_id = $new_data->id;
                        
                        $update_etr = ETR::find($get_delivery_good->id);
                        $update_etr->backup_product_id = $new_data_id;
                        $update_etr->save();
        
                        $created_data++;
                    }
                }
                echo 'Created : '.$created_data.', Updated : '.$updated_data.', Skipted : '.$skipted_data;
            }
            
        } catch(SapException $ex) {
            echo $ex;
        }
    }
}