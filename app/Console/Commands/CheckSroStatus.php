<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
 
class CheckSroStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Sro:status-check';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check Sro Status';
 
    /**
     * Execute the console command.
     */
    public function handle()
    {
        require_once base_path().'/resources/config/CISHELP.php';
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

            $f = $c->getFunction('BAPI_ALM_ORDER_GET_DETAIL');
            $result = $f->invoke([
                'NUMBER' => str_pad("2500000685",12,"0",STR_PAD_LEFT)
            ]);

            $service_order_status = $result['ES_HEADER']['SYS_STATUS'];
            $status = explode(' ', $service_order_status);
            echo $status[0];
        } catch(SapException $ex) {
            
        }
    }
}