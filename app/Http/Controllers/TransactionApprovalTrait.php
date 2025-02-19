<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Models\Presence;
use App\Http\Models\Crm\Quote;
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
use App\Http\Models\Contracts;
use App\Http\Models\Workflow;
use App\Http\Models\WorkflowDetail;
use App\Http\Models\EmailQueue;

trait TransactionApprovalTrait
{
    public function addnewApproval($type, $userId, $oraId, $employeeId, $locationId, $dateProcess, $trxId, $levelProcess, $bodyMail) {
        // Find approval hierarchy
        $flow = Flow::where('flow_name', $type)->first();

        if (!$flow) {
            return ['status' => false, 'values' => '... contact IT now!', 'workflow' => $type];
        }

        $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $locationId])
            ->where('valid_from', '<=', $dateProcess)
            ->whereNull('valid_to')
            ->first();

            
        if (!$workflowHead) {
            $workflowHead = Workflow::where(['flow_id' => $flow->id, 'work_location_id' => $locationId])
            ->where('valid_to', '>=', $dateProcess)
            ->first();
            if (!$workflowHead) {
                return ['status' => false, 'values' => 'Your location is not yet maintained for workflow!', 'workflow' => $type];
            }
        }
        
        $workflowCount = WorkflowDetail::select(
                'ms_workflow_details.*',
                'detailData.id as idworkflow',
                'detailData.valid_from',
                'detailData.valid_to',
                'detailData.flow_id',
                'detailData.work_location_id'
            )
            ->where(['detailData.id' => $workflowHead->id])
            ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
            ->orderBy('ms_workflow_details.level')
            ->get()->toArray();
            

        // Set the maximum level count
        $maxLevel = count($workflowCount);
        $approverData = null;
        $approverPosition = null;
        $workflowData = null;
        $notes = '';

        while ($levelProcess <= $maxLevel) {
            $workflow = WorkflowDetail::select(
                    'ms_workflow_details.*',
                    'detailData.id as idworkflow',
                    'detailData.valid_from',
                    'detailData.valid_to',
                    'detailData.flow_id',
                    'detailData.work_location_id'
                )
                ->where(['detailData.id' => $workflowHead->id])
                ->where('ms_workflow_details.level', $levelProcess)
                ->leftJoin('ms_workflows as detailData', 'ms_workflow_details.workflow_id', '=', 'detailData.id')
                ->first();
            

            if (!$workflow) {
                return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $type, 'notes' => 'at select workflow'];
            } else {
                $approverList = explode(',', $workflow->position_id_included);
                $FirstApprover = explode('-', $approverList[0]);

                $workflowData = $workflow;

                if ($FirstApprover[0] == 'superior') {
                    $superiorLevel = $FirstApprover[1];
                    $findSuperior = null;
                    $no = 1;
                    for ($i = 0; $i < $superiorLevel; $i++) {
                        if ($i == 0) {
                            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'oraSpr.id as approver_ora_id')
                                ->where('trx_organization_assignments.id', $oraId)
                                ->where('trx_organization_assignments.end_date', '=', null)
                                ->leftJoin('trx_organization_assignments as oraSpr', 'trx_organization_assignments.superior_id', '=', 'oraSpr.id')
                                ->leftJoin('ms_employees as empSpr', 'oraSpr.employee_id', '=', 'empSpr.id')
                                ->first();
                        
                            $findSuperior = $approver;
                        } else {
                            $approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'oraSpr.id as approver_ora_id')
                                ->where('trx_organization_assignments.id', $findSuperior->approver_ora_id)
                                ->where('trx_organization_assignments.end_date', '=', null)
                                ->leftJoin('trx_organization_assignments as oraSpr', 'trx_organization_assignments.superior_id', '=', 'oraSpr.id')
                                ->leftJoin('ms_employees as empSpr', 'oraSpr.employee_id', '=', 'empSpr.id')
                                ->first();
                        
                            $findSuperior = $approver;
                        }
                        $no++;
                    }
                    
                    if (!$findSuperior) {
                        $levelProcess++; // Move to the next level
                        $notes = 'tidak ada superior';
                        continue; // Continue to the next iteration of the loop
                    }
                    
                    $approverPosition = $approverList[0];
                    $approverData = $findSuperior;   
                    break; // Break the loop if an approver is found for the current level         
                } else { // by position ID
                    // if ($type == "E-SPB") {
                        /*
                            Handle non-superior approvers
                            ketika pada workflow yang termaintan terdapat lebih dari satu posisi, 
                            maka akan diambil posisi yang paling awal saja
                            diperhatikan proses maintain workflow yang sesuai dengan lapangan
                            digunakan pada : Presence (setelah dari Superior), E-SPB
                        */
                        $data_approver = OrganizationAssignment::select('empSpr.id as approver_employee_id', 'empSpr.office_email', 'empSpr.user_id', 'trx_organization_assignments.id as approver_ora_id', 'positionOra.sname as position_name', 'trx_organization_assignments.work_location_id as work_location', 'trx_organization_assignments.department_id as department')
                            ->where('position_id', $approverList[0])
                            ->where('trx_organization_assignments.end_date', '=', null)
                            ->leftJoin('ms_employees as empSpr', 'trx_organization_assignments.employee_id', '=', 'empSpr.id')
                            ->leftJoin('ms_positions as positionOra', 'trx_organization_assignments.position_id', '=', 'positionOra.id')
                            ->orderBy('trx_organization_assignments.id', 'asc')
                            ->get()->toArray();

                        if (count($data_approver) < 1) {
                            return ['status' => false, 'values' => 'Approver Position '.$approverList[0].' is not maintenanced!'];
                        }

                        $array_data_approver = $this->filterDataArray($data_approver, 'work_location', $locationId);
                        if (strpos($type, 'Sales Price') !== false && $levelProcess == 1 && $locationId == 25) {
                            $dept_approver = OrganizationAssignment::select('department_id')
                                                                   ->where('employee_id', $employeeId)
                                                                   ->where('default_ora', '=', 1)
                                                                   ->first();

                            $array_data_approver = $this->filterDataArray($array_data_approver, 'department', $dept_approver->department_id);
                        }

                        if (count($array_data_approver) < 1) {
                            return ['status' => false, 'values' => 'Position is not maintenance in Work Location '.$locationId.' !'];
                        }

                        // Untuk mengurutkan dari approver_employee_id terkecil
                        usort($array_data_approver, function($a, $b) {
                            return $a['approver_employee_id'] <=> $b['approver_employee_id'];
                        });

                        // Mengubah array menjadi JSON string, ketika terdapat lebih dari 1 approver, maka akan diambil yang paling awal
                        $json = json_encode($array_data_approver[0]);

                        // Mengubah JSON string menjadi stdClass object
                        $approver = json_decode($json);

                    if (!$approver) {
                        $levelProcess++; // Move to the next level
                        $notes = $approverList[0].' - '.$locationId;
                        continue; // Continue to the next iteration of the loop
                    }

                    $approverPosition = $approver->position_name;
                    $approverData = $approver;
                }

                if (!$approverData) {
                    $levelProcess++; // Move to the next level
                    $notes = 'tidak ada approver data';
                    continue; // Continue to the next iteration of the loop
                }
                break; // Break the loop if an approver is found for the current level
            }
        }

        if ($levelProcess > $maxLevel) {
            return ['status' => true, 'finish' => true, 'values' => 'Done approve', 'workflow' => $type, 'notes' => 'at '.$notes];
        }

        $currentDateTime = date('Y-m-d H:i:s');
        
        $newApproval = new Approval;
        $newApproval->trx_id = $trxId;
        $newApproval->flow_name =  $type;
        $newApproval->workflow_detail_id =  $workflowData->id;
        $newApproval->processed = 'waiting';
        $newApproval->ora_id =  $approverData->approver_ora_id;
        $newApproval->employee_id = $approverData->approver_employee_id;
        $newApproval->created_by = $userId;
        $newApproval->created_at = $currentDateTime;
        $newApproval->updated_at = $currentDateTime;
        
        DB::beginTransaction();

        try {
            $newApproval->save();
            $Quote = Quote::find($trxId);   

            switch ($type) {
                case 'Presences':
                    $subject = 'Approval Presence Backdate';
                    $status_send_email = true;
                    break;
                case 'E-SPB':
                    $subject = 'Approval Form SPB';
                    $status_send_email = true;
                    break;
                case 'MTC TECHNICAL':
                    $subject = 'Approval Form MTC Technical';
                    $status_send_email = false;
                    break;
                case 'Sales Price ' .$Quote->transaction_type :
                    $QuoteNumber = $Quote->quote_number_id_crm;
                    $SalesName = $Quote->employee->full_name;
                    $nameExplode = explode(' ', $SalesName);
                    $SalesName = $nameExplode[0];
                    $Type = $Quote->transaction_type;
                    
                    $subject = 'RequestApproval-SalesPrice-' .$QuoteNumber. '-' .$SalesName. '-' .$Type;
                    $status_send_email = true;
                    break;
                case 'Contract - ' .$Quote->approval->contract->transaction_type :
                    $ContractNumber = $Quote->approval->contract->contract_number_header_crm_id;
                    $ContractName = $Quote->employee->full_name;
                    $nameExplode = explode(' ', $ContractName);
                    $ContractName = $nameExplode[0];
                    $Type = $Quote->transaction_type;
                        
                    $subject = 'Request Approval – Contract – ' . $ContractNumber . ' - ' . $ContractName . ' - ' . $Type;
                    $status_send_email = true;
                break;
                default:
                    $subject = '';
                    $status_send_email = true;
                    break;
            }
            DB::commit();
            // send mail
            if ($status_send_email) {
                $newMail = new EmailQueue;
                $newMail->recipient_email = $approverData->office_email;
                $newMail->subject = $subject;
                $newMail->user_id_target = $approverData->user_id;
                $newMail->email_body_custom = $bodyMail;
                $newMail->action_from = 'approval';
                $newMail->status_send = false;
                $newMail->created_by = $userId;
                $newMail->created_at = $currentDateTime;
                $newMail->updated_at = $currentDateTime;
                
                $newMail->save();
            }

            return ['status' => true, 'finish' => false, 'values' => $newApproval, 'approverPosition' => $approverPosition];
        } catch (\Exception $e) {
            // DB::rollback();
            return ['status' => false, 'values' => 'An error occurred when creating approval, please contact IT!', 'e' => $e, 'workflow' => $workflowData, 'approver' => $approverData, 'bodyMail' => $bodyMail];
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

    function filterDataArray($data, $parameter, $value) {
        return array_filter($data, function($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    // Add more shared functions as needed
}
