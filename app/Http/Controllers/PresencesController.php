<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use Illuminate\Pagination\LengthAwarePaginator;
use Intervention\Image\ImageManagerStatic as Image;
use App\Http\Models\Presence;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\User;
use App\Http\Models\WorkArea;
use App\Http\Models\PresenceBackdate;
use App\Http\Models\PresenceCode;
use App\Http\Models\Worktime;
use App\Http\Models\WorktimeDetail;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Holiday;
use App\Http\Models\CheckInOut;
use App\Http\Controllers\TransactionApprovalTrait;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PresencesController extends BaseController
{
    use TransactionApprovalTrait;

    public function index(){    
        return "Welcome to API 2 Presence TRIATRA by SandiSinbi";
    }

    private function buildCustomWhereClause($filterObj)
    {
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        $conditions = collect($rules)->map(function ($rule) {
            if (isset($rule['rules'])) {
                // Handle nested rules
                $nestedConditions = $this->buildCustomWhereClause($rule);
                return "($nestedConditions)";
            } else {
                $field = $rule['field'];
                $value = $rule['value'];
                $operator = $rule['operator'];
                $condition = '';

                switch ($operator) {
                    case '=':
                        $operatorValue = '=';
                        break;
                    case '!=':
                        $operatorValue = '!=';
                        break;
                    case '>':
                        $operatorValue = '>';
                        break;
                    case '<':
                        $operatorValue = '<';
                        break;
                    case '>=':
                        $operatorValue = '>=';
                        break;
                    case '<=':
                        $operatorValue = '<=';
                        break;
                    case 'contains':
                        $operatorValue = 'LIKE';
                        if ($field == 'user_create') {
                            $condition = "userCreate.sname LIKE '%$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "userUpdate.sname LIKE '%$value%'";
                        } else {
                            $condition = "trx_presences.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "userCreate.sname ILIKE '$value%'";
                        } elseif ($field == 'user_update') {
                            $condition = "userUpdate.sname ILIKE '$value%'";
                        } else {
                            $condition = "trx_presences.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'user_create') {
                            $condition = "userCreate.sname ILIKE '%$value'";
                        } elseif ($field == 'user_update') {
                            $condition = "userUpdate.sname ILIKE '%$value'";
                        } else {
                            $condition = "trx_presences.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'user_create') {
                            $condition = "userCreate.sname IS NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "userUpdate.sname IS NULL";
                        } else {
                            $condition = "trx_presences.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'user_create') {
                            $condition = "userCreate.sname IS NOT NULL";
                        } elseif ($field == 'user_update') {
                            $condition = "userUpdate.sname IS NOT NULL";
                        } else {
                            $condition = "trx_presences.$field IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'user_create') {
                        return "userCreate.sname $operatorValue '$value'";
                    } elseif ($field == 'user_update') {
                        return "userUpdate.sname $operatorValue '$value'";
                    } else {
                        return "trx_presences.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function showAllTable(Request $request)
    {
        // Extract request data
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ? $requestData['pageSize'] : 10;
        $sortCol = $requestData['sortCol'] ? $requestData['sortCol'] : 'id';
        $sortVal = $requestData['sortVal'] ? $requestData['sortVal'] : 'asc';
        $filters = $requestData['filters'] ? $requestData['filters'] : null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'code' => null,
            'valid_from' => null,
            'valid_until' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            'user_create' => null,
            'user_update' => null,
        ];

        $related = [
            [
                'model' => 'user',
                'fields' => ['user_create', 'user_update'],
            ],
            // Add more related models and fields as needed
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        // Build the custom SQL query for count
        $countQuery = "
            SELECT
                COUNT(*) AS total
            FROM
                trx_presences
            LEFT JOIN
                `main-db`.ms_users AS userCreate ON trx_presences.created_by = userCreate.id
            LEFT JOIN
                `main-db`.ms_users AS userUpdate ON trx_presences.updated_by = userUpdate.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";

        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('ess')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_presences.*, userCreate.sname AS user_create, userUpdate.sname AS user_update
            FROM
                trx_presences
            LEFT JOIN
                `main-db`.ms_users AS userCreate ON trx_presences.created_by = userCreate.id
            LEFT JOIN
                `main-db`.ms_users AS userUpdate ON trx_presences.updated_by = userUpdate.id
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('ess')->select($dataQuery);

        $pagination = [
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
            'totalRecord' => $totalCount,
        ];

        if (count($data) > 0) {
            $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        } else {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }
    }

    public function timeCard(Request $request) {
        $userId = $request->attributes->get('userAuth');

        // find nrp
        $findNrp = user::where('id', $userId)->first();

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
            return response()->json(['status' => 500, 'values' => 'No assignment found. Please contact HC!']);
        }
        
        // Get the month and year from the request
        $month = $request->input('month');
        $year = $request->input('year');
    
        // Query the "presence" table for records within the specified month and year
        $data = Presence::whereYear('check_date', $year)
            ->whereMonth('check_date', $month)
            ->where('ora_id', $findOra->id)
            ->where('status', '!=', 'rejected')
            ->get();

        return response()->json(['status' => 200, 'values' =>$data]);
    }    

    public function checkLocationPresence(Request $request){
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $currentDateTime = date('Y-m-d H:i:s');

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

        $outsideArea = true;

        $jarak = 0;
        $radiant = 0;
        if ($findOra->work_area_id) {
            $area = WorkArea::find($findOra->work_area_id);
            $distance = $this->calculateDistance($request->input('latitude'), $request->input('longitude'), $area->latitude, $area->longitude);
            $radius = $area->radius;
        
            $jarak = $distance;
            $radiant = $radius;
            if ($distance <= $radius) {
                $outsideArea = false;
            }
        } else {
            $outsideArea = false;
        }

        if ($outsideArea) {
            return response()->json(['status' => 500, 'values' => 'You are outside working area!']);
        }

        return response()->json(['status' => 200, 'values' => 'You are inside working area!']);
    }


    public function checkLog(Request $request) //realtime (desktop & mobile)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $currentDateTime = date('Y-m-d H:i:s');
        $today = $requestData['check_date'];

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

        // check data employee worktime
        $findEwt = EmployeeWorktime::where('ora_id', $findOra->id)
            ->where('valid_from', '<=', $today)
            ->where('valid_to', '>=', $today)
            ->first();

        if (!$findEwt) {
            return response()->json(['status' => 500, 'values' => 'Your worktime not found, please contact superior or HC!', 'data' => $findEwt]);
        }

        $outsideArea = true;

        $cekPresence = Presence::where([
            'employee_id' => $findEmployee->id,
            'check_date' => $requestData['check_date'],
            'check_type' => $requestData['check_type'],
        ])
        ->where('status', '!=', 'rejected')->get();
        
        if ($cekPresence->isNotEmpty()) {
            return response()->json(['status' => 200, 'values' => 'You Already Checklog!']);
        }

        $jarak = 0;
        $radiant = 0;
        if ($findOra->work_area_id) {
            $area = WorkArea::find($findOra->work_area_id);
            $distance = $this->calculateDistance($request->input('latitude'), $request->input('longitude'), $area->latitude, $area->longitude);
            $radius = $area->radius;
        
            $jarak = $distance;
            $radiant = $radius;
            if ($distance <= $radius) {
                $outsideArea = false;
            }
        } else {
            $outsideArea = false;
        }

        if ($outsideArea) {
            return response()->json(['status' => 500, 'values' => 'You are outside working area!', 'radius' => $radiant, 'distance' => $jarak]);
        }

        // record employee check-in
        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imageName = $userId . '-' . time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();

            // Compress and resize the image
            $compressedImage = Image::make($image)
            ->resize(800, null, function ($constraint) {
                $constraint->aspectRatio();
            })
            ->encode('jpg', 80); // Adjust the format and quality as needed

            // Save the compressed image
            $compressedImage->save(app()->basePath('public/uploads/etc') . '/' . $imageName);

            DB::beginTransaction();

            // Create a new presence code record
            $newETC = new Presence;
            $newETC->employee_id = $findEmployee->id;
            $newETC->presence_type =  $request->input('presence_type');
            $newETC->check_date =  $request->input('check_date');
            $newETC->check_type =  $request->input('check_type');
            $newETC->time_in_out =  $request->input('check_time');
            $newETC->photo = $imageName;
            $newETC->longitude =  $request->input('longitude');
            $newETC->latitude =  $request->input('latitude');
            $newETC->ora_id = $findOra->id;
            $newETC->employee_worktime_id = $findEwt->id;
            $newETC->created_by = $userId;
            $newETC->created_at = $currentDateTime;
            $newETC->updated_at = $currentDateTime;
            $newETC->status = 'approved';


            if ($newETC->save()) {
                DB::commit();
                $status_webster = $this->save_to_webster_old($findNrp->username, $request->input('check_time'));
                return response()->json(['status' => 200, 'values' => 'Success record check-log!', 'distance' => $jarak, 'time_now' => $currentDateTime]);
            } else {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $newETC->errors(), 'check' => $newETC]);
            }
            
            return response()->json(['message' => 'Image uploaded successfully'], 200);
        } else {
            // Create a new presence code record
            $newETC = new Presence;
            $newETC->employee_id = $findEmployee->id;
            $newETC->presence_type =  $request->input('presence_type');
            $newETC->check_date =  $request->input('check_date');
            $newETC->check_type =  $request->input('check_type');
            $newETC->time_in_out =  $request->input('check_time');
            $newETC->longitude =  $request->input('longitude');
            $newETC->latitude =  $request->input('latitude');
            if ($request->input('presence_type') == 'Backdate') {
                $newETC->status = 'pending';
            } else {
                $newETC->status = 'approved';
            }
            $newETC->ora_id = $findOra->id;
            $newETC->employee_worktime_id = $findEwt->id;
            $newETC->reason = $request->input('reason');
            $newETC->created_by = $userId;
            $newETC->created_at = $currentDateTime;
            $newETC->updated_at = $currentDateTime;

            DB::beginTransaction();

            try {
                $newETC->save();
                DB::commit();

                if ($request->input('presence_type') == 'Backdate') {
                    // add new approval data
                    $formattedDate = Carbon::parse($today)->isoFormat('D MMMM YYYY');
                    $bodyMail = "
                        <div " . 'style="margin: 20px"' . ">
                        Dengan hormat,
                        <br>
                        <br>
                        <b> $findEmployee->nrp - $findEmployee->full_name </b> telah mengajukan permintaan persetujuan presensi backdate
                        untuk tanggal $formattedDate,
                        Mohon segera melakukan proses pengecekkan.
                        <br>
                        <br> 
                        Terima kasih dan Salam Hormat,
                        <br>
                        </div>
                    ";
                    $san = $this->addnewApproval('Presences', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, date('Y-m-d'), $newETC->id, 1, $bodyMail);
                
                    if (!$san['status']) {
                        DB::rollback();
                        return response()->json(['status' => 500, 'values' => $san]);
                    }
                    
                    // update aproval_id
                    $existingData = Presence::findOrFail($newETC->id);
                    $existingData->approval_id = $san['values']->id;
                    $existingData->status = 'pending 1 ' . $san['approverPosition'];
    
                    $existingData->save();
                } else {
                    $this->save_to_webster_old($findNrp->username, $request->input('check_time'));
                }

                return response()->json(['status' => 200, 'values' => 'Success record check-log!', 'time_now' => $currentDateTime]);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        
            return response()->json(['message' => 'Image uploaded successfully'], 200);
        }
    } 

    public function mobileCheckLog(Request $request) //qr code (mobile)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $today = date('Y-m-d');

        // check Code
        $result = PresenceCode::where([
            'code' => $requestData['code'],
            'valid_until' => null,
            ])->first();
        if (!$result) {
            return response()->json(['status' => 500, 'values' => null, 'message' => 'Wrong QRcode, pelase scan again.']);
        }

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
        // $ora = OrganizationAssignment::where('employee_id', $findEmployee->id)->get();

        // Check organization assignments
        $findOra = OrganizationAssignment::where([
            'employee_id' => $findEmployee->id,
            'default_ora' => true
        ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        // check data employee worktime
        $findEwt = EmployeeWorktime::where('ora_id', $findOra->id)
            ->whereDate('valid_from', '<=', $today)
            ->whereDate('valid_to', '>=', $today)
            ->first();

        if (!$findEwt) {
            return response()->json(['status' => 500, 'values' => 'No worktime your you found, please contact Supervisor!', 'data' => $findEwt]);
        }

        $outsideArea = true;

        $jarak = 0;
        $radiant = 0;
        if ($findOra->work_area_id) {
            $area = WorkArea::find($findOra->work_area_id);
            $distance = $this->calculateDistance($requestData['latitude'], $requestData['longitude'], $area->latitude, $area->longitude);
            $radius = $area->radius;
        
            $jarak = $distance;
            $radiant = $radius;
            if ($distance <= $radius) {
                $outsideArea = false;
            }
        } else {
            $outsideArea = false;
        }

        if ($outsideArea) {
            return response()->json(['status' => 500, 'values' => 'You are outside working area!', 'radius' => $radiant, 'distance' => $jarak]);
        }

        if ($requestData['check_type'] == 'Check-out') {
            $cekPresence = Presence::where([
                'ora_id' => $findOra->id,
                'check_date' => $requestData['check_date'],
                'check_type' => 'Check-in',
            ])
            ->where('status', '!=', 'rejected')->first();
            
            if (!$cekPresence) {
                return response()->json(['status' => 500, 'values' => 'You are not check in yet!']);
            }            
        }

        $cekPresence = Presence::where([
            'ora_id' => $findOra->id,
            'check_date' => $requestData['check_date'],
            'check_type' => $requestData['check_type'],
        ])
        ->where('status', '!=', 'rejected')->get();
        
        if ($cekPresence->isNotEmpty()) {
            return response()->json(['status' => 500, 'values' => 'You Already Checklog!']);
        }
        // record employee check-in

        // Create a new presence code record
        $currentDateTime = date('Y-m-d H:i:s');
        $newETC = new Presence;
        $newETC->employee_id = $findEmployee->id;
        $newETC->presence_type =  'QR';
        $newETC->check_date =  $requestData['check_date'];
        $newETC->check_type =  $requestData['check_type'];
        $newETC->time_in_out =  $requestData['check_time'];
        $newETC->longitude =  $requestData['longitude'];
        $newETC->latitude =  $requestData['latitude'];
        $newETC->ora_id = $findOra->id;
        $newETC->employee_worktime_id = $findEwt->id;
        $newETC->created_by = $userId;
        $newETC->created_at = $currentDateTime;
        $newETC->updated_at = $currentDateTime;
        $newETC->status = 'approved';

        DB::beginTransaction();

        try {
            $newETC->save();
            DB::commit();
            $this->save_to_webster_old($findNrp->username, $requestData['check_time']);
            return response()->json(['status' => 200, 'values' => 'Success record check-log!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    
        return response()->json(['message' => 'Image uploaded successfully'], 200);
    }

    public function checkLogDate(Request $request) {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $slotdate = $requestData['slot_date'];
        $siteHeader = $request->header('site');

        // find nrp
        $findNrp = user::where('id', $userId)->first();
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
            'default_ora' => true,
            'end_date' => null
        ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        $findEwt = EmployeeWorktime::where('ora_id', $findOra->id)
            ->where('valid_from', '<=', $slotdate)
            ->where('valid_to', '>=', $slotdate)
            ->first();

        if (!$findEwt) {
            return response()->json(['status' => 500, 'values' => 'Your worktime not found, please contact superior or HC!', 'data' => $findEwt]);
        }

        $dayOfWeek = Carbon::parse($slotdate)->dayOfWeek;

        $findWorktimeDetail = Worktime::select('ms_worktimes.id as worktime_id',
                                                        'ms_worktimes.worktime_name',
                                                        'ms_worktimes.day_type',
                                                        'trx_worktime_details.id as worktime_detail_id',
                                                        'trx_worktime_details.day_of_week',
                                                        'trx_worktime_details.time_in',
                                                        'trx_worktime_details.time_out'
                                                        )
                                            ->join('trx_worktime_details', 'ms_worktimes.id', '=', 'trx_worktime_details.worktime_id') 
                                            ->where('worktime_id', $findEwt->worktime_id)
                                            ->where('day_of_week', $dayOfWeek)
                                            ->first();

        // if (!$findWorktimeDetail) {
        //     return response()->json(['status' => 500, 'values' => 'No worktime found, please COntact IT!', 'data' => $findEwt]);
        // }

        $areas = [];
        // foreach ($ora as $assignment) {
            if ($findOra->work_area_id) {
                $area = WorkArea::find($findOra->work_area_id);
                $areas[] = $area;
            }
        // }

        // if ($siteHeader == 'mobile-site') {
        //     try {
        //         $date = Carbon::createFromFormat('Y-m-d', $slotdate);
        //         $date->modify('-1 day');
        
        //         // Get yesterday's date in 'Y-m-d' format
        //         $yesterday = $date->format('Y-m-d');
        
        //         $cekYesterday = Presence::select(
        //             'trx_presences.*'
        //         )
        //         ->where([
        //             'trx_presences.ora_id' => $findOra->id,
        //             'check_date' => $yesterday 
        //         ])
        //         ->where('status', '!=', 'rejected')->get();    
                
        //         $results = Presence::select(
        //             'trx_presences.*',
        //         )
        //         ->where([
        //             'trx_presences.ora_id' => $findOra->id,
        //             'check_date' => $slotdate
        //         ])
        //         ->orderBy('trx_presences.id', 'asc')
        //         ->where('status', '!=', 'rejected')->get();

        //         $resan = [];
        //         if (count($results) == 2) {
        //             $resan =$results;
        //         } else {
        //             if (count($cekYesterday) == 1) {
        //                 $resan = $cekYesterday;
        //             } else {
        //                 $resan = $results;
        //             }
        //         }

        //         $resData = [];
        //         $resData['data'] = $resan;
        //         $resData['areas'] = $areas;
        //         $resData['timezone'] = $findOra->timezone;
        //         $resData['worktime'] = $findWorktimeDetail;
        //         return response()->json(['status' => 200, 'values' => $resData]);
        //     } catch (\Exception $e) {
        //         return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        //     }
        // } else {
            try {
                $results = Presence::where([
                    'employee_id' => $findEmployee->id,
                    'check_date' => $slotdate
                ])
                ->where('status', '!=', 'rejected')
                ->orderBy('id', 'asc')
                ->get();            

                $resData = [];
                $resData['data'] = $results;
                $resData['areas'] = $areas;
                $resData['timezone'] = $findOra->timezone;
                $resData['worktime'] = $findWorktimeDetail;
                if ($results) {
                    return response()->json(['status' => 200, 'values' => $resData]);
                } else {
                    return response()->json(['status' => 200, 'values' => []]);
                }
            } catch (\Exception $e) {
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        // }
    }

    public function backdateValidation(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $slotdate = $requestData['slot_date'];

        // find nrp
        $findNrp = user::where('id', $userId)->first();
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

        try {
            $result = PresenceBackdate::where([
                'ora_id' => $findOra->id,
                'status' => true,
                ['date_start', '<=', $slotdate],
                ['date_end', '>=', $slotdate],
            ])->first();
            
            if ($result) {
                return response()->json(['status' => 200, 'values' => true], 200);
            } else {
                return response()->json(['status' => 200, 'values' => false], 200);
            }            
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function pendingToSPV(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'];

        // Find the user's username
        $findNrp = User::where('id', $userId)->value('username');
        
        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $findNrp)->first();
        
        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }

        // Find all subordinate employees
        $subordinateEmployees = Employee::where('superior_employee_id', $findEmployee->id)->pluck('id');
        
        if ($subordinateEmployees->isEmpty()) {
            return response()->json(['status' => 500, 'values' => 'No subordinate employees found!']);
        }

        try {
            // Fetch presence records for subordinate employees with pagination
            $results = Presence::whereIn('employee_id', $subordinateEmployees)
                ->paginate($page); // You can change the pagination count as needed
                
            if ($results->isEmpty()) {
                return response()->json(['status' => 200, 'values' => []]);
            }
            
            return response()->json(['status' => 200, 'values' => $results]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        }
    }

    public function pendingToHC(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'];

        // Find the user's username
        $findNrp = User::where('id', $userId)->value('username');
        
        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }

        // Find the employee by NRP
        $findEmployee = Employee::where('nrp', $findNrp)->first();
        
        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }

        // Find all subordinate employees
        $subordinateEmployees = Employee::where('superior_employee_id', $findEmployee->id)->pluck('id');
        
        if ($subordinateEmployees->isEmpty()) {
            return response()->json(['status' => 500, 'values' => 'No subordinate employees found!']);
        }

        try {
            // Fetch presence records for subordinate employees with pagination
            $results = Presence::whereIn('employee_id', $subordinateEmployees)
                ->where('status', 'Pending to SPV')
                ->paginate($page);
                
            if ($results->isEmpty()) {
                return response()->json(['status' => 200, 'values' => []]);
            }
            
            return response()->json(['status' => 200, 'values' => $results]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        }
    }

    public function detailData(Request $request, $id) {
        try {
            $result = Presence::where('id', $id)->first();

            if ($result) {
                return response()->json(['status' => 200, 'values' => $result]);
            } else {
                return response()->json(['status' => 404, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    function calculateDistance($lat1, $lon1, $lat2, $lon2) {
        // Radius of the Earth in kilometers
        $R = 6371.0;

        // Convert latitude and longitude from degrees to radians
        $radLat1 = deg2rad($lat1);
        $radLon1 = deg2rad($lon1);
        $radLat2 = deg2rad($lat2);
        $radLon2 = deg2rad($lon2);

        // Haversine formula
        $dLat = $radLat2 - $radLat1;
        $dLon = $radLon2 - $radLon1;

        $a = sin($dLat / 2) * sin($dLat / 2) + cos($radLat1) * cos($radLat2) * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $R * $c * 1000; // Distance in Meters

        return $distance;
    }
    
    public function save_to_webster(Request $request) {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $currentDateTime = date('Y-m-d H:i:s');
        $checkTime = date('Y-m-d H:i:s', strtotime($requestData['checkTime']));

        // find nrp
        $findNrp = User::where('id', $userId)->first();

        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }
        
        if (strpos($findNrp->username, 'PWST') !== false) {
            $replace_emp = str_replace('PWST', '8000', $findNrp->username);
        } else {
            if (strpos($findNrp->username, 'P') !== false) {
                $replace_emp = str_replace('P', '6', $findNrp->username);
            } else {
                $replace_emp = $findNrp->username;
            }
        }

        $status_error = 'Processed : ';

        try {
            $new_webster = new CheckInOut;
            $new_webster->userid = $replace_emp;
            $new_webster->checktime = $checkTime;
            $new_webster->checktype = '0';
            $new_webster->verifycode = 1;
            $new_webster->serialno = '8888888_dikantor';
            if($new_webster->save()){
                return $status_error.'success '.$replace_emp.' '.$checkTime;
            }else{
                return $status_error.'error saved';
            }
            
        } catch (\Exception $th) {
            return $status_error.$th;
        }
    }

    public function save_to_webster_old($nrp, $checkTime) {
        if (strpos($nrp, 'PWST') !== false) {
            $replace_emp = str_replace('PWST', '8000', $nrp);
        } else {
            if (strpos($nrp, 'P') !== false) {
                $replace_emp = str_replace('P', '6', $nrp);
            } else {
                $replace_emp = $nrp;
            }
        }

        $status_error = 'Processed : ';

        try {
            $new_webster = new CheckInOut;
            $new_webster->userid = $replace_emp;
            $new_webster->checktime = $checkTime;
            $new_webster->checktype = '0';
            $new_webster->verifycode = 1;
            $new_webster->serialno = '8888888_dikantor';
            if($new_webster->save()){
                return $status_error.'success '.$replace_emp.' '.$checkTime;
            }else{
                return $status_error.'error saved';
            }
            
        } catch (\Exception $th) {
            return $status_error.$th;
        }


    }

}
