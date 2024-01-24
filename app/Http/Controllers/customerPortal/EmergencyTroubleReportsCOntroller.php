<?php

namespace App\Http\Controllers\customerPortal;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\ETR;
use App\Http\Models\Installation;
use App\Http\Models\PeriodicalCheck;
use App\Http\Models\HmRecord;
use App\Http\Models\Employee;
use App\Http\Models\UTSite;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class EmergencyTroubleReportsCOntroller extends BaseController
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
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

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

        $data = DB::connection('core-master')->select($dataQuery);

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
                etrDelivery.transaction_type = 'units' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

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
            `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
        WHERE
            etrDelivery.transaction_type = 'units' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . "
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;
        ";  

        $data = DB::connection('core-master')->select($dataQuery);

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
                etrDelivery.transaction_type = 'parts' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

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
            `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
        WHERE
            etrDelivery.transaction_type = 'parts' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . "
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;
        ";  

        $data = DB::connection('core-master')->select($dataQuery);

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
                etrDelivery.transaction_type = 'reman' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . " 
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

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
            `core-db`.ms_ut_sites AS deliverySite ON etrDelivery.ut_site_id = deliverySite.id
        WHERE
            etrDelivery.transaction_type = 'reman' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . "
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;
        ";  

        $data = DB::connection('core-master')->select($dataQuery);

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

}
