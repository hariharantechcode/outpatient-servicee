<?php
$eid=$_POST['eid'];
$appaoinment_data=sqQuery("");
$meeting_id=$appaoinment_data['meeting_id']?$ppaoinment_data['meeting_id']:'';
if($meeting_id!='')
{
 $curl_url="";
 $culmethod="";
}
else{
$curl_url="";
 $culmethod="";
}
$tokenUrl = "https://zoom.us/oauth/token?grant_type=account_credentials&account_id=$accountId";

    // Get Zoom Access Token
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $tokenUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Authorization: Basic $authHeader"],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10
    ]);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $token='';
 $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $zoomUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $httpMethod,
        CURLOPT_POSTFIELDS => json_encode($meetingData),
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $accessToken",
            "Content-Type: application/json"
        ],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10
    ]);
sqlStatement("UPDATE");
senmail();
?>