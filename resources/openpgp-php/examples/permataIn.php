<?php
echo $var1;

exit();

@include_once dirname(__FILE__).'/../vendor/autoload.php';
require_once dirname(__FILE__).'/../lib/openpgp.php';
require_once dirname(__FILE__).'/../lib/openpgp_crypt_rsa.php';
require_once dirname(__FILE__).'/../lib/openpgp_crypt_symmetric.php';

use phpseclib3\Net\SFTP;

		$priv_key_utr = file_get_contents('resources/keys/utr/0xC767E738-sec.asc');
		// $pub_key_utr = file_get_contents(app_path().'/files/keys/utr/0xC767E738-pub.asc');
		$pub_key_permata = file_get_contents('resources/keys/permata/U521829001-permata.asc');

		$key=OpenPGP_Message::parse(OpenPGP::unarmor($pub_key_permata,'PGP PUBLIC KEY BLOCK'));
		///private & public key

		////Inbox
		$server_peb = "filetransfer.permatabank.com";
		$port = "22";
		$username_peb = "U000BS0001";
		$password_peb = "Uti112024";
		$sftp_peb = new SFTP($server_peb);

		// Check SFTP Connection
		if (!$sftp_peb->login($username_peb, $password_peb)) {
		 	echo 'Login Failed to PEB.';
			echo $sftp_peb->getSFTPLog();
		}else{
			// echo 'Connected to SFTP';exit();
			$file_list = $sftp_peb->nlist('/Inbox/');
			//file validasi
			$file_list_filter = array_filter($file_list, function ($var) {
									$check = explode('_',$var);
									if(count($check) > 6){
										$date_respon = substr($check[6],0,8);
										if($date_respon == date('dmY')){
											$time_respon = substr($check[6],8,2);
											$actual_time = date('H', strtotime('-1 hour'));
											if($time_respon == $actual_time){
												return ($var);
											}	
										}
									}
								});
			$file_list_filter = array_values($file_list_filter);
			//print_r($file_list_filter);exit();
			if(count($file_list_filter) > 0){		
				for($i = 0; $i < count($file_list_filter); $i++){
					$server_file = "/Inbox/".$file_list_filter[$i];
					// open local file to write to
					$local_file = "C:\adr-ads\inbox\/".$file_list_filter[$i];
					// echo $upload = $sftp_peb->get($server_file, $local_file, NET_SFTP_LOCAL_FILE); //NET_SFTP_LOCAL_FILE bikin A nya hilang di depan	
					echo $upload = $sftp_peb->get($server_file, $local_file);
					//decrypt
					$file_name = explode('.', $file_list_filter[$i]);
					$pgp_file = file_get_contents($local_file);
					$unarmored = OpenPGP_Message::parse($pgp_file);
					$encryptedPrivateKey=OpenPGP_Message::parse(OpenPGP::unarmor($priv_key_utr,'PGP PRIVATE KEY BLOCK'));
					$pkey = OpenPGP_Crypt_Symmetric::decryptSecretKey('UTR45utr', $encryptedPrivateKey->packets[0]);
					$decryptor = new OpenPGP_Crypt_RSA($pkey);
					$decrypted = $decryptor->decrypt($unarmored);
					$decrypted_file = fopen("C:\adr-ads\inbox\/".$file_name[0].'.'.$file_name[1], "w") or die("Unable to open file!");
					fwrite($decrypted_file, $decrypted->packets[0]->data);
					fclose($decrypted_file);
					
                    //-------------------------------------------------------------------------------------------------------------------//
			        // Set the URL to your local server endpoint
			        $url = 'https://api-gateway.triatra.co.id/api1/system-monitoring/email-emergency';
			        
			        $file_path = "C:\adr-ads\inbox\/".$file_name[0].'.'.$file_name[1];
			        $actual_time = date('H', strtotime('-1 hour'));
			        $origin_file_name = explode('_', $file_name[0]);
			        $outbox_file = $origin_file_name[2].'_'.$origin_file_name[3].'_'.$origin_file_name[4].'_'.$origin_file_name[5];
			        // $subject = 'Feedback Validasi Permata '.$actual_time.' WIB ('.$file_name[0].'.'.$file_name[1].')';
			        $subject = 'Feedback Validasi Permata '.$actual_time.' WIB';
			        $email_body = "Dengan hormat,
	                              <br>
	                              <br>
	                              Berikut ini adalah Feedback atas Validasi dari Permata ".$actual_time." WIB:
	                              <br>
	                              <b>".$outbox_file."</b>
	                              <br>
	                              <br>
	                              <br>
	                              Terima kasih dan Salam Hormat,
	                              <br>
	                              <b>iRis</b>";
	                $email_list = array('wibby.bernaldi@triatra.co.id');

	                for ($i=0; $i < count($email_list); $i++) { 
	                	// Create a cURL resource
				        $ch = curl_init();

				        $data = array(
				            'email_target' => $email_list[$i],
				            'subject' => $subject,
				            'email_body' => $email_body,
				            'file_name' => $file_name[0].'.'.$file_name[1],
				        );

				        // Attach the file to be sent
				        $data['file'] = new CURLFile($file_path);

				        // Set the cURL options
				        curl_setopt($ch, CURLOPT_URL, $url);
				        curl_setopt($ch, CURLOPT_POST, 1);
				        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);

				        // Disable SSL certificate verification
						curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
						curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

				        // Execute the cURL request
				        $response = curl_exec($ch);

				        // Check for cURL errors
				        if (curl_errno($ch)) {
				            echo 'cURL error: ' . curl_error($ch);
				        }

				        // Close the cURL session
				        curl_close($ch);

				        // Handle the response as needed
				        echo $response;
	                }
	                unlink($local_file);
					unlink($file_path);
				}
				
			}
			
		}