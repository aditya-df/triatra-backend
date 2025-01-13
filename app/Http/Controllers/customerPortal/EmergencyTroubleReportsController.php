<?php

namespace App\Http\Controllers\customerPortal;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\DeliveryGood;
use App\Http\Models\GoodReceipt;
use App\Http\Models\SnLifeCycle;
use App\Http\Models\Installation;
use App\Http\Models\InstallationPhoto;
use App\Http\Models\DcReturn;
use App\Http\Models\DcReturnPhotos;
use App\Http\Models\Warranty;
use App\Http\Models\PeriodicalCheck;
use App\Http\Models\HmRecord;
use App\Http\Models\ETR;
use App\Http\Models\CauseOfFailure;
use App\Http\Models\EtrPhoto;
use App\Http\Models\EtrLog;
use App\Http\Models\SlaWarranty;
use App\Http\Models\ResolutionLog;
use App\Http\Models\Employee;
use App\Http\Models\UTSite;
use App\Http\Models\UserCore;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class EmergencyTroubleReportsController extends BaseController
{
    public function index(){    
        return "Welcome to API 2 Delivery Goods TRIATRA by SandiSinbi";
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
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers = '$value'";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date = '$value'";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname = '$value'";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name = '$value'";
                        }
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
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname LIKE '%$value%'";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname LIKE '%$value%'";
                        // } else 
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers LIKE '%$value%'";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date LIKE '%$value%'";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname LIKE '%$value%'";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname ILIKE '$value%'";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname ILIKE '$value%'";
                        // } else 
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers ILIKE '$value%'";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date ILIKE '$value%'";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname ILIKE '$value%'";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname ILIKE '%$value'";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname ILIKE '%$value'";
                        // } else 
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers ILIKE '%$value'";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date ILIKE '%$value'";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname ILIKE '%$value'";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname IS NULL";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname IS NULL";
                        // } else 
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers  IS NULL";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date  IS NULL";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname  IS NULL";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name  IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname IS NOT NULL";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname IS NOT NULL";
                        // } else 
                        if ($field == 'serial_numbers') {
                            $condition = "etrDelivery.serial_numbers  IS NOT NULL";
                        } else if($field == 'installation_date') {
                            $condition = "etrInstallation.installation_date  IS NOT NULL";
                        } else if($field == 'location_name') {
                            $condition = "deliveryLocation.sname  IS NOT NULL";
                        } else if($field == 'site_name') {
                            $condition = "deliverySite.site_name  IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    // if ($field == 'user_create') {
                    //     return "deliveryCreate.sname $operatorValue '$value'";
                    // } else if ($field == 'user_update') {
                    //     return "deliveryUpdate.sname $operatorValue '$value'";
                    // } else 
                    if ($field == 'serial_numbers') {
                        return "etrDelivery.serial_numbers $operatorValue '$value'";
                    } else if ($field == 'installation_date') {
                        return "etrInstallation.installation_date $operatorValue '$value'";
                    } else if ($field == 'location_name') {
                        return "deliveryLocation.sname $operatorValue '$value'";
                    } else if ($field == 'site_name') {
                        return "deliverySite.site_name $operatorValue '$value'";
                    } else {
                        return "trx_etr_forms.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    public function showAllTable(Request $request)
    {
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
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
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id"
            . ($whereCondition ? ' WHERE ' . $whereCondition : '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
        SELECT
            trx_etr_forms.*, 
            etrInstallation.installation_date,
            etrDelivery.serial_numbers,
            deliveryLocation.sname as location_name,
            deliverySite.site_name 
        FROM
            trx_etr_forms
        LEFT JOIN
            trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
        LEFT JOIN
            trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
        LEFT JOIN
            `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
        LEFT JOIN
            `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id"
            . ($whereCondition ? ' WHERE ' . $whereCondition : '') . "
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;
        ";  

        $data = DB::connection('core-slave')->select($dataQuery);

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

    public function showUnits(Request $request)
    {
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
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
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            WHERE
                etrDelivery.business_type = 'Unit' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_etr_forms.*, 
                etrInstallation.installation_date,
                etrDelivery.serial_numbers,
                deliveryLocation.sname as location_name,
                deliverySite.site_name, 
                resolutionLogs.resolution_status
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            LEFT JOIN (
                SELECT
                    MAX(id) AS max_resolution_id,
                    etr_form_id,
                    MAX(`status`) AS resolution_status
                FROM
                    trx_resolution_logs
                GROUP BY
                    etr_form_id
            ) AS maxResolution ON trx_etr_forms.id = maxResolution.etr_form_id
            LEFT JOIN (
                SELECT
                    id AS max_resolution_id,
                    etr_form_id,
                    `status` AS resolution_status
                FROM
                    trx_resolution_logs
            ) AS resolutionLogs ON maxResolution.max_resolution_id = resolutionLogs.max_resolution_id
            WHERE
                etrDelivery.business_type = 'Unit' " . ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('core-slave')->select($dataQuery);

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

    public function showParts(Request $request)
    {
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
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
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            WHERE
                etrDelivery.business_type = 'Part' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_etr_forms.*, 
                etrInstallation.installation_date,
                etrDelivery.serial_numbers,
                deliveryLocation.sname as location_name,
                deliverySite.site_name, 
                resolutionLogs.resolution_status
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            LEFT JOIN (
                SELECT
                    MAX(id) AS max_resolution_id,
                    etr_form_id,
                    MAX(`status`) AS resolution_status
                FROM
                    trx_resolution_logs
                GROUP BY
                    etr_form_id
            ) AS maxResolution ON trx_etr_forms.id = maxResolution.etr_form_id
            LEFT JOIN (
                SELECT
                    id AS max_resolution_id,
                    etr_form_id,
                    `status` AS resolution_status
                FROM
                    trx_resolution_logs
            ) AS resolutionLogs ON maxResolution.max_resolution_id = resolutionLogs.max_resolution_id
            WHERE
                etrDelivery.business_type = 'Part' " . ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('core-slave')->select($dataQuery);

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

    public function showReman(Request $request)
    {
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
        
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
            ],
            // Add more related models and fields as needed
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $firstWhere = '';
        
        // Find config if special user
        $configSpecialUser = SystemConfig::where('id', 32)->first();
        if (!$configSpecialUser) {
            return response()->json(['status' => 500, 'values' => 'Config (Person allow to see all transaction data (TBR)) is missing. Please contact IT!']);
        }

        $specialUserArray = explode(',', $configSpecialUser->value);
        // Check if $empId exists in the array
        if (in_array($findEmployee->id, $specialUserArray)) {
            // do nothing
        } else {
            // Find config to see all data
            $configAllowSeeAll = SystemConfig::where('id', 26)->first();
            if (!$configAllowSeeAll) {
                return response()->json(['status' => 500, 'values' => 'Config allow location is missing. Please contact IT!']);
            }

            if ($configAllowSeeAll->value != $findOra->work_location_id) {
                $firstWhere = " AND etrDelivery.work_location_id = " . $findOra->work_location_id;
            }
        }
           

        // Build the custom SQL query for count
        $countQuery = "
            SELECT
                COUNT(*) AS total
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            WHERE
                etrDelivery.business_type = 'Switching' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_etr_forms.*, 
                etrInstallation.installation_date,
                etrDelivery.serial_numbers,
                deliveryLocation.sname as location_name,
                deliverySite.site_name, 
                resolutionLogs.resolution_status
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            LEFT JOIN (
                SELECT
                    MAX(id) AS max_resolution_id,
                    etr_form_id,
                    MAX(`status`) AS resolution_status
                FROM
                    trx_resolution_logs
                GROUP BY
                    etr_form_id
            ) AS maxResolution ON trx_etr_forms.id = maxResolution.etr_form_id
            LEFT JOIN (
                SELECT
                    id AS max_resolution_id,
                    etr_form_id,
                    `status` AS resolution_status
                FROM
                    trx_resolution_logs
            ) AS resolutionLogs ON maxResolution.max_resolution_id = resolutionLogs.max_resolution_id
            WHERE
                etrDelivery.business_type = 'Switching' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . "
            ORDER BY
                trx_etr_forms.updated_at DESC
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('core-slave')->select($dataQuery);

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

    public function showBackup(Request $request)
    {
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
        
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
            ],
            // Add more related models and fields as needed
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        // Find config ato see all data
        $configAllowSeeAll = SystemConfig::where('id', 26)->first();
        if (!$configAllowSeeAll) {
            return response()->json(['status' => 500, 'values' => 'Config allow location is missing. Please contact IT!']);
        }

        $firstWhere = '';
        if ($configAllowSeeAll->value != $findOra->work_location_id) {
            $firstWhere = " AND etrDelivery.work_location_id = " . $findOra->work_location_id;
        }
           

        // Build the custom SQL query for count
        $countQuery = "
            SELECT
                COUNT(*) AS total
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            WHERE
                etrDelivery.business_type = 'Backup Product' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_etr_forms.*, 
                etrInstallation.installation_date,
                etrDelivery.serial_numbers,
                deliveryLocation.sname as location_name,
                deliverySite.site_name, 
                resolutionLogs.resolution_status
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            LEFT JOIN (
                SELECT
                    MAX(id) AS max_resolution_id,
                    etr_form_id,
                    MAX(`status`) AS resolution_status
                FROM
                    trx_resolution_logs
                GROUP BY
                    etr_form_id
            ) AS maxResolution ON trx_etr_forms.id = maxResolution.etr_form_id
            LEFT JOIN (
                SELECT
                    id AS max_resolution_id,
                    etr_form_id,
                    `status` AS resolution_status
                FROM
                    trx_resolution_logs
            ) AS resolutionLogs ON maxResolution.max_resolution_id = resolutionLogs.max_resolution_id
            WHERE
                etrDelivery.business_type = 'Backup Product' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . "
            ORDER BY
                trx_etr_forms.updated_at DESC
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('core-slave')->select($dataQuery);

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
    
    public function showService(Request $request)
    {
        // Extract request data
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();
        $page = $requestData['page'] ?? 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ??'id';
        $sortVal = $requestData['sortVal'] ??'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'id' => null,
            'serial_numbers' => null,
            'unit_model' => null,
            'material_number' => null,
            'material_desc' => null,
            'batch' => null,
            'work_location_id' => null,
            'location_name' => null,
            'transaction_type' => null,
            'rfu_date' => null,
            'po_customer' => null,
            'delivery_order' => null,
            'gi_date' => null,
            'shipment_no' => null,
            'sold_to_party' => null,
            'ship_to_party' => null,
            'latest_stage' => null,
            'ut_site_id' => null,
            'lifetime' => null,
            'status' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null,
            // 'user_create' => null,
            // 'user_update' => null,
        ];

        $related = [
            // [
            //     'model' => 'users',
            //     'fields' => ['user_create', 'user_update'],
            // ],
            // [
            //     'model' => 'employees',
            //     'fields' => ['employee_name', 'nrp'],
            // ],
            [
                'model' => 'SN Monitoring',
                'fields' => ['serial_numbers'],
            ],
            [
                'model' => 'Installation',
                'fields' => ['installation_date'],
            ],
            [
                'model' => 'location',
                'fields' => ['location_name'],
            ],
            [
                'model' => 'UT site',
                'fields' => ['site_name'],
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
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            WHERE
                etrDelivery.business_type = 'Service' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_etr_forms.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_etr_forms.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_etr_forms.*, 
                etrInstallation.installation_date,
                etrDelivery.serial_numbers,
                deliveryLocation.sname as location_name,
                deliverySite.site_name, 
                resolutionLogs.resolution_status
            FROM
                trx_etr_forms
            LEFT JOIN
                trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
            LEFT JOIN
                trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
            LEFT JOIN (
                SELECT
                    MAX(id) AS max_resolution_id,
                    etr_form_id,
                    MAX(`status`) AS resolution_status
                FROM
                    trx_resolution_logs
                GROUP BY
                    etr_form_id
            ) AS maxResolution ON trx_etr_forms.id = maxResolution.etr_form_id
            LEFT JOIN (
                SELECT
                    id AS max_resolution_id,
                    etr_form_id,
                    `status` AS resolution_status
                FROM
                    trx_resolution_logs
            ) AS resolutionLogs ON maxResolution.max_resolution_id = resolutionLogs.max_resolution_id
            WHERE
                etrDelivery.business_type = 'Service' " . ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . "
            ORDER BY
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;
        ";

        $data = DB::connection('core-slave')->select($dataQuery);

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

    public function findOne(Request $request, $id)
    {
        try {
            $result = ETR::select('trx_etr_forms.*', 'etrInstall.installation_date', 'etrDelivery.serial_numbers', 'deliveryLocation.sname as location_name', 'deliverySite.site_name')
                ->where('trx_etr_forms.id', $id)
                ->leftJoin('trx_installations as etrInstall', 'trx_etr_forms.installation_id', '=', 'etrInstall.id')
                ->leftJoin('trx_delivered_goods as etrDelivery', 'etrInstall.delivered_good_id', '=', 'etrDelivery.id')
                ->leftJoin('main-db.ms_work_locations as deliveryLocation', 'etrDelivery.work_location_id', '=', 'deliveryLocation.id')
                ->leftJoin('ms_ut_sites as deliverySite', 'etrDelivery.ut_site_id', '=', 'deliverySite.id')
                ->first();
                
            $cof = CauseOfFailure::where(
                'etr_form_id', $id,
            )->orderBy('id', 'asc')->get();

            $ep = EtrPhoto::where(
                'etr_form_id', $id,
            )->orderBy('id', 'asc')->get();

            $el = EtrLog::where(
                'etr_form_id', $id,
            )->orderBy('id', 'asc')->get();

            $rl = ResolutionLog::where(
                'etr_form_id', $id,
            )->orderBy('id', 'asc')->get();

            $currectResolution = ResolutionLog::where(
                'etr_form_id', $id,
            )->orderBy('id', 'desc')->first();

            $currStat = 'nothing';
            if($currectResolution) {
                $currStat = $currectResolution->status;
            }

            $deliveryGoods = null;
            $findPeriodical = null;
            $findHm = null;
            $receipt = null;
            $installPhoto = null;
            $warranty = null;
            $dcr = null;
            $dcrDetail = null;

            $findInstallation = Installation::where(
                'id', $result->installation_id
            )->orderBy('id', 'desc')->first();
            
            $receipt = GoodReceipt::where(
                'delivered_good_id', $findInstallation->delivered_good_id,
            )->orderBy('id', 'asc')->get();

            if ($findInstallation) {
                $deliveryGoods = DeliveryGood::where(
                    'id', $findInstallation->delivered_good_id,
                )->orderBy('id', 'asc')->get();

                $findPeriodical = PeriodicalCheck::where(
                    'installation_id', $findInstallation->id,
                )->orderBy('id', 'asc')->get();
    
                $findHm = HmRecord::where(
                    'installation_id', $findInstallation->id,
                )->orderBy('id', 'asc')->get();
                
                $installPhoto = InstallationPhoto::where(
                    'installation_id', $findInstallation->id,
                )->orderBy('id', 'asc')->get();
                
                $warranty = Warranty::where(
                    'id', $findInstallation->std_warranty_id,
                )->orderBy('id', 'asc')->first();
                
                $dcr = DcReturn::where(
                    'delivered_good_id', $id,
                )->orderBy('id', 'asc')->first();
                
                $dcrDetail = null;
                if ($dcr) {
                    $dcrDetail = DcReturnPhotos::where(
                        'dc_return_id', $dcr->id,
                    )->orderBy('id', 'asc')->get();
                }
            }

            if ($result) {
                return response()->json(['status' => 200, 'values' => ['detail'=> $result, 'cause'=> $cof, 'photo'=> $ep, 'etr_log' => $el, 'resolution' => $rl, 'status_resolution' => $currStat, 'installation' => $findInstallation, 'periodical'=> $findPeriodical, 'hm'=> $findHm, 'receipt' => $receipt, 'installPhoto' => $installPhoto, 'warranty' => $warranty, 'dcReturn' => $dcr, 'dcReturnPhotos' => $dcrDetail, 'deliveryGoods' => $deliveryGoods ]]);
            } else {
                return response()->json(['status' => 500, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $pagination = $request->input('pagination');
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ?? 'asc';
            $filters = $pagination['filters'] ?? null;
            $type = $pagination['type'];

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = buildCustomWhereClause($filterObj);
            }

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
    
                $firstWhere = '';
            
                // Find config if special user
                $configSpecialUser = SystemConfig::where('id', 32)->first();
                if (!$configSpecialUser) {
                    return response()->json(['status' => 500, 'values' => 'Config (Person allow to see all transaction data (MSN)) is missing. Please contact IT!']);
                }
        
                $specialUserArray = explode(',', $configSpecialUser->value);
                // Check if $empId exists in the array
                if (in_array($findEmployee->id, $specialUserArray)) {
                    // do nothing
                } else {
                    // Find config to see all data
                    $configAllowSeeAll = SystemConfig::where('id', 26)->first();
                    if (!$configAllowSeeAll) {
                        return response()->json(['status' => 500, 'values' => 'Config allow location is missing. Please contact IT!']);
                    }
        
                    if ($configAllowSeeAll->value != $findOra->work_location_id) {
                        $firstWhere = " AND trx_delivered_goods.work_location_id = " . $findOra->work_location_id;
                    }
                }
    
                $dataQuery = "
                SELECT
                    trx_etr_forms.*, 
                    deliveryLocation.sname AS site_triatra,
                    etrDelivery.created_at AS submitted_at,
                    etrDelivery.serial_numbers,
                    etrDelivery.material_number,
                    etrDelivery.material_desc,
    
                    createdByUser.name AS created_by_name,
            
                    etrLogValidated.remark AS validated_remark,
                    etrLogTechnicalDecision.remark AS technical_decision_remark,
                    etrLogClosed.remark AS closed_remark,
                    etrLogFinalDecision.remark AS final_decision_remark,
            
                    etrLogValidated.created_at AS validated_date,
                    etrLogResolution.created_at AS resolution_date,
                    etrLogTechnicalDecision.created_at AS technical_decision_date,
                    etrLogClosed.created_at AS closed_date,
                    etrLogFinalDecision.created_at AS final_decision_date
            
                FROM
                    trx_etr_forms
                LEFT JOIN
                    trx_installations AS etrInstallation ON trx_etr_forms.installation_id = etrInstallation.id
                LEFT JOIN
                    trx_delivered_goods AS etrDelivery ON etrInstallation.delivered_good_id = etrDelivery.id
                LEFT JOIN
                    `main-db`.ms_work_locations AS deliveryLocation ON etrDelivery.work_location_id = deliveryLocation.id
                LEFT JOIN
                    `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
                LEFT JOIN
                    `core-db`.users AS createdByUser ON trx_etr_forms.created_by = createdByUser.id
    
            
                LEFT JOIN (
                    SELECT
                        etr_form_id,
                        MAX(id) AS max_id
                    FROM
                        trx_etr_logs
                    WHERE
                        status = 'validated'
                    GROUP BY
                        etr_form_id
                ) AS validatedLog ON trx_etr_forms.id = validatedLog.etr_form_id
                LEFT JOIN trx_etr_logs AS etrLogValidated ON validatedLog.max_id = etrLogValidated.id
            
                LEFT JOIN (
                    SELECT
                        etr_form_id,
                        MAX(id) AS max_id
                    FROM
                        trx_etr_logs
                    WHERE
                        status = 'resolution'
                    GROUP BY
                        etr_form_id
                ) AS resolutionLog ON trx_etr_forms.id = resolutionLog.etr_form_id
                LEFT JOIN trx_etr_logs AS etrLogResolution ON resolutionLog.max_id = etrLogResolution.id
            
                LEFT JOIN (
                    SELECT
                        etr_form_id,
                        MAX(id) AS max_id
                    FROM
                        trx_etr_logs
                    WHERE
                        status = 'technical_decision'
                    GROUP BY
                        etr_form_id
                ) AS technicalDecisionLog ON trx_etr_forms.id = technicalDecisionLog.etr_form_id
                LEFT JOIN trx_etr_logs AS etrLogTechnicalDecision ON technicalDecisionLog.max_id = etrLogTechnicalDecision.id
            
                LEFT JOIN (
                    SELECT
                        etr_form_id,
                        MAX(id) AS max_id
                    FROM
                        trx_etr_logs
                    WHERE
                        status = 'closed'
                    GROUP BY
                        etr_form_id
                ) AS closedLog ON trx_etr_forms.id = closedLog.etr_form_id
                LEFT JOIN trx_etr_logs AS etrLogClosed ON closedLog.max_id = etrLogClosed.id
            
                LEFT JOIN (
                    SELECT
                        etr_form_id,
                        MAX(id) AS max_id
                    FROM
                        trx_etr_logs
                    WHERE
                        status = 'final_decision'
                    GROUP BY
                        etr_form_id
                ) AS finalDecisionLog ON trx_etr_forms.id = finalDecisionLog.etr_form_id
                LEFT JOIN trx_etr_logs AS etrLogFinalDecision ON finalDecisionLog.max_id = etrLogFinalDecision.id
                WHERE
                    etrDelivery.business_type = '" . $type . "' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
                ORDER BY
                    $sortCol $sortVal
            ";
            
                $trxData = DB::connection('core-slave')->select($dataQuery);
        
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
        
                $headerColumns = [
                    'id', 'created_at', 'site_triatra', 'submitted_at', 'etr_no', 'latest_status', 'serial_numbers', 'material_number', 'material_desc',
                    'created_by_name', 'reported_by', 'job_position', 'trouble_date', 'trouble_hm', 'trouble_km', 'lifetime_comp', 'symptom', 'unit_condition',
                    'analysis', 'part_no_caused', 'correction_made', 'conclusion', 'etr_attachment', 'validated_date', 'validated_remark',
                    'sro_warranty', 'resolution', 'resolution_date', 'resolution_remark', 'resolution_progress', 'technical_decision', 'technical_decision_date',
                    'technical_decision_remark', 'tfr_attachment', 'final_decision', 'final_decision_date', 'final_decision_remark', 'backup_product_id', 'po_backup_date',
                    'po_backup', 'po_backup_date', 'po_backup_evidence', 'closed_date', 'closed_remark'
                ];
        
                // Set header row
                $headerRow = 1;
                $columnIndex = 1;
                foreach ($headerColumns as $columnName) {
                    $cell = $sheet->getCellByColumnAndRow($columnIndex, $headerRow);
                    $cell->setValue($columnName);
    
                    // Set background color for the header row
                    $style = $cell->getStyle();
                    $style->getFill()->setFillType(Fill::FILL_SOLID);
                    $style->getFill()->getStartColor()->setARGB('FFA0A0A0');
    
                    $columnIndex++;
                }
    
                // Add data rows based on the defined header order
                $dataRow = $headerRow + 1;
                foreach ($trxData as $rowData) {
                    $columnIndex = 1; // Reset column index for each row
                    foreach ($headerColumns as $columnName) {
                        $cell = $sheet->getCellByColumnAndRow($columnIndex, $dataRow);
                        
                        // Set the value from the row data, ensuring to skip any columns that don't exist
                        if (property_exists($rowData, $columnName)) {
                            $cell->setValue($rowData->{$columnName});
                        } else {
                            $cell->setValue('');
                        }
    
                        $columnIndex++;
                    }
                    $dataRow++;
                }
    
        
                ob_start(); 
                $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
                $writer->save('php://output');
                $excelData = ob_get_clean();
        
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename=Trouble_Summary.xlsx');
                header('Cache-Control: max-age=0');
        
                return response($excelData);
            } catch (\Exception $error) {
                return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
            }
        }
    
    

    public function etrValidation(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core-master');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            // Create a new presence code record
            $sla = SlaWarranty::where('trouble_status', 'validated')->first();
            $now = Carbon::now();
            $now->setTime($now->hour, 0, 0);
            $now->addHours($sla->sla_hour);

            DB::beginTransaction();
            
            $newData = new EtrLog;
            $newData->etr_form_id = $requestData['id'];
            if ($requestData['valid']) {
                $newData->status = 'validated';
            } else {
                $newData->status = 'not_valid';
            }
            $newData->remark = $requestData['remark'];
            $newData->due_date = $now;
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();

            // Update the existing presence code record
            $existingData = ETR::findOrFail($requestData['id']);
            $partOfBodyMail = '';

            if ($requestData['valid']) {
                $existingData->latest_status = 'validated';
                $partOfBodyMail = 'telah <b>disetujui</b>';
                // return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!']);
            } else {
                $existingData->latest_status = 'not_valid';
                $partOfBodyMail = 'telah <b>tidak disetujui</b>';
            }
            $existingData->sla_warranty_id = $sla->id;
            $existingData->sro_warranty = $requestData['sro'];
            $existingData->due_date = $now;  
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;

            $existingData->save();

            DB::commit();

            $today = Carbon::createFromFormat('Y-m-d', $currentDate);
            $formattedDate = $today->format('j F Y');

            $ETRData = ETR::where('id', $requestData['id'])->first();

            $installationData = Installation::where('id', $ETRData->installation_id)->first();

            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
            $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
            $POCustDate = $POCust->format('j F Y');
            $dueDateNew = $now->format('j F Y H:i');

            $findAllEmailTarget = UserCore::select('users.email')
                ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                ->get();   
            
            $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

            if ($requestData['valid']) {
                $update_lifetime = DeliveryGood::find($installationData->delivered_good_id);
                $update_lifetime->lifetime = $ETRData->lifetime_comp;
                $update_lifetime->updated_by = $userId;
                $update_lifetime->save();
                
                $bodyMail = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                        <p>Salam Hangat Customer,</p>

                        <p>Trouble Report dengan No \"$ETRData->etr_no\" berikut sudah Kami validasi dan segera akan kami infokan resolusinya maksimal di tanggal \"$dueDateNew\"</p>

                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material No</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                                <td style='padding: 10px; text-align: left;'>$POCustDate</td>
                            </tr>
                        </table>

                        <p>Trouble Report bisa dimonitoring pada Halaman <b>Customer Portal - Trouble Report</b></p>

                        <p>Terima kasih dan Salam Hormat,</p>

                        <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                    </div>
                ";
            } else {
                $bodyMail = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                        <p>Salam Hangat Customer,</p>

                        <p>Mohon maaf sebelumnya,</p>

                        <p>Trouble Report dengan No \"$ETRData->etr_no\" belum lengkap dengan keterangan berikut \"<b>$newData->remark</b>\"</p>

                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material No</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                                <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                                <td style='padding: 10px; text-align: left;'>$POCustDate</td>
                            </tr>
                        </table>

                        <p>Silahkan lakukan revisi Trouble Report pada Halaman <b>Customer Portal - Trouble Report</b></p>

                        <p>Terima kasih dan Salam Hormat,</p>

                        <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                    </div>
                ";
            }            
            
             // Find the first existing employee by ascending ID
            $employee = Employee::orderBy('id', 'desc')->first();

            if (!$employee) {
                Log::error('Failed to find any employee in the database');
                return response()->json(['error' => 'Employee not found'], 404);
            }
            
            $mailList = '';
            foreach ($findAllEmailTarget as $index => $mail) {
                // Add a semicolon if this is not the first email
                if ($index > 0) {
                    $mailList .= ';';
                }
                
                // Append each email to the $mailList string
                $mailList .= $mail->email;
            }           

            // send mail
            $data = [
                'email_target' => $mailList,
                'subject' => 'Feedback Trouble Report: ' . $ETRData->etr_no,
                'email_body' => $bodyMail,
                'source' => 'Customer Portal MSN',
                'user_id_target' => $employee->user->id,
                'email_type' => 'dikantor',
            ];
        
            $options = [
                CURLOPT_URL => $url,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
            ];
        
            $curl = curl_init();
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
        
            // Check the HTTP status code
            $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        
            // Handle the result based on the HTTP status code
            if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                // Success
                // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
            } else {
                // Error
                // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
            }
        
            curl_close($curl);
            return response()->json(['status' => 200, 'values' => 'Success update data!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function submitResolution(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core-master');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            $sla = SlaWarranty::where('trouble_status', 'resolution')->first();

            // Create a new presence code record
            DB::beginTransaction();

            $newData = new EtrLog;
            $newData->etr_form_id = $requestData['id'];
            $newData->status = 'resolution';
            $newData->remark = $requestData['remark'];
            $newData->due_date = $requestData['due'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();
            
            $newData2 = new ResolutionLog;
            $newData2->etr_form_id = $requestData['id'];
            $newData2->status = 'Open';
            $newData2->remark = $requestData['remark'];
            $newData2->created_by = $userId;
            $newData2->created_at = $currentDateTime;
            $newData2->updated_at = $currentDateTime;
            $newData2->save();

            // Update the existing presence code record
            $existingData = ETR::findOrFail($requestData['id']);

            $existingData->resolution = $requestData['resolution'];
            $existingData->latest_status = 'resolution';
            $existingData->resolution_progress = 'open';
            $existingData->due_date = $requestData['due'];
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;

            $existingData->save();

            DB::commit();

            $today = Carbon::createFromFormat('Y-m-d', $currentDate);
            $formattedDate = $today->format('j F Y');

            $ETRData = ETR::where('id', $requestData['id'])->first();

            $installationData = Installation::where('id', $ETRData->installation_id)->first();

            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
            $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
            $POCustDate = $POCust->format('j F Y');
            $now = Carbon::createFromFormat('Y-m-d H:i', $requestData['due']);
            $dueDateNew = $now->format('j F Y H:i');

            $findAllEmailTarget = UserCore::select('users.email')
                ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                ->get();   
            
            $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

            $resulusinya = $requestData['resolution'];

            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                    <p>Salam Hangat Customer,</p>

                    <p>Berikut Resolusi yang akan kami lakukan atas Trouble Report dengan No  \"$ETRData->etr_no\" berikut</p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Action</th>
                            <td style='padding: 10px; text-align: left;'>$existingData->resolution</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Progress</th>
                            <td style='padding: 10px; text-align: left;'>Open</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Est. Resolved Date</th>
                            <td style='padding: 10px; text-align: left;'>$dueDateNew</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Remark </th>
                            <td style='padding: 10px; text-align: left;'>$newData2->remark</td>
                        </tr>
                    </table>

                    <p><u>Informasi Produk</u></p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material No</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                            <td style='padding: 10px; text-align: left;'>$POCustDate</td>
                        </tr>
                    </table>

                    <p>Trouble Report bisa dimonitoring pada Halaman <b>Customer Portal - Trouble Report</b></p>

                    <p>Terima kasih dan Salam Hormat,</p>

                    <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                </div>
            ";

             // Find the first existing employee by ascending ID
             $employee = Employee::orderBy('id', 'desc')->first();

             if (!$employee) {
                 Log::error('Failed to find any employee in the database');
                 return response()->json(['error' => 'Employee not found'], 404);
             }
            
            $mailList = '';
            foreach ($findAllEmailTarget as $index => $mail) {  
                // Add a semicolon if this is not the first email
                if ($index > 0) {
                    $mailList .= ';';
                }

                // Append each email to the $mailList string
                $mailList .= $mail->email;
            }           

            // send mail
            $data = [
                'email_target' => $mailList,
                'subject' => 'RESOLUTION for Trouble ID: ' . $ETRData->etr_no,
                'email_body' => $bodyMail,
                'source' => 'Customer Portal MSN',
                'user_id_target' => $employee->user->id,
                'email_type' => 'dikantor',
            ];
        
            $options = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
            ];
        
            $curl = curl_init();
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
        
            // Check the HTTP status code
            $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        
            // Handle the result based on the HTTP status code
            if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                // Success
                // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
            } else {
                // Error
                // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
            }
        
            curl_close($curl);
            return response()->json(['status' => 200, 'values' => 'Success update data!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function submitProgressResolution(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            DB::beginTransaction();
            
            $newData = new ResolutionLog;
            $newData->etr_form_id = $requestData['id'];
            $newData->status = $requestData['status'];
            $newData->remark = $requestData['remark'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();

            // Update the existing presence code record
            $existingData = ETR::findOrFail($requestData['id']);
            $existingData->resolution_progress = $requestData['status'];
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;
            $existingData->save();
            
            DB::commit();

            $today = Carbon::createFromFormat('Y-m-d', $currentDate);
            $formattedDate = $today->format('j F Y');

            $ETRData = ETR::where('id', $requestData['id'])->first();

            $installationData = Installation::where('id', $ETRData->installation_id)->first();

            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
            $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
            $POCustDate = $POCust->format('j F Y');
            $now = Carbon::createFromFormat('Y-m-d H:i:s', $existingData->due_date);
            $dueDateNew = $now->format('j F Y H:i');

            $findAllEmailTarget = UserCore::select('users.email')
                ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                ->get();   
            
            $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

            $resulusinya = $requestData['status'];

            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                    <p>Salam Hangat Customer,</p>

                    <p>Kami Sampaikan bahwa Trouble ID: <b>$ETRData->etr_no</b> dengan detail seperti berikut</p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Action</th>
                            <td style='padding: 10px; text-align: left;'>$existingData->resolution</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Progress</th>
                            <td style='padding: 10px; text-align: left;'>$resulusinya</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Est. Resolved Date</th>
                            <td style='padding: 10px; text-align: left;'>$dueDateNew</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Remark </th>
                            <td style='padding: 10px; text-align: left;'>$newData->remark</td>
                        </tr>
                    </table>

                    <p><u>Informasi Produk</u></p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material No</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                            <td style='padding: 10px; text-align: left;'>$POCustDate</td>
                        </tr>
                    </table>

                    <p>Trouble Report bisa dimonitoring pada Halaman <b>Customer Portal - Trouble Report</b></p>

                    <p>Terima kasih dan Salam Hormat,</p>

                    <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                </div>
            ";

             // Find the first existing employee by ascending ID
             $employee = Employee::orderBy('id', 'desc')->first();

             if (!$employee) {
                 Log::error('Failed to find any employee in the database');
                 return response()->json(['error' => 'Employee not found'], 404);
             }
            
            $mailList = '';
            foreach ($findAllEmailTarget as $index => $mail) {
                // Add a semicolon if this is not the first email
                if ($index > 0) {
                    $mailList .= ';';
                }

                // Append each email to the $mailList string
                $mailList .= $mail->email;
            }           

            // send mail
            $data = [
                'email_target' => $mailList,
                'subject' => $resulusinya . ' for Trouble ID: ' . $ETRData->etr_no,
                'email_body' => $bodyMail,
                'source' => 'Customer Portal MSN',
                'user_id_target' => $employee->user->id,
                'email_type' => 'dikantor',
            ];
        
            $options = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
            ];
        
            $curl = curl_init();
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
        
            // Check the HTTP status code
            $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        
            // Handle the result based on the HTTP status code
            if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                // Success
                // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
            } else {
                // Error
                // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
            }
        
            curl_close($curl);

            return response()->json(['status' => 200, 'values' => 'Success add Data.']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        }
    }

    public function submitTechnicalDecision(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        if ($request->hasFile('pdf')) {
            $pdf = $request->file('pdf');
            $pdfName = $userId . '-' . time() . '_' . uniqid() . '.pdf'; // Assuming PDF extension
            $pdfPath = app()->basePath('public/uploads/technical_desicion') . '/' . $pdfName;
            // Move the uploaded PDF to the specified path
            $pdf->move(app()->basePath('public/uploads/technical_desicion'), $pdfName);

            try {
                DB::beginTransaction();

                $newData = new EtrLog;
                $newData->etr_form_id = $requestData['id'];
                $newData->status = 'technical_decision';
                $newData->remark = $requestData['remark'];
                $newData->due_date = $requestData['due'];
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();
                
                $existingData = ETR::findOrFail($requestData['id']);
                $existingData->technical_decision = $requestData['technical_decision'];
                $existingData->latest_status = 'technical_decision';
                $existingData->due_date = $requestData['due'];
                $existingData->tfr_attachment = $pdfName;
                $existingData->updated_by = $userId;
                $existingData->updated_at = $currentDateTime;
                $existingData->save();

                DB::commit();

                $ETRData = ETR::where('id', $requestData['id'])->first();
                $installationData = Installation::where('id', $ETRData->installation_id)->first();
                $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
                $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
                $POCustDate = $POCust->format('j F Y');
                $now = Carbon::createFromFormat('Y-m-d H:i', $requestData['due']);
                $dueDateNew = $now->format('j F Y H:i');

                $findAllEmailTarget = UserCore::select('users.email')
                    ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                    ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                    ->get();   
                
                $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

                $bodyMail = "
                     <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                            <p style='font-size: 16px; line-height: 1.5;'>Salam Hangat Customer,</p>

                            <p style='font-size: 16px; line-height: 1.5;'>Berikut keputusan Triatra terkait Trouble Report dengan No <strong> \"$ETRData->etr_no\"</strong> berikut:</p>

                        <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>
                            <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                                <tr>
                                    <th style='background-color: #f9f9f9; padding: 12px; text-align: left; width: 200px; font-size: 14px;'>Technical Decision</th>
                                    <td style='background-color: #f9f9f9; padding: 12px; text-align: left; font-size: 14px;'>$existingData->technical_decision</td>
                                </tr>
                                <tr>
                                    <th style='padding: 12px; text-align: left; width: 200px; font-size: 14px;'>Due Date for Next Process</th>
                                    <td style='padding: 12px; text-align: left; font-size: 14px;'>".date('d M Y H:i', strtotime($existingData->due_date))."</td>
                                </tr>
                                <tr>
                                    <th style='background-color: #f9f9f9; padding: 12px; text-align: left; width: 200px; font-size: 14px;'>Remark</th>
                                    <td style='background-color: #f9f9f9; padding: 12px; text-align: left; font-size: 14px;'>$newData->remark</td>
                                </tr>
                            </table>

                            <p style='font-size: 16px; line-height: 1.5;'>Informasi Produk</p>

                            <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                                <tr>
                                    <th style='background-color: #f9f9f9; padding: 12px; text-align: left; width: 200px; font-size: 14px;'>SN</th>
                                    <td style='background-color: #f9f9f9; padding: 12px; text-align: left; font-size: 14px;'>$deliveryGoods->serial_numbers</td>
                                </tr>
                                <tr>
                                    <th style='padding: 12px; text-align: left; width: 200px; font-size: 14px;'>Material No</th>
                                    <td style='padding: 12px; text-align: left; font-size: 14px;'>$deliveryGoods->material_number</td>
                                </tr>
                                <tr>
                                    <th style='background-color: #f9f9f9; padding: 12px; text-align: left; width: 200px; font-size: 14px;'>Material Desc</th>
                                    <td style='background-color: #f9f9f9; padding: 12px; text-align: left; font-size: 14px;'>$deliveryGoods->material_desc</td>
                                </tr>
                                <tr>
                                    <th style='padding: 12px; text-align: left; width: 200px; font-size: 14px;'>PO Customer</th>
                                    <td style='padding: 12px; text-align: left; font-size: 14px;'>$deliveryGoods->po_customer</td>
                                </tr>
                                <tr>
                                    <th style='background-color: #f9f9f9; padding: 12px; text-align: left; width: 200px; font-size: 14px;'>PO Date</th>
                                    <td style='background-color: #f9f9f9; padding: 12px; text-align: left; font-size: 14px;'>$POCustDate</td>
                                </tr>
                            </table>
                            </div>

                            <p style='font-size: 16px; line-height: 1.5;'>Trouble Report bisa dimonitoring pada Halaman <b>Customer Portal - Trouble Report</b></p>

                            <p style='font-size: 16px; line-height: 1.5;'>Terima kasih dan Salam Hormat,</p>

                            <p style='font-size: 16px; line-height: 1.5;'><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>

                        </div>
                ";

                // Find the first existing employee by ascending ID
                $employee = Employee::orderBy('id', 'desc')->first();

                if (!$employee) {
                    Log::error('Failed to find any employee in the database');
                    return response()->json(['error' => 'Employee not found'], 404);
                }
                
                $mailList = '';
                foreach ($findAllEmailTarget as $index => $mail) {
                    // Add a semicolon if this is not the first email
                    if ($index > 0) {
                        $mailList .= ';';
                    }

                    // Append each email to the $mailList string
                    $mailList .= $mail->email;
                }           

                // send mail
                $data = [
                    'email_target' => $mailList,
                    'subject' => 'TRIATRA Technical Decision for Trouble ID: ' . $ETRData->etr_no,
                    'email_body' => $bodyMail,
                    'source' => 'Customer Portal MSN',
                    'user_id_target' => $employee->user->id,
                    'email_type' => 'dikantor',
                    'file_name' => 'TRIATRA Technical Desicion '.$ETRData->etr_no.'.pdf',
                    'file' => new \CURLFile($pdfPath), // Provide the full path to the file
                ];
            
                $options = [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $data,
                ];
            
                $curl = curl_init();
                curl_setopt_array($curl, $options);
                $result = curl_exec($curl);
            
                // Check the HTTP status code
                $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            
                // Handle the result based on the HTTP status code
                if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                    // Success
                    // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
                } else {
                    // Error
                    // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
                }
            
                curl_close($curl);
                return response()->json(['status' => 200, 'values' => 'Success add Data.']);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
            }
        } else {
            return response()->json(['status' => 500, 'values' => 'No File uploaded!']);
        }
    }

    public function submitFinalDecision(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            DB::beginTransaction();

            $newData = new EtrLog;
            $newData->etr_form_id = $requestData['id'];
            $newData->status = 'final_decision';
            $newData->remark = $requestData['remark'];
            $newData->due_date = $requestData['due'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();
            
            $existingData = ETR::findOrFail($requestData['id']);
            $existingData->latest_status = 'final_decision';
            $existingData->final_decision = $requestData['final_decision'];
            $existingData->due_date = $requestData['due'];
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;
            $existingData->save();

            DB::commit();

            $ETRData = ETR::where('id', $requestData['id'])->first();
            $installationData = Installation::where('id', $ETRData->installation_id)->first();
            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
            $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
            $POCustDate = $POCust->format('j F Y');

            $findAllEmailTarget = UserCore::select('users.email')
                ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                ->get();   
            
            $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                    <p>Salam Hangat Customer,</p>

                    <p>Berikut keputusan Final terkait Trouble Report dengan No  \"$ETRData->etr_no\" berikut</p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Final Decision	</th>
                            <td style='padding: 10px; text-align: left;'>$existingData->final_decision</td>
                        </tr>
                        <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Due Date for Next Process </th>
                                <td style='padding: 10px; text-align: left;'>'".date('d M Y H:i', strtotime($existingData->due_date))."'</td>
                            </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Remark </th>
                            <td style='padding: 10px; text-align: left;'>$newData->remark</td>
                        </tr>
                    </table>

                    <p><u>Informasi Produk</u></p>

                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material No</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                            <td style='padding: 10px; text-align: left;'>$POCustDate</td>
                        </tr>
                    </table>

                    <p>Trouble Report bisa dimonitoring pada Halaman <b>Customer Portal - Trouble Report</b></p>

                    <p>Terima kasih dan Salam Hormat,</p>

                    <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                </div>
            ";

             // Find the first existing employee by ascending ID
             $employee = Employee::orderBy('id', 'desc')->first();

             if (!$employee) {
                 Log::error('Failed to find any employee in the database');
                 return response()->json(['error' => 'Employee not found'], 404);
             }
             

            $mailList = '';
            foreach ($findAllEmailTarget as $index => $mail) {
                // Add a semicolon if this is not the first email
                if ($index > 0) {
                    $mailList .= ';';
                }

                // Append each email to the $mailList string
                $mailList .= $mail->email;
            }           

            // send mail
            $data = [
                'email_target' => $mailList,
                'subject' => 'TRIATRA Final Decision for Trouble ID: ' . $ETRData->etr_no,
                'email_body' => $bodyMail,
                'source' => 'Customer Portal MSN',
                'user_id_target' => $employee->user->id,
                'email_type' => 'dikantor',
                
            ];
        
            $options = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
            ];
        
            $curl = curl_init();
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
        
            // Check the HTTP status code
            $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        
            // Handle the result based on the HTTP status code
            if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                // Success
                // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
            } else {
                // Error
                // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
            }
        
            curl_close($curl);

            return response()->json(['status' => 200, 'values' => 'Success add Data.']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        }
    }

    public function closeETR(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        try {
            DB::beginTransaction();

            $newData = new EtrLog;
            $newData->etr_form_id = $requestData['id'];
            $newData->status = 'closed';
            $newData->remark = $requestData['remark'];
            $newData->created_by = $userId;
            $newData->created_at = $currentDateTime;
            $newData->updated_at = $currentDateTime;
            $newData->save();
            
            $existingData = ETR::findOrFail($requestData['id']);

            $existingData->latest_status = 'closed';
            $existingData->updated_by = $userId;
            $existingData->updated_at = $currentDateTime;

            $existingData->save();

            DB::commit();

            $ETRData = ETR::where('id', $requestData['id'])->first();
            $installationData = Installation::where('id', $ETRData->installation_id)->first();
            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();
            $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
            $POCustDate = $POCust->format('j F Y');
            $findAllEmailTarget = UserCore::select('users.email')
                ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                ->get();   
            
            $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

            $bodyMail = "
               <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>

                    <p>Salam Hangat Customer,</p>

                    <p>Penanganan atas Trouble Report dengan No <strong>\"$ETRData->etr_no\"</strong> berikut sudah selesai.</p>
                    
                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                     <p><strong>Informasi Produk</strong></p>
                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>SN</th>
                            <td style='background-color: #f2f2f2; padding: 10px; text-align: left;'>$deliveryGoods->serial_numbers</td>
                        </tr>
                        <tr>
                            <th style='padding: 10px; text-align: left; width: 150px;'>Material No</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->material_number</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Material Desc</th>
                            <td style='background-color: #f2f2f2; padding: 10px; text-align: left;'>$deliveryGoods->material_desc</td>
                        </tr>
                        <tr>
                            <th style='padding: 10px; text-align: left; width: 150px;'>PO Customer</th>
                            <td style='padding: 10px; text-align: left;'>$deliveryGoods->po_customer</td>
                        </tr>
                        <tr>
                            <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>PO Date</th>
                            <td style='background-color: #f2f2f2; padding: 10px; text-align: left;'>$POCustDate</td>
                        </tr>
                    </table>
                    </div>

                    <p>Terima kasih dan Salam Hormat,</p>

                    <p><strong>Product Support Team<br>PT. Triatra Sinergia Pratama</strong></p>
                </div>
            ";

             // Find the first existing employee by ascending ID
             $employee = Employee::orderBy('id', 'desc')->first();

             if (!$employee) {
                 Log::error('Failed to find any employee in the database');
                 return response()->json(['error' => 'Employee not found'], 404);
             }
            
            $mailList = '';
            foreach ($findAllEmailTarget as $index => $mail) {
                // Add a semicolon if this is not the first email
                if ($index > 0) {
                    $mailList .= ';';
                }

                // Append each email to the $mailList string
                $mailList .= $mail->email;
            }           

            // send mail
            $data = [
                'email_target' => $mailList,
                'subject' => 'Close for Trouble ID: ' . $ETRData->etr_no,
                'email_body' => $bodyMail,
                'email_type' => 'dikantor',
                'source' => 'Customer Portal MSN',
                'user_id_target' => $employee->user->id,
            ];
        
            $options = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
            ];
        
            $curl = curl_init();
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
        
            // Check the HTTP status code
            $httpStatusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        
            // Handle the result based on the HTTP status code
            if ($httpStatusCode >= 200 && $httpStatusCode < 300) {
                // Success
                // echo "Request was successful. HTTP Status Code: $httpStatusCode\n";
            } else {
                // Error
                // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
            }
        
            curl_close($curl);

            return response()->json(['status' => 200, 'values' => 'Success Close Report!']);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        }
    }

    public function genrateNewSN(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        // try{
            DB::beginTransaction();
            
            $ETRData = ETR::where('id', $requestData['id'])->first();
            $installationData = Installation::where('id', $ETRData->installation_id)->first();
            $deliveryGoods = DeliveryGood::where('id', $installationData->delivered_good_id)->first();

            $newDelivery = new DeliveryGood;
            $newDelivery->serial_numbers = $deliveryGoods->serial_numbers;
            $newDelivery->unit_model = $deliveryGoods->unit_model;
            $newDelivery->material_number = $deliveryGoods->material_number;
            $newDelivery->material_desc = $deliveryGoods->material_desc ? $deliveryGoods->material_desc : 'not found';
            $newDelivery->batch = $ETRData->sro_warranty;
            $newDelivery->work_location_id = $deliveryGoods->work_location_id;
            $newDelivery->business_type = $deliveryGoods->business_type;
            $newDelivery->transaction_type = $deliveryGoods->transaction_type;
            $newDelivery->rfu_date = $deliveryGoods->rfu_date;
            $newDelivery->po_customer = $deliveryGoods->po_customer;
            $newDelivery->po_customer_date = $deliveryGoods->po_customer_date;
            $newDelivery->sales_order = $deliveryGoods->sales_order;
            $newDelivery->delivery_order = $deliveryGoods->delivery_order;
            $newDelivery->gi_date = $deliveryGoods->gi_date;
            $newDelivery->shipment_no = $deliveryGoods->shipment_no;
            $newDelivery->sold_to_party = $deliveryGoods->sold_to_party;
            $newDelivery->ship_to_party = $deliveryGoods->ship_to_party;
            $newDelivery->end_customer = $deliveryGoods->end_customer;
            $newDelivery->latest_stage = 'delivered';
            $newDelivery->ut_site_id = $deliveryGoods->ut_site_id;
            $newDelivery->lifetime = $deliveryGoods->lifetime;
            $newDelivery->created_at = $currentDateTime;
            $newDelivery->created_by = $userId;
            $newDelivery->updated_at = $currentDateTime;
            $newDelivery->save();

            $countSN = DeliveryGood::where('serial_numbers', $deliveryGoods->serial_numbers)->count();
            $newData = new SnLifeCycle;
            $newData->comp_sn = $deliveryGoods->serial_numbers;
            $newData->cycle_time = $countSN - 1;
            $newData->created_at = $currentDateTime;
            $newData->created_by = $userId;
            $newData->updated_at = $currentDateTime;
            $newData->save();

            $disable_sn = DeliveryGood::find($installationData->delivered_good_id);
            $disable_sn->status = 0;
            $disable_sn->updated_by = $userId;
            $disable_sn->save();
            
            DB::commit();

            return response()->json(['status' => 200, 'values' => 'Success Generate Delivery Baru! ']);
        // } catch (\Exception $e) {
        //     DB::rollback();
        //     return response()->json(['status' => 500, 'values' => 'There is an error, please contact IT!', 'error' => $e]);
        // }
    }

}