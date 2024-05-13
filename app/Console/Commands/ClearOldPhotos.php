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
use App\Models\SystemConfig;
use App\Models\CommandLog;
use App\Http\Controllers\GlobalController;
use Carbon\Carbon;
use App\Http\Models\Presence;
 
class ClearOldPhotos extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Etc:delete-photo';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete Old Photos Presence';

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
        $command_log->command = 'Etc:delete-photo';
        $command_log->save();
        
        $monthNow = Carbon::now()->format('m'); 
        $lastMonth = intval($monthNow)-1;
        if ($lastMonth == 0) {
            // ketika bulan berjalan adalah Januari, maka tanggal batas akan di set pada Des tahun sebelumnya
            $tanggalBatas = Carbon::now()->subYear()->format('Y').'-12-01';
        } else {
            $tanggalBatas = Carbon::now()->format('Y').'-'.$lastMonth.'-01';
        }
        

        $dataPresensi = Presence::where('check_date', '<', $tanggalBatas)
                                ->where('updated_at', '<', $tanggalBatas)
                                ->whereIn('presence_type', array('Realtime', 'Realtime Mobile'))
                                ->get();
        $success_deleted = 0;
        foreach ($dataPresensi as $data) {
            $file = app()->basePath('public/uploads/etc') . '/' . $data->photo;

            if (file_exists($file) === true) {
                // echo $this->line($file);
                if(@unlink($file)){
                    $success_deleted++;
                }

                $updateData = Presence::find($data->id);
                $updateData->updated_at = Carbon::now()->format('Y-m-d');
                $updateData->save();
            }
        }

        echo $success_deleted;

    }
}