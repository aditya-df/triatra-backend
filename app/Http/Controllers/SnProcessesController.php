<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class SnProcessesController extends Controller
    {
        public function index(Request $request)
        {
            date_default_timezone_set('Asia/Jakarta');
            $result = array();
            include_once '../resources/config/IT_SUPPORT.php';
            
            $error_log = "error_03";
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
                $f = $c->getFunction('RFC_READ_TABLE');
                $data = json_decode(file_get_contents('php://input'), true);
                $resutl = array();
                $data_detail = array_slice($data,$_GET['start'],$_GET['finish']);
                for ($i=0; $i < count($data_detail); $i++) { 
                    $exp_detail = explode('|', $data_detail[$i]);
                    $equi_no = $exp_detail[0];
                    $objnr = trim($exp_detail[5]);
                    
                    $query3 = array(
                        'QUERY_TABLE' => 'JEST',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "OBJNR = '$objnr' AND STAT LIKE 'I%'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "OBJNR",
                                "OFFSET" => "000006",
                                "LENGTH" => "000022",
                                "TYPE" => "C",
                                "FIELDTEXT" => "Object number"
                            ],
                            [
                                "FIELDNAME" => "STAT",
                                "OFFSET" => "000050",
                                "LENGTH" => "000005",
                                "TYPE" => "C",
                                "FIELDTEXT" => "Object status"
                            ]
                        ],
                    );

                    $result_query3 = $f->invoke($query3);

                    $jest_data = explode('|', $result_query3['DATA'][0]['WA']);
                    $jest_stat = trim($jest_data[1]);

                    $result_query4 = $f->invoke([
                        'QUERY_TABLE' => 'TJ02T',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "ISTAT = '$jest_stat' AND SPRAS = 'EN'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "ISTAT",
                                "OFFSET" => "000000",
                                "LENGTH" => "000005",
                                "TYPE" => "C",
                                "FIELDTEXT" => "System status"
                            ],
                            [
                                "FIELDNAME" => "TXT30",
                                "OFFSET" => "000020",
                                "LENGTH" => "000030",
                                "TYPE" => "C",
                                "FIELDTEXT" => "Object status"
                            ]
                        ],
                    ]);

                    // $resutl[] = $data_detail[$i]."~".$result_query3['DATA'][0]['WA'];
                    $resutl[] = $data_detail[$i]."~".$result_query4['DATA'][0]['WA'];
                }

                $c->close();
                return $resutl;
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $data['record'] = $ex->getMessage();
                $data['message'] = 'Exception 1';
            }
            
        }
    }
    
?>