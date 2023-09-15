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

    class SnDetailsController extends Controller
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
                    $equi_no = trim($exp_detail[0]);
                    
                    $result_query2 = $f->invoke([
                        'QUERY_TABLE' => 'EQKT',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "EQUNR = '$equi_no'"
                                ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "EQUNR",
                                "OFFSET" => "000004",
                                "LENGTH" => "000018",
                                "TYPE" => "C",
                                "FIELDTEXT" => "Equipment Number"
                            ],
                            [
                                "FIELDNAME" => "EQKTX",
                                "OFFSET" => "000025",
                                "LENGTH" => "000040",
                                "TYPE" => "C",
                                "FIELDTEXT" => "Description of technical object"
                                ]
                        ]
                    ]);


                    $resutl[] = trim($result_query2['DATA'][0]['WA']);
                }
                return $resutl;
            } catch(SapException $ex) {
                // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
                $data['record'] = $ex->getMessage();
                $data['message'] = 'Exception 1';
            }
            
        }
    }
    
?>