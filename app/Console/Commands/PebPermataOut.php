<?php

namespace App\Console\Commands;

// include_once 'vendor/singpolyma/openpgp-php/lib/openpgp_mcrypt_wrapper.php';
// include_once 'vendor/singpolyma/openpgp-php/lib/openpgp_openssl_wrapper.php';
// include_once 'vendor/singpolyma/openpgp-php/lib/openpgp_sodium.php';

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use App\Models\SystemConfig;
use App\Http\Controllers\GlobalController;
use Carbon\Carbon;
use App\Http\Models\Presence;
use phpseclib3\Net\SFTP;
use phpseclib3\Crypt\RSA;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\AES;
use phpseclib3\Crypt\Random;

class PebPermataOut extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Fin:peb-permata-out';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command for Peb Permata Triatra (Outbox)';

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
        set_time_limit(0);
		ini_set('memory_limit', '1G');
		
		require_once 'resources/openpgp-php/examples/permataOut.php';
			

    }

}