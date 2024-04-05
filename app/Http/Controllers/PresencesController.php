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

    public function checkLocationPresence(Request $request)
    {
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

    public function checkLog(Request $request)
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

            DB::beginTransaction();

            try {
                $newETC->save();
                DB::commit();
                $status_webster = $this->save_to_webster($findNrp->username, $request->input('check_time'));
                return response()->json(['status' => 200, 'values' => 'Success record check-log!', 'distance' => $jarak, 'time_now' => $currentDateTime, 'status_webster' => $status_webster]);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e, 'check' => $newETC]);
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
                    $san = $this->addnewApproval('Presences', $userId, $findOra->id,  $findEmployee->id, $findOra->work_location_id, $request->input('check_date'), $newETC->id, 1, $bodyMail);
                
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
                    $this->save_to_webster($findNrp->username, $request->input('check_time'));
                }

                return response()->json(['status' => 200, 'values' => 'Success record check-log!', 'time_now' => $currentDateTime]);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        
            return response()->json(['message' => 'Image uploaded successfully'], 200);
        }
    } 

    public function mobileCheckLog(Request $request)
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
        $ora = OrganizationAssignment::where('employee_id', $findEmployee->id)->get();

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
            $this->save_to_webster($findNrp->username, $requestData['check_time']);
            return response()->json(['status' => 200, 'values' => 'Success record check-log!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    
        return response()->json(['message' => 'Image uploaded successfully'], 200);
    }

    public function checkLogDate(Request $request)
    {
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
            'default_ora' => true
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

        $findWorktimeDetail = WorktimeDetail::where('worktime_id', $findEwt->worktime_id)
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

        if ($siteHeader == 'mobile-site') {
            try {
                $date = Carbon::createFromFormat('Y-m-d', $slotdate);
                $date->modify('-1 day');
        
                // Get yesterday's date in 'Y-m-d' format
                $yesterday = $date->format('Y-m-d');
        
                $cekYesterday = Presence::select(
                    'trx_presences.*'
                )
                ->where([
                    'trx_presences.ora_id' => $findOra->id,
                    'check_date' => $yesterday 
                ])
                ->where('status', '!=', 'rejected')->get();    
                
                $results = Presence::select(
                    'trx_presences.*',
                )
                ->where([
                    'trx_presences.ora_id' => $findOra->id,
                    'check_date' => $slotdate
                ])
                ->orderBy('trx_presences.id', 'asc')
                ->where('status', '!=', 'rejected')->get();

                $resan = [];
                if (count($results) == 2) {
                    $resan =$results;
                } else {
                    if (count($cekYesterday) == 1) {
                        $resan = $cekYesterday;
                    } else {
                        $resan = $results;
                    }
                }

                $resData = [];
                $resData['data'] = $resan;
                $resData['areas'] = $areas;
                $resData['timezone'] = $findOra->timezone;
                $resData['worktime'] = $findWorktimeDetail;
                return response()->json(['status' => 200, 'values' => $resData]);
            } catch (\Exception $e) {
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        } else {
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
        }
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

    public function detailData(Request $request, $id)
    {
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

    function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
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
    
    public function getSubOrdinate(Request $request) {
        $userId = $request->attributes->get('userAuth');
        // $userId = '54';
        $data = array();

        
        // find nrp
        $findNrp = user::where('id', $userId)->first();
        
        if (!$findNrp) {
            return response()->json(['status' => 500, 'values' => 'No User found!']);
        }

        
        // Find the employee by NRP
        $findEmployee = Employee::select('ms_employees.id as emp_id', 'trx_organization_assignments.id as ora_id', 'full_name', 'nrp')
                                ->join('trx_organization_assignments', 'ms_employees.id', '=', 'trx_organization_assignments.employee_id')
                                ->where('end_date', '=', null)
                                ->where('default_ora', '=', true)
                                ->where('nrp', '=', $findNrp->username)
                                ->first();
		
        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }
        $data[]= array(
            'ora_id' => $findEmployee->ora_id,
            'emp_id' => $findEmployee->emp_id,
            'nrp' => $findEmployee->nrp,
            'full_name' => $findEmployee->full_name
        );

        $get_subordinate = OrganizationAssignment::select('id')->with('childrenRecursive')
                                                 ->where('superior_id', $findEmployee->ora_id)
                                                 ->get()->toArray();
        if (count($get_subordinate)>0) {
            $employee_list = $this->array_value_recursive('id',$get_subordinate);
            for ($i=0; $i < count($employee_list); $i++) { 
                $get_data_emp = Employee::select('ms_employees.id as emp_id', 'trx_organization_assignments.id as ora_id', 'full_name', 'nrp')
                                        ->join('trx_organization_assignments', 'ms_employees.id', '=', 'trx_organization_assignments.employee_id')
                                        ->where('end_date', '=', null)
                                        ->where('default_ora', '=', true)
                                        ->where('trx_organization_assignments.id', '=', $employee_list[$i])
                                        ->first();
                if ($get_data_emp) {
                    $data[]= array(
                        'ora_id' => $get_data_emp->ora_id,
                        'emp_id' => $get_data_emp->emp_id,
                        'nrp' => $get_data_emp->nrp,
                        'full_name' => $get_data_emp->full_name
                    );
                }
            }
        }
        
        // Check organization assignments
            
        return response()->json(['status' => 200, 'values' =>$data]);
    } 

    public function array_value_recursive($key, array $arr){
		$val = array();
		array_walk_recursive($arr, function ($v, $k) use($key,&$val){
			if ($k == $key) array_push($val, $v);
		});
		return $val;
	}

    public function dataPresences(Request $request) {
        $ora_id = $request->ora_id;
        $month = $request->month;
        $year = $request->year;

        switch ($month) {
			case 1:
				$string_time = 'January'.$year;
				break;
			case 2:
				$string_time = 'February'.$year;
				break;
			case 3:
				$string_time = 'March'.$year;
				break;
			case 4:
				$string_time = 'April'.$year;
				break;
			case 5:
				$string_time = 'May'.$year;
				break;
			case 6:
				$string_time = 'June'.$year;
				break;
			case 7:
				$string_time = 'July'.$year;
				break;
			case 8:
				$string_time = 'August'.$year;
				break;
			case 9:
				$string_time = 'September'.$year;
				break;
			case 10:
				$string_time = 'October'.$year;
				break;
			case 11:
				$string_time = 'November'.$year;
				break;
			default:
				$string_time = 'December'.$year;
				break;
		}

        $data = array();
        $time_in = '';
        $status_in = '';
        $time_out = '';
        $status_out = '';
        $from = $year.'-'.$month.'-01';
        $to = date('Y-m-t', strtotime($string_time));
        while (strtotime($from) <= strtotime($to)) {
            $data_presences = Presence::select('check_type', 'time_in_out', 'status')
                                      ->where('check_date', '=', $from)
                                      ->where('ora_id', '=', $ora_id)
                                      ->where('status', '!=', 'rejected')
                                      ->get();

            if ($data_presences) {
                foreach ($data_presences as $presences) {
                    if ($presences->check_type == 'Check-in') {
                        $time_in = $presences->time_in_out;
                        $status_in = $presences->status;
                    } else {
                        $time_out = $presences->time_in_out;
                        $status_out = $presences->status;
                    }
                }
            }

            $data[] = array(
                "ora_id" => $ora_id,
                "date" => $from,
                "time_in" => $time_in,
                "status_in" => $status_in,
                "time_out" => $time_out,
                "status_out" => $status_out
            );

            $time_in = '';
            $status_in = '';
            $time_out = '';
            $status_out = '';
            $from = date ("Y-m-d", strtotime("+1 day", strtotime($from)));
        }
        return response()->json(['status' => 200, 'values' =>$data]);
    }

    public function dataDetailPresences(Request $request) {
        $ora_id = $request->ora_id;
        $date = $request->date;
        
        // Check organization assignments
        $findOra = OrganizationAssignment::where([
            'id' => $ora_id
        ])->first();

        if (!$findOra) {
            return response()->json(['status' => 500, 'values' => 'No assignment found!']);
        }

        $findEwt = EmployeeWorktime::where('ora_id', $ora_id)
            ->where('valid_from', '<=', $date)
            ->where('valid_to', '>=', $date)
            ->first();

        if (!$findEwt) {
            return response()->json(['status' => 500, 'values' => 'Your worktime not found, please contact superior or HC!']);
        }

        $dayOfWeek = Carbon::parse($date)->dayOfWeek;

        $findWorktimeDetail = WorktimeDetail::where('worktime_id', $findEwt->worktime_id)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        $data = array();
        $data_presences = Presence::select('main-db.ms_employees.nrp', 
                    'main-db.ms_employees.full_name',
                    'trx_presences.check_type',
                    'trx_presences.presence_type',
                    'trx_presences.check_date',
                    'trx_presences.time_in_out',
                    'trx_presences.photo',
                    'trx_presences.longitude',
                    'trx_presences.latitude',
                    'trx_presences.reason',
                    'trx_presences.status'
                )
            ->join('main-db.ms_employees', 'trx_presences.employee_id', '=', 'main-db.ms_employees.id')
            ->where('trx_presences.ora_id', '=', $ora_id)
            ->where('trx_presences.check_date', '=', $date)
            ->where('trx_presences.status', '!=', 'rejected')
            ->where('wktDetail.day_of_week', $dayOfWeek)
            ->leftJoin('trx_employee_worktimes as empWkt', 'trx_presences.employee_worktime_id', '=', 'empWkt.id')
            ->leftJoin('main-db.trx_worktime_details as wktDetail', 'empWkt.worktime_id', '=', 'wktDetail.worktime_id')
            ->orderBy('trx_presences.id', 'asc')
            ->get()->toArray();

        return response()->json(['status' => 200, 'values' => $data_presences]);
        
    }

    public function exportDataPresences(Request $request) {
        $ora_id = $request->ora_id;
        $month = $request->month;
        $year = $request->year;
        $data = array();
        $time_in = '';
        $status_in = '';
        $time_out = '';
        $status_out = '';
        $from = $year.'-'.$month.'-01';

        switch ($month) {
            case 1:
                $string_time = 'January'.$year;
                break;
            case 2:
                $string_time = 'February'.$year;
                break;
            case 3:
                $string_time = 'March'.$year;
                break;
            case 4:
                $string_time = 'April'.$year;
                break;
            case 5:
                $string_time = 'May'.$year;
                break;
            case 6:
                $string_time = 'June'.$year;
                break;
            case 7:
                $string_time = 'July'.$year;
                break;
            case 8:
                $string_time = 'August'.$year;
                break;
            case 9:
                $string_time = 'September'.$year;
                break;
            case 10:
                $string_time = 'October'.$year;
                break;
            case 11:
                $string_time = 'November'.$year;
                break;
            default:
                $string_time = 'December'.$year;
                break;
        }

        $to = date('Y-m-t', strtotime($string_time));
        
        $get_data_emp = Employee::select('full_name', 'nrp', 'work_location_id', 'worktime_id', 'superior_id')
                                ->join('trx_organization_assignments', 'ms_employees.id', '=', 'trx_organization_assignments.employee_id')
                                ->join('ess-db.trx_employee_worktimes', 'trx_organization_assignments.id', '=', 'ess-db.trx_employee_worktimes.ora_id')
                                ->where('end_date', '=', null)
                                ->where('default_ora', '=', true)
                                ->where('trx_organization_assignments.id', '=', $ora_id)
                                ->first();

        $get_superior = Employee::select('full_name')
                                ->join('trx_organization_assignments', 'ms_employees.id', '=', 'trx_organization_assignments.employee_id')
                                ->where('trx_organization_assignments.id', '=', $get_data_emp->superior_id)
                                ->first();

        // print_r($get_data_emp); exit();
        $array_holiday = array();
        $holidays = Holiday::select('holiday_date')
                           ->where('work_location_id', '=', $get_data_emp->work_location_id)
                           ->whereDate('holiday_date','>=', $from)
                           ->whereDate('holiday_date','<=', $to)
                           ->get();
        
        foreach ($holidays as $holiday) {
            array_push($array_holiday, $holiday->holiday_date);
        }
        
        // return $worktime_data; 

        $dompdf = new Dompdf();
        
        // Mengambil HTML yang akan diubah menjadi PDF
        $html = "<head>
							<style type='text/css'>
							html{
								font-size:12px;
							}

							table {
							  border-collapse: collapse;
							  table-layout: auto;
  							  width: 700px !important;
  							  line-height: 1.5;
							}

							.bordered {
							  border: 1px dashed #d0d0d0;
							}

							.bottom_border{
								border: 1px dashed #d0d0d0;
								border-top-style: none;
								border-right-style: none;
								border-left-style: none;
							}

							.border_default tr td{
								border: 1px solid #d0d0d0;
							}

							.center{
								text-align: center !important;
							}

							.left{
								text-align: left !important;
							}

							.right{
								text-align: right !important;
							}

							img {
							  position: absolute;
							  width: 700px;
							  height: auto;
							  left: 0px;
							  top: 0px;
							  z-index: 99;
							  opacity : 0.4;
							}
							</style>
						</head>
						<table border='0'>
							<tr>
								<td colspan='3'><font style='font-size:14; font-weight:bold;'>Employee Time Card</span></td>
							</tr>
							<tr>
								<td>".$get_data_emp->nrp."</td>
								<td align='center'>".$get_data_emp->full_name."</td>
								<td align='right'>Generated from dikantor ".date('d/m/Y H:i:s')."</td>
							</tr>
						</table>
						<table class='bordered'>
							<tr style='font-weight:bold;text-align: center;' class='bordered'>
								<td class='bordered'>Weekday</td>
								<td class='bordered'>Date</td>
								<td class='bordered'>Day Type</td>
								<td class='bordered'>In</td>
								<td class='bordered'>Out</td>
								<td class='bordered'>Work</td>
								<td class='bordered'>Overtime</td>
								<td class='bordered'>Short</td>
								<td class='bordered'>Note</td>
							</tr>";

        

        

        
        while (strtotime($from) <= strtotime($to)) {
            $data_presences = Presence::select('check_type', 'time_in_out', 'status')
                                        ->where('check_date', '=', $from)
                                        ->where('ora_id', '=', $ora_id)
                                        ->where('status', '=', 'approved')
                                        ->get();
            
            $convert_date = date('w', strtotime($from));

            $worktime_datas = WorktimeDetail::select('day_of_week', 'time_in', 'time_out', 'time_start as break_start', 'time_end as break_end')
                                     ->leftJoin('trx_worktime_breaks', 'trx_worktime_details.id', '=', 'trx_worktime_breaks.worktime_detail_id')
                                     ->where('trx_worktime_details.worktime_id', '=', $get_data_emp->worktime_id)
                                     ->where('trx_worktime_details.day_of_week', '=', $convert_date)
                                     ->get();

            if ($data_presences) {
                foreach ($data_presences as $presences) {
                    if ($presences->check_type == 'Check-in') {
                        $time_in = $presences->time_in_out;
                        $status_in = $presences->status;
                    } else {
                        $time_out = $presences->time_in_out;
                        $status_out = $presences->status;
                    }
                }
            }

            $index = array_search($from, $array_holiday);

            if ($index !== false) {
                $type_date = "Offday";
            } else {
                if (count($worktime_datas) > 0) {
                    $type_date = "Workday";
                } else {
                    $type_date = "Offday";
                }
            }

            $time_in_clock = date('H:i:s', strtotime($time_in));
            $time_out_clock = date('H:i:s', strtotime($time_out));
            $rtn_worktime = '';
            $rtn_overtime = '';
            $rtn_short = '';

            $break = 0;

            $worktime_data_in = '';
            $worktime_data_out = '';

            if ($time_in != '' && $time_out != '') {
                foreach ($worktime_datas as $worktime_data) {
                    $worktime_data_in = $worktime_data->time_in;
                    $worktime_data_out = $worktime_data->time_out;
    
                    if ($worktime_data->break_start != '' && $worktime_data->break_end != '') {
                        list($h,$m) = explode(':',$worktime_data->break_start);
                        $time_1 = mktime($h,$m);
                        list($h,$m) = explode(':',$worktime_data->break_end);
                        $time_2 = mktime($h,$m);
                        $total_hour = ($time_2-$time_1)-$break;
                        $total_break= $total_hour/3600;
        
                        $break = $break + $total_break;
                    }
                }
    
                
                if ($time_in_clock <= $time_out_clock) {
                    if ($type_date == "Offday") {
                        list($h,$m) = explode(':',$time_in_clock);
                        $time_1 = mktime($h,$m);
                        list($h,$m) = explode(':',$time_out_clock);
                        $time_2 = mktime($h,$m);
                        if ($time_in_clock > date('H:i', strtotime('12:00'))) {
                            if ($time_out_clock < date('H:i', strtotime('12:00'))) {
                                list($h,$m) = explode(':', date('H:i', strtotime('23:59')));
                                $midnight = mktime($h,$m);
                                list($h,$m) = explode(':', date('H:i', strtotime('00:00')));
                                $at_midnight = mktime($h,$m);
                                $total_over = (($midnight-$time_1)+($time_2-$at_midnight))-$break+60;
                            } else {	
                                $total_over = ($time_2-$time_1)-$break;
                            }
                        } else{
                            if ($time_out_clock < date('H:i', strtotime('05:00'))) {
                                list($h,$m) = explode(':', date('H:i', strtotime('23:59')));
                                $midnight = mktime($h,$m);
                                list($h,$m) = explode(':', date('H:i', strtotime('00:00')));
                                $at_midnight = mktime($h,$m);
                                $total_over = (($midnight-$time_1)+($time_2-$at_midnight))-$break+60;
                            } else {	
                                $total_over = ($time_2-$time_1)-$break;
                            }
                        }
                        $overtime= $total_over/3600;		
                        $rtn_overtime = round($overtime,2);
                        $status_late = 0;
                    } else {
                        if ($worktime_data_in != '' && $worktime_data_out != '') {
                            $worktime_time_in = $worktime_data_in;
                            $worktime_time_out = $worktime_data_out;
            
                            list($h,$m) = explode(':',$worktime_time_in);
                            $time_1 = mktime($h,$m);
                            list($h,$m) = explode(':',$worktime_time_out);
                            $time_2 = mktime($h,$m);
                            $total_hour = ($time_2-$time_1);
                            $total_worktime= $total_hour/3600;		
                            $worktime_round = $total_worktime-$break;
                            
                            $status_over = 0; // digunakan untuk checking apakah memiliki overtime
                            $go_home = date('H:i:s', strtotime($worktime_time_out)); // membuat variable untuk digunakan untuk perhitungan ketika pulang dini hari
            
                            if($time_in_clock > date('H:i', strtotime($worktime_time_in))){ // checking ketika waktu masuk melebihi time in
                                $time_in_work = $time_in_clock;
                                $status_late = 1;
                            } else {
                                $time_in_work = $worktime_time_in;
                            }
            
                            if($time_out_clock < $go_home && $time_out_clock > date('H:i:s', strtotime($worktime_time_in))){ // checking ketika pulang lebih awal
                                $time_out_work = $time_out_clock;
                            } else {
                                $time_out_work = $go_home;
                                $status_over =$status_over + 1;
                            }
            
                            // proses penghitungan work
                            list($h,$m) = explode(':',$time_in_work);
                            $time_1 = mktime($h,$m);
                            list($h,$m) = explode(':',$time_out_work);
                            $time_2 = mktime($h,$m);
                            $total_work = ($time_2-$time_1);
                            $worktime= $total_work/3600;		
                            $rtn_worktime = $worktime-$break;
            
                            if ( $status_over == 1) {
                                list($h,$m) = explode(':',$time_out_clock);
                                $time_check_out = mktime($h,$m);
                                // proses ketika pulang hingga dini hari
                                if (stripos($worktime_data->name, 'night')) {
                                    if ($time_out_clock < date('H:i', strtotime('12:00'))) {
                                        list($h,$m) = explode(':',$go_home);
                                        $time_go_home = mktime($h,$m);
                                        list($h,$m) = explode(':', date('H:i', strtotime('00:00')));
                                        $at_midnight = mktime($h,$m);
                                        $total_over = ($time_check_out-$at_midnight)+60;
                                    } else {
                                        $total_over = ($time_check_out-$time_1)-($total_work+$break);
                                    }
                                } else {
                                    if ($time_out_clock < date('H:i', strtotime('05:00'))) {
                                        list($h,$m) = explode(':',$go_home);
                                        $time_go_home = mktime($h,$m);
                                        list($h,$m) = explode(':', date('H:i', strtotime('23:59')));
                                        $midnight = mktime($h,$m);
                                        list($h,$m) = explode(':', date('H:i', strtotime('00:00')));
                                        $at_midnight = mktime($h,$m);
                                        $total_over = ($midnight-$time_go_home)+($time_check_out-$at_midnight)+60;
                                    } else {
                                        list($h,$m) = explode(':',$worktime_time_out);
                                        $time_1 = mktime($h,$m);
                                        list($h,$m) = explode(':',$time_out_clock);
                                        $time_2 = mktime($h,$m);
                                        $total_over = ($time_2-$time_1);

                                        // $total_over = abs(($time_check_out-$time_1)-($total_work-($break*3600)));
                                    }
                                }
                                $overtime = $total_over/3600;
                                $rtn_overtime = round($overtime,2);
                            }
            
                            if ($rtn_worktime < $worktime_round) {
                                $total_late = ($worktime_round*3600)-($rtn_worktime*3600);
                                $late= $total_late/3600;		
                                $rtn_short = abs(round($late,2));
                            }
                        }
                    }
                }
            }
            
            if ($rtn_worktime <= 0) {
                $rtn_worktime = '';
            } else {
                $rtn_worktime = round($rtn_worktime,2);
            }
            
            if ($rtn_overtime <= 0) {
                $rtn_overtime = '';
            } else {
                $rtn_overtime = round($rtn_overtime,2);
            }
            
            if ($rtn_short <= 0) {
                $rtn_short = '';
            } else {
                $rtn_short = round($rtn_short,2);
            }

            if ($time_in != '') {
                 $time_in = date("d M Y, H:i", strtotime($time_in));
            }

            if ($time_out != '') {
                $time_out = date("d M Y, H:i", strtotime($time_out));
            }

            $html .= "<tr>";
            $html .= "<td class='bottom_border left'>".date("l", strtotime($from))."</td>";
            $html .= "<td class='bottom_border left'>".$from."</td>";
            $html .= "<td class='bottom_border left'>".$type_date."</td>";
            $html .= "<td class='bottom_border center'>".$time_in."</td>";
            $html .= "<td class='bottom_border center'>".$time_out."</td>";
            $html .= "<td class='bottom_border right'>".$rtn_worktime."</td>";
            $html .= "<td class='bottom_border right'>".$rtn_overtime."</td>";
            $html .= "<td class='bottom_border right'>".$rtn_short."</td>";
            $html .= "<td class='bottom_border center'></td>";
            $html .= "</tr>";
            

            $time_in = '';
            $time_out = '';
            $rtn_worktime = '';
            $rtn_overtime = '';
            $rtn_short = '';
            $break = 0;
            $time_in_clock = "";
            $time_out_clock = "";
            $from = date ("Y-m-d", strtotime("+1 day", strtotime($from)));
        }

        if ($get_superior) {
            $superior_name = $get_superior->full_name;
        } else {
            $superior_name = '( ..................... )';
        }
        
        $html .= "<table  class='no_border'>
                    <tr>
                        <td>Supervisor</td>
                        <td width='50%'></td>
                        <td style='white-space:nowrap'>".$superior_name."</td>
                    </tr>
                    <tr>
                        <td><br><br><br></td>
                    </tr>
                    <tr>
                        <td>Date:</td>
                        <td></td>
                        <td>Date:</td>
                    </tr>
                </table>";   
    
        // return $html;
        // Memuat HTML ke Dompdf
        $dompdf->loadHtml($html);
    
        // Render PDF
        $dompdf->render();
    
        // Mengirim file PDF sebagai respons
        return $dompdf->stream('generated-pdf.pdf');
        
    }

    public function save_to_webster($userId, $checkTime) {
        if (strpos($userId, 'PWST') !== false) {
            $replace_emp = str_replace('PWST', '8000', $userId);
        } else {
            if (strpos($userId, 'P') !== false) {
                $replace_emp = str_replace('P', '6', $userId);
            } else {
                $replace_emp = $userId;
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

    public function exportDataSunfish(Request $request){
        try {
            $userId = $request->attributes->get('userAuth');
            $columns = array('EmpNo', 'Date', 'Jam');
            $data = $request->all();

            $from = date('Y-m-d', strtotime('01-'.$data['month'].'-'.$data['year']));
            $nextMonth = date('Y-m-d', strtotime($from.' +1 Month'));
            $to = date('Y-m-d', strtotime($nextMonth.' -1 Day'));
            // return $from.' = '.$nextMonth.' = '.$to;

            // Construct your query
            $dataQuery = "
            SELECT
                    emp.`nrp`, presensi.`check_date`, presensi.`time_in_out`
                FROM
                    `ess-db`.`trx_presences` AS presensi
                JOIN
                    `main-db`.`ms_employees` AS emp ON presensi.`employee_id` = emp.`id`
                JOIN
                    `main-db`.`trx_organization_assignments` AS ora ON emp.`id` = ora.`employee_id`
                WHERE
                    default_ora = 1 
                    AND work_location_id = '".$data['work_location_id']."' 
                    AND end_date IS NULL
                    AND presensi.check_date BETWEEN '".$from."' AND '".$to."'
                ORDER BY
                    emp.`nrp` ASC, 
                    presensi.`check_date` ASC
            ";

            // Execute your query
            $dataPresensi = DB::connection('ess')->select($dataQuery);
            // return $dataPresensi;

            // Create a new Excel workbook and worksheet
            $workbook = new Spreadsheet();
            $worksheet = $workbook->getActiveSheet();

            $dataRows = [];
            $dataRows[] = $columns;
            
            foreach ($dataPresensi as $presensi) {
                $temp_data = array();
                $temp_data[] = $presensi->nrp;
                $temp_data[] = $presensi->check_date;
                $temp_data[] = date('H:i', strtotime($presensi->time_in_out));

                $dataRows[] = $temp_data;
            }


            $worksheet->fromArray($dataRows);
            // print_r($dataRows); exit();

            // Apply styles to the first row (header row)
            $headerStyle = [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => 'solid',
                    'startColor' => ['argb' => '87CEEB'], // Sky background color
                ],
            ];
            $worksheet->getStyle('A1:' . $worksheet->getHighestColumn() . '1')->applyFromArray($headerStyle);

            // Generate the Excel file buffer
            ob_start(); // Start output buffering
            $writer = IOFactory::createWriter($workbook, 'Xlsx');
            $writer->save('php://output');
            $excelData = ob_get_clean(); // Get the buffered output and clean the buffer

            // Set the response headers for file download
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename=Delivery Stages Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }
}
