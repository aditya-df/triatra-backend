<?php

namespace App\Http\Controllers\igr;

use App\Http\Models\Igr\Status;
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use App\Http\Controllers\GlobalController;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use DateTime;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

use App\Http\Models\Igr\{Header, Lines, Invoice, Vendor};
use App\Http\Models\Vin\{VinHeader, VinLines};
use App\Http\Models\WorkLocation;
use App\Http\Models\User;
use Exception;

class GoodReceiptsController extends BaseController
{
    protected $globalController;
    protected $sapConfig;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
        $this->sapConfig = [
            'ashost' => env('SAP_AHOST'),
            'sysnr'  => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user'   => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace'  => SapConnection::TRACE_LEVEL_OFF,
        ];
    }

    public function incomingNewData(Request $request)
    {
        $requestData = $request->json()->all();

        /*------------------------------------------------------------------*/
        $bearerToken = $request->bearerToken();
        $is_login = false;
        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error']) && property_exists($auth, 'expiredAt')) {
                $date = strtotime($auth->expiredAt);
                $date_now = date('Ymd H:i:s');
                if ($auth->nrp == 'ETS53QK9' && $date_now < date('Ymd H:i:s', $date)) {
                    $is_login = true;
                }
            }
        }
        if ($is_login == false) {
            return response()->json(['status' => 500, 'values' => "Token verification failed"]);
        }
        /*------------------------------------------------------------------*/

        $jsonOcrData = $requestData['data'];
        $sharepointLink = $requestData['sharepoint_link'];
        $vendor_name = $requestData['vendor_name'];


        if (empty($jsonOcrData)) {
            return response()->json(['message' => 'Data is empty'], 500);
        }

        if ($jsonOcrData[0]['CUSTOMER ORDER NO'] == null || $jsonOcrData[0]['CUSTOMER ORDER NO'] == "0" || $jsonOcrData[0]['CONSIGNMENT NOTE'] == null || $jsonOcrData[0]['CONSIGNMENT NOTE'] == "0") {
            return response()->json(['message' => 'Data Customer order no or Consignment Note is empty'], 500);
        }

        try {
            $result_get_po_sap = $this->getSapPoData($jsonOcrData[0]['CUSTOMER ORDER NO']);
        } catch (SapException $e) {
            return response()->json(['status' => 500, 'values' => 'SAP Exception', 'message' => $e->getMessage()]);
        }

        $invoice_data = Invoice::where('po_no', $jsonOcrData[0]['CUSTOMER ORDER NO'])
            ->where('consignment_no', $jsonOcrData[0]['CONSIGNMENT NOTE'])
            ->first();
        if ($invoice_data === null) {
            return $this->handleNewInvoice($jsonOcrData, $vendor_name, $result_get_po_sap, $sharepointLink);
        } else {
            return $this->handleExistingInvoice($jsonOcrData, $vendor_name, $result_get_po_sap, $invoice_data, $sharepointLink);
        }
    }

    public function editPoNumber(Request $request)
    {
        $requestData = $request->json()->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        if ($requestData['headers'] != []) {
            foreach ($requestData['headers'] as $requestHeaderData) {
                $header_id = $requestHeaderData['id'];
                $no_po = $requestHeaderData['no_po'];
                $headerData = Header::where('id', $header_id)->first();
                if ($headerData->no_po != $no_po) {
                    try {
                        $result_get_po_sap = $this->getSapPoData($no_po);
                    } catch (SapException $e) {
                        return response()->json(['status' => 500, 'values' => 'SAP Exception', 'message' => $e->getMessage()]);
                    }
                    if (empty($result_get_po_sap['PO_ITEMS'])) {
                        return response()->json(['status' => 400, 'values' => 'PO invalid!', 'message' => 'PO invalid!']);
                    }

                    $headerData->update(['no_po' => $no_po, 'status' => Status::open]);
                    $lines_data_old = Lines::where('trx_po_headers_id', $header_id)->get();
                    foreach ($lines_data_old as $line) {
                        $line->delete();
                    }
                    foreach ($result_get_po_sap['PO_ITEMS'] as $po_item) {
                        $jsonOcrData = [
                            'CUSTOMER ORDER NO' => $no_po,
                            'PART NUMBER' => 0
                        ];
                        $this->insertPOLinesData($po_item, $headerData->id, [$jsonOcrData]);
                    }
                }
            }
            return response()->json(['status' => 200, 'values' => 'Data po updated', 'message' => "data po header dan lines telah berhasil diupdate"]);
        }


        $lines = $requestData['lines'];
        foreach ($lines as $line) {
            $lineData = Lines::where('id', $line['id'])->first();
            if ($lineData != null) {
                if ($line['qty_gr'] > $lineData->qty_po) {
                    return response()->json(['status' => 400, 'values' => 'Qty GR melebihi qty PO', 'message' => 'Qty GR melebihi qty PO!']);
                }
                $lineData->update([
                    'qty_gr' => $line['qty_gr'],
                    'updated_by' => $userId,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                Invoice::where('trx_po_headers_id', $lineData->trx_po_headers_id)
                    ->where('material_number', $lineData->material_no)
                    ->update([
                        'qty_supp' => $line['qty_gr'],
                        'updated_by' => $userId,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
            }
        }

        // if (empty($header_id) || empty($invoice_date) || empty($no_po)) {
        //     return response()->json(['message' => 'Check data'], 400);
        // }
        return response()->json(['status' => 200, 'values' => 'Data po lines updated', 'message' => 'PO lines berhasil diupdate!']);
    }

    public function getGRData(Request $request)
    {
        $requestData = $request->json()->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $subQuery = DB::connection('vicon')->table('trx_po_invoices')
            ->select('trx_po_headers_id')
            ->where('consignment_no', $requestData['consignment_no']);

        if($requestData['status'] == Status::submit){
            $header_ids = DB::connection('vicon')->table('trx_po_headers')
                ->joinSub($subQuery, 'sub', function ($join) {
                    $join->on('trx_po_headers.id', '=', 'sub.trx_po_headers_id');
                })
                ->where('trx_po_headers.status', 'submit')
                ->pluck('trx_po_headers.id')
                ->toArray();
        }else{
            $header_ids = DB::connection('vicon')->table('trx_po_headers')
            ->joinSub($subQuery, 'sub', function ($join) {
                $join->on('trx_po_headers.id', '=', 'sub.trx_po_headers_id');
            })
            ->whereNot('trx_po_headers.status', 'submit')
            ->pluck('trx_po_headers.id')
            ->toArray();
        }

        $header_ids = array_unique($header_ids);

        $all_datas = [];

        foreach ($header_ids as $header_id) {
            $headerData = Header::where('id', $header_id)->first();
            if ($headerData === null) {
                return response()->json(['status' => 400, 'values' => 'Data Header tidak ditemukan', 'message' => 'ID Invalid!']);
            }
            $vendorName = Vendor::where('id', $headerData->vendor_id)->first()->vendor_name;
            $linesData = Lines::where('trx_po_headers_id', $header_id)->get();

            if ($linesData->isEmpty()) {
                $lines = [];
            } else {
                try {
                    $result_get_po_sap = $this->getSapPoData($linesData->first()->po_no);
                } catch (SapException $e) {
                    return response()->json(['status' => 500, 'values' => 'SAP Exception', 'message' => $e->getMessage()]);
                }

                foreach ($result_get_po_sap['PO_ITEMS'] as $po_item) {
                    foreach ($linesData as $line) {
                        $sap_po_item_number = preg_replace('/^0+/', '', $po_item['PO_ITEM']);
                        if ($line->material_no == trim($po_item['MATERIAL'])) {
                            if ($line->po_item == $sap_po_item_number) {
                                $line->update(['qty_po' => intval($po_item['DISP_QUAN'])]);
                            }
                        }
                    }
                }

                $linesDataUpdated = Lines::where('trx_po_headers_id', $header_id)->get();
                $lines = [];
                foreach ($linesDataUpdated as $line) {
                    $work_location = WorkLocation::where('id', $line->work_location_id)->first()->description;
                    $total_qty_on_hand = Lines::whereNotNull('trx_po_headers_id')
                        ->where('po_no', $headerData->no_po)
                        ->where('material_no', $line->material_no)->sum('qty_on_hand');
                    $lines[] = [
                        'id' => $line->id,
                        'po_item' => $line->po_item,
                        'material_desc' => $line->material_desc,
                        'qty_po' => $line->qty_po,
                        'qty_open' => $line->qty_gr,
                        'qty_on_hand' => $line->qty_on_hand,
                        'qty_uom' => $line->uom,
                        'plant' => $work_location,
                        'uom' => $line->uom,
                        'material_number' => $line->material_no,
                        'total_qty_on_hand' => intval($total_qty_on_hand)
                    ];
                }
            }
            $all_datas[] = [
                'id' => $header_id,
                'no_po' => $headerData->no_po,
                'nama_vendor' => $vendorName,
                'po_date' => DateTime::createFromFormat('Y-m-d H:i:s', $headerData->po_date)->format('d F Y'),
                'invoice_date' => DateTime::createFromFormat('Y-m-d H:i:s', $headerData->invoice_date)->format('d F Y'),
                'received_date' => DateTime::createFromFormat('Y-m-d H:i:s', $headerData->received_date)->format('d F Y'),
                'status_gr' => $headerData->status,
                'lines' => $lines
            ];
        }
        $statusCheck = collect($all_datas)->pluck('status_gr')->unique();
        $isValid = 'open';
        if ($statusCheck->contains('invalid')) {
            $isValid = 'invalid';
        } elseif ($statusCheck->every(function ($status) {
            return $status === Status::submit;
        })) {
            $isValid = 'submit';
        }

        return response()->json([
            'status' => 200,
            'header_ids' => $header_ids,
            'is_valid' => $isValid,
            'consignment_no' => strtoupper($requestData['consignment_no']),
            'data' => $all_datas
        ]);
    }

    public function showAllTable(Request $request)
    {
        // Extract request data
        $requestData = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);
        $user_location = $data_user['findOra']->work_location_id;
        // $user_location = 27;

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ??  10;
        $sortCol = $requestData['sortCol'] ?? 'created_at';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;
        $location = $requestData['location'] ?? null;

        switch ($location) {
            case 25:
                $locationCondition = "";
                break;
            default:
                $locationCondition = "work_location_id = '{$location}' or work_location_id IS null";
        }

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'consignment_no' => null,
            'status' => null,
            'po_date' => null,
            'vendor_name' => null,
            'created_at' => null,
            'created_by' => null,
            'updated_at' => null,
            'updated_by' => null
        ];

        $related = [
            [
                'model' => 'vendor',
                'fields' => ['vendor_name'],
            ],
            [
                'model' => 'invoice',
                'fields' => ['consignment_no'],
            ],
            [
                'model' => 'header',
                'fields' => ['status']
            ]
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        // Build the custom SQL query for count
        $countQuery = "
            SELECT COUNT(*) as total
            FROM (
                SELECT 
                    trx_po_invoices.consignment_no as consignment_no,
                    trx_po_gr_histories.work_location_id as work_location_id,
                    trx_po_headers.status as status,
                    DATE_FORMAT(MIN(trx_po_headers.po_date), '%d %M %Y') AS po_date,
                    MIN(trx_po_headers.created_at) AS created_at,
                    MIN(trx_po_headers.created_by) AS created_by,
                    MAX(trx_po_headers.updated_at) AS updated_at,
                    MAX(trx_po_headers.updated_by) AS updated_by,
                    ms_vendors.vendor_name
                FROM 
                    trx_po_invoices
                JOIN 
                    trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                LEFT JOIN 
                    trx_po_gr_histories ON trx_po_headers.no_po COLLATE utf8mb4_unicode_ci = trx_po_gr_histories.po_no COLLATE utf8mb4_unicode_ci
                JOIN 
                    ms_vendors ON trx_po_headers.vendor_id = ms_vendors.id
                WHERE 
                    trx_po_headers.status = 'invalid' OR 
                    (trx_po_headers.status IN ('open', 'submit') AND trx_po_invoices.consignment_no NOT IN (
                        SELECT consignment_no 
                        FROM trx_po_invoices
                        JOIN trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                        WHERE trx_po_headers.status = 'invalid'
                    ))
                GROUP BY 
                    consignment_no, work_location_id, status, vendor_name 
                    " . ($locationCondition ? 'HAVING ' . $locationCondition : '')  . "
            ) AS subquery
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . ";
        ";

        try {
            // Get the total count of records that match the filter criteria
            $totalCount = DB::connection('vicon')->select($countQuery)[0]->total;
        } catch (Exception $e) {
            $totalCount = 0;
        }


        // Build the custom SQL query for data retrieval
        // "id, no_po, vendor_name, po_date, total_po_item, consignment_no, status"
        // "consignment_no, satatus, po_date, vendor_name, created_at, created_by, updated_at, updated_by"
        $dataQuery = "
            SELECT 
                consignment_no,
                status,
                po_date,
                vendor_name,
                created_at,
                created_by,
                updated_at,
                updated_by
            FROM (
                SELECT 
                    trx_po_invoices.consignment_no,
                    trx_po_gr_histories.work_location_id,
                    trx_po_headers.status,
                    DATE_FORMAT(MIN(trx_po_headers.po_date), '%d %M %Y') AS po_date,
                    MIN(trx_po_headers.created_at) AS created_at,
                    MIN(trx_po_headers.created_by) AS created_by,
                    MAX(trx_po_headers.updated_at) AS updated_at,
                    MAX(trx_po_headers.updated_by) AS updated_by,
                    ms_vendors.vendor_name
                FROM 
                    trx_po_invoices
                JOIN 
                    trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                LEFT JOIN 
                    trx_po_gr_histories ON trx_po_headers.no_po COLLATE utf8mb4_unicode_ci = trx_po_gr_histories.po_no COLLATE utf8mb4_unicode_ci
                JOIN 
                    ms_vendors ON trx_po_headers.vendor_id = ms_vendors.id
                WHERE 
                status = 'invalid' OR 
                (status IN ('open', 'submit') AND consignment_no NOT IN (
                    SELECT consignment_no 
                    FROM trx_po_invoices
                    JOIN trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                    WHERE trx_po_headers.status = 'invalid'
                ))
                GROUP BY 
                    trx_po_invoices.consignment_no, trx_po_gr_histories.work_location_id, trx_po_headers.status, ms_vendors.vendor_name
                " . ($locationCondition ? 'HAVING ' . $locationCondition : '')  . "
            ) AS subquery
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            ORDER BY
              CASE
                WHEN status = 'invalid' THEN 1
                WHEN status = 'open' THEN 2
                WHEN status = 'submit' THEN 3
                ELSE 4
              END,
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;";

        // dd($dataQuery);
        try {
            $data = DB::connection('vicon')->select($dataQuery);
        } catch (Exception $e) {
            $data = [];
        }

        $pagination = [
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $pageSize),
            'totalRecord' => $totalCount,
        ];


        if ($location == null || $location != strval($user_location) && $user_location != 25) {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }

        if (count($data) > 0) {
            $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        } else {
            $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
            return response()->json(['status' => 200, 'values' => $connectionRespond]);
        }
    }

    public function getWorkLocation(Request $request)
    {
        // Extract request data
        $requestData = $request->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);
        $user_location =  $data_user['findOra']->work_location_id;

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        switch ($user_location) {
            case 25:
                $status = 200;
                $locationCondition = [
                    [
                        'id' => 15,
                        'site_name' => "TIMIKA"
                    ],
                    [
                        'id' => 13,
                        'site_name' => "SANGATTA"
                    ],
                ];
                break;
            case 15:
                $status = 200;
                $locationCondition = [
                    [
                        'id' => 15,
                        'site_name' => "TIMIKA"
                    ]
                ];
                break;
            case 13:
                $status = 200;
                $locationCondition = [
                    [
                        'id' => 13,
                        'site_name' => "SANGATTA"
                    ]
                ];
                break;
            default:
                $status = 403;
                $locationCondition = [];
        }
        return response()->json(['status' => $status, 'values' => $locationCondition]);
    }

    public function getGRHistories(Request $request)
    {
        $requestData = $request->json()->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $lineId = $requestData['id'];
        $status = Status::submit;

        $lineData = Lines::where('id', $lineId)
            ->select(
                'po_no',
                'material_desc',
                'qty_po',
                'qty_gr',
                'qty_on_hand',
                'uom',
                'work_location_id',
                'material_no'
            )
            ->first();
        $total_qty_on_hand = Lines::whereNotNull('trx_po_headers_id')
            ->where('po_no', $lineData->po_no)
            ->where('material_no', $lineData->material_no)
            ->sum('qty_on_hand');

        $work_location = WorkLocation::where('id', $lineData->work_location_id)->first()->description;
        $get_gr_histories = Lines::join('trx_po_headers', function ($join) {
            $join->on(DB::raw('BINARY `trx_po_gr_histories`.`trx_po_headers_id`'), '=', DB::raw('BINARY `trx_po_headers`.`id`'));
        })
            ->where('trx_po_gr_histories.po_no', $lineData->po_no)
            ->where('trx_po_gr_histories.material_no', $lineData->material_no)
            ->where('trx_po_headers.status', $status)
            ->select('trx_po_gr_histories.id', 'trx_po_gr_histories.material_doc_no', 'trx_po_gr_histories.updated_at', 'trx_po_gr_histories.qty_on_hand')
            ->get();

        $lines_history = [];

        foreach ($get_gr_histories as $history) {
            $lines_history[] = [
                'id' => $history->id,
                'no_gr' => $history->material_doc_no,
                'qty_gr' => $history->qty_on_hand,
                'date' => $history->updated_at->format('d F Y'),
            ];
        }

        $historyAttachments = [];
        $get_all_attachments = Invoice::join('trx_po_headers', 'trx_po_headers.id', '=', 'trx_po_invoices.trx_po_headers_id')
            // ->join('trx_po_gr_histories', 'trx_po_gr_histories.trx_po_headers_id', '=', 'trx_po_invoices.trx_po_headers_id')
            ->join('trx_po_gr_histories', DB::raw('trx_po_invoices.material_number COLLATE utf8mb4_unicode_ci'), '=', DB::raw('trx_po_gr_histories.material_no COLLATE utf8mb4_unicode_ci'))
            ->where('trx_po_invoices.po_no', $lineData->po_no)
            ->where('trx_po_invoices.material_number', $lineData->material_no)
            ->select(
                'trx_po_invoices.sharepoint_url',
                'trx_po_invoices.invoice_no',
                'trx_po_invoices.created_at',
                'trx_po_gr_histories.material_doc_no',
                'trx_po_invoices.consignment_no'
            )
            ->orderBy('trx_po_invoices.created_at', 'asc')
            ->get();
        foreach ($get_all_attachments as $attachment) {
            $historyAttachments[] = [
                'sharepoint_url' => $attachment->sharepoint_url,
                'invoice_no' => $attachment->invoice_no,
                'received_date' => $attachment->created_at->format('d F Y'),
                'no_gr' => !empty($attachment->material_doc_no) ? $attachment->material_doc_no : $attachment->consignment_no
            ];
        }

        return response()->json([
            'status' => 200,
            'id' => $lineId,
            'no_po' => $lineData->po_no,
            'po_item' => $lineData->po_item,
            'material_desc' => $lineData->material_desc,
            'qty_po' => $lineData->qty_po,
            'qty_open' => $lineData->qty_gr,
            'qty_on_hand' => intval($total_qty_on_hand),
            'qty_uom' => $lineData->uom,
            'plant' => $work_location,
            'material_no' => $lineData->material_no,
            'lines' => $lines_history,
            'attachments' => $historyAttachments
        ]);
    }

    public function deleteGR(Request $request)
    {
        $requestData = $request->json()->all();
        $userId = $request->attributes->get('userAuth');
        // $userId = 434;

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $poId = $requestData['id'];
        $status = Status::submit;

        $header = Header::where('id', $poId)->first();

        if ($header == null) {
            return response()->json(['status' => 400, 'values' => 'Data tidak ditemukan', 'message' => 'ID Tidak Ditemukan']);
        }

        // Cek Status
        if ($header->status != $status) {
            // Delete Table GR Lines
            Lines::where('trx_po_headers_id', $poId)->delete();
            Invoice::where('trx_po_headers_id', $poId)->delete();

            // Delete Table Header PO
            $header->delete();

            return response()->json(['status' => 200, 'id' => $poId, 'message' => 'Data berhasil dihapus']);
        } else {
            return response()->json(['status' => 400, 'values' => 'Status Sudah Submit', 'message' => 'Data Tidak Dapat Dihapus!']);
        }
    }

    public function exportData(Request $request)
    {
        try {
            $userId = $request->attributes->get('userAuth');
            // $userId = 434;

            /*------------------------------------------------------------------*/
            /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
            $data_user = $this->globalController->get_info_user($userId);

            if ($data_user['status'] == 500) {
                return response()->json(['status' => 500, 'values' => $data_user['values']]);
            }
            /*------------------------------------------------------------------*/
            $pagination = $request->input('pagination');
            $columns = $pagination['columns'];
            $sortCol = $pagination['sortCol'] ?? 'created_at';
            $sortVal = $pagination['sortVal'] ?? 'asc';
            $filters = $pagination['filters'] ?? null;

            $specialWhere = null;

            // Build your where condition based on filters
            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
            }

            // Build your select statement dynamically based on fieldValues
            $fieldValues = array_column($columns, 'field');
            // print_r($fieldValues);
            // return response()->json(['status' => 200, 'values' => $fieldValues]);
            $select = '';
            foreach ($fieldValues as $key => $fieldValue) {
                if ($fieldValue === 'vendor_name') {
                    $select .= 'vendor.vendor_name as vendor_name';
                } else if ($fieldValue === 'total_po_item') {
                    $select .= '(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_headers_id = trx_po_headers.id) as total_po_item';
                } else {
                    $select .= 'trx_po_headers.' . $fieldValue;
                }

                if ($key < count($fieldValues) - 1) {
                    $select .= ', '; // Add comma unless it's the last element
                }
            }

            // Construct your query
            $dataQuery = "
            SELECT 
                consignment_no,
                status,
                po_date,
                vendor_name,
                created_at,
                created_by,
                updated_at,
                updated_by
            FROM (
                SELECT 
                    trx_po_invoices.consignment_no,
                    trx_po_gr_histories.work_location_id,
                    trx_po_headers.status,
                    DATE_FORMAT(MIN(trx_po_headers.po_date), '%d %M %Y') AS po_date,
                    MIN(trx_po_headers.created_at) AS created_at,
                    MIN(trx_po_headers.created_by) AS created_by,
                    MAX(trx_po_headers.updated_at) AS updated_at,
                    MAX(trx_po_headers.updated_by) AS updated_by,
                    ms_vendors.vendor_name
                FROM 
                    trx_po_invoices
                JOIN 
                    trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                LEFT JOIN 
                    trx_po_gr_histories ON trx_po_headers.no_po COLLATE utf8mb4_unicode_ci = trx_po_gr_histories.po_no COLLATE utf8mb4_unicode_ci
                JOIN 
                    ms_vendors ON trx_po_headers.vendor_id = ms_vendors.id
                WHERE 
                status = 'invalid' OR 
                (status IN ('open', 'submit') AND consignment_no NOT IN (
                    SELECT consignment_no 
                    FROM trx_po_invoices
                    JOIN trx_po_headers ON trx_po_invoices.trx_po_headers_id = trx_po_headers.id
                    WHERE trx_po_headers.status = 'invalid'
                ))
                GROUP BY 
                    trx_po_invoices.consignment_no, trx_po_gr_histories.work_location_id, trx_po_headers.status, ms_vendors.vendor_name
            ) AS subquery
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            ORDER BY
              CASE
                WHEN status = 'invalid' THEN 1
                WHEN status = 'open' THEN 2
                WHEN status = 'submit' THEN 3
                ELSE 4
              END,
                $sortCol $sortVal
            LIMIT
                $pageSize
            OFFSET
                $offset;";

            // Execute your query
            $BackdatesData = DB::connection('vicon')->select($dataQuery);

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
            foreach ($BackdatesData as $data) {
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
            header('Content-Disposition: attachment; filename=Good Receipt Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
        }
    }

    public function submitGR(Request $request)
    {
        ini_set('max_execution_time', 300);
        $requestData = $request->json()->all();
        $userId = $request->attributes->get('userAuth');
        $find_user = User::where('id', $userId)->first();
        $username = substr($find_user->sname, 0, 25);

        /*------------------------------------------------------------------*/
        /* get info user login in Global 
            findNrp -> data from table user
            findEmp -> data from table Employee
            findOra -> data from table OrganizationAssignment
            findEwt -> data from table EmployeeWorktime
            to call data : $data_user['findEmp']->id
        */
        $data_user = $this->globalController->get_info_user($userId);

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        $allHeaderId = $requestData['id'];
        $allHeaderData = [];
        $allConsignmentNote = [];
        foreach ($allHeaderId as $headerId) {
            $header = Header::join("trx_po_invoices", "trx_po_headers.id", "=", "trx_po_invoices.trx_po_headers_id")
                ->where('trx_po_headers.id', $headerId)
                ->select('trx_po_headers.id as header_id', 'trx_po_invoices.id as invoice_id', 'trx_po_headers.*', 'trx_po_invoices.*')
                ->first();
            $allHeaderData[] = $header;
            $allConsignmentNote[] = $header->consignment_no;
        }

        if ($this->checkArrayElementsSame($allConsignmentNote)) {
            $all_data_good_item = [];
            $all_data_good_item_gr = [];
            $all_good_item_commit_gr = [];
            $deliv_item = 0;
            foreach ($allHeaderData as $headerData) {
                $error_log = "error:create connection SAP";
                $lines = Lines::where('trx_po_headers_id', $headerData->header_id)->get();
                $good_item_gr = array();
                $good_item_gr_id = array();
                foreach ($lines as $line) {
                    $conv_data = array(
                        'uom' => $line['uom']
                    );
                    $uom_send = $this->globalController->conversion($conv_data);

                    if (intval($line['qty_gr']) > 0) {
                        if (intval($line['qty_gr']) > intval($line['qty_po'])) {
                            $result['data'] = 'Error Qty GR melebihi Qty PO!';
                            $result['message'] = 'error';
                            return response()->json(['status' => 200, 'values' => $result]);
                        }
                        $deliv_item = $deliv_item + 10;
                        $all_data_good_item[] = array(
                            "MATERIAL" => $line['material_no'],
                            "MATL_DESC" => $line['material_desc'],
                            "PO_NUMBER" => $line['po_no'],
                            "PO_ITEM" => $line['po_item'],
                            "DELIV_QTY" => $line['qty_gr'],
                            "UNIT" => $uom_send["uom"]
                        );
                        $get_work_location = WorkLocation::select('sname')->where('id', '=', $line->work_location_id)->first();
                        $good_item_gr[] = array(
                            "plant" => substr($get_work_location->sname, 0, 4),
                            "storage_location" => $line["storage_location"],
                            "move_type" => $line["movement_type"],
                            "no_po" => $line["po_no"],
                            "po_item" => $line["po_item"],
                            "qty_gr" => $line["qty_gr"],
                            "qty_po" => $line["qty_po"],
                            "qty_on_hand" => $line["qty_on_hand"],
                            "uom" => $uom_send["uom"],
                            "material_no" => $line["material_no"],
                            "material_desc" => $line["material_desc"],
                            "queue" => $line["queue"],
                            "deliv_item_to_search" => $deliv_item
                        );
                        $good_item_gr_id[] = $line->id;
                        $all_good_item_commit_gr[] = array(
                            "MATERIAL" => $line['material_no'],
                            "PLANT" => substr($get_work_location->sname, 0, 4),
                            "MOVE_TYPE" => $line["movement_type"],
                            // "DELIV_ITEM_TO_SEARCH" => strval($deliv_item), // nomor item di inbound
                            "PO_NUMBER" => $line["po_no"],
                            "PO_ITEM" => $line["po_item"],
                            "ENTRY_QNT" => $line["qty_gr"],
                            "ENTRY_UOM" => $uom_send["uom"],
                            "MVT_IND" => "B"
                        );
                    }
                }
                $all_data_good_item_gr[] = [
                    $headerData->header_id => [
                        "good_item_gr" => $good_item_gr,
                        "good_item_gr_id" => $good_item_gr_id
                    ]
                ];
            }

            try {
                $result_query = $this->createInboundDelivery($allConsignmentNote[0], $all_data_good_item);
                if ($result_query['EF_DELIVERY'] != '' && $result_query['EF_DELIVERY'] != null) {
                    $deliv_numb_to_search = $result_query['EF_DELIVERY'];
                } else {
                    $result['data'] = 'Error Create Inbound Doc!';
                    $result['message'] = 'error';
                    return response()->json(['status' => 200, 'values' => $result]);
                }

                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($this->sapConfig, $options);
                $f = $c->getFunction('BAPI_GOODSMVT_CREATE');
                $this->updateConsigmentInbound($allConsignmentNote[0], $deliv_numb_to_search);

                $nomor_inbound = ["DELIV_NUMB_TO_SEARCH" => $deliv_numb_to_search];
                $all_good_item_commit_gr = array_map(function ($item) use ($nomor_inbound) {
                    return array_merge($item, $nomor_inbound);
                }, $all_good_item_commit_gr);


                if (count($all_good_item_commit_gr) > 0) {
                    $date = date("Ymd");
                    $result_query = $f->invoke([
                        'GOODSMVT_HEADER' => [
                            "PSTNG_DATE" => $date,
                            "DOC_DATE" => $date,
                            "REF_DOC_NO" => ltrim($deliv_numb_to_search, '0'), //untuk inbound delivery
                            "HEADER_TXT" => $username //untuk save nama user
                        ],

                        'GOODSMVT_CODE' => ["GM_CODE" => "01"],
                        'GOODSMVT_ITEM' => $all_good_item_commit_gr
                    ]);


                    $materialDoc = trim($result_query['MATERIALDOCUMENT']);
                    $matDocYear = $result_query['MATDOCUMENTYEAR'];

                    if ($materialDoc != '' && $matDocYear != '0000') {
                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                        $f_commit->invoke();
                        sleep(3);

                        $material_doc_details = $this->getDataMaterialDoc($materialDoc, date("Y"));
                        // dd($material_doc_details);

                        foreach ($all_data_good_item_gr as $keys => $value) {
                            $headerId = array_keys($value)[0];
                            foreach ($value as $data_gr) {
                                $no_po = Header::where('id', $headerId)->first()->no_po;
                                try {
                                    // sleep(2);
                                    $data_ekbe = $this->getDataEkbe($no_po, $materialDoc);
                                    for ($i = 0; $i < count($data_gr["good_item_gr"]); $i++) {
                                        if (intval($data_gr["good_item_gr"][$i]['qty_gr']) > 0) {
                                            // $ref_doc_item = sprintf('%04d', $data_gr["good_item_gr"][$i]['deliv_item_to_search'] / 10);
                                            $po_item = intval($data_gr["good_item_gr"][$i]['po_item']);

                                            $matd = $this->getMATDNumberFromMaterialDocData($material_doc_details, $data_gr["good_item_gr"][$i]["material_no"], $no_po);

                                            $gr_history = Lines::where('id', $data_gr["good_item_gr_id"][$i])->first();
                                            $gr_history->update([
                                                'updated_by' =>  $userId,
                                                'material_doc_item' => $data_ekbe[$po_item]['gr_item'],
                                                'batch' => $data_ekbe[$po_item]['batch'],
                                                'material_doc_no' => $materialDoc,
                                                'material_doc_year' => $matDocYear,
                                                'qty_gr' => 0,
                                                'qty_on_hand' => intval($data_gr["good_item_gr"][$i]['qty_on_hand']) + intval($data_gr["good_item_gr"][$i]['qty_gr']),
                                                'queue' => intval($data_gr["good_item_gr"][$i]['queue']) + 1,
                                                'delivery_inbound' => $deliv_numb_to_search,
                                                // 'delivery_inbound_item' => $data_gr["good_item_gr"][$i]['deliv_item_to_search'],
                                                'delivery_inbound_item' => strval(intval($matd) * 10)
                                            ]);

                                            $headerData = Header::join("trx_po_invoices", "trx_po_headers.id", "=", "trx_po_invoices.trx_po_headers_id")
                                                ->where('trx_po_headers.id', $gr_history->trx_po_headers_id)
                                                ->where('trx_po_invoices.material_number', $gr_history->material_no)
                                                ->select('trx_po_headers.id as header_id', 'trx_po_invoices.id as invoice_id', 'trx_po_headers.*', 'trx_po_invoices.*')
                                                ->first();

                                            $vinHeaderData = VinHeader::firstOrCreate([
                                                'created_by' => $userId,
                                                'no_po' => $no_po,
                                                'po_date' => $headerData['po_date'],
                                                'invoice_date' => $headerData['invoice_date'],
                                                'received_date' => $headerData['received_date'],
                                                'no_invoice' => $headerData['invoice_no'],
                                                'bus_area' => '0001',
                                                'status' => Status::open,
                                                'tax' => 'M0',
                                                'vendor_id' => $headerData['vendor_id'],
                                                'currency' => "USD",
                                                'trx_po_headers_id' => $headerData['header_id'],
                                                'posting_date' => date("Y-m-d")
                                            ]);

                                            VinLines::create([
                                                'created_by' => $userId,
                                                'trx_vin_headers_id' => $vinHeaderData->id,
                                                'qty' => $headerData['qty_supp'],
                                                'qty_on_hand' => 0,
                                                'uom' => $gr_history->uom,
                                                'amount' => $headerData['total_price'],
                                                'material_no' => $gr_history->material_no,
                                                'reference' => $materialDoc,
                                                // 'ref_doc_item' => $ref_doc_item,
                                                'ref_doc_item' => $matd,
                                                'tax' => "M0"
                                            ]);
                                        }
                                    }
                                    Header::where('id', $headerId)->update([
                                        'status' => Status::submit,
                                        'updated_by' => $userId
                                    ]);
                                    $result['data'] = $materialDoc . '|' . $matDocYear;
                                    $result['message'] = 'Successfully Processed';
                                } catch (\Throwable $th) {
                                    return $th;
                                }
                            }
                        }
                    } else {
                        $error_message = array();
                        foreach ($result_query['RETURN'] as $item) {
                            $error_message[] = $item['MESSAGE'];
                        }
                        $result['data'] = $error_message;
                        $result['message'] = 'Exception 2';
                        $result['values'] = $error_message;
                    }
                } else {
                    $result['data'] = 'No item selected or Qty GR 0';
                    $result['message'] = 'error';
                }
            } catch (SapException $ex) {
                $result['result'] = $error_log;
                $result['message'] = $ex->getMessage();
            }
            return response()->json(['status' => 200, 'values' => $result]);
        } else {
            return response()->json(['status' => 400, 'values' => 'Consignment Note Harus Sama', 'message' => 'Data Tidak Dapat Disubmit!']);
        }
    }

    private function updateConsigmentInbound($consigment_no, $inbound_no)
    {
        $options = ['use_function_desc_cache' => false];
        $sap_connection = new SapConnection($this->sapConfig, $options);

        $sap_function = $sap_connection->getFunction('WS_DELIVERY_UPDATE');
        $result_query = $sap_function->invoke(
            [
                "VBKOK_WA" => [
                    "VBELN_VL" => $inbound_no,
                    "BOLNR" => $consigment_no
                ],
                "COMMIT" => "X",
                "DELIVERY" => $inbound_no
            ]
        );
        $f_commit = $sap_connection->getFunction('BAPI_TRANSACTION_COMMIT');
        $f_commit->invoke();


        return $result_query;
    }

    private function getDataMaterialDoc($material_doc_no, $material_doc_year)
    {
        $options = ['use_function_desc_cache' => false];
        $sap_connection = new SapConnection($this->sapConfig, $options);

        $sap_function = $sap_connection->getFunction('BAPI_GOODSMVT_GETDETAIL');
        $result_query = $sap_function->invoke(
            [
                "MATERIALDOCUMENT" => $material_doc_no,
                "MATDOCUMENTYEAR" => $material_doc_year
            ]
        );

        return $result_query;
    }

    function getMATDNumberFromMaterialDocData($data, $material_number, $po_number)
    {
        if (isset($data['GOODSMVT_ITEMS'])) {
            foreach ($data['GOODSMVT_ITEMS'] as $item) {
                if (trim($item['MATERIAL']) === $material_number && $item['PO_NUMBER'] == $po_number) {
                    return $item['MATDOC_ITM'];
                }
            }
        }
        return null;
    }

    private function createInboundDelivery($consignment_no, $good_item_array)
    {
        $options = ['use_function_desc_cache' => false];
        $sap_connection = new SapConnection($this->sapConfig, $options);

        $sap_function = $sap_connection->getFunction('BBP_INB_DELIVERY_CREATE');
        $date = date("Ymd");
        $time = date("His");
        $result_query = $sap_function->invoke(
            [
                'IS_INB_DELIVERY_HEADER' => [
                    "DELIV_DATE" => $date,
                    "DELIV_TIME" => $time,
                    "BILLOFLAD" => $consignment_no
                ],

                'IT_INB_DELIVERY_DETAIL' => $good_item_array
            ]
        );
        $f_commit = $sap_connection->getFunction('BAPI_TRANSACTION_COMMIT');
        $f_commit->invoke();


        return $result_query;
    }

    private function checkArrayElementsSame($array)
    {
        if (empty($array)) {
            return false;
        }
        $firstElement = $array[0];
        foreach ($array as $element) {
            if ($element !== $firstElement) {
                return false;
            }
        }
        return true;
    }
    private function getDataEkbe($no_po, $gr_no)
    {
        // $no_po = '8120000337';
        // $gr_no = '5000010255';

        $config = [
            'ashost' => env('SAP_AHOST'),
            'sysnr'  => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user'   => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace'  => SapConnection::TRACE_LEVEL_OFF,
            // 'saprouter' => env('SAP_SAPROUTER'),
        ];
        $options = [
            'use_function_desc_cache' => false,
        ];

        try {
            $c = new SapConnection($config, $options);
            $final_result = array();
            $f_ekbe = $c->getFunction('RFC_READ_TABLE');
            $result_ekbe = $f_ekbe->invoke([
                'QUERY_TABLE' => 'EKBE',
                'DELIMITER' => '|',
                'OPTIONS' => [
                    [
                        "TEXT" => "BELNR = '$gr_no'"
                    ]
                ],
                'FIELDS' => [
                    [
                        "FIELDNAME" => "EBELP",
                        "TYPE" => "N",
                        "FIELDTEXT" => "Item Number of Purchasing Document"
                    ],
                    [
                        "FIELDNAME" => "EBELN",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Purchasing Document Number"
                    ],
                    [
                        "FIELDNAME" => "BELNR",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Number of Material Document"
                    ],
                    [
                        "FIELDNAME" => "CHARG",
                        "TYPE" => "C",
                        "FIELDTEXT" => "Batch Number"
                    ],
                    [
                        "FIELDNAME" => "BUZEI",
                        "TYPE" => "N",
                        "FIELDTEXT" => "Item in Material Document"
                    ]
                ]
            ]);
            // print_r($result_ekbe['DATA']);exit();
            $data = array();

            for ($i = 0; $i < count($result_ekbe['DATA']); $i++) {
                $exp = explode('|', trim($result_ekbe['DATA'][$i]['WA']));
                $data[intval($exp[0])] = ([
                    'no_po' => $exp[1],
                    'gr_po' => $exp[2],
                    'batch' => $exp[3],
                    'gr_item' => intval($exp[4]),
                ]);
            }

            return $data;
        } catch (\Throwable $th) {
            return 'error';
        }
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
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name LIKE '%$value%'";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no LIKE '%$value%'";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } else {
                            $condition = "trx_po_headers.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name ILIKE '$value%'";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no ILIKE '$value%'";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } else {
                            $condition = "trx_po_headers.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name ILIKE '%$value'";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no ILIKE '%$value'";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } else {
                            $condition = "trx_po_headers.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name IS NULL";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no IS NULL";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) IS NULL";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) IS NULL";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) IS NULL";
                        } else {
                            $condition = "trx_po_headers.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name IS NOT NULL";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no IS NOT NULL";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) IS NOT NULL";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) IS NOT NULL";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) IS NOT NULL";
                        } else {
                            $condition = "trx_po_headers.$field IS NOT NULL";
                        }
                        break;

                    case 'between':
                        $operatorValue = 'BETWEEN';
                        $values = explode(',', $value);
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } else {
                            $condition = "trx_po_headers.$field BETWEEN '$values[0]' AND '$values[1]'";
                        }
                        break;
                    case 'notBetween':
                        $operatorValue = 'NOT BETWEEN';
                        $values = explode(',', $value);
                        if ($field == 'vendor_name') {
                            $condition = "vendor_name NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'consignment_no') {
                            $condition = "consignment_no NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'po_date') {
                            $condition = "DATE(po_date) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'created_at') {
                            $condition = "DATE(created_at) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'updated_at') {
                            $condition = "DATE(updated_at) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } else {
                            $condition = "trx_po_headers.$field NOT BETWEEN '$values[0]' AND '$values[1]'";
                        }
                        break;
                        // Add more cases for other operators as needed
                }
                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'vendor_name') {
                        return "vendor_name $operatorValue '$value'";
                    } elseif ($field == 'consignment_no') {
                        return "consignment_no $operatorValue '$value'";
                    } elseif ($field == 'po_date') {
                        return "DATE(po_date) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'created_at') {
                        return "DATE(created_at) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'updated_at') {
                        return "DATE(updated_at) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } else {
                        return "trx_po_headers.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    private function handleNewInvoice($jsonOcrData, $vendor_name, $result_get_po_sap, $sharepointLink)
    {
        if (empty($result_get_po_sap['PO_ITEMS'])) {
            $headerStatus = 'invalid';
        } else {
            $headerStatus = 'open';
        }
        $header = $this->insertPoHeaderData($jsonOcrData[0], $vendor_name, $result_get_po_sap, $headerStatus);

        if ($header['create'] == true && $headerStatus == 'open') {
            foreach ($jsonOcrData as $item) {
                $this->createInvoice($item, $sharepointLink, $header['id']);
            }
            foreach ($result_get_po_sap['PO_ITEMS'] as $po_item) {
                $this->insertPOLinesData($po_item, $header['id'], $jsonOcrData);
            }
        } else if ($header['create'] == true && $headerStatus == 'invalid') {
            foreach ($jsonOcrData as $item) {
                $this->createInvoice($item, $sharepointLink, $header['id']);
            }
        } else {
            foreach ($jsonOcrData as $item) {
                $invoice = Invoice::where('po_no', $item['CUSTOMER ORDER NO'])
                    ->where('invoice_no', $item['INVOICE NUMBER'])
                    ->where('material_number', $item['PART NUMBER'])
                    ->first();
                if ($invoice === null) {
                    $this->createInvoice($item, $sharepointLink, $header['id']);
                }
                $this->updatePoLinesData($item, $header['id'], $result_get_po_sap, false);
            }
        }

        if ($headerStatus == 'invalid') {
            return response()->json(['status' => 500, 'values' => 'SAP', 'message' => 'PO Items not found']);
        }
        return response()->json(['status' => 200, 'values' => 'Data inserted successfully', 'message' => 'Data PO Header and PO Lines inserted successfully']);
    }

    private function handleExistingInvoice($jsonOcrData, $vendor_name, $result_get_po_sap, $invoice_data, $sharepointLink)
    {
        if (empty($result_get_po_sap['PO_ITEMS'])) {
            return response()->json(['status' => 500, 'values' => 'SAP', 'message' => 'PO Items not found, data already added']);
        }

        $this->insertPoHeaderData($jsonOcrData[0], $vendor_name, $result_get_po_sap, 'update');
        $header_id = Header::where('id', $invoice_data->trx_po_headers_id)
            ->where('status', Status::open)
            ->first()->id;


        foreach ($jsonOcrData as $item) {
            $check_if_invoice_exist = Invoice::where('invoice_no', $item['INVOICE NUMBER'])
                ->where('material_number', $item['PART NUMBER'])
                ->where('invoice_no', $item['INVOICE NUMBER'])
                ->where('consignment_no', $item['CONSIGNMENT NOTE']);
            $update_invoice = false;
            if ($check_if_invoice_exist->exists()) {
                $this->updateInvoice($check_if_invoice_exist, $item, $sharepointLink, $header_id, false);
                $update_invoice = true;
            } else {
                $this->createInvoice($item, $sharepointLink, $header_id);
            }
            $this->updatePoLinesData($item, $header_id, $result_get_po_sap, $update_invoice);
        }

        return response()->json(['status' => 200, 'values' => 'Data updated successfully', 'message' => 'Data PO Header and PO Lines updated successfully']);
    }

    private function insertPoHeaderData($jsonOcrData, $vendor_name, $result_get_po_sap, $headerStatus)
    {
        $header_data = Header::join("trx_po_invoices", "trx_po_headers.id", "=", "trx_po_invoices.trx_po_headers_id")
            ->where('no_po', $jsonOcrData['CUSTOMER ORDER NO'])
            ->where('status', Status::open)
            ->where('trx_po_invoices.consignment_no', $jsonOcrData['CONSIGNMENT NOTE'])
            ->select('trx_po_headers.*')
            ->first();
        $userId = '1';
        if ($header_data !== null && $headerStatus == 'update') {
            $header_data->update([
                'updated_by' => $userId,
                'no_po' => $jsonOcrData['CUSTOMER ORDER NO'],
                'po_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['ISSUED']),
                'vendor_id' => $this->getVendorId($vendor_name),
                'invoice_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['INVOICED']),
                'received_date' => date("Y-m-d"),
            ]);
            return ['create' => false, 'id' => $header_data->id];
        } else {
            if ($headerStatus == 'invalid') {
                $new_header = Header::create([
                    'created_by' => $userId,
                    'no_po' => $jsonOcrData['CUSTOMER ORDER NO'],
                    'po_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['ISSUED']),
                    'vendor_id' => $this->getVendorId($vendor_name),
                    'invoice_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['INVOICED']),
                    'received_date' => date("Y-m-d"),
                    'movement_type' => '107',
                    'status' => Status::invalid,
                    'tagging_process' => 'InvoiceIntegrated',
                ]);
            } else {
                $new_header = Header::create([
                    'created_by' => $userId,
                    'no_po' => $jsonOcrData['CUSTOMER ORDER NO'],
                    'vendor_id' => $this->getVendorId($vendor_name),
                    'po_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['ISSUED']),

                    'invoice_date' => DateTime::createFromFormat('d/m/y', $jsonOcrData['INVOICED']),
                    'received_date' => date("Y-m-d"),
                    'movement_type' => '107',
                    'status' => Status::open,
                    'tagging_process' => 'InvoiceIntegrated',
                ]);
            }

            return ['create' => true, 'id' => $new_header->id, 'status' => $headerStatus];
        }
    }
    private function insertPOLinesData($po_item, $header_id, $jsonOcrDatas)
    {
        $userId = '1';
        $work_location_id = WorkLocation::select('id')->where('sname', 'LIKE', trim($po_item['PLANT']) . '%')->first()->id;
        $no_po = $jsonOcrDatas[0]['CUSTOMER ORDER NO'];
        $new_igr_lines = new Lines();
        $new_igr_lines->created_by = $userId;
        $new_igr_lines->trx_po_headers_id = $header_id;
        $new_igr_lines->po_no = $no_po;
        $new_igr_lines->po_item = intval($po_item['PO_ITEM']);
        $new_igr_lines->work_location_id = $work_location_id;
        $new_igr_lines->material_desc = trim($po_item['SHORT_TEXT']);
        $new_igr_lines->material_no = trim($po_item['MATERIAL']);
        $new_igr_lines->qty_po = intval($po_item['DISP_QUAN']);

        $check_on_hand = "0";
        $check_queue = Lines::join("trx_po_headers", "trx_po_gr_histories.trx_po_headers_id", "=", "trx_po_headers.id")
            ->where("status", Status::submit)
            ->where('po_no', $no_po)
            ->where('material_no', trim($po_item['MATERIAL']))
            ->count();
        $new_igr_lines->qty_on_hand = intval($check_on_hand);
        $new_igr_lines->qty_gr = 0; //Value jika tidak ada di invoice
        $new_igr_lines->material_doc_item = 0;
        $new_igr_lines->material_doc_year = "";
        $new_igr_lines->material_doc_no = "";
        $new_igr_lines->movement_type = "107";
        $new_igr_lines->storage_location = trim($po_item['STORE_LOC']);
        $new_igr_lines->queue = $check_queue;
        foreach ($jsonOcrDatas as $jsonOcrData) {
            if ($jsonOcrData['PART NUMBER'] == trim($po_item['MATERIAL'])) {
                // $new_igr_lines->qty_gr = $jsonOcrData['QTY SUP'];
                $data_qty_invoice = Invoice::where('po_no', $no_po)
                    ->where('material_number', trim($po_item['MATERIAL']))
                    ->where('invoice_no', $jsonOcrData['INVOICE NUMBER'])
                    ->first()
                    ->qty_supp;
                $new_igr_lines->qty_gr = $data_qty_invoice;
            }
        }
        $conv_data = ['uom' => trim($po_item['UNIT'])];
        $conv_result = $this->globalController->conversion($conv_data);
        $new_igr_lines->uom = $conv_result['uom'];

        $new_igr_lines->save();
    }

    private function updatePoLinesData($jsonOcrData, $header_id, $result_get_po_sap, $update_invoice)
    {
        $userId = '1';
        $igr_lines = Lines::where('trx_po_headers_id', $header_id)
            ->where('material_no', $jsonOcrData['PART NUMBER'])
            ->first();

        if ($igr_lines) {
            $test = [];
            foreach ($result_get_po_sap['PO_ITEMS'] as $po_item) {
                if ($jsonOcrData['PART NUMBER'] == trim($po_item['MATERIAL'])) {
                    if ($update_invoice == true) {
                        $qty_gr = intval($jsonOcrData['QTY SUP']);
                    } else {
                        $qty_gr = intval($igr_lines->qty_gr) + intval($jsonOcrData['QTY SUP']);
                    }
                    $lineData = [
                        'updated_by' => $userId,
                        'po_item' => intval($po_item['PO_ITEM']),
                        'qty_po' => intval($po_item['DISP_QUAN']),
                        'qty_gr' => $qty_gr,
                    ];
                    $igr_lines->update($lineData);
                }
            }
        }
    }


    private function getVendorId($vendor_name)
    {
        $userId = '1';
        return Vendor::firstOrCreate(
            ['vendor_name' => $vendor_name],
            ['created_by' => $userId]
        )->id;
    }

    private function getSapPoData(string $no_po)
    {
        $options = ['use_function_desc_cache' => false];
        $sap_connection = new SapConnection($this->sapConfig, $options);
        $sap_function = $sap_connection->getFunction('BAPI_PO_GETITEMS');

        return $sap_function->invoke(['PURCHASEORDER' => $no_po]);
    }

    private function createInvoice($item, $sharepointLink, $headerId)
    {
        $userId = '1';
        $data_invoice = Invoice::where('po_no', $item['CUSTOMER ORDER NO'])
            ->where('material_number', $item['PART NUMBER'])
            ->where('invoice_no', $item['INVOICE NUMBER'])
            ->first();
        if ($data_invoice === null) {
            Invoice::create([
                'created_by' => $userId,
                'sharepoint_url' => $sharepointLink,
                'po_no' => $item['CUSTOMER ORDER NO'],
                'invoice_no' => $item['INVOICE NUMBER'],
                'issued' => $item['ISSUED'],
                'consignment_no' => $item['CONSIGNMENT NOTE'],
                'material_number' => $item['PART NUMBER'],
                'description' => $item['DESCRIPTION'],
                'uom' => $item['UOM'],
                'qty_order' => $item['QTY ORD'],
                'qty_supp' => $item['QTY SUP'],
                'unit_price' => $item['UNIT PRICE'],
                'sales_type' => $item['SALE TYPE'],
                'total_price' => $item['TOTAL PRICE'],
                'filename' => "invoice.pdf",
                'trx_po_headers_id' => $headerId
            ]);
        } else {
            $this->updateInvoice($data_invoice, $item, $sharepointLink, $headerId, true);
        }
    }

    private function updateInvoice($invoice_data, $item, $sharepointLink, $headerId, $same_invoice_po_material)
    {
        $userId = '1';
        $updateData = [
            'updated_by' => $userId,
            'sharepoint_url' => $sharepointLink,
            'po_no' => $item['CUSTOMER ORDER NO'],
            'invoice_no' => $item['INVOICE NUMBER'],
            'issued' => $item['ISSUED'],
            'consignment_no' => $item['CONSIGNMENT NOTE'],
            'material_number' => $item['PART NUMBER'],
            'description' => $item['DESCRIPTION'],
            'uom' => $item['UOM'],
            'qty_order' => $item['QTY ORD'],
            'sales_type' => $item['SALE TYPE'],
            'filename' => "invoice.pdf",
            'trx_po_headers_id' => $headerId
        ];

        if ($same_invoice_po_material) {
            $updateData['qty_supp'] = $invoice_data->qty_supp + $item['QTY SUP'];
            $updateData['unit_price'] = $invoice_data->unit_price + $item['UNIT PRICE'];
            $updateData['total_price'] = $invoice_data->total_price + $item['TOTAL PRICE'];
        } else {
            $updateData['qty_supp'] = $item['QTY SUP'];
            $updateData['unit_price'] = $item['UNIT PRICE'];
            $updateData['total_price'] = $item['TOTAL PRICE'];
        }

        $invoice_data->update($updateData);
    }

    public function saveAttachmentFile(Request $request)
    {
        $file = $request->file('attachment');
        // $filename = $file->getClientOriginalName();
        $filename = '1-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalName();
        $folderPath = 'public/uploads/igr';

        if ($file->move(app()->basePath($folderPath), $filename)) {
            return response()->json(['status' => 200, 'values' => 'File uploaded', 'message' => $filename]);
        } else {
            return response()->json(['status' => 400, 'values' => 'File not not uploaded', 'message' => "error"]);
        }
    }

    public function getAttachments($filename)
    {
        $path = app()->basePath('public/uploads/igr') . '/' . $filename;

        if (file_exists($path)) {
            $file = file_get_contents($path);
            $type = mime_content_type($path);

            return response($file)->header('Content-Type', $type);
        } else {
            // Handle cases where the image does not exist
            abort(404);
        }
    }
}
