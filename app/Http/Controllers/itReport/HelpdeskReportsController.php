<?php

namespace App\Http\Controllers\itReport;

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
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

class HelpdeskReportsController extends BaseController
{
    public function getReportList(Request $request) {
        $data = $request->all();

        $get_list = Access::select('ms_permissions.sname')
                          ->join('ms_permissions', 'trx_accesses.permission_id', '=', 'ms_permissions.id')
                          ->where('menu_id', '=', $data['menu_id'])
                          ->where('ms_permissions.sname', '<>', 'INDEX')
                          ->get()->toArray();
                          
        return response()->json(['status' => 200, 'values' => $get_list, 'message' => 'Successfully processed!']);
    }

    public function getListDept(Request $request) {
        $iserves = DB::connection('iserve')->select("SELECT
                    ost_department.id,
                    ost_department.name
                    FROM
                        `ost_department`
                    ORDER BY
                        ost_department.id ASC");

        return response()->json(['status' => 200, 'values' => $iserves, 'message' => 'Successfully processed!']);
    }

    public function downloadReport(Request $request) {
        // return "test";
        $data = $request->all();
        // return $data;
        $start_date = date('Y-m-d 00:00:00', strtotime($data['start_date']));
		$end_date = date('Y-m-d 00:00:00', strtotime($data['end_date'].'+1 day'));
        $dept_id = $data['dept_id'];

        // return $start_date.$end_date.$dept_id;

        try {

            if ($dept_id == 5) {
                $query = "SELECT
                            ost_ticket.number AS 'ticket_no',
                            ost_ticket_priority.priority_desc AS 'priority',
                            IF (ost_ticket.status_id = '1', 'Open', 'Closed') AS 'current_status',
                            ost_department.name AS 'dept',
                            ost_ticket.source AS 'source',
                            ost_user.NAME AS 'user',
                            ost_staff.firstname AS 'assignee',
                            ost_help_topic.topic AS 'help_topic',
                            ost_ticket__cdata.classification AS 'classification',
                            -- ost_ticket__cdata.subclass_it AS 'subclass_it',
                            ost_ticket__cdata.company AS 'company',
                            ost_ticket__cdata.SUBJECT AS 'subject',
                            ost_sla.grace_period AS 'sla_plan',
                            ost_ticket.created as 'created_at',
                            ost_ticket.duedate as 'due_date', 
                            -- DATE_ADD(ost_ticket.created, INTERVAL ost_sla.grace_period HOUR) AS 'due_date',
                            ost_ticket.closed as 'closed_at',
                            ost_ticket.ticket_id as 'object_id'
                            FROM
                                `ost_ticket`
                            INNER JOIN ost_user ON ost_user.id = ost_ticket.user_id
                            INNER JOIN ost_department ON ost_department.id = ost_ticket.dept_id
                            INNER JOIN ost_ticket__cdata ON ost_ticket__cdata.ticket_id = ost_ticket.ticket_id
                            INNER JOIN ost_ticket_priority ON ost_ticket_priority.priority_id = ost_ticket__cdata.priority
                            INNER JOIN ost_staff ON ost_staff.staff_id = ost_ticket.staff_id
                            INNER JOIN ost_help_topic ON ost_help_topic.topic_id = ost_ticket.topic_id
                            INNER JOIN ost_sla ON ost_sla.id = ost_ticket.sla_id
                            
                            WHERE
                            ost_ticket.created BETWEEN ? AND ?
                            AND
                            ost_department.id = $dept_id
                            ORDER BY
                                ost_ticket.number desc";
                
                $columns = array(
                    "ticket_no",
                    "department",
                    "source",
                    "user",
                    "assignee",
                    "help_topic",
                    "classification",
                    "company",
                    "subject",
                    "sla_plan",
                    "current_status",
                    "created_at",
                    "due_date",
                    "closed_at",
                    "status_due", // closed_at - created_at 
                    "product_group"
                );
            } else {
                $query = "SELECT
                            ost_ticket.number AS 'ticket_no',
                            ost_ticket_priority.priority_desc AS 'priority',
                            IF (ost_ticket.status_id = '1', 'Open', 'Closed') AS 'current_status',
                            ost_department.name AS 'dept',
                            ost_ticket.source AS 'source',
                            ost_user.NAME AS 'user',
                            ost_staff.firstname AS 'assignee',
                            ost_help_topic.topic AS 'help_topic',
                            ost_ticket__cdata.classification AS 'classification',
                            -- ost_ticket__cdata.subclass_it AS 'subclass_it',
                            ost_ticket__cdata.company AS 'company',
                            ost_ticket__cdata.SUBJECT AS 'subject',
                            ost_sla.grace_period AS 'sla_plan',
                            ost_ticket.created as 'created_at',
                            ost_ticket.duedate as 'due_date', 
                            -- DATE_ADD(ost_ticket.created, INTERVAL ost_sla.grace_period HOUR) AS 'due_date',
                            ost_ticket.closed as 'closed_at',
                            ost_form_entry_values.value AS 'sub_class_system',
                            ost_form_entry_values.value AS 'system_type'
                            FROM
                                `ost_ticket`
                            INNER JOIN ost_user ON ost_user.id = ost_ticket.user_id
                            INNER JOIN ost_department ON ost_department.id = ost_ticket.dept_id
                            INNER JOIN ost_ticket__cdata ON ost_ticket__cdata.ticket_id = ost_ticket.ticket_id
                            INNER JOIN ost_ticket_priority ON ost_ticket_priority.priority_id = ost_ticket__cdata.priority
                            INNER JOIN ost_staff ON ost_staff.staff_id = ost_ticket.staff_id
                            INNER JOIN ost_help_topic ON ost_help_topic.topic_id = ost_ticket.topic_id
                            INNER JOIN ost_sla ON ost_sla.id = ost_ticket.sla_id
                            INNER JOIN ost_form_entry ON ost_form_entry.object_id = ost_ticket.ticket_id
                            INNER JOIN ost_form_entry_values ON ost_form_entry_values.entry_id = ost_form_entry.id  

                            WHERE
                            ost_ticket.created BETWEEN ? AND ?
                            AND
                            ost_department.id = $dept_id
                            ORDER BY
                                ost_ticket.created ASC";

                $columns = array(
                    "ticket_no",
                    "department",
                    "source",
                    "user",
                    "assignee",
                    "help_topic",
                    "classification",
                    "company",
                    "subject",
                    "sla_plan",
                    "current_status",
                    "created_at",
                    "due_date",
                    "closed_at",
                    "status_due", // closed_at - created_at 
                    "sub_class_system",
                    "system_type"
                );
            }

            
            $iserves = DB::connection('iserve')->select($query, array($start_date, $end_date));
            
            

            $workbook = new Spreadsheet();
            $worksheet = $workbook->getActiveSheet();

            $dataRows = [];
            $dataRows[] = $columns;
            
            foreach ($iserves as $iserve) {
                
                if ($iserve->due_date == null) {
                    $status_due = '';
                } else {
                    $due_date = Carbon::parse($iserve->due_date);
                    if ($iserve->closed_at == null) {
                        $closed_at = Carbon::now();
                    } else {
                        $closed_at = Carbon::parse($iserve->closed_at);
                    }
    
                    if ($closed_at <= $due_date) {
                        $status_due = 'Due';
                    } else {
                        $status_due = 'Overdue';
                    }
                }

                $sub_class_system = '';
                $query_sub_class_system = "SELECT ost_form_entry_values.value
                                        FROM ost_form_entry_values
                                        INNER JOIN ost_form_entry ON ost_form_entry_values.entry_id = ost_form_entry.id
                                        WHERE ost_form_entry.object_id = ? AND ost_form_entry_values.field_id = 36";
                $sub_class_system_result = DB::connection('iserve')->select($query_sub_class_system, [$iserve->ticket_id]);
                if (empty($sub_class_system_result)) {
                    $sub_class_system = 'N/A';
                } else {
                    $sub_class_system = $sub_class_system_result[0]->value;
                }
                

                $system_type = '';
                $query_system_type = "SELECT ost_form_entry_values.value
                                    FROM ost_form_entry_values
                                    INNER JOIN ost_form_entry ON ost_form_entry_values.entry_id = ost_form_entry.id
                                    WHERE ost_form_entry.object_id = ? AND ost_form_entry_values.field_id = 37";
                $system_type_result = DB::connection('iserve')->select($query_system_type, [$iserve->ticket_id]);
                if (empty($system_type_result)) {
                    $system_type = 'N/A';
                } else {
                    $system_type = $system_type_result[0]->value;
                }
                
                

                $temp_data = array();
                $temp_data[] = $iserve->ticket_no;
                $temp_data[] = $iserve->dept;
                $temp_data[] = $iserve->source;
                $temp_data[] = $iserve->user;
                $temp_data[] = $iserve->assignee;
                $temp_data[] = $iserve->help_topic;
                $temp_data[] = $iserve->classification;
                $temp_data[] = $iserve->company;
                $temp_data[] = $iserve->subject;
                $temp_data[] = $iserve->sla_plan;
                $temp_data[] = $iserve->current_status;
                $temp_data[] = $iserve->created_at;
                $temp_data[] = $iserve->due_date;
                $temp_data[] = $iserve->closed_at;
                $temp_data[] = $status_due;

                if ($dept_id == 4) {
                    $temp_data[] = $sub_class_system;
                    $temp_data[] = $system_type;
                }

                if ($dept_id == 5) {
                    $query2 = "SELECT
                            ost_form_entry_values.value
                        FROM
                            ost_form_entry_values
                        INNER JOIN ost_form_entry ON ost_form_entry_values.entry_id = ost_form_entry.id
                        WHERE
                            ost_form_entry.object_id = $iserve->object_id
                        AND ost_form_entry_values.field_id = 141";

                    $product_groups = DB::connection('iserve')->select($query2);

                    // Cek apakah query mengembalikan hasil dan apakah value terisi
                    if (!empty($product_groups) && isset($product_groups[0]->value)) {
                        $product_group = json_decode($product_groups[0]->value, true);
                        
                        // Cek apakah hasil decoding JSON tidak null dan merupakan array
                        if (is_array($product_group)) {
                            $product_group_value = array_values($product_group);

                            // Pastikan array tidak kosong sebelum mengakses indeks 0
                            if (!empty($product_group_value)) {
                                $temp_data[] = $product_group_value[0];
                            } else {
                                // Jika array kosong, beri handling sesuai kebutuhan
                                $temp_data[] = '';
                            }
                        } else {
                            // Handling jika JSON tidak valid atau bukan array
                            $temp_data[] = '';
                        }
                    } else {
                        // Handling jika hasil query kosong
                        $temp_data[] = '';
                    } 
                }
                
                $dataRows[] = $temp_data;
            }

            $worksheet->fromArray($dataRows);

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

            // return $iserves;
            
        } catch (\Throwable $th) {
            return $th;
        }
    }
}
