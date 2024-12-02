<?php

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

//Outbox
$server_sap= "10.48.153.70";
$port = "22";
$username_sap = "user-triatra";
$password_sap = "t5pb1s4!!!";
$sftp_sap = new SFTP($server_sap);

// Check SFTP Connection
if (!$sftp_sap->login($username_sap, $password_sap)) {
    echo 'Login Failed to SAP.';
    echo $sftp_sap->getSFTPLog();
}else{
    // echo 'Connected to SFTP';exit();
    $file_list = $sftp_sap->nlist('/usr/sap/interfac/out/daily/Permata');
    $file_list_filter = array_filter($file_list, function ($var) {
                            $check = explode('_',$var);
                            if(count($check) == 3){
                                // if($check[1] == '20200917'){
                                if($check[1] == date('Ymd')){
                                    $file_time = substr($check[2],0,2);
                                    // $actual_time = date('H', strtotime('-1 hour'));
                                    $actual_time = date('H', strtotime('-1 hour'));
                                    if($file_time == $actual_time){
                                        return ($var);
                                    }
                                }
                            }
                        });
    $file_list_filter = array_values($file_list_filter);
    //print_r($file_list_filter);exit();
    for($i = 0; $i < count($file_list_filter); $i++){
        $server_file = "/usr/sap/interfac/out/daily/Permata/".$file_list_filter[$i];
        // open local file to write to
        $local_file = "C:\adr-ads\outbox\/".$file_list_filter[$i];
        // echo $upload = $sftp_sap->get($server_file, $local_file, NET_SFTP_LOCAL_FILE); //NET_SFTP_LOCAL_FILE bikin A nya hilang di depan	
        echo $upload = $sftp_sap->get($server_file, $local_file);	
    }
}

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
     //echo 'Connected to SFTP';exit();
    for($i = 0; $i < count($file_list_filter); $i++){
        // open local file to write to
        $local_file = "C:\adr-ads\outbox\/".$file_list_filter[$i];

        //start encryption
        $message = file_get_contents($local_file);
        $file_name_explode = explode('_', $file_list_filter[$i]);
        $format_file = explode('.', $file_name_explode[2]);
        $new_file_name = 'newADR_PEBMFT2_'.$file_name_explode[1].'_'.$format_file[0].'.csv';
        $new_file_name_2 = 'newADR_PEBMFT2_'.$file_name_explode[1].'_'.$format_file[0].'.csv.pgp';

        $data = new OpenPGP_LiteralDataPacket($message,array('format' => 'u', 'filename' => $new_file_name));
        $encrypted = OpenPGP_Crypt_Symmetric::encrypt($key,new OpenPGP_Message(array($data)));
        $armored = OpenPGP::enarmor($encrypted->to_bytes(), "PGP MESSAGE");

        $myfile = fopen("C:\adr-ads\outbox\/".$new_file_name_2, "w") or die("Unable to open file!");
        fwrite($myfile, $armored);
        fclose($myfile);
        //end encryption

        $server_file = "/Outbox/".$new_file_name_2;
        echo $upload = $sftp_peb->put($server_file, "C:\adr-ads\outbox\/".$new_file_name_2, NET_SFTP_LOCAL_FILE);
        unlink($local_file);
        unlink("C:\adr-ads\outbox\/".$new_file_name_2); 				
    }
}