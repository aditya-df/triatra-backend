<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Models\Presence;
use App\Http\Models\Employee;
use App\Http\Models\Position;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\User;
use App\Http\Models\WorkArea;
use App\Http\Models\PresenceBackdate;
use App\Http\Models\PresenceCode;
use App\Http\Models\EmployeeWorktime;
use App\Http\Models\Approval;
use App\Http\Models\Flow;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;

trait TransactionApprovalTrait
{
    public function addnewApproval($type, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId)
    {
        // find approval hierarchy
        $flow = Flow::where('flow_name', $type)->first();
        if (!$flow) {
            return ['status' => true, 'values' => '... contact IT now!', 'cek' => $type];
        }
        $workflow = WorkflowDetail::select(
                'ms_workflow_details.*',
                'detailData.id as idworkflow',
                'detailData.valid_from',
                'detailData.valid_to',
                'detailData.flow_id',
                'detailData.work_location_id'
            )
            ->where(['detailData.flow_id' => $flow->id, 'detailData.work_location_id' => $locationId])
            ->where('detailData.valid_from', '>=', $dateProcess)
            ->where('detailData.valid_to', '<=', $dateProcess)
            ->where('ms_workflow_details.level', 1)
            ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
            ->first();    

        if (!$workflow) {
            // If no records are found for the given conditions, check for entries with null valid_to
            $workflow = WorkflowDetail::select(
                'ms_workflow_details.*',
                'detailData.id as idworkflow',
                'detailData.valid_from',
                'detailData.valid_to',
                'detailData.flow_id',
                'detailData.work_location_id'
            )
            ->where(['detailData.flow_id' => $flow->id, 'detailData.work_location_id' => $locationId])
            ->where('detailData.valid_from', '>=', $dateProcess)
            ->whereNull('detailData.valid_to')
            ->where('ms_workflow_details.level', 1)
            ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
            ->first();
            
        }

        if (!$workflow) {
            return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'cek' => $type];
        }

        // find approver
        $approverList = explode(',', $workflow->position_id_included);
        $approver = null;
        $approverPosition = null;
        if ($approverList[0] == 'superior') {
            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'oraSpr.id as approver_ora_id')
                ->where('trx_organization_assignments.id', $oraId)
                ->leftJoin('trx_organization_assignments as oraSpr', 'trx_organization_assignments.superior_id', '=', 'oraSpr.id')
                ->leftJoin('ms_employees as empSpr', 'oraSpr.employee_id', '=', 'empSpr.id')
                ->first();
            $approverPosition = 'superior';
        } else {
            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'trx_organization_assignments.id as approver_ora_id, positionOra.sname as position_name')
                ->where('position_id', $approverList[0])
                ->where('work_location_id', $locationId)
                ->leftJoin('ms_employees as empSpr', 'trx_organization_assignments.employee_id', '=', 'empSpr.id')
                ->leftJoin('ms_positions as positionOra', 'trx_organization_assignments.position_id', '=', 'positionOra.id')
                ->first();
            $approverPosition = $approverPosition->position_name;
        }

        if (!$approver) {
            return ['status' => false, 'values' => 'No person find for you to approve, please contact your superior!'];
        }

        // datetime now
        $currentDateTime = date('Y-m-d H:i:s');

        // add new approval
        $newApproval = new Approval;
        $newApproval->trx_id = $trxId;
        $newApproval->flow_name =  $type;
        $newApproval->workflow_detail_id =  $workflow->id;
        $newApproval->processed =  'waiting';
        $newApproval->ora_id =  $approver->approver_ora_id;
        $newApproval->employee_id = $approver->approver_employee_id;
        $newApproval->created_by = $userId;
        $newApproval->created_at = $currentDateTime;
        $newApproval->updated_at = $currentDateTime;

        DB::beginTransaction();

        try {
            $newApproval->save();
            DB::commit();

            //return result logic
            return ['status' => true, 'values' => $newApproval, 'approverPosition' => $approverPosition];
        } catch (\Exception $e) {
            DB::rollback();

            //return result logic
            return ['status' => false, 'values' => 'an error when creating approval, please contact IT!', 'e' => $e, 'workflow' => $workflow];
        }
    }

    public function actionApproval($datas, $type, $userId)
    {
        // Your shared logic for Function 2
        switch ($type) {
            case 'presence':
                // Code for type A
                
                break;

            case 'overtime':
                // Code for type B
                echo 'Type B selected';
                break;
        }
    }

    // Add more shared functions as needed
}
