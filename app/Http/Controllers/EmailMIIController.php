<?php
// Start Email Complate CRM 
                                $bodyMail = "   

                                           <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                   <p>Dear Name ".$position.",</p>
                                                   <p>Your PJB form is still incomplete. Please complete it at your earliest convenience.</p>

                                                   <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                       <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                                                           <!-- Approval Button -->
                                                   <div style=' margin-top: 20px; align-item: center;'>
                                                       <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                           style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                           Click here to access
                                                       </a>
                                                   </div>
                                                     
                                                   </div>

                                                   <!-- Footer -->
                                                   <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                                                       <p>Best regards,
                                                   <strong>
                                                       <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                                                   </strong>
                                               </div>
                                           </div>
                                ";
                                // Find the first existing employee by ascending ID
                                $employee = Employee::orderBy('id', 'asc')->first();
                                

                                if (!$employee) {
                                    Log::error('Failed to find any employee in the database');
                                    return response()->json(['error' => 'Employee not found'], 404);
                                }
                                // send mail
                                $newMail = new EmailQueue;
                                $newMail->recipient_email = $employee->office_email;
                                $newMail->user_id_target = $employee->user_id;
                                $newMail->subject = 'Complete Your PJB Form' . $Quote . '-' . $name . '-' . $type;
                                $newMail->email_type = 'triatra';
                                $newMail->email_body_custom = $bodyMail;
                                $newMail->action_from = 'approval';
                                $newMail->status_send = false;
                                $newMail->created_by =  $employee->user->id;
                                $newMail->save();
// End Email Complate CRM 

// Start Email Approval PJB
                                $bodyMail = "   

                                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                        <p>Dear Name ".$position.",</p>
                                        <p>Your PJB form is still incomplete. Please complete it at your earliest convenience.</p>

                                        <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                            <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                                                <!-- Approval Button -->
                                        <div style=' margin-top: 20px; align-item: center;'>
                                            <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                Click here to access
                                            </a>
                                        </div>
                                          
                                        </div>

                                        <!-- Footer -->
                                        <p style='margin-top: 20px;'>Approval is required before proceeding. Thank you for your prompt attention to this matter. Thank you!</p>
                                            <p>Best regards,
                                        <strong>
                                            <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                                        </strong>
                                    </div>
                                </div>
                     ";
                 
                     $currentDateTime = date('Y-m-d H:i:s');
                     $Quote = $data_sales_price->quote_number;
                     $SalesName = $data_sales_price->employee->full_name;
                     $nameExplode = explode(' ', $SalesName);
                     $name = $nameExplode[0];
                     $type = $data_sales_price->transaction_type;
                     
                     $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
                     // send mail
                     $newMail = new EmailQueue;
                     $newMail->recipient_email = $findEmployee->office_email;
                     $newMail->user_id_target = $findEmployee->user_id;
                     $newMail->subject = 'Bad News! Your PJB' . $Quote . 'has been Rejected!';
                     $newMail->email_body_custom = $bodyMail;
                     $newMail->action_from = 'approval';
                     $newMail->status_send = false; 
                     $newMail->created_by = $userId;
                     $newMail->created_at = $currentDateTime;
                     $newMail->updated_at = $currentDateTime;
                     
                     $newMail->save();
// End Email Approval PJB

// Start Email Reject PJB
                                
                     $bodyMail = "   
                                   
                                             <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p>Dear Name ".$position.",</p>
                                                    <p>YourThe PJB has been rejected. Please review the remarks below for necessary revisions. </p>

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                      <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/Rejected.svg?updatedAt=1730878969876' alt='Dikantor' width='50' style='display: block;'>

                                                        <h3 style='margin-top: 0; font-size: 18px; padding-bottom: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                         <p>
                                                                         Remark
                                                                         </p>
                                                                      <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                                  Bagian alamat tolong dirubah, dan untuk harga tolong dirubah juga
                                                                         </div>
                                                                                                            <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; align-item: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                            View PJB & Revision
                                                        </a>
                                                    </div>
                                                      
                                                    </div>

                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>The PJB process cannot proceed until the issues are addressed. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Sales Division<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div>
          ";
      
          $currentDateTime = date('Y-m-d H:i:s');
          $Quote = $data_sales_price->quote_number;
          $SalesName = $data_sales_price->employee->full_name;
          $nameExplode = explode(' ', $SalesName);
          $name = $nameExplode[0];
          $type = $data_sales_price->transaction_type;
          
          $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
          // send mail
          $newMail = new EmailQueue;
          $newMail->recipient_email = $findEmployee->office_email;
          $newMail->user_id_target = $findEmployee->user_id;
          $newMail->subject = 'Request Approval PJB' . $Quote . '-' . $name . '-' . $type;
          $newMail->email_body_custom = $bodyMail;
          $newMail->action_from = 'approval';
          $newMail->status_send = false;
          $newMail->created_by = $userId;
          $newMail->created_at = $currentDateTime;
          $newMail->updated_at = $currentDateTime;
          
          $newMail->save();
// End Email Reject PJB

// Start Email Aproved BC

        $bodyMail = "   
                                        
        <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p>Dear Name ".$position.",</p>
                                                    <p>The PJB has been approved by Nama Approver. </p>

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                      <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/Approved.svg?updatedAt=1730878970332' alt='Dikantor' width='50' style='display: block;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                         <p>
                                                                         Has Been Approved - by <strong>Nama Approver</strong>
                                                                         </p>
                                                                         <p>
                                                                         Next Approver
                                                                         </p>
                                                                         <p><strong>
                                                                         Nama Approver
                                                                         </strong></p>
                                                                      <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                                  Bagian alamat tolong dirubah, dan untuk harga tolong dirubah juga
                                                                         </div>
                                                                                                            <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; align-item: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
                                                            View PJB & Revision
                                                        </a>
                                                    </div>
                                                      
                                                    </div>

                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>The PJB process cannot proceed until the issues are addressed. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Staging ()<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div>
        ";

        $currentDateTime = date('Y-m-d H:i:s');
        $Quote = $data_sales_price->quote_number;
        $SalesName = $data_sales_price->employee->full_name;
        $nameExplode = explode(' ', $SalesName);
        $name = $nameExplode[0];
        $type = $data_sales_price->transaction_type;

        $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
        // send mail
        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->subject = 'Yeay! Your PJB' . $Quote . 'has been Approved!';
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();
// End Email Aproved BC



// Start Email file yg sudah tertandatangani (BC)

        $bodyMail = "   
                                        
      <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p><strong>Dear Name ".$position.",</strong></p>
                                                    <p>The PJB has been fully approved, please complete it by obtaining the customer's signature as soon as possible. </p>

                                                    
                                                  

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                      <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/signing%20full%20approved.svg?updatedAt=1730878970720' alt='Dikantor' width='50' style='display: block;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                         <p>
                                                                         Has Been Approved - by <strong>Nama Approver</strong>
                                                                         </p>
                                                                     
                                                                   
                                                                                                            <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; align-item: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
View Document & Upload
                                                        </a>
                                                    </div>
                                                      
                                                    </div>

                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>After the customer signs, please upload the document to proceed with the PJB process. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Legal<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div>            
        ";

        $currentDateTime = date('Y-m-d H:i:s');
        $Quote = $data_sales_price->quote_number;
        $SalesName = $data_sales_price->employee->full_name;
        $nameExplode = explode(' ', $SalesName);
        $name = $nameExplode[0];
        $type = $data_sales_price->transaction_type;

        $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
        // send mail
        $newMail = new EmailQueue;
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->user_id_target = $findEmployee->user_id;
        $newMail->subject = 'Good News! Your' . $Quote . 'has been fully approved!';
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'approval';
        $newMail->status_send = false;
        $newMail->created_by = $userId;
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;

        $newMail->save();
// End Email file yg sudah tertandatangani (BC)


// Start Email lengkap (BC) - Completed
    $bodyMail = "   
                                        
    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p><strong>Dear Name ".$position.",</strong></p>
                                                    <p>The PJB has been completed, you can review the document below. </p>

                                                    
                                                  

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                      <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/signing%20Completed.svg?updatedAt=1730878969935' alt='Dikantor' width='50' style='display: block;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding-top: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                         <p>
                                                                         Has Been Completed!
                                                                         </p>
                                                                     
                                                                   
                                                                                                            <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; align-item: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
View Document
                                                        </a>
                                                    </div>
                                                      
                                                    </div>

                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>The PJB process has reached this point. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Legal<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div>       
      ";

      $currentDateTime = date('Y-m-d H:i:s');
      $Quote = $data_sales_price->quote_number;
      $SalesName = $data_sales_price->employee->full_name;
      $nameExplode = explode(' ', $SalesName);
      $name = $nameExplode[0];
      $type = $data_sales_price->transaction_type;

      $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
      // send mail
      $newMail = new EmailQueue;
      $newMail->recipient_email = $findEmployee->office_email;
      $newMail->user_id_target = $findEmployee->user_id;
      $newMail->subject = 'Good News! Your' . $Quote . 'has been fully approved!';
      $newMail->email_body_custom = $bodyMail;
      $newMail->action_from = 'approval';
      $newMail->status_send = false;
      $newMail->created_by = $userId;
      $newMail->created_at = $currentDateTime;
      $newMail->updated_at = $currentDateTime;

      $newMail->save();
// End Email lengkap (BC) - Completed


// Start Email notif lengkap (Legal) - Completed

    $bodyMail = "   
                                        
    <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                                                    <p><strong>Dear Name ".$position.",</strong></p>
                                                    <p>The PJB has been completed, you can review the document below. </p>

                                                    
                                                  

                                                    <div style='background-color: #FFFFFF; border-radius: 10px; padding: 20px; border: 1px solid #e0e0e0;'>
                                                      <img src='https://ik.imagekit.io/5axns476ml/WORK/PJB/signing%20Completed.svg?updatedAt=1730878969935' alt='Dikantor' width='50' style='display: block;'>
                                                        <h3 style='margin-top: 0; font-size: 18px; padding-top: 10px;'>PJB - XXXXXXXXXXXXXXXXX</h3>
                                                                         <p>
                                                                         Has Been Completed!
                                                                         </p>
                                                                     
                                                                   
                                                                                                            <!-- Approval Button -->
                                                    <div style=' margin-top: 20px; align-item: center;'>
                                                        <a href='". env('URL_MOBILE') ."/approval-sales-price/' target='_blank'
                                                            style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white; background-color: #FB7B70; border-radius: 5px; text-decoration: none;'>
View Document
                                                        </a>
                                                    </div>
                                                    </div>

                                                    <!-- Footer -->
                                                    <p style='margin-top: 20px;'>The PJB process has reached this point. Thank you!</p>
                                                        <p>Best regards,
                                                    <strong>
                                                        <br>Legal<br>PT Triatra Sinergia Pratama</p>
                                                    </strong>
                                                </div>
                                            </div> 
      ";

      $currentDateTime = date('Y-m-d H:i:s');
      $Quote = $data_sales_price->quote_number;
      $SalesName = $data_sales_price->employee->full_name;
      $nameExplode = explode(' ', $SalesName);
      $name = $nameExplode[0];
      $type = $data_sales_price->transaction_type;

      $findEmployee = Employee::where('id', $data_sales_price->employee_id)->first();
      // send mail
      $newMail = new EmailQueue;
      $newMail->recipient_email = $findEmployee->office_email;
      $newMail->user_id_target = $findEmployee->user_id;
      $newMail->subject = 'Good News! Your' . $Quote . 'has been fully approved!';
      $newMail->email_body_custom = $bodyMail;
      $newMail->action_from = 'approval';
      $newMail->status_send = false;
      $newMail->created_by = $userId;
      $newMail->created_at = $currentDateTime;
      $newMail->updated_at = $currentDateTime;

      $newMail->save();
// End Email notif lengkap (Legal) - Completed