<?php

namespace App\Http\Controllers\vin;

// use App\Http\Models\Igr\Lines;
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

use App\Http\Models\Igr\{Header, Lines, Invoice, Vendor, Status};
use App\Http\Models\Vin\{VinHeader, VinLines};
use App\Http\Models\User;
use Exception;

class VendorInvoiceController extends BaseController
{
    protected $globalController;
    protected $sapConfig;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
        $this->sapConfig = [
            'ashost' => env('SAP_AHOST'),
            'sysnr' => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user' => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace' => SapConnection::TRACE_LEVEL_OFF,
        ];
    }

    public function showAllTable(Request $request)
    {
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
        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ?? 10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;
        $status = $requestData['status'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $pageSize,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $dataNull = [
            'created_at' => null,
            'created_by' => null,
            'id' => null,
            'no_invoice' => null,
            'no_po' => null,
            'invoice_date' => null,
            'total_price' => null,
            'updated_at' => null,
            'updated_by' => null,
            'vendor_name' => null,
            'status' => null,
            'posting_date' => null,
            'no_document' => null
        ];

        $related = [
            [
                'model' => 'vendor',
                'fields' => ['vendor_name'],
            ],
            [
                'model' => 'line',
                'fields' => ['total_amount'],
            ],
            [
                'model' => 'header',
                'fields' => ['no_document']
            ],
            [
                'model' => 'header',
                'fields' => ['posting_date']
            ]
            // Add more related models and fields as needed
        ];

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        if ($status) {
            $statusCondition = "trx_vin_headers.status = '$status'";
            $whereCondition = $whereCondition ? $whereCondition . " AND " . $statusCondition : $statusCondition;
        }

        // Build the custom SQL query for count
        $countQuery = "SELECT COUNT(*) as total
        FROM (
            SELECT
                trx_vin_headers.id,
                trx_vin_headers.no_po,
                DATE_FORMAT(trx_vin_headers.created_at, '%Y-%m-%d') as created_at,
                trx_vin_headers.created_by,
                DATE_FORMAT(trx_vin_headers.updated_at, '%Y-%m-%d') as updated_at,
                trx_vin_headers.updated_by,
                COALESCE(ms_vendors.vendor_name, '') AS vendor_name,
                trx_vin_headers.status,
                trx_vin_headers.bus_area,
                trx_vin_headers.no_invoice, 
                DATE_FORMAT(trx_vin_headers.posting_date, '%Y-%m-%d') as posting_date,
                trx_vin_headers.no_document,
                DATE_FORMAT(trx_vin_headers.invoice_date, '%d %M %Y') as invoice_date,
                DATE_FORMAT(trx_vin_headers.received_date, '%d %M %Y') as received_date,
                SUM(COALESCE(trx_vin_lines.amount, 0)) as total_amount
            FROM
                trx_vin_headers 
            LEFT JOIN
                trx_vin_lines ON trx_vin_headers.id = trx_vin_lines.trx_vin_headers_id         
            LEFT JOIN 
                ms_vendors ON trx_vin_headers.vendor_id = ms_vendors.id
            LEFT JOIN 
                trx_po_invoices ON trx_vin_headers.no_po = trx_po_invoices.po_no AND trx_vin_headers.no_invoice = trx_po_invoices.invoice_no
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            GROUP BY
                trx_vin_headers.id
            ) AS subquery;";

        try{
            // Get the total count of records that match the filter criteria
            $totalCount = DB::connection('vicon')->select($countQuery)[0]->total;
        }catch(Exception $e){
            $totalCount = 0;
        }
        $dataQuery = "
        SELECT
            trx_vin_headers.id,
            trx_vin_headers.no_po as no_po,
            DATE_FORMAT(trx_vin_headers.created_at, '%d %M %Y') as created_at,
            trx_vin_headers.created_by,
            DATE_FORMAT(trx_vin_headers.updated_at, '%d %M %Y') as updated_at,
            trx_vin_headers.updated_by,
            vendor.vendor_name AS vendor_name,
            trx_vin_headers.status,
            trx_vin_headers.bus_area,
            trx_vin_headers.no_invoice as no_invoice, 
            DATE_FORMAT(trx_vin_headers.posting_date, '%d %M %Y') as posting_date,
            trx_vin_headers.no_document,
            DATE_FORMAT(trx_vin_headers.invoice_date, '%d %M %Y') as invoice_date,
            DATE_FORMAT(trx_vin_headers.received_date, '%d %M %Y') as received_date,
            SUM(trx_vin_lines.amount) as total_amount
        FROM
            trx_vin_headers
        LEFT JOIN
            trx_vin_lines ON trx_vin_headers.id = trx_vin_lines.trx_vin_headers_id         
        LEFT JOIN 
            ms_vendors AS vendor ON trx_vin_headers.vendor_id = vendor.id
        LEFT JOIN 
            trx_po_invoices AS invoices ON trx_vin_headers.no_po = invoices.po_no
            AND trx_vin_headers.no_invoice = invoices.invoice_no
        " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
        GROUP BY
            trx_vin_headers.id,
            trx_vin_headers.no_po,
            trx_vin_headers.created_at,
            trx_vin_headers.created_by,
            trx_vin_headers.updated_at,
            trx_vin_headers.updated_by,
            vendor.vendor_name,
            trx_vin_headers.status,
            trx_vin_headers.bus_area,
            trx_vin_headers.no_invoice, 
            trx_vin_headers.posting_date,
            trx_vin_headers.no_document,
            trx_vin_headers.invoice_date,
            trx_vin_headers.received_date
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;
        ";
        // dd($dataQuery);
        try{
            $data = DB::connection('vicon')->select($dataQuery);
        }catch(Exception $e){
            $data = [];
        }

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

    public function getVinLines(Request $request)
    {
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

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $header_Id = $requestData['id'];

        $header_Data = VinHeader::where('id', $header_Id)
            ->first([
                'trx_vin_headers.bus_area as bus_area',
                'trx_vin_headers.currency as currency',
                'trx_vin_headers.id as id',
                'trx_vin_headers.invoice_date as invoice_date',
                'trx_vin_headers.no_invoice as no_invoice',
                'no_po as no_po',
                'trx_vin_headers.trx_po_headers_id as po_header_id',
                'trx_vin_headers.received_date as received_date',
                'trx_vin_headers.status as status_vin',
                'trx_vin_headers.tax as tax',
                'trx_vin_headers.po_date as po_date',
                'trx_vin_headers.vendor_id as vendor_id'
            ]);

        $sharepoint_url = Invoice::leftJoin('trx_vin_headers', function ($join) {
            $join->on(DB::raw('BINARY trx_vin_headers.no_po COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_po_invoices.po_no COLLATE utf8mb4_unicode_ci'))
                ->on(DB::raw('BINARY trx_vin_headers.no_invoice COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_po_invoices.invoice_no COLLATE utf8mb4_unicode_ci'));
        })->where('no_invoice', $header_Data->no_invoice)
            ->first();

        if (!$header_Data) {
            return response()->json(['status' => 404, 'values' => 'Data Lines Tidak Ditemukan ']);
        }

        $vendor_name = Vendor::where('id', $header_Data['vendor_id'])->first()->vendor_name;
        $total_amount = VinLines::where('trx_vin_headers_id', $header_Data['id'])->sum('amount');

        $lines = DB::connection('vicon')->table('trx_vin_lines')
            ->leftJoin('trx_vin_headers', 'trx_vin_headers.id', '=', 'trx_vin_lines.trx_vin_headers_id')
            ->leftJoin('trx_po_headers', 'trx_po_headers.id', '=', 'trx_vin_headers.trx_po_headers_id')
            ->leftJoin('trx_po_invoices', function ($join) {
                $join->on(DB::raw('BINARY trx_po_invoices.material_number COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_lines.material_no COLLATE utf8mb4_unicode_ci'))
                    ->on(DB::raw('BINARY trx_po_invoices.invoice_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_headers.no_invoice COLLATE utf8mb4_unicode_ci'))
                    ->on(DB::raw('BINARY trx_po_invoices.po_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_headers.no_po COLLATE utf8mb4_unicode_ci'));
            })
            ->leftJoin('trx_po_gr_histories', function ($join) {
                $join->on(DB::raw('BINARY trx_po_gr_histories.trx_po_headers_id COLLATE utf8mb4_unicode_ci'), '=', 'trx_vin_headers.trx_po_headers_id')
                    ->on(DB::raw('BINARY trx_po_gr_histories.material_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_lines.material_no COLLATE utf8mb4_unicode_ci'));
            })
            ->where('trx_vin_lines.trx_vin_headers_id', $header_Data['id'])
            ->get([
                'trx_vin_lines.amount as amount',
                'trx_vin_lines.id as id',
                'trx_po_invoices.description as po_text',
                'trx_vin_lines.material_no as material_no',
                'trx_po_gr_histories.material_desc as material_desc',
                'trx_vin_lines.uom as uom',
                'trx_vin_lines.reference as reference',
                'trx_po_gr_histories.po_item as po_item',
                'trx_vin_lines.qty as qty_open',
                'trx_po_gr_histories.qty_po as qty_po',
                'trx_vin_lines.qty_on_hand as qty_on_hand',
                'trx_vin_headers.tax as tax',
                'trx_vin_lines.tax as tax_line'
            ]);

        $lineData = [];
        $total_qty_on_hand = VinLines::join('trx_vin_headers', 'trx_vin_headers.id', '=', 'trx_vin_lines.trx_vin_headers_id')
            ->where('no_po', $header_Data->no_po)->sum('qty_on_hand');
        foreach ($lines as $lineDatas) {
            $lineData[] = [
                'amount' => $lineDatas->amount,
                'id' => $lineDatas->id,
                'material_desc' => $lineDatas->material_desc,
                'material_number' => $lineDatas->material_no,
                'po_item' => $lineDatas->po_item,
                'po_text' => $lineDatas->material_desc,
                'qty_on_hand' =>  rtrim(rtrim($lineDatas->qty_on_hand, '0'), '.'),
                'qty_open' => rtrim(rtrim($lineDatas->qty_open, '0'), '.'),
                'qty_po' => $lineDatas->qty_po,
                'uom' => $lineDatas->uom,
                'reference' => $lineDatas->reference,
                'tax' => $lineDatas->tax_line,
                'total_qty_on_hand' => intval($total_qty_on_hand)
            ];
        }

        return response()->json([
            'bus_area' => $header_Data->bus_area,
            'currency' => $header_Data->currency,
            'id' => $header_Data->id,
            'invoice_date' => DateTime::createFromFormat('Y-m-d H:i:s', $header_Data->invoice_date)->format('d F Y'),
            'lines' => $lineData,
            'nama_vendor' => $vendor_name,
            'no_invoice' => $header_Data->no_invoice,
            'no_po' => $header_Data->no_po,
            'po_date' => DateTime::createFromFormat('Y-m-d H:i:s', $header_Data->po_date)->format('d F Y'),
            'po_header_id' => $header_Data->po_header_id,
            'received_date' => DateTime::createFromFormat('Y-m-d H:i:s', $header_Data->received_date)->format('d F Y'),
            'status' => 200,
            'status_vin' => $header_Data->status_vin,
            'tax' => $header_Data->tax,
            'total_amount' => $total_amount,
            'sharepoint_url' => $sharepoint_url->sharepoint_url
        ]);
    }
    public function countVendorInvoice(Request $request)
    {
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

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/
        // Raw query to count invoices based on status and total count
        $statusOpen = Status::open;
        $statusSubmit = Status::submit;
        
        $dataQuery = "
            SELECT
                COUNT(CASE WHEN status = '$statusSubmit' THEN 1 END) as submit_count,
                COUNT(CASE WHEN status = '$statusOpen' THEN 1 END) as open_count,
                COUNT(*) as total_count
            FROM
                trx_vin_headers";

        $result = DB::connection('vicon')->select($dataQuery);

        if (empty($result)) {
            return response()->json(['status' => 404, 'message' => 'No data found']);
        }

        $counts = $result[0];

        return response()->json([
            'status' => 200,
            'submit_count' => $counts->submit_count,
            'open_count' => $counts->open_count,
            'total_count' => $counts->total_count,
        ]);
    }

    public function submitVin(Request $request)
    {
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

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $header_Id = $requestData['id'];

        $headerData = VinHeader::where('id', $header_Id)->first();

        $linesVin = VinLines::where('trx_vin_headers_id', $header_Id)->get();

        $lineDatas = [];

        foreach ($linesVin as $lineData) {
            $lineDatas[] = [
                "qty" => 0,
                "qty_on_hand" => $lineData->qty + $lineData->qty_on_hands,
                "id" => $lineData->id
            ];
        }

        $total_amount = DB::connection('vicon')->table('trx_vin_lines')
            ->where('trx_vin_headers_id', $header_Id)
            ->sum('amount');

        $submitData = DB::connection('vicon')->table('trx_vin_lines')
            ->leftJoin('trx_vin_headers', 'trx_vin_headers.id', '=', 'trx_vin_lines.trx_vin_headers_id')
            ->leftJoin('trx_po_headers', 'trx_po_headers.id', '=', 'trx_vin_headers.trx_po_headers_id')
            ->leftJoin('trx_po_invoices', function ($join) {
                $join->on(DB::raw('BINARY trx_po_invoices.material_number COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_lines.material_no COLLATE utf8mb4_unicode_ci'))
                    ->on(DB::raw('BINARY trx_po_invoices.invoice_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_headers.no_invoice COLLATE utf8mb4_unicode_ci'))
                    ->on(DB::raw('BINARY trx_po_invoices.po_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_headers.no_po COLLATE utf8mb4_unicode_ci'));
            })
            ->leftJoin('trx_po_gr_histories', function ($join) {
                $join->on(DB::raw('BINARY trx_po_gr_histories.trx_po_headers_id COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_headers.trx_po_headers_id COLLATE utf8mb4_unicode_ci'))
                    ->on(DB::raw('BINARY trx_po_gr_histories.material_no COLLATE utf8mb4_unicode_ci'), '=', DB::raw('BINARY trx_vin_lines.material_no COLLATE utf8mb4_unicode_ci'));
            })
            ->where(function ($query) {
                $query->where('trx_po_gr_histories.material_doc_no', '!=', '')
                    ->orWhereNotNull('trx_po_gr_histories.material_doc_no');
            })
            ->where('trx_vin_lines.trx_vin_headers_id', $header_Id)
            ->get([
                'trx_vin_lines.amount as amount',
                'trx_vin_lines.id as id',
                'trx_po_invoices.description as po_text',
                'trx_vin_lines.material_no as material_no',
                'trx_po_gr_histories.material_desc as material_desc',
                'trx_vin_lines.uom as uom',
                'trx_vin_lines.reference as reference',
                'trx_po_gr_histories.qty_gr as qty_open',
                'trx_po_gr_histories.qty_po as qty_po',
                'trx_po_gr_histories.qty_on_hand as qty_on_hand',
                'trx_vin_headers.tax as tax',
                'trx_vin_lines.reference as no_gr',
                'trx_po_gr_histories.material_doc_year as gr_year',
                'trx_po_gr_histories.po_item as po_item',
                'trx_vin_headers.no_po as no_po',
                'trx_vin_lines.tax as tax',
                'trx_vin_lines.qty as item_quantity',
                'trx_vin_lines.ref_doc_item as ref_doc_item'
            ]);

        if (!$headerData) {
            return response()->json(['status' => 'error', 'message' => 'Header data tidak ditemukan'], 404);
        }
        if ($submitData->isEmpty()) {
            return response()->json(['status' => 'error', 'message' => 'Line data tidak ditemukan'], 404);
        }
        $date = date('Ymd');
        $sapHeaderData = [
            'INVOICE_IND' => 'X',
            'DOC_DATE' => date('Ymd', strtotime($headerData->invoice_date)), //ambil dari invoice date
            // 'PSTNG_DATE' => date('Ymd', strtotime($headerData->posting_date)), 
            'PSTNG_DATE' => $date,
            'REF_DOC_NO' => $headerData->no_invoice,
            'COMP_CODE' => '2000',
            'CURRENCY' => 'USD',
            'GROSS_AMOUNT' => $total_amount,
            'CALC_TAX_IND' => 'X',
            'BUS_AREA' => $headerData->bus_area,
            'ITEM_TEXT' => $headerData->no_po
        ];
        $sapHeaderDataLine = [];

        $invoice_doc_item = 1;
        foreach ($submitData as $submitDatas) {
            $conv_data = array(
                'uom' => $submitDatas->uom
            );
            $uom_send = $this->globalController->conversion($conv_data);
            $sapHeaderDataLine[] = [
                'INVOICE_DOC_ITEM' => str_pad($invoice_doc_item, 4, '0', STR_PAD_LEFT),# '0001',
                'PO_NUMBER' => $submitDatas->no_po,
                'PO_ITEM' => $submitDatas->po_item,
                'REF_DOC' => $submitDatas->no_gr,
                'REF_DOC_YEAR' => $submitDatas->gr_year,
                'REF_DOC_IT' => $submitDatas->ref_doc_item,
                'TAX_CODE' => $submitDatas->tax,
                'ITEM_AMOUNT' => $submitDatas->amount,
                'PO_UNIT' => $uom_send["uom"],
                'QUANTITY' => $submitDatas->item_quantity
            ];
            $invoice_doc_item++;
        }
        try {

            $options = ['use_function_desc_cache' => false];
            $config = [
                'ashost' => env('SAP_AHOST'),
                'sysnr' => env('SAP_SYSNR'),
                'client' => env('SAP_CLIENT'),
                'user' => env('SAP_USER'),
                'passwd' => env('SAP_PASSWORD'),
                'trace' => SapConnection::TRACE_LEVEL_OFF,
            ];

            $sap_connection = new SapConnection($config, $options);

            $sap_function = $sap_connection->getFunction('BAPI_INCOMINGINVOICE_CREATE');
            $result_query = $sap_function->invoke(
                [
                    'HEADERDATA' => $sapHeaderData,

                    'ITEMDATA' => $sapHeaderDataLine
                ]
            );
            if (trim($result_query["INVOICEDOCNUMBER"]) != null || trim($result_query["INVOICEDOCNUMBER"]) != "") {
                $no_document = $result_query["INVOICEDOCNUMBER"];
                $f_commit = $sap_connection->getFunction('BAPI_TRANSACTION_COMMIT');
                $f_commit->invoke();
                $headerData->update([
                    "status" => Status::submit,
                    "no_document" => $no_document,
                    "posting_date" => $date
                ]);

                foreach ($lineDatas as $line) {
                    VinLines::where('id', $line['id'])->update([
                        'qty' => $line["qty"],
                        'qty_on_hand' => $line["qty_on_hand"]
                    ]);
                }
                return response()->json(['status' => 200, 'message' => 'Data successfully submitted', 'values' => $no_document]);
            } else {
                $error_message = array();
                foreach ($result_query['RETURN'] as $item) {
                    $error_message[] = $item['MESSAGE'];
                }
                return response()->json(['status' => 400, 'message' => 'Failed to submit', 'values' => $error_message]);
            }
        } catch (SapException $ex) {
            return response()->json(['status' => 400, 'values' => $ex->getMessage()]);
        }
    }

    public function tableDataVin(Request $request)
    {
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

        $status = $request->query('status');

        if (!$status) {
            return response()->json([
                "status" => 400,
                "message" => "Status is required"
            ], 400);
        }

        if ($status == Status::open) {
            return response()->json([
                "status" => 200,
                "values" => [
                    [
                        "created_at" => "2024-02-09T01:35:00.000Z",
                        "created_by" => 57,
                        "custom_column" => "no_invoice, invoice_date, vendor_name, no_po, received_date, total_amount",
                        "custom_filter" => "-",
                        "default" => true,
                        "description" => "",
                        "id" => 121,
                        "is_system" => true,
                        "menu_id" => 228,
                        "name" => "default view",
                        "type" => "Private",
                        "updated_at" => "2024-05-17T02:20:00.000Z",
                        "updated_by" => 56,
                        "user_id" => $userId
                    ]
                ]
            ]);
        } elseif ($status == Status::submit) {
            return response()->json([
                "status" => 200,
                "values" => [
                    [
                        "created_at" => "2024-02-09T01:35:00.000Z",
                        "created_by" => 57,
                        "custom_column" => "no_document, no_invoice, no_po, vendor_name, received_date, invoice_date, posting_date, total_amount",
                        "custom_filter" => "-",
                        "default" => true,
                        "description" => "",
                        "id" => 121,
                        "is_system" => true,
                        "menu_id" => 228,
                        "name" => "default view",
                        "type" => "Private",
                        "updated_at" => "2024-05-17T02:20:00.000Z",
                        "updated_by" => 56,
                        "user_id" => $userId
                    ]
                ]
            ]);
        } else {
            return response()->json([
                "status" => 400,
                "message" => "Invalid status value"
            ], 400);
        }
    }

    public function updateVendorInvoice(Request $request)
    {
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

        if ($data_user['status'] == 500) {
            return response()->json(['status' => 500, 'values' => $data_user['values']]);
        }
        /*------------------------------------------------------------------*/

        $header_Id = $requestData["id"];
        $currency = $requestData["currency"];
        $tax_Code = $requestData["tax"];
        $bus_Code = $requestData["bus_area"];
        $lines = $requestData["lines"] ?? []; // Default to empty array if not provided
    
        // Update header
        $table_Header = VinHeader::where('id', $header_Id)->first();
    
        if (!empty($table_Header)) {
            $table_Header->currency = $currency;
            $table_Header->bus_area = $bus_Code;
            $table_Header->tax = $tax_Code;
            $table_Header->updated_by = $userId;
            $table_Header->save();
        } else {
            return response('Data Header Tidak Ditemukan', 404);
        }
    
        if (!empty($lines)) {
            foreach ($lines as $line) {
                $line_Id = $line["id"];
                $table_Line = VinLines::where('id', $line_Id)->first();
    
                if ($table_Line) {
                    $table_Line->amount = $line["amount"];
                    $table_Line->tax = $line["tax"];
                    $table_Line->updated_by = $userId;
                    $table_Line->save();
                } else {
                    return response()->json(['message' => 'Data Line Tidak Ditemukan: ' . $line_Id], 404);
                }
            }
        }
    
        return response()->json(['message' => 'Data has been successfully updated'], 200);
    }
    
    public function exportDatatoExcel(Request $request)
    {
        try{
            // $requestData = $request->all();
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
            $sortCol = $pagination['sortCol'] ?? 'id';
            $sortVal = $pagination['sortVal'] ?? 'asc';
            $filters = $pagination['filters'] ?? null;
            $status = $pagination['status'] ?? null;

            $whereCondition = '';
            if ($filters) {
                $filterObj = json_decode($filters, true);
                $whereCondition = $this->buildCustomWhereClause($filterObj);
            }

            if ($status) {
                $statusCondition = "trx_vin_headers.status = '$status'";
                $whereCondition = $whereCondition ? $whereCondition . " AND " . $statusCondition : $statusCondition;
            }

            $fieldValues = array_column($columns, 'field');

            $dataQuery = "
            SELECT
                trx_vin_headers.id,
                trx_vin_headers.no_po as no_po,
                DATE_FORMAT(trx_vin_headers.created_at, '%d %M %Y') as created_at,
                trx_vin_headers.created_by,
                DATE_FORMAT(trx_vin_headers.updated_at, '%d %M %Y') as updated_at,
                trx_vin_headers.updated_by,
                vendor.vendor_name AS vendor_name,
                trx_vin_headers.status,
                trx_vin_headers.bus_area,
                trx_vin_headers.no_invoice as no_invoice, 
                DATE_FORMAT(trx_vin_headers.posting_date, '%d %M %Y') as posting_date,
                trx_vin_headers.no_document,
                DATE_FORMAT(trx_vin_headers.invoice_date, '%d %M %Y') as invoice_date,
                DATE_FORMAT(trx_vin_headers.received_date, '%d %M %Y') as received_date,
                SUM(trx_vin_lines.amount) as total_amount
            FROM
                trx_vin_headers
            LEFT JOIN
                trx_vin_lines ON trx_vin_headers.id = trx_vin_lines.trx_vin_headers_id         
            LEFT JOIN 
                ms_vendors AS vendor ON trx_vin_headers.vendor_id = vendor.id
            LEFT JOIN 
                trx_po_invoices AS invoices ON trx_vin_headers.no_po = invoices.po_no
                AND trx_vin_headers.no_invoice = invoices.invoice_no
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
            GROUP BY
                trx_vin_headers.id,
                trx_vin_headers.no_po,
                trx_vin_headers.created_at,
                trx_vin_headers.created_by,
                trx_vin_headers.updated_at,
                trx_vin_headers.updated_by,
                vendor.vendor_name,
                trx_vin_headers.status,
                trx_vin_headers.bus_area,
                trx_vin_headers.no_invoice, 
                trx_vin_headers.posting_date,
                trx_vin_headers.no_document,
                trx_vin_headers.invoice_date,
                trx_vin_headers.received_date
            ORDER BY
                $sortCol $sortVal
            ";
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
            header('Content-Disposition: attachment; filename=Vendor Invoice Data.xlsx');
            header('Cache-Control: max-age=0');

            // Send the Excel file buffer in the response
            return response($excelData);
        } catch (\Exception $error) {
            // Handle any errors that might occur during export
            return response()->json(['status' => 500, 'error' => 'Failed to generate Excel file']);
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
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) LIKE '%$value%'";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) LIKE '%$value%'";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) LIKE '%$value%'";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) LIKE STR_TO_DATE('%$value%', '%d %M %Y')";
                        } else {
                            $condition = "trx_vin_headers.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name ILIKE '$value%'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) ILIKE '$value%'";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) ILIKE '$value%'";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) ILIKE '$value%'";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) ILIKE STR_TO_DATE('$value%', '%d %M %Y')";
                        } else {
                            $condition = "trx_vin_headers.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name ILIKE '%$value'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) ILIKE '%$value'";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) ILIKE '%$value'";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) ILIKE '%$value'";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) ILIKE STR_TO_DATE('%$value', '%d %M %Y')";
                        } else {
                            $condition = "trx_vin_headers.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name IS NULL";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE  id = trx_vin_headers.id) IS NULL";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) IS NULL";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) IS NULL";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date IS NULL";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) IS NULL";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) IS NULL";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) IS NULL";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) IS NULL";
                        } else {
                            $condition = "trx_vin_headers.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name IS NOT NULL";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) IS NOT NULL";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) IS NOT NULL";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) IS NOT NULL";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date IS NOT NULL";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) IS NOT NULL";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) IS NOT NULL";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) IS NOT NULL";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) IS NOT NULL";
                        } else {
                            $condition = "trx_vin_headers.$field IS NOT NULL";
                        }
                        break;
                    case 'between':
                        $operatorValue = 'BETWEEN';
                        $values = explode(',', $value);
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } else {
                            $condition = "trx_vin_headers.$field BETWEEN '$values[0]' AND '$values[1]'";
                        }
                        break;
                    case 'notBetween':
                        $operatorValue = 'NOT BETWEEN';
                        $values = explode(',', $value);
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'status') {
                            $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'total_amount'){
                            $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) NOT BETWEEN '$values[0]' AND '$values[1]'";
                        } elseif ($field == 'invoice_date'){
                            $condition = "trx_vin_headers.invoice_date NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'received_date'){
                            $condition = "DATE(trx_vin_headers.received_date) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'posting_date'){
                            $condition = "DATE(trx_vin_headers.posting_date) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'created_at'){
                            $condition = "DATE(trx_vin_headers.created_at) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } elseif ($field == 'updated_at'){
                            $condition = "DATE(trx_vin_headers.updated_at) NOT BETWEEN STR_TO_DATE('$values[0]', '%d %M %Y') AND STR_TO_DATE('$values[1]', '%d %M %Y')";
                        } else {
                            $condition = "trx_vin_headers.$field NOT BETWEEN '$values[0]' AND '$values[1]'";
                        }
                        break;
                        // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'vendor_name') {
                        return "vendor.vendor_name $operatorValue '$value'";
                    } elseif ($field == 'total_po_item') {
                        return "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.id) $operatorValue '$value'";
                    } elseif ($field == 'status') {
                        return $condition = "(SELECT COUNT(id) FROM trx_vin_headers WHERE id = trx_vin_headers.status) $operatorValue '$value'";
                    } elseif ($field == 'total_amount'){
                        return $condition = "(SELECT SUM(amount) FROM trx_vin_lines WHERE trx_vin_lines.trx_vin_headers_id = trx_vin_headers.id) $operatorValue '$value'";
                    } elseif ($field == 'invoice_date'){
                        return $condition = "trx_vin_headers.invoice_date $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'received_date'){
                        return $condition = "DATE(trx_vin_headers.received_date) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'posting_date'){
                        return $condition = "DATE(trx_vin_headers.posting_date) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'created_at'){
                        return $condition = "DATE(trx_vin_headers.created_at) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } elseif ($field == 'posting_date'){
                        return $condition = "DATE(trx_vin_headers.posting_date) $operatorValue STR_TO_DATE('$value', '%d %M %Y')";
                    } else {
                        return "trx_vin_headers.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }
}
