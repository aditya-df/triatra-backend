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
use App\Http\Models\SnLifeCycle;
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
        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'CP:get-data-delivery';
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
            
            $f = $c->getFunction('ZTSPFM_SD002');
            
            $query = $f->invoke([
                'FI_FROMDATE' => date('Ymd', strtotime('-1 day')),
                'FI_TODATE' => date('Ymd', strtotime('-1 day'))
                // 'FI_FROMDATE' => date('Ymd', strtotime('-1 day')),
                // 'FI_TODATE' => date('Ymd', strtotime('-1 day'))
            ]);

            $c->close();

            // print_r($query['FT_DELCOMP']);exit();
            // $data['message'] = 'Successfully processed!';
            $updated_data = 0;
            $created_data = 0;
            $skipted_data = 0;
            $status_life_cycle = '';
            for ($i=0; $i < count($query['FT_DELCOMP']); $i++) {
                $value = $query['FT_DELCOMP'][$i];
                // if(trim($value['SERIAL_NUMBERS']) == 'N205678'){ #untuk case ambil data2 lama dari tanggal dan sn tertenut     

                    if (trim($value['SERIAL_NUMBERS']) != null && trim($value['SERIAL_NUMBERS'] != '')) {
                        $serial_numbers = trim($value['SERIAL_NUMBERS']);
                        if (preg_match('/[a-zA-Z]/', $serial_numbers)) {
                            // ketika terdapat karakter huruf SN tidak perlu di convert menjadi int untuk menghilangkan 0 didepan
                        } else {
                            $serial_numbers = intval($serial_numbers);
                        }
                    } else {
                        $serial_numbers = '-';
                    }

                    $cek_data_delivery = DeliveryGood::select('id','po_customer', 'serial_numbers')
                                                        ->where('po_customer', '=', trim($value['PO_CUSTOMER']))
                                                        ->first();
                    if ($cek_data_delivery) {
                        # ketika ditemukan data PO maka akan dilakukan pengecekan SN apakah sama
                        if ($cek_data_delivery->serial_numbers != $serial_numbers) {
                            # ketika SN tidak sama maka akan dilakukan proses update
                            $update_data = DeliveryGood::find($cek_data_delivery->id);
                            $update_data->serial_numbers = $serial_numbers;
                            if (trim($value['MATERIAL_NUMBER']) != null && trim($value['MATERIAL_NUMBER'] != '')) {
                                $update_data->material_number = trim($value['MATERIAL_NUMBER']);
                            } else {
                                $update_data->material_number = '-';
                            }
        
                            if (trim($value['MATERIAL_DESC']) != null && trim($value['MATERIAL_DESC'] != '')) {
                                $update_data->material_desc = trim($value['MATERIAL_DESC']);
                            } else {
                                $update_data->material_desc = '-';
                            }
                            
                            if (trim($value['BATCH']) != null && trim($value['BATCH'] != '')) {
                                $update_data->batch = trim($value['BATCH']);
                            } else {
                                $update_data->batch = '-';
                            }
                            
                            // $update_data->transaction_type = trim($value['LOCATION_ID']);
                            $get_work_location = WorkLocation::select('id')->where('sname', 'LIKE', trim($value['LOCATION_ID']).'%')->first();
                            $update_data->work_location_id = $get_work_location->id;
        
        
                            if (trim($value['TRANSACTION_TYPE']) != null && trim($value['TRANSACTION_TYPE'] != '')) {
                                $update_data->transaction_type = trim($value['TRANSACTION_TYPE']);
                            } else {
                                $update_data->transaction_type = '-';
                            }
        
                            if ($value['RFU_DATE'] != '00000000') {
                                $update_data->rfu_date = date('Y-m-d', strtotime($value['RFU_DATE']));
                            } else {
                                $update_data->rfu_date = '2099-01-01';
                            }
        
                            if (trim($value['SO_NO']) != null && trim($value['SO_NO'] != '')) {
                                $update_data->sales_order = trim($value['SO_NO']);
                            } else {
                                $update_data->sales_order = '-';
                            }
        
                            if (trim($value['PO_CUSTOMER']) != null && trim($value['PO_CUSTOMER'] != '')) {
                                $update_data->po_customer = trim($value['PO_CUSTOMER']);
                            } else {
                                $update_data->po_customer = '-';
                            }
        
                            if ($value['PO_CUSTOMER_DATE'] != '00000000') {
                                $update_data->po_customer_date = date('Y-m-d', strtotime($value['PO_CUSTOMER_DATE']));
                            } else {
                                $update_data->po_customer_date = '2099-01-01';
                            }
        
                            if (trim($value['DELIVERY_ORDER']) != null && trim($value['DELIVERY_ORDER'] != '')) {
                                $update_data->delivery_order = trim($value['DELIVERY_ORDER']);
                            } else {
                                $update_data->delivery_order = '-';
                            }
        
                            if ($value['GI_DATE'] != '00000000') {
                                $update_data->gi_date = date('Y-m-d', strtotime($value['GI_DATE']));
                            } else {
                                $update_data->gi_date = '2099-01-01';
                            }
        
                            if (trim($value['SHIPMENT_NO']) != null && trim($value['SHIPMENT_NO'] != '')) {
                                $update_data->shipment_no = trim($value['SHIPMENT_NO']);
                            } else {
                                $update_data->shipment_no = '-';
                            }
        
                            if (trim($value['SOLD_TO_PARTY']) != null && trim($value['SOLD_TO_PARTY'] != '')) {
                                $update_data->sold_to_party = trim($value['SOLD_TO_PARTY']);
                            } else {
                                $update_data->sold_to_party = '-';
                            }
                            
                            if (trim($value['SHIP_TO_PARTY']) != null && trim($value['SHIP_TO_PARTY'] != '')) {
                                $update_data->ship_to_party = trim($value['SHIP_TO_PARTY']);
                                
                                $get_ut_site = UTSite::select('id')->where('site_name', '=', trim($value['SHIP_TO_PARTY']))->first();
                                if ($get_ut_site) {
                                    $update_data->ut_site_id = $get_ut_site->id;
                                } else {
                                    $new_ut_site = new UTSite;
                                    $new_ut_site->site_name = trim($value['SHIP_TO_PARTY']);
                                    $new_ut_site->work_location_id = 25;
                                    $new_ut_site->created_by = 1;
                                    $new_ut_site->save();

                                    $update_data->ut_site_id = $new_ut_site->id;
                                }
                            } else {
                                $update_data->ship_to_party = '-';
                                $update_data->ut_site_id = 1;
                            }
        
                            if (trim($value['END_CUSTOMER']) != null && trim($value['END_CUSTOMER'] != '')) {
                                $update_data->end_customer = trim($value['END_CUSTOMER']);
                            } else {
                                $update_data->end_customer = '-';
                            }

                            if (trim($value['BUSINESS_TYPE']) != null && trim($value['BUSINESS_TYPE'] != '')) {
                                $update_data->business_type = trim($value['BUSINESS_TYPE']);
                            } else {
                                $update_data->business_type = '-';
                            }
                            
                            $update_data->latest_stage = 'delivered';
                            $update_data->lifetime = 0;
                            $update_data->updated_by = 54;
                            $update_data->created_at = date('Y-m-d H:i:s');
                            $update_data->updated_at = date('Y-m-d H:i:s');
                            $update_data->save();

                            $updated_data++;
                        } else {
                            $skipted_data++;
                        }
                    } else {
                        // print_r($value);
                        # ketika No PO tidak ditemukan maka akan create data baru
                        $new_data = new DeliveryGood;
                        $new_data->serial_numbers = $serial_numbers;
                            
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
                            $new_data->transaction_type = 'test';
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
                                $new_ut_site = new UTSite;
                                $new_ut_site->site_name = trim($value['SHIP_TO_PARTY']);
                                $new_ut_site->work_location_id = 25;
                                $new_ut_site->created_by = 1;
                                $new_ut_site->save();

                                $new_data->ut_site_id = $new_ut_site->id;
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

                        if (trim($value['BUSINESS_TYPE']) != null && trim($value['BUSINESS_TYPE'] != '')) {
                            $new_data->business_type = trim($value['BUSINESS_TYPE']);
                        } else {
                            $new_data->business_type = '-';
                        }

                        $new_data->latest_stage = 'delivered';
                        $new_data->lifetime = 0;
                        $new_data->created_by = 54;
                        $new_data->created_at = date('Y-m-d H:i:s');
                        $new_data->updated_at = date('Y-m-d H:i:s');
                        $new_data->save();
                        
                        $created_data++;
                        $status_life_cycle = 'toBeCheck';
                    }
                    
                    if($serial_numbers != '-' && $status_life_cycle == 'toBeCheck'){
                        $cek_data_sn = DeliveryGood::select('id','po_customer', 'serial_numbers')
                                                    ->where('serial_numbers', '=', $serial_numbers)
                                                    ->where('po_customer', '<>', trim($value['PO_CUSTOMER']))
                                                    ->first();
                        if ($cek_data_sn) {
                            $cek_life_cycle = SnLifeCycle::select('id', 'cycle_time')
                                                         ->where('comp_sn', '=', $serial_numbers)
                                                         ->first();
                            if ($cek_life_cycle) {
                                $update_life_cycle = SnLifeCycle::find($cek_life_cycle->id);
                                $update_life_cycle->cycle_time = intval($cek_life_cycle->cycle_time) + 1;
                                $update_life_cycle->updated_by = 1;
                                $update_life_cycle->save();
                            } else {
                                $new_life_cycle = new SnLifeCycle;
                                $new_life_cycle->comp_sn = $serial_numbers;
                                $new_life_cycle->cycle_time = 1;
                                $new_life_cycle->created_by = 1;
                                $new_life_cycle->save();
                            }
                            
                        }
                        
                    }
                // }
            }
            
            echo 'Created : '.$created_data.', Updated : '.$updated_data.', Skipted : '.$skipted_data;
        } catch(SapException $ex) {
            echo $ex;
        }
    }
}