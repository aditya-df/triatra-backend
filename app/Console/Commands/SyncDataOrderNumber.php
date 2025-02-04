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
 
class SyncDataOrderNumber extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'OrderNumber:data-sync';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Data Order Number';
    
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
        echo 'start : '.date('H:i:s').' ~ ';
        $get_order_number = OrderNumber::where('status', '=', 'REL')->get();

        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'OrderNumber:data-sync';
        $command_log->save();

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
        try {
            $c = new SapConnection($config, $options);
            $f_status = $c->getFunction('ZTSPFM_SM001');
            $result_status = $f_status->invoke([
                                // 'PRODPLANT_RANGE' => [
                                //     [
                                //         "SIGN" => "I",
                                //         "OPTION" => "EQ",
                                //         "LOW" => "1001"
                                //     ]

                                // ],
                                'ORDER_TYPE_RANGE' => [
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS01" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS02" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS03" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS04" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS05" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS06" 
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZS08" 
                                    ]
                                ],
                                // 'ORDER_NUMBER_RANGE' => [
                                //     [
                                //         "SIGN" => "I",
                                //         "OPTION" => "EQ",
                                //         "LOW" => "002100026606"
                                //     ]

                                // ],
                            ]);

                            
            $created = 0;
            $status = '';
            $return_data = $result_status['RETURN_DATA'];
            // print_r($return_data); exit();
            if (count($get_order_number) < 1) {
                for ($i=0; $i < count($return_data); $i++) { 
                    $new_order_number = new OrderNumber;
                    $new_order_number->created_by = 1;
                    $new_order_number->order_number = intval($return_data[$i]['ORDER_NUMBER']);
                    $new_order_number->description = trim($return_data[$i]['DESCRIPTION']);
                    $new_order_number->order_type = trim($return_data[$i]['ORDER_TYPE']);
                    
                    $id_work_loct = WorkLocation::select('id')->where('sname', 'LIKE', $return_data[$i]["WORK_LOCATION"].'%')->first();

                    if (!isset($id_work_loct)) {
                        echo $return_data[$i]['ORDER_NUMBER'];
                        exit();
                    }
                    
                    
                    $new_order_number->work_location_id = $id_work_loct->id;
                    $new_order_number->status = trim($return_data[$i]['LATEST_STATUS']);
                    $new_order_number->order_created_date = date('Y-m-d', strtotime($return_data[$i]['ORDER_CREATED_DATE']));
                    $new_order_number->object_number = trim($return_data[$i]['OBJECT_NUMBER']);

                    $new_order_number->save();
                    
                    $created++;
                    
                }
                $status = 'Created : '.$created;
            } else {
                $get_order_number = $get_order_number->toArray();
                $same_data = 0;
                $updated_data = 0;
                $teco = 0;
                $teco_to_rel = 0;
                // proses checking dari SAP ke dikantor
                for ($j=0; $j < count($return_data); $j++) { 
                    // Normalisasi array 2
                    $array2_normalized = $this->normalize_data($return_data[$j]);
    
                    $array_data_filter = array_values($this->filterDataArray($get_order_number, 'order_number', $array2_normalized['order_number']));
                    
                    if (count($array_data_filter) > 0) {
                        # code...
                        // Lakukan perbandingan
                        $differences = $this->compare_arrays($array2_normalized, $array_data_filter[0]);
                        // Tampilkan hasil perbandingan
                        
                        if (!empty($differences)) {
                            $get_id_order_number = OrderNumber::select('id')->where('order_number', '=', $array2_normalized['order_number'])->first();
                            $update_order_number = OrderNumber::find($get_id_order_number->id);
                            
                            $update_order_number->created_by = 1;
                            $update_order_number->order_number = intval($array2_normalized['order_number']);
                            $update_order_number->description = trim($array2_normalized['description']);
                            $update_order_number->order_type = trim($array2_normalized['order_type']);
                            $update_order_number->work_location_id = $array2_normalized["work_location_id"];
                            $update_order_number->status = trim($array2_normalized['status']);
                            $update_order_number->order_created_date = date('Y-m-d', strtotime($array2_normalized['order_created_date']));
                            $update_order_number->object_number = trim($array2_normalized['object_number']);

                            $update_order_number->save();

                            // print_r($array2_normalized['order_number']);
                            // print_r($differences);

                            $updated_data++;
                        } else {
                            $same_data++;
                        }
                    } else {
                        $check_order_number = OrderNumber::select('id')->where('order_number', '=', intval($array2_normalized['order_number']))->first();
                        if ($check_order_number) {
                            $update_order_number = OrderNumber::find($check_order_number->id);
                            
                            $update_order_number->created_by = 1;
                            $update_order_number->order_number = intval($array2_normalized['order_number']);
                            $update_order_number->description = trim($array2_normalized['description']);
                            $update_order_number->order_type = trim($array2_normalized['order_type']);
                            $update_order_number->work_location_id = $array2_normalized["work_location_id"];
                            $update_order_number->status = trim($array2_normalized['status']);
                            $update_order_number->order_created_date = date('Y-m-d', strtotime($array2_normalized['order_created_date']));
                            $update_order_number->object_number = trim($array2_normalized['object_number']);
                            $update_order_number->actual_revenue = null;

                            $update_order_number->save();
                            $teco_to_rel++;
                        } else {
                            $new_order_number = new OrderNumber;
                            $new_order_number->created_by = 1;
                            $new_order_number->order_number = intval($array2_normalized['order_number']);
                            $new_order_number->description = trim($array2_normalized['description']);
                            $new_order_number->order_type = trim($array2_normalized['order_type']);
                            $new_order_number->work_location_id = $array2_normalized["work_location_id"];
                            $new_order_number->status = trim($array2_normalized['status']);
                            $new_order_number->order_created_date = date('Y-m-d', strtotime($array2_normalized['order_created_date']));
                            $new_order_number->object_number = trim($array2_normalized['object_number']);
    
                            $new_order_number->save();
                            $created++;
                        }
                        

                    }
                }
                for ($k=0; $k < count($get_order_number); $k++) { 
                    $order_no = str_pad($get_order_number[$k]['order_number'], 12, '0', STR_PAD_LEFT);
                    $array_data_filter = array_values($this->filterDataArray($return_data, 'ORDER_NUMBER', $order_no));

                    if (count($array_data_filter) == 0) {
                        $update_order_no = OrderNumber::find($get_order_number[$k]['id']);
                        $update_order_no->status = 'TECO';
                        $update_order_no->save();

                        $teco++;
                    }
                }
                // echo $tidakAda; exit();


                $status= 'data checked : '.$j.' | updated : '.$updated_data.' | created : '.$created.' | teco :'.$teco.' | teco back to rel : '.$teco_to_rel;
                // print_r($get_order_number); 
                // exit();
            }
            echo $status;
            echo ' ~ end : '.date('H:i:s');
            // return count($result_status['RESULT_DATA']);
        } catch(SapException $ex) {
            echo $ex->getMessage();exit();
        }
    }

    function filterDataArray($data, $parameter, $value) {
        return array_filter($data, function($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    // Fungsi untuk mengkonversi format data agar konsisten
    function normalize_data($array) {
        $id_work_loct = WorkLocation::select('id')->where('sname', 'LIKE', $array["WORK_LOCATION"].'%')->first();
        return array(
            "order_number" => intval($array["ORDER_NUMBER"]),  // Menghilangkan leading zeroes
            "order_type" => trim($array["ORDER_TYPE"]),
            "work_location_id" => $id_work_loct->id,    // Konversi ke integer
            "description" => trim($array["DESCRIPTION"]),
            "order_created_date" => substr($array["ORDER_CREATED_DATE"], 0, 4) . '-' . substr($array["ORDER_CREATED_DATE"], 4, 2) . '-' . substr($array["ORDER_CREATED_DATE"], 6, 2),  // Format ulang tanggal
            "object_number" => trim($array["OBJECT_NUMBER"]),
            "status" => trim($array["LATEST_STATUS"])
        );
    }

    // Fungsi untuk membandingkan dua array
    function compare_arrays($array1, $array2) {
        $differences = array();

        foreach ($array1 as $key => $value) {
            if (isset($array2[$key])) {
                if ($array1[$key] != $array2[$key]) {
                    $differences[$key] = array('array1' => $array1[$key], 'array2' => $array2[$key]);
                }
            }
        }

        return $differences;
    }
}