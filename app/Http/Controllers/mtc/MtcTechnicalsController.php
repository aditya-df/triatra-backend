<?php

namespace App\Http\Controllers\mtc;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\UTSite;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use App\Http\Models\Access;
use App\Http\Models\OrderNumber;
use App\Http\Models\MtcTechnical;
use App\Http\Models\MtcTechnicalDetail;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class MtcTechnicalsController extends BaseController
{
    
    protected $globalController;
    use TransactionApprovalTrait;

    public function __construct(GlobalController $globalController){
        $this->globalController = $globalController;
    }

    public function getSroList(Request $request) {
        $data = $request->all();
        $array_keys = array_keys($data);
        // print_r($array_keys); exit();

        $get_order_number = OrderNumber::select('*');

        foreach ($data as $key => $value) {
            if ($value != null && $value != '') {
                $get_order_number = $get_order_number->whereRaw('LOWER('.$key.') LIKE ?', ['%' . strtolower($value) . '%']);
            }

            // echo $key;
                
        }
        
        $get_order_number = $get_order_number->get()->toArray();

        print_r($get_order_number);
        exit();
                          
        return response()->json(['status' => 200, 'values' => $get_list, 'message' => 'Successfully processed!']);
    }

    public function getMtcData(Request $request) {
        $data = $request->all();
        $userId = $request->attributes->get('userAuth');
        
        // find nrp
        $findNrp = User::where('id', $userId)->first();
        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $findNrp->username)->first();
        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }

        // Check organization assignments
        $findOra = OrganizationAssignment::where([
            'employee_id' => $findEmployee->id,
            'default_ora' => true
        ])->first();
        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }
        
        $mtc_date = date('Y-m-d', strtotime($data['work_date']));

        $mtc_tech_data = MtcTechnical::select(
                                            'trx_mtc_technicals.id as mtc_tech_id',
                                            'trx_mtc_technicals.latest_status',
                                            'trx_mtc_technical_details.id as mtc_tech_detail_id',
                                            'trx_mtc_technical_details.order_number_id',
                                            'trx_mtc_technical_details.status',
                                            'trx_mtc_technical_details.final_confirmation',
                                            'trx_mtc_technical_details.confirmation_number',
                                            'trx_mtc_technical_details.counter',
                                            'trx_mtc_technical_details.work_date',
                                            'trx_mtc_technical_details.tagging_process',
                                            'trx_mtc_technical_details.hours_duration',
                                            'trx_mtc_technical_details.cancellation_reason',
                                            'trx_mtc_technical_details.actual_cost'
                                            )
                                     ->join('trx_mtc_technical_details', 'trx_mtc_technicals.id', '=', 'trx_mtc_technical_details.mtc_technical_id')
                                     ->where('trx_mtc_technical_details.work_date', '=', $mtc_date)
                                     ->get()->toArray();
        print_r($mtc_tech_data);
    }

}
