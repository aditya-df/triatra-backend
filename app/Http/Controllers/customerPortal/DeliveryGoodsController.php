<?php

namespace App\Http\Controllers\customerPortal;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\DeliveryGood;
use App\Http\Models\Installation;
use App\Http\Models\PeriodicalCheck;
use App\Http\Models\HmRecord;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DeliveryGoodsController extends BaseController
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
                        if ($field == 'lcoation_name') {
                            $condition = "deliveryLocation.sname LIKE '%$value%'";
                        } else if ($field == 'site_name') {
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
                        if ($field == 'lcoation_name') {
                            $condition = "deliveryLocation.sname ILIKE '$value%'";
                        } else if ($field == 'site_name') {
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
                        if ($field == 'lcoation_name') {
                            $condition = "deliveryLocation.sname ILIKE '%$value'";
                        } else if ($field == 'site_name') {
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
                        if ($field == 'lcoation_name') {
                            $condition = "deliveryLocation.sname IS NULL";
                        } else if ($field == 'site_name') {
                            $condition = "deliverySite.site_name IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        // if ($field == 'user_create') {
                        //     $condition = "deliveryCreate.sname IS NOT NULL";
                        // } else if ($field == 'user_update') {
                        //     $condition = "deliveryUpdate.sname IS NOT NULL";
                        // } else 
                        if ($field == 'lcoation_name') {
                            $condition = "deliveryLocation.sname IS NOT NULL";
                        } else if ($field == 'site_name') {
                            $condition = "deliverySite.site_name IS NOT NULL";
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
                    if ($field == 'lcoation_name') {
                        return "deliveryLocation.sname $operatorValue '$value'";
                    } else if ($field == 'site_name') {
                        return "deliverySite.site_name $operatorValue '$value'";
                    } else {
                        return "trx_delivered_goods.$field $operatorValue '$value'";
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
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id"
            . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_delivered_goods.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_delivered_goods.updated_by = deliveryUpdate.id

        $dataQuery = "
        SELECT
            trx_delivered_goods.*, 
            deliveryLocation.sname as location_name
        FROM
            trx_delivered_goods
        LEFT JOIN
            `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
        LEFT JOIN
            `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id" 
            . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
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

    public function showUnit(Request $request)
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
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            WHERE transaction_type = 'unit' ". ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_delivered_goods.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_delivered_goods.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' THEN
                        CASE
                            WHEN subquery.periodical_checks_count IS NULL THEN
                                'enter periodical'
                            WHEN subquery.periodical_checks_count < 3 THEN
                                'enter periodical'
                            ELSE
                                'enter hm'
                        END
                    ELSE
                        'not installed'
                END AS data_position_process
            FROM
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            LEFT JOIN
                trx_installations ON trx_delivered_goods.id = trx_installations.delivered_good_id
            LEFT JOIN (
                SELECT
                    installation_id,
                    COUNT(id) AS periodical_checks_count
                FROM
                    `core-db`.trx_periodical_checks
                GROUP BY
                    installation_id
            ) AS subquery ON trx_installations.id = subquery.installation_id
            WHERE
                transaction_type = 'unit' " . ($whereCondition ? 'AND (' . $whereCondition . ')' : '') . "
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
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            WHERE transaction_type = 'parts' ". ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_delivered_goods.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_delivered_goods.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' THEN
                        CASE
                            WHEN subquery.periodical_checks_count IS NULL THEN
                                'enter periodical'
                            WHEN subquery.periodical_checks_count < 3 THEN
                                'enter periodical'
                            ELSE
                                'enter hm'
                        END
                    ELSE
                        'not installed'
                END AS data_position_process
            FROM
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            LEFT JOIN
                trx_installations ON trx_delivered_goods.id = trx_installations.delivered_good_id
            LEFT JOIN (
                SELECT
                    installation_id,
                    COUNT(id) AS periodical_checks_count
                FROM
                    `core-db`.trx_periodical_checks
                GROUP BY
                    installation_id
            ) AS subquery ON trx_installations.id = subquery.installation_id
            WHERE
                transaction_type = 'parts' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . "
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
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            WHERE transaction_type = 'reman' ". ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-master')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        // missing query
        
        // deliveryCreate.sname AS user_create, 
        // deliveryUpdate.sname AS user_update,
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryCreate ON trx_delivered_goods.created_by = deliveryCreate.id
        // LEFT JOIN
        //     `main-db`.ms_users AS deliveryUpdate ON trx_delivered_goods.updated_by = deliveryUpdate.id

        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' THEN
                        CASE
                            WHEN subquery.periodical_checks_count IS NULL THEN
                                'enter periodical'
                            WHEN subquery.periodical_checks_count < 3 THEN
                                'enter periodical'
                            ELSE
                                'enter hm'
                        END
                    ELSE
                        'not installed'
                END AS data_position_process
            FROM
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            LEFT JOIN
                trx_installations ON trx_delivered_goods.id = trx_installations.delivered_good_id
            LEFT JOIN (
                SELECT
                    installation_id,
                    COUNT(id) AS periodical_checks_count
                FROM
                    `core-db`.trx_periodical_checks
                GROUP BY
                    installation_id
            ) AS subquery ON trx_installations.id = subquery.installation_id
            WHERE
                transaction_type = 'reman' " . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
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

    public function findOne(Request $request, $id)
    {
        try {
            $result = DeliveryGood::select('trx_delivered_goods.*', 'deliveryLocation.sname as location_name', 'deliverySite.site_name as site_name')
                ->where('trx_delivered_goods.id', $id)
                ->leftJoin('main-db.ms_work_locations as deliveryLocation', 'trx_delivered_goods.work_location_id', '=', 'deliveryLocation.id')
                ->leftJoin('ms_ut_sites as deliverySite', 'trx_delivered_goods.ut_site_id', '=', 'deliverySite.id')
                ->first();

            if ($result) {
                return response()->json(['status' => 200, 'values' => $result]);
            } else {
                return response()->json(['status' => 500, 'values' => 'Record not found']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
    }

    public function periodicalCheck(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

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
            $compressedImage->save(app()->basePath('public/uploads/periodical') . '/' . $imageName);

            try {
                $findInstallation = Installation::where([
                    'delivered_good_id' => $request->input('delivered_good_id'),
                ])->orderBy('id', 'desc')->first();
                DB::beginTransaction();
                
                $newData = new PeriodicalCheck;
                $newData->installation_id = $findInstallation->id;
                $newData->hm_checked = $request->input('hm_checked');
                $newData->count_checked = $request->input('count_checked');
                $newData->pc_doc = $imageName;
                $newData->remark = $request->input('remark');
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();
    
                DB::commit();
                return response()->json(['status' => 200, 'values' => 'Success add Data.']);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        } else {
            return response()->json(['status' => 500, 'values' => 'No File uploaded!']);
        }
    }

    public function recordHM(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $mainConnection = DB::connection('core');
        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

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
            $compressedImage->save(app()->basePath('public/uploads/hm') . '/' . $imageName);

            try {
                $findInstallation = Installation::where([
                    'delivered_good_id' => $request->input('delivered_good_id'),
                ])->orderBy('id', 'desc')->first();
                DB::beginTransaction();
                
                $newData = new HmRecord;
                $newData->installation_id = $findInstallation->id;
                $newData->record_date = $request->input('record_date');
                $newData->hm_recorded = $request->input('hm_recorded');
                $newData->photo = $imageName;
                $newData->remark = $request->input('remark');
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();
    
                DB::commit();
                return response()->json(['status' => 200, 'values' => 'Success add Data.']);
            } catch (\Exception $e) {
                DB::rollback();
                return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
            }
        } else {
            return response()->json(['status' => 500, 'values' => 'No File uploaded!']);
        }
    }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ??'asc';
            $filters = $pagination['filters'] ?? null;

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');
            // print_r($fieldValues);
            // return response()->json(['status' => 200, 'values' => $fieldValues]);
            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'user_create') {
                    $select .= 'deliveryCreate.sname as user_create';
                } else if ($fieldValue === 'user_update') {
                    $select .= 'deliveryUpdate.sname as user_update';
                } else {
                    $select .= 'trx_delivered_goods.' . $fieldValue;
                }

                if ($key < count($fieldValues) - 1) {
                    $select .= ', '; // Add comma unless it's the last element
                }
            }

             // Construct your query
             $dataQuery = "
                SELECT
                    $select
                FROM
                    trx_delivered_goods
                LEFT JOIN
                    `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
                LEFT JOIN
                    `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
                    " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
                ORDER BY
                    $sortCol $sortVal
            ";

            // Execute your query
            $WarrantiesData = DB::connection('core-master')->select($dataQuery);

            // Create a new Excel workbook and worksheet
            $workbook = new Spreadsheet();
            $worksheet = $workbook->getActiveSheet();

            // Set headers and populate the Excel file with data similar to your logic
            $headerRow = []; // Array to hold headers

            foreach ($fieldValues as $column) {
                $headerRow[] = $column; // Assuming 'label' represents column headers
            }

            $dataRows = [];
            $dataRows[] = $headerRow;
            // Add data rows to the worksheet
            foreach ($WarrantiesData as $data) {
                $rowData = []; // Array to hold row data
                foreach ($fieldValues as $column) {
                    $rowData[] = $data->{$column}; // Assuming 'field' represents column data
                }
                $dataRows[] = $rowData;
            }

            $worksheet->fromArray($dataRows);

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
            header('Content-Disposition: attachment; filename=UT Sites Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }

}
