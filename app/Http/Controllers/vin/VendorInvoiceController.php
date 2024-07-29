<?php

namespace App\Http\Controllers\vin;

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use App\Http\Controllers\GlobalController;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorInvoiceController extends BaseController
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

    public function showAllTable(Request $request)
    {
        $requestData = $request->all();
        $page = $requestData['page'] ? $requestData['page'] : 1;
        $pageSize = $requestData['pageSize'] ??  10;
        $sortCol = $requestData['sortCol'] ?? 'id';
        $sortVal = $requestData['sortVal'] ?? 'asc';
        $filters = $requestData['filters'] ?? null;

        $offset = ($page - 1) * $pageSize;

        $paginationEmpty = [
            'currentPage' => (int)$page,
            'pageSize' => (int)$pageSize,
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
        ];

        $related = [
            [
                'model' => 'vendor',
                'fields' => ['vendor_name'],
            ]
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
                trx_vin_header
            LEFT JOIN 
                trx_po_invoice AS invoices ON trx_vin_header.no_po = invoices.po_no
                and trx_vin_header.no_invoice = invoices.invoice_no
            " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "";
            
        $totalCount = DB::connection('vicon')->select($countQuery)[0]->total;
        $dataQuery = "
        SELECT
            trx_vin_header.id,
            trx_vin_header.no_po,
            trx_vin_header.created_at,
            trx_vin_header.created_by,
            trx_vin_header.updated_at,
            trx_vin_header.updated_by,
            vendor.vendor_name AS vendor_name,
            trx_vin_header.status,
            trx_vin_header.bus_area,
            invoices.total_price,
            invoices.invoice_no
        FROM
            trx_vin_header
        LEFT JOIN 
            ms_vendor AS vendor ON trx_vin_header.vendor_id = vendor.id
        LEFT JOIN 
                trx_po_invoice AS invoices ON trx_vin_header.no_po = invoices.po_no
                and trx_vin_header.no_invoice = invoices.invoice_no
        " . ($whereCondition ? 'WHERE ' . $whereCondition : '') . "
        ORDER BY
            $sortCol $sortVal
        LIMIT
            $pageSize
        OFFSET
            $offset;";
            $data = DB::connection('vicon')->select($dataQuery);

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
                            $condition = "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) LIKE '%$value%'";
                        } else {
                            $condition = "trx_po_header.$field LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name ILIKE '$value%'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) ILIKE '$value%'";
                        } else {
                            $condition = "trx_po_header.$field ILIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'ILIKE';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name ILIKE '%$value'";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) ILIKE '%$value'";
                        } else {
                            $condition = "trx_po_header.$field ILIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name IS NULL";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) IS NULL";
                        } else {
                            $condition = "trx_po_header.$field IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'vendor_name') {
                            $condition = "vendor.vendor_name IS NOT NULL";
                        } elseif ($field == 'total_po_item') {
                            $condition = "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) IS NOT NULL";
                        } else {
                            $condition = "trx_po_header.$field IS NOT NULL";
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
                        return "(SELECT COUNT(id) FROM trx_po_gr_histories WHERE trx_po_header_id = trx_po_header.id) IS NOT NULL $operatorValue '$value'";
                    } else {
                        return "trx_po_header.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }
}