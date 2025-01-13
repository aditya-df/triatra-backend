<?php

namespace App\Http\Controllers\customerPortal;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Intervention\Image\ImageManagerStatic as Image;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\DeliveryGood;
use App\Http\Models\GoodReceipt;
use App\Http\Models\UserCore;
use App\Http\Models\Installation;
use App\Http\Models\InstallationPhoto;
use App\Http\Models\DcReturn;
use App\Http\Models\DcReturnPhotos;
use App\Http\Models\Warranty;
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
use Illuminate\Support\Facades\Http;
use App\Http\Models\ETR;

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
                        switch ($field) {
                            case 'location_name':
                                $condition = "deliveryLocation.sname LIKE '%$value%'";
                                break;
                            case 'site_name':
                                $condition = "deliverySite.site_name LIKE '%$value%'";
                                break;
                            case 'ship_to_party':
                                $condition = "trx_delivered_goods.ship_to_party LIKE '%$value%'";
                                break;
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        switch ($field) {
                            case 'location_name':
                                $condition = "deliveryLocation.sname ILIKE '$value%'";
                                break;
                            case 'site_name':
                                $condition = "deliverySite.site_name ILIKE '$value%'";
                                break;
                            case 'ship_to_party':
                                $condition = "trx_delivered_goods.ship_to_party ILIKE '$value%'";
                                break;
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        switch ($field) {
                            case 'location_name':
                                $condition = "deliveryLocation.sname ILIKE '%$value'";
                                break;
                            case 'site_name':
                                $condition = "deliverySite.site_name ILIKE '%$value'";
                                break;
                            case 'ship_to_party':
                                $condition = "trx_delivered_goods.ship_to_party ILIKE '%$value'";
                                break;
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        switch ($field) {
                            case 'location_name':
                                $condition = "deliveryLocation.sname IS NULL";
                                break;
                            case 'site_name':
                                $condition = "deliverySite.site_name IS NULL";
                                break;
                            case 'ship_to_party':
                                $condition = "trx_delivered_goods.ship_to_party IS NULL";
                                break;
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        switch ($field) {
                            case 'location_name':
                                $condition = "deliveryLocation.sname IS NOT NULL";
                                break;
                            case 'site_name':
                                $condition = "deliverySite.site_name IS NOT NULL";
                                break;
                            case 'ship_to_party':
                                $condition = "trx_delivered_goods.ship_to_party IS NOT NULL";
                                break;
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'location_name') {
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
        ];

        $related = [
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
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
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
        ];

        $related = [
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
            WHERE transaction_type = 'Unit' ". ($whereCondition ? ' AND (' . $whereCondition . ')' : '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' OR trx_delivered_goods.latest_stage ='dc_returned' OR trx_delivered_goods.latest_stage = 'periodical_checked' THEN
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
                business_type = 'Unit' " . ($whereCondition ? 'AND (' . $whereCondition . ')' : '') . "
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
        ];

        $related = [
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
            WHERE 
                business_type = 'Part' ". ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' OR trx_delivered_goods.latest_stage ='dc_returned' OR trx_delivered_goods.latest_stage = 'periodical_checked' THEN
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
                business_type = 'Part' " . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . "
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
        ];

        $related = [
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
        $configSpecialUser = SystemConfig::where('id', 31)->first();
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
            WHERE 
                business_type = 'Switching' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' OR trx_delivered_goods.latest_stage ='dc_returned' OR trx_delivered_goods.latest_stage = 'periodical_checked' THEN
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
                business_type = 'Switching' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
            ORDER BY
                trx_delivered_goods.updated_at DESC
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
        ];

        $related = [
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
            $firstWhere = " AND trx_delivered_goods.work_location_id = " . $findOra->work_location_id;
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
            WHERE 
                business_type = 'Backup Product' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        
        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' OR trx_delivered_goods.latest_stage ='dc_returned' OR trx_delivered_goods.latest_stage = 'periodical_checked' THEN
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
                business_type = 'Backup Product' " . $firstWhere . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
            ORDER BY
                trx_delivered_goods.updated_at DESC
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
        ];

        $related = [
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
            WHERE 
                business_type = 'Service' ". ($whereCondition ? ' AND (' . $whereCondition . ')': '') . ";
        ";
        // Get the total count of records that match the filter criteria
        $totalCount = DB::connection('core-slave')->select($countQuery)[0]->total;

        // Build the custom SQL query for data retrieval
        $dataQuery = "
            SELECT
                trx_delivered_goods.*,
                deliveryLocation.sname AS location_name,
                CASE
                    WHEN trx_delivered_goods.latest_stage = 'installed' OR trx_delivered_goods.latest_stage ='dc_returned' OR trx_delivered_goods.latest_stage = 'periodical_checked' THEN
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
                business_type = 'Service' " . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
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
        // try {
            $result = DeliveryGood::select('trx_delivered_goods.*', 'deliveryLocation.sname as location_name', 'deliverySite.site_name as site_name')
                ->where('trx_delivered_goods.id', $id)
                ->leftJoin('main-db.ms_work_locations as deliveryLocation', 'trx_delivered_goods.work_location_id', '=', 'deliveryLocation.id')
                ->leftJoin('ms_ut_sites as deliverySite', 'trx_delivered_goods.ut_site_id', '=', 'deliverySite.id')
                ->first();
            
            $findInstallation = Installation::where(
                'delivered_good_id', $id
            )->orderBy('id', 'desc')->first();

            $findPeriodical = null;
            $findHm = null;
            $receipt = null;
            $installPhoto = null;
            $warranty = null;
            $dcr = null;
            $dcrDetail = null;

            $receipt = GoodReceipt::where(
                'delivered_good_id', $id,
            )->orderBy('id', 'asc')->get();

            if ($findInstallation) {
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
                return response()->json(['status' => 200, 'values' => ['detail'=> $result, 'installation' => $findInstallation, 'periodical'=> $findPeriodical, 'hm'=> $findHm, 'receipt' => $receipt, 'installPhoto' => $installPhoto, 'warranty' => $warranty, 'dcReturn' => $dcr, 'dcReturnPhotos' => $dcrDetail]]);
            } else {
                return response()->json(['status' => 500, 'values' => 'Record not found']);
            }
        // } catch (\Exception $e) {
        //     return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        // }
    }

    public function periodicalCheckInput(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        if ($request->hasFile('image')) {
            $pdf = $request->file('image');
            $pdfName = $userId . '-' . time() . '_' . uniqid() . '.pdf'; // Assuming PDF extension

            $pdfPath = app()->basePath('public/uploads/periodical') . '/' . $pdfName;

            // Move the uploaded PDF to the specified path
            $pdf->move(app()->basePath('public/uploads/periodical'), $pdfName);

            try {
                $findInstallation = Installation::where('delivered_good_id', $request->input('delivered_good_id'))
                    ->orderBy('id', 'desc')->first();

                if (!$findInstallation) {
                    return response()->json(['status' => 404, 'error' => 'Installation record not found']);
                }

                DB::beginTransaction();

                $newData = new PeriodicalCheck;
                $newData->installation_id = $findInstallation->id;
                $newData->hm_checked = $request->input('hm_checked');
                $newData->count_checked = $request->input('count_checked');
                $newData->check_date = $request->input('check_date');
                $newData->pc_doc = $pdfName; // Assuming 'pdf_path' is the column to store the PDF file path
                $newData->remark = $request->input('remark');
                $newData->created_by = $userId;
                $newData->created_at = $currentDateTime;
                $newData->updated_at = $currentDateTime;
                $newData->save();

                $findPeriodical = PeriodicalCheck::where(
                    'installation_id', $findInstallation->id,
                )->orderBy('id', 'asc')->get();

                if (count($findPeriodical) > 2) {
                    $editData = DeliveryGood::findOrFail($request->input('delivered_good_id'));
                    $editData->latest_stage = 'periodical_checked';
                    $editData->updated_by = $userId;
                    $editData->updated_at = $currentDateTime;
                    $editData->save();
                }

                DB::commit();

                $today = Carbon::createFromFormat('Y-m-d', $currentDate);
                $formattedDate = $today->format('j F Y');

                $deliveryGoods = DeliveryGood::where('id', $request->input('delivered_good_id'))->first();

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

                        <p>Kami Informasikan bahwa Produk anda:</p>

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

                        <p>Sudah kami lakukan <b>\"Periodical Check\" ke-$newData->count_checked</b> pada tanggal $formattedDate dengan detail informasi seperti berikut:</p>

                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>HM Checked</th>
                                <td style='padding: 10px; text-align: left;'>$newData->hm_checked</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Count Checked</th>
                                <td style='padding: 10px; text-align: left;'>$newData->count_checked</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Remark</th>
                                <td style='padding: 10px; text-align: left;'>$newData->remark</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Periodical Check Doc</th>
                                <td style='padding: 10px; text-align: left;'>Terlampir di attachment Email</td>
                            </tr>
                        </table>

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
                    'subject' => 'Periodical Check for Serial Number: ' . $deliveryGoods->serial_numbers,
                    'email_body' => $bodyMail,
                    'source' => 'Customer Portal MSN',
                    'user_id_target' => $employee->user->id,
                    'file_name' => 'Periodical Check '.$deliveryGoods->serial_numbers.'.pdf',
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

    public function recordHM(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        $requestData = $request->all();

        $currentDateTime = date('Y-m-d H:i:s');
        $currentDate = date('Y-m-d');

        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imageName = $userId . '-' . time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            $imagePath = app()->basePath('public/uploads/hm/') . $imageName;

            // Compress and resize the image    
            $compressedImage = Image::make($image)
            ->resize(800, null, function ($constraint) {
                $constraint->aspectRatio();
            })
            ->encode('jpg', 80); // Adjust the format and quality as needed

            // Save the compressed image
            $compressedImage->save(app()->basePath('public/uploads/hm') . '/' . $imageName);

            try {
                $findInstallation = Installation::where(
                    'delivered_good_id', $request->input('delivered_good_id'),
                )->orderBy('id', 'desc')->first();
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

                $today = Carbon::createFromFormat('Y-m-d', $request->input('record_date'));
                $formattedDate = $today->format('j M Y');

                $deliveryGoods = DeliveryGood::where('id', $request->input('delivered_good_id'))->first();
                $POCust = Carbon::createFromFormat('Y-m-d', $deliveryGoods->po_customer_date);
                $POCustDate = $POCust->format('j M Y');
                
                $findAllEmailTarget = UserCore::select('users.email')
                    ->where('usersite.ut_site_id', $deliveryGoods->ut_site_id)
                    ->join('trx_user_sites as usersite', 'users.id', '=', 'usersite.user_id')
                    ->get();   
                
                $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

                $photoData = env('API2') . '/image-hm/'. $imageName;

                $count_hm = HmRecord::where('installation_id', $findInstallation->id)->count();

                $bodyMail = "
                    <div style='margin: 20px; font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #fff;'>

                        <p>Salam Hangat Customer,</p>

                        <p>Kami Informasikan bahwa Produk anda:</p>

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

                        <p>Sudah kami lakukan <b>\"Record HM\" ke-$count_hm</b> pada tanggal $formattedDate dengan detail informasi seperti berikut:</p>

                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>HM Record</th>
                                <td style='padding: 10px; text-align: left;'>$newData->hm_recorded</td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>HM Record</th>
                                <td style='padding: 10px; text-align: left;'><img scr='".app()->basePath('public/uploads/hm') . '/' . $imageName."' width='100' height='100'> </img></td>
                            </tr>
                            <tr>
                                <th style='background-color: #f2f2f2; padding: 10px; text-align: left; width: 150px;'>Remark</th>
                                <td style='padding: 10px; text-align: left;'>$newData->remark</td>
                            </tr>
                        </table>

                        <p>Record HM Photo</p>
                        <img src='$photoData' alt='Description of the image' style='max-width: 100%; height: auto; object-fit: cover;'>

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

                $data = [
                    'email_target' => $mailList,
                    'subject' => 'Record HM for Serial Number: ' . $deliveryGoods->serial_numbers,
                    'email_body' => $bodyMail,
                    'user_id_target' => $employee->user->id,
                    'source' => 'Customer Portal MSN'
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
                    return response()->json(['status' => 200, 'values' => 'Success add Data.']);
                } else {
                    // Error
                    // echo "Request failed. HTTP Status Code: $httpStatusCode\n";
                    return response()->json(['status' => 500, 'values' => $httpStatusCode]);
                }
            
                curl_close($curl);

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
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ?? 'asc';
            $filters = $pagination['filters'] ?? null;
            $type = $pagination['type'];

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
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
            $configSpecialUser = SystemConfig::where('id', 31)->first();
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


            // Construct your query
            $dataQuery = "
            SELECT
                trx_delivered_goods.*, 
                deliveryLocation.sname, 
                deliverySite.site_name,
                deliverySite.site_name as site_triatra, 
                deliveryGr.received_date, 
                deliveryGr.doc_gr_no, 
                deliveryGr.condition, 
                deliveryGr.for_stock, 
                deliveryGr.estimate_install_date, 
                deliveryGr.remark as remark_receipt, 
                deliveryGr.estimate_delivery_date, 
                deliveryGr.updated_at as input_received_at,
                deliveryGr.created_by as input_received_at_by,
                install.installation_date, 
                install.unit_sn, 
                install.unit_code, 
                install.hm_installed, 
                install.km_installed, 
                install.unit_condition,
                install.updated_at as input_installed_at,
                users_install.name as input_installed_by,
                warrant.period_month as warranty_period_month, 
                warrant.hour_meter as warranty_hour_meter, 
                install.remark as installation_remark, 
                dc.updated_at as input_dc_return_at,
                dc.created_by as input_dcr_by,
                dc.remark as dc_return_remark,
                dc.sent_at, 
                dc.dcr_sn, 
                dc.lifetime_comp, 
                dc.historical_data,
                IF(users_install.name IS NOT NULL, users_install.name, install.created_by) as installed_by_name 
            FROM
                trx_delivered_goods
            LEFT JOIN
                `main-db`.ms_work_locations AS deliveryLocation ON trx_delivered_goods.work_location_id = deliveryLocation.id
            LEFT JOIN
                `core-db`.ms_ut_sites AS deliverySite ON trx_delivered_goods.ut_site_id = deliverySite.id
            LEFT JOIN
                `core-db`.trx_goods_receipts AS deliveryGr ON trx_delivered_goods.id = deliveryGr.delivered_good_id
            LEFT JOIN
                `core-db`.trx_installations AS install ON trx_delivered_goods.id = install.delivered_good_id 
            LEFT JOIN
                `core-db`.ms_std_warranties AS warrant ON install.std_warranty_id = warrant.id
            LEFT JOIN
                `core-db`.users AS users_install ON install.created_by = users_install.id 
            LEFT JOIN
                `core-db`.trx_dc_returns AS dc ON trx_delivered_goods.id = dc.delivered_good_id
            WHERE
                business_type = '" . $type . "' ". $firstWhere . ($whereCondition ? ' AND (' . $whereCondition .')' : '') . "
            ORDER BY
                $sortCol $sortVal
        ";
        
    
            // Execute your query
            $trxData = DB::connection('core-slave')->select($dataQuery);
    
            // Create a new Excel workbook and worksheet
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
    
            // Define the order of columns (hilangkan `updated_by`)
            $headerColumns = [
                'id', 'created_at', 'created_by', 'serial_numbers', 'latest_stage', 'updated_at', 
                'material_number', 'material_desc', 'batch', 'business_type', 'transaction_type', 
                'po_customer', 'po_customer_date', 'sales_order', 'delivery_order', 'gi_date', 
                'ship_to_party', 'end_customer', 'end_customer_actual', 'lifetime', 'site_triatra', 
                'site_name', 'input_received_at', 'input_received_at_by', 'received_date', 'doc_gr_no', 
                'condition', 'for_stock', 'estimate_install_date', 'estimate_delivery_date', 
                'remark_receipt', 'input_installed_at', 'input_installed_by', 'installation_date', 
                'unit_sn', 'unit_code', 'hm_installed', 'km_installed', 'unit_condition', 
                'warranty_period_month', 'warranty_hour_meter', 'installation_remark', 
                'input_dc_return_at', 'input_dcr_by', 'sent_at', 'dcr_sn', 'lifetime_comp', 
                'historical_data', 'dc_return_remark'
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
                    // Check if column name is one of the columns that should have date format
                    // if (in_array($columnName, ['po_customer_date', 'gi_date', 'received_date', 'installation_date', 'sent_at'])) {
                    //     $rawDate = Carbon::createFromFormat('Y-m-d', $value);
                    //     $formattedDate = $rawDate->format('j F Y');
                    //     $cell->setValue($formattedDate);
                    // } else 
                    $cell->setValue($rowData->{$columnName} ?? '');
                    // Example for handling specific formatting
                    if($columnName == 'for_stock') {
                        if($value == 1) {
                            $forStock = 'Yes';
                        } else {
                            $forStock = 'No';
                        }
                        $cell->setValue($forStock);
                    } else {
                        // Set normal value for other columns
                        $cell->setValue($value);
                    }
                    $columnIndex++;
                }
                $dataRow++;
            }
    
            // Generate the Excel file buffer
            ob_start();
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save('php://output');
            $excelData = ob_get_clean();    
    
            // Set the response headers for file download
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename=Monitoring Serial Number Data.xlsx');
            header('Cache-Control: max-age=0');
    
            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }
    
    
    public function downloadTemplate(Request $request)
    {
        // Create a new Spreadsheet instance
        $workbook = new Spreadsheet();
        $worksheet = $workbook->getActiveSheet();
        
        // Add data to the worksheet
        $worksheet->fromArray([
            ['Serial Number', 'Unit Model', 'Material Number', 'Material Desc', 'Batch', 'Work Location ID', 'Business Type', 'Transaction Type', 'RFU Date', 'PO Customer', 'PO Customer Date', 'Sales Order', 'Delivery Order', 'GI Date', 'Shipment No', 'Sold to Party', 'Ship to Party', 'End Customer', 'Latest Stage', 'UT Site ID', 'ETR ID'],
            [ '175143B', '', 'RC14X-22-00142', 'PWM/D85ESS-2(LINKAGE)', '6200088681', '24', 'Switching', 'Flat Rate' , '2099-01-01', '730055597', '2024-01-04', '2120002959', '5205001459', '2024-01-23', '-', 'PT UNITED TRACTORS TBK', 'UT BINUNGAN', 'BUKIT MAKMUR MANDIRI UTAMA', 'delivered', '55', '33 (optional if backup product)'],
        ]);

        // Apply styles to the first row (header row)
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => 'solid',
                'startColor' => ['argb' => '87CEEB'], // Sky background color
            ],
        ];
        $worksheet->getStyle('A1:U1')->applyFromArray($headerStyle);

        // Create another worksheet for lcoation list
        $worksheet2 = $workbook->createSheet();
        $worksheet2->setTitle('Triatra Work Location List');

        // Fetch data from the 'lcoation' table
        $locations = WorkLocation::select('ms_work_locations.id as location_id', 'ms_work_locations.sname as location_name', 'locationUnit.id as unit_id', 'locationUnit.sname as unit_name')
            ->leftJoin('ms_units as locationUnit', 'ms_work_locations.unit_id', '=', 'locationUnit.id')
            ->get()->toArray();

        $listLocation = [];
        foreach ($locations as $loc) {
            $listLocation[] = [
                $loc['location_id'],
                $loc['location_name'],
                $loc['unit_name'],
            ];
        }

        // Add the location data to the worksheet
        $worksheet2->fromArray([
            ['Location ID', 'Location name', 'Unit Name'],
            ...$listLocation,
        ]);

        // Create another worksheet for ut site list
        $worksheet3 = $workbook->createSheet();
        $worksheet3->setTitle('UT Site');

        // Fetch data from the 'ut site' table
        $sites = UTSite::select('ms_ut_sites.id', 'ms_ut_sites.site_name','siteLocation.sname as location_name')
            ->leftJoin('main-db.ms_work_locations as siteLocation', 'ms_ut_sites.work_location_id', '=', 'siteLocation.id')
            ->get()->toArray();

        $siteList = [];
        foreach ($sites as $ut) {
            $siteList[] = [
                $ut['id'],
                $ut['site_name'],
                $ut['location_name'],
            ];
        }

        // Add the ut site data to the worksheet
        $worksheet3->fromArray([
            ['UT Site ID', 'Site name', 'Location Name'],
            ...$siteList,
        ]);

        try {
            $writer = new Xlsx($workbook);

            // Set headers to force download the Excel file
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename=Monitoring Serial Number Template Data.xlsx');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;
        } catch (Exception $e) {
            return response()->json(['status' => 500, 'values' => 'there is error, please contact IT!', 'error' => $e]);
        }
        return response()->json(['status' => 200, 'values' => 'Excel file generated successfully']);
    }

    public function uploadFile(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            $date = date('Y-m-d H:i:s');
            $filePath = $request->file('file')->getRealPath();
            $requestData = $request->all();

            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $values = [];

            foreach ($worksheet->getRowIterator() as $row) {
                $rowValues = [];
                foreach ($row->getCellIterator() as $cell) {
                    $rowValues[] = $cell->getValue();
                }
                $values[] = $rowValues;
            }

            $successCount = 0;
            $errorCount = 0;
            $errMsg = '';

            $mainConnection = DB::connection('main');
            $currentDateTime = date('Y-m-d H:i:s');
            $currentDate = date('Y-m-d');

            foreach (array_slice($values, 1) as $row) {
                try {
                    $status_life_cycle = '';
                    if($requestData['business_type'] == 'Backup Product' && $row[20] != null){
                        $get_delivery_good = ETR::select(
                                                'trx_etr_forms.id',
                                                'trx_etr_forms.po_backup',
                                                'trx_etr_forms.po_backup_date',
                                                'trx_delivered_goods.transaction_type',
                                                'trx_delivered_goods.business_type',
                                                'trx_delivered_goods.po_customer',
                                                'trx_delivered_goods.po_customer_date',
                                                'trx_delivered_goods.sales_order',
                                                'trx_delivered_goods.delivery_order',
                                                'trx_delivered_goods.shipment_no',
                                                'trx_delivered_goods.sold_to_party',
                                                'trx_delivered_goods.ship_to_party',
                                                'trx_delivered_goods.ut_site_id',
                                                'trx_delivered_goods.end_customer'
                                            )
                                            ->join('trx_installations', 'trx_etr_forms.installation_id', '=', 'trx_installations.id')
                                            ->join('trx_delivered_goods','trx_installations.delivered_good_id', '=', 'trx_delivered_goods.id')
                                            ->where('trx_etr_forms.id', '=', $row[20])
                                            ->first();
                        if($get_delivery_good->po_backup != NULL){
                            $new_data = new DeliveryGood;
                        
                            if (trim($row[0]) != null && trim($row[0] != '')) {
                                $serial_numbers = trim($row[0]);
                                if (preg_match('/[a-zA-Z]/', $serial_numbers)) {
                                    // ketika terdapat karakter huruf SN tidak perlu di convert menjadi int untuk menghilangkan 0 didepan
                                    $new_data->serial_numbers = $serial_numbers;
                                } else {
                                    $new_data->serial_numbers = intval($serial_numbers);
                                }
                            } else {
                                $new_data->serial_numbers = '-';
                            }
                            
                            if (trim($row[1]) != null && trim($row[1] != '')) {
                                $new_data->unit_model = trim($row[1]);
                            } else {
                                $new_data->unit_model = '-';
                            }
            
                            if (trim($row[2]) != null && trim($row[2] != '')) {
                                $new_data->material_number = trim($row[2]);
                            } else {
                                $new_data->material_number = '-';
                            }
            
                            if (trim($row[3]) != null && trim($row[3] != '')) {
                                $new_data->material_desc = trim($row[3]);
                            } else {
                                $new_data->material_desc = '-';
                            }
                            
                            if (trim($row[4]) != null && trim($row[4] != '')) {
                                $new_data->batch = trim($row[4]);
                            } else {
                                $new_data->batch = '-';
                            }
                            
                            $new_data->work_location_id = $row[5];
            
                            $new_data->transaction_type = $get_delivery_good->business_type;
                            $new_data->business_type = 'Backup Product';
            
                            $new_data->rfu_date = '9999-12-31';
                            $new_data->po_customer = $get_delivery_good->po_backup; // ambil dari ETR
                            $new_data->po_customer_date = $get_delivery_good->po_backup_date; // ambil dari ETR
                            $new_data->sales_order = '-';
                            $new_data->delivery_order = '-';
                            
                            if ($row[6] != '00000000') {
                                $new_data->gi_date = date('Y-m-d', strtotime($row[13]));
                            } else {
                                $new_data->gi_date = '2099-01-01';
                            }
            
                            $new_data->shipment_no = '-';
                            
                            $new_data->sold_to_party = $get_delivery_good->sold_to_party;
                            $new_data->ship_to_party = $get_delivery_good->ship_to_party;
                            $new_data->ut_site_id = $get_delivery_good->ut_site_id;
                            $new_data->end_customer = $get_delivery_good->end_customer;
            
                            $new_data->latest_stage = 'delivered';
                            $new_data->lifetime = 0;
                            $new_data->created_by = 54;
                            $new_data->created_at = date('Y-m-d H:i:s');
                            $new_data->updated_at = date('Y-m-d H:i:s');
                            $new_data->save();
            
                            $new_data_id = $new_data->id;
                            
                            $update_etr = ETR::find($get_delivery_good->id);
                            $update_etr->backup_product_id = $new_data_id;
                            $update_etr->save();
                        }
                        continue;
                    }
                    
                    if (trim($row[0]) != null && trim($row[0] != '')) {
                        $serial_numbers = trim($row[0]);
                        if (preg_match('/[a-zA-Z]/', $serial_numbers)) {
                            // ketika terdapat karakter huruf SN tidak perlu di convert menjadi int untuk menghilangkan 0 didepan
                        } else {
                            $serial_numbers = intval($serial_numbers);
                        }
                    } else {
                        $serial_numbers = '-';
                    }

                    $cek_data_delivery = DeliveryGood::select('id','po_customer', 'serial_numbers')
                                        ->where('po_customer', '=', trim($row[9]))
                                        ->first();

                    if ($cek_data_delivery) {
                        # ketika ditemukan data PO maka akan dilakukan pengecekan SN apakah sama
                        if ($cek_data_delivery->serial_numbers != $serial_numbers) {
                            $update_data = DeliveryGood::find($cek_data_delivery->id);
                            $update_data->serial_numbers = $serial_numbers;
                            if (trim($row[2]) != null && trim($row[2] != '')) {
                                $update_data->material_number = trim($row[2]);
                            } else {
                                $update_data->material_number = '-';
                            }
        
                            if (trim($row[3]) != null && trim($row[3] != '')) {
                                $update_data->material_desc = trim($row[3]);
                            } else {
                                $update_data->material_desc = '-';
                            }
                            
                            if (trim($row[4]) != null && trim($row[4] != '')) {
                                $update_data->batch = trim($row[4]);
                            } else {
                                $update_data->batch = '-';
                            }
                            
                            $update_data->work_location_id = $row[5];
        
        
                            if (trim($row[7]) != null && trim($row[7] != '')) {
                                $update_data->transaction_type = trim($row[7]);
                            } else {
                                $update_data->transaction_type = '-';
                            }
        
                            if ($row[8] != '00000000') {
                                $update_data->rfu_date = date('Y-m-d', strtotime($row[8]));
                            } else {
                                $update_data->rfu_date = '2099-01-01';
                            }
        
                            if (trim($row[11]) != null && trim($row[11] != '')) {
                                $update_data->sales_order = trim($row[11]);
                            } else {
                                $update_data->sales_order = '-';
                            }
        
                            if (trim($row[9]) != null && trim($row[9] != '')) {
                                $update_data->po_customer = trim($row[9]);
                            } else {
                                $update_data->po_customer = '-';
                            }
        
                            if ($row[10] != '00000000') {
                                $update_data->po_customer_date = date('Y-m-d', strtotime($row[10]));
                            } else {
                                $update_data->po_customer_date = '2099-01-01';
                            }
        
                            if (trim($row[12]) != null && trim($row[12] != '')) {
                                $update_data->delivery_order = trim($row[12]);
                            } else {
                                $update_data->delivery_order = '-';
                            }
        
                            if ($row[13] != '00000000') {
                                $update_data->gi_date = date('Y-m-d', strtotime($row[13]));
                            } else {
                                $update_data->gi_date = '2099-01-01';
                            }
        
                            if (trim($row[14]) != null && trim($row[14] != '')) {
                                $update_data->shipment_no = trim($row[14]);
                            } else {
                                $update_data->shipment_no = '-';
                            }
        
                            if (trim($row[15]) != null && trim($row[15] != '')) {
                                $update_data->sold_to_party = trim($row[15]);
                            } else {
                                $update_data->sold_to_party = '-';
                            }
                            
                            if (trim($row[16]) != null && trim($row[16] != '')) {
                                $update_data->ship_to_party = trim($row[16]);
                                
                                $get_ut_site = UTSite::select('id')->where('site_name', '=', trim($row[16]))->first();
                                if ($get_ut_site) {
                                    $update_data->ut_site_id = $get_ut_site->id;
                                } else {
                                    $new_ut_site = new UTSite;
                                    $new_ut_site->site_name = trim($row[16]);
                                    $new_ut_site->work_location_id = 25;
                                    $new_ut_site->created_by = 1;
                                    $new_ut_site->save();

                                    $update_data->ut_site_id = $new_ut_site->id;
                                }
                            } else {
                                $update_data->ship_to_party = '-';
                                $update_data->ut_site_id = 1;
                            }
        
                            if (trim($row[17]) != null && trim($row[17])) {
                                $update_data->end_customer = trim($row[17]);
                            } else {
                                $update_data->end_customer = '-';
                            }

                            if (trim($row[6]) != null && trim($row[6] != '')) {
                                $update_data->business_type = trim($row[6]);
                            } else {
                                $update_data->business_type = '-';
                            }
                            
                            $update_data->latest_stage = 'delivered';
                            $update_data->lifetime = 0;
                            $update_data->updated_by = 54;
                            $update_data->created_at = date('Y-m-d H:i:s');
                            $update_data->updated_at = date('Y-m-d H:i:s');
                            $update_data->save();

                            $successCount++;
                        }else{
                            continue;
                        }
                    }else{
                        $newData = new DeliveryGood;
                        $newData->serial_numbers = $serial_numbers;
                        $newData->unit_model = $row[1];
                        $newData->material_number = $row[2];
                        $newData->material_desc = $row[3];
                        $newData->batch = $row[4];
                        $newData->work_location_id = $row[5];
                        $newData->business_type = $row[6];
                        $newData->transaction_type = $row[7];
                        $newData->rfu_date = date('Y-m-d', strtotime($row[8]));
                        $newData->po_customer = $row[9];
                        $newData->po_customer_date = date('Y-m-d', strtotime($row[10]));
                        $newData->sales_order = $row[11];
                        $newData->delivery_order = $row[12];
                        $newData->gi_date = date('Y-m-d', strtotime($row[13]));
                        $newData->shipment_no = $row[14];
                        $newData->sold_to_party = $row[15];
                        $newData->ship_to_party = $row[16];
                        $newData->end_customer = $row[17];
                        $newData->latest_stage = $row[18];
                        $newData->ut_site_id = $row[19];
                        $newData->lifetime = 0;
                        $newData->status = true; 
                        $newData->created_by = $userId;
                        $newData->created_at = $currentDateTime;
                        $newData->updated_at = $currentDateTime; 
                        $newData->save();

                        $successCount++;
                        $status_life_cycle = 'toBeCheck';
                    }

                    if($serial_numbers != '-' && $status_life_cycle == 'toBeCheck'){
                        $cek_data_sn = DeliveryGood::select('id','po_customer', 'serial_numbers')
                                                    ->where('serial_numbers', '=', $serial_numbers)
                                                    ->where('po_customer', '<>', trim($row[9]))
                                                    ->first();
                        if ($cek_data_sn) {
                            $cek_life_cycle = SnLifeCycle::select('id', 'cycle_time')
                                                         ->where('comp_sn', '=', $serial_numbers)
                                                         ->first();
                            if ($cek_life_cycle) {
                                $update_life_cycle = SnLifeCycle::find($cek_life_cycle->id);
                                $update_life_cycle->cycle_time = intval($cek_life_cycle->cycle_time) + 1;
                                $update_life_cycle->updated_by = 1;
                                $update_life_cycle->save();
                            } else {
                                $new_life_cycle = new SnLifeCycle;
                                $new_life_cycle->comp_sn = $serial_numbers;
                                $new_life_cycle->cycle_time = 1;
                                $new_life_cycle->created_by = 1;
                                $new_life_cycle->save();
                            }   
                        }
                    }
                } catch (\Exception $err) {
                    $errorCount++;
                    $errMsg = $err->getMessage();
                    // Handle the error, log, or take appropriate action
                    // You can use $err->getMessage() to get the error message
                }
            }

            // Delete the uploaded file
            unlink($filePath);

            if ($errorCount === 0) {
                return response()->json(['status' => 200, 'values' => "{$successCount} Monitoring Serial Number Data uploaded successfully."]);
            } else {
                return response()->json(['status' => 500, 'values' => "{$successCount} Monitoring Serial Number data uploaded. {$errorCount} failed.", 'msg' => $errMsg]);
            }
        } catch (\Exception $error) {
            // Handle any errors that might occur during processing
            return response()->json(['status' => 500, 'values' => 'Failed to process Excel file']);
        }
    }

}