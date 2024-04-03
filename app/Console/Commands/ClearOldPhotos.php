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
        // Tentukan tanggal batas waktu untuk file foto yang akan dihapus
        $tanggalBatas = Carbon::now()->subDays(35)->format('Y-m-d'); // Contoh: menghapus file-file yang lebih tua dari 30 hari

        $dataPresensi = Presence::where('check_date', '<', $tanggalBatas)
                                ->where('updated_at', '<', $tanggalBatas)
                                ->where('presence_type', '=', 'Realtime')
                                ->get();

        foreach ($dataPresensi as $data) {
            $file = app()->basePath('public/uploads/etc') . '/' . $data->photo;

            if (file_exists($file) === true) {
                // echo $this->line($file);
                @unlink($file);
                
                $updateData = Presence::find($data->id);
                $updateData->updated_at = Carbon::now()->format('Y-m-d');
                $updateData->save();
            }
        }

        echo count($dataPresensi);

    }
}