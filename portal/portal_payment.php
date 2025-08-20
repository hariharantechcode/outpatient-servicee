<?php

/**
 *
 * namespace OnsitePortal
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Rod Roark <rod@sunsetsystems.com>
 * @author    Jerry Padgett <sjpadgett@gmail.com>
 * @author    Brady Miller <brady.g.miller@gmail.com>
 * @copyright Copyright (c) 2006-2020 Rod Roark <rod@sunsetsystems.com>
 * @copyright Copyright (c) 2016-2019 Jerry Padgett <sjpadgett@gmail.com>
 * @copyright Copyright (c) 2019 Brady Miller <brady.g.miller@gmail.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

// Will start the (patient) portal OpenEMR session/cookie.
require_once(__DIR__ . "/../src/Common/Session/SessionUtil.php");
OpenEMR\Common\Session\SessionUtil::portalSessionStart();
use OpenEMR\Services\LogoService;
$isPortal = false;
if (isset($_SESSION['pid']) && isset($_SESSION['patient_portal_onsite_two'])) {
    $pid = $_SESSION['pid'];
    $ignoreAuth_onsite_portal = true;
    $isPortal = true;
    require_once(__DIR__ . "/../interface/globals.php");
} else {
    OpenEMR\Common\Session\SessionUtil::portalSessionCookieDestroy();
    $ignoreAuth = false;
    require_once(__DIR__ . "/../interface/globals.php");
    if (!isset($_SESSION['authUserID'])) {
        $landingpage = "index.php";
        header('Location: ' . $landingpage);
        exit();
    }
}

require_once(__DIR__ . "/lib/appsql.class.php");
require_once("$srcdir/patient.inc.php");
require_once("$srcdir/payment.inc.php");
require_once("$srcdir/forms.inc.php");
require_once("../custom/code_types.inc.php");
require_once("$srcdir/options.inc.php");
require_once("$srcdir/encounter_events.inc.php");

use OpenEMR\Billing\BillingUtilities;
use OpenEMR\Common\Crypto\CryptoGen;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Utils\FormatMoney;
use OpenEMR\PaymentProcessing\Sphere\SpherePayment;

$cryptoGen = new CryptoGen();

$appsql = new ApplicationTable();
$pid = $_REQUEST['pid'] ?? $pid;
$pid = ($_REQUEST['hidden_patient_code'] ?? null) > 0 ? $_REQUEST['hidden_patient_code'] : $pid;
$recid = isset($_REQUEST['recid']) ? (int) $_REQUEST['recid'] : 0;
$adminUser = '';
$portalPatient = '';

$query = "SELECT pao.portal_username as recip_id, Concat_Ws(' ', patient_data.fname, patient_data.lname) as username FROM patient_data " .
    "LEFT JOIN patient_access_onsite pao ON pao.pid = patient_data.pid " .
    "WHERE patient_data.pid = ? AND pao.portal_pwd_status = 1";
$portalPatient = sqlQueryNoLog($query, $pid);
if (isset($_SESSION['authUserID'])) {
    $query = "SELECT users.username as recip_id, users.authorized as dash, CONCAT(users.fname,' ',users.lname) as username  " .
        "FROM users WHERE id = ?";
    $adminUser = sqlQueryNoLog($query, $_SESSION['authUserID']);
}

if ($recid) {
    $edata = $appsql->getPortalAuditRec($recid);
} else {
    $edata = $appsql->getPortalAudit($pid, 'review', 'payment');
}
$ccdata = array();
$invdata = array();
if ($edata) {
    $ccdata = json_decode($cryptoGen->decryptStandard($edata['checksum']), true);
    $invdata = json_decode($edata['table_args'], true);
    echo "<script>var jsondata='" . $edata['table_args'] . "';var ccdata='" . $edata['checksum'] . "'</script>";
}

function bucks($amount)
{
    if ($amount) {
        $amount = oeFormatMoney($amount);
        return $amount;
    }

    return '';
}

function rawbucks($amount)
{
    if ($amount) {
        $amount = sprintf("%.2f", $amount);
        return $amount;
    }

    return '';
}

function list_value($list_id,$option_id)
{
    $list_data=sqlQuery("SELECT option_id, title FROM list_options WHERE list_id = '".$list_id."' AND option_id='".$option_id."' AND activity = 1");
    return $list_data['title'];
}
// Display a row of data for an encounter.
//
$var_index = 0;
$sum_charges = $sum_ptpaid = $sum_inspaid = $sum_duept = $sum_copay = $sum_patcopay = $sum_balance = 0;
function echoLine($iname, $date, $charges, $ptpaid, $inspaid, $duept, $encounter = 0, $copay = 0, $patcopay = 0,$code='')
{
    global $sum_charges, $sum_ptpaid, $sum_inspaid, $sum_duept, $sum_copay, $sum_patcopay, $sum_balance;
    global $var_index;
    $var_index++;
    $balance = bucks($charges - $ptpaid - $inspaid);
    $balance = (round($duept, 2) != 0) ? 0 : $balance; // if balance is due from patient, then insurance balance is displayed as zero
    $encounter = $encounter ? $encounter : '';
    $amount1=bucks(round($duept, 2) * 1)>=0?bucks(round($duept, 2) * 1):0;
    //$amount1=bucks(round($duept, 2) * 1);
    echo " <tr id='tr_" . attr($var_index) . "' >\n";
    echo "  <td class='detail'>" . text(oeFormatShortDate($date)) . "</td>\n";
   // echo "  <td class='detail' id='" . attr($date) . "' align='left'>" . text($encounter) . "</td>\n";
    echo "  <td class='detail' align='center' id='td_charges_$var_index' >" . text(bucks($charges)) . "</td>\n";
    echo "  <td class='detail' align='center' id='td_inspaid_$var_index' >" . text(bucks($inspaid * -1)) . "</td>\n";
    echo "  <td class='detail' align='center' id='td_ptpaid_$var_index' >" . text(bucks($ptpaid * -1)) . "</td>\n";
    echo "  <td class='detail' align='center' id='td_patient_copay_$var_index' >" . text(bucks($patcopay)) . "</td>\n";
    //echo "  <td class='detail' align='center' id='td_copay_$var_index' >" . text(bucks($copay)) . "</td>\n";
    //echo "  <td class='detail' align='center' id='balance_$var_index'>" . text(bucks($balance)) . "</td>\n";
    echo "  <td class='detail' align='center' id='duept_$var_index'>" . text(bucks(round($duept, 2) * 1)) . "</td>\n";
    echo "  <td class='detail' align='center'>" . text($code) . "</td>\n";
    echo "  <td class='detail' align='center'><input class='form-control' name='" . attr($iname) . "'  id='paying_" . attr($var_index) .
        "' " . " value='".$amount1."' onchange='coloring();calctotal()'  autocomplete='off' " . "onkeyup='calctotal()' readonly/></td>\n";
    echo " </tr>\n";

    $sum_charges += (float)$charges * 1;
    $sum_ptpaid += (float)$ptpaid * -1;
    $sum_inspaid += (float)$inspaid * -1;
    $sum_duept += (float)$duept * 1;
    $sum_patcopay += (float)$patcopay * 1;
    $sum_copay += (float)$copay * 1;
    $sum_balance += (float)$balance * 1;
}
?>
<script>
    function goHomeportal(){
            window.location.replace("../portal/home.php");
        }
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('genpdfrep').addEventListener('click', function() {
                var divContent = document.getElementById('pop_receipt_portal').innerHTML;
                document.getElementById('content').value = divContent;
                document.getElementById('pdfForm').submit();
            });
        }); 
</script>
<?php
// We use this to put dashes, colons, etc. back into a timestamp.
//
function decorateString($fmt, $str)
{
    $res = '';
    while ($fmt) {
        $fc = substr($fmt, 0, 1);
        $fmt = substr($fmt, 1);
        if ($fc == '.') {
            $res .= substr($str, 0, 1);
            $str = substr($str, 1);
        } else {
            $res .= $fc;
        }
    }

    return $res;
}

// Compute taxes from a tax rate string and a possibly taxable amount.
//
function calcTaxes($row, $amount)
{
    $total = 0;
    if (empty($row['taxrates'])) {
        return $total;
    }

    $arates = explode(':', $row['taxrates']);
    if (empty($arates)) {
        return $total;
    }

    foreach ($arates as $value) {
        if (empty($value)) {
            continue;
        }

        $trow = sqlQuery("SELECT option_value FROM list_options WHERE " . "list_id = 'taxrate' AND option_id = ? LIMIT 1", array($value
        ));
        if (empty($trow['option_value'])) {
            echo "<!-- Missing tax rate '" . text($value) . "'! -->\n";
            continue;
        }

        $tax = sprintf("%01.2f", $amount * $trow['option_value']);
    // echo "<!-- Rate = '$value', amount = '$amount', tax = '$tax' -->\n";
        $total += $tax;
    }

    return $total;
}

$now = time();
$today = date('Y-m-d', $now);
$timestamp = date('Y-m-d H:i:s', $now);

$patdata = sqlQuery("SELECT " . "p.fname, p.mname, p.lname, p.dob, p.postal_code, p.pubpid,p.pid, i.copay " . "FROM patient_data AS p " . "LEFT OUTER JOIN insurance_data AS i ON " . "i.pid = p.pid AND i.type = 'primary' " . "WHERE p.pid = ? ORDER BY i.date DESC LIMIT 1", array($pid
));
  
$alertmsg = ''; // anything here pops up in an alert box
$payment_success=isset($_POST['payment_success'])?$_POST['payment_success']:0;
if (isset($_POST['form_save']) && $payment_success==1) {
    
    $form_pid=$_POST['form_pid'];
    $table=json_decode($_POST['table_args_success']);

    $content="
       
    <div id='pop_receipt_portal' class='container' style='display: block;margin:25px;'>        
                      
        <div style='display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;'>
            <div style='flex-shrink: 0;'>";
                
                $logoService = new LogoService();
                $primaryLogo = $logoService->getLogo("core/login/primary");
                $content.= '<img src="'.$primaryLogo.'" style="width: 100px;">';
               
            $content.="</div>
            <div style='text-align: right;'>
              <b><p>Out Patient Services,
                         <br>Daniel Obi-Ofodile,
                                 <br />Shadow Creek Pkwy,
                                 <br />Unit 111,
                                 <br />Pearland TX 77584,
                                 <br />United States.
                             </p></b>
            </div>
        </div>
        <br>
        <b><p>";
            
        $insurnce_data=sqlQuery("SELECT ic.name as company_name,id.policy_number as policy_number FROM insurance_data as id left join insurance_companies as ic on ic.id=id.provider WHERE id.pid='".$pid."' AND id.type='primary'");
        $policy_number=$insurnce_data['policy_number'];
        $insurence_name=$insurnce_data['company_name'];
            $client_detail='Client Name:'.$patdata['fname'].' '.$patdata['mname'].' '.$patdata['lname'].'<br>';
            //$patdata['address']=$patdata['street'].','.$patdata['city'].' '.$patdata['state'].' '.$patdata['postal_code'];;
            $address = $patdata['street'];
            if($patdata['city']){
                $address .= ','.$patdata['city'];
            }
            if($patdata['state']){
                $address .= ','.$patdata['state'];
            }
            if($patdata['country_code']){
                $address .= ','.$patdata['country_code'];
            }
            if($patdata['postal_code']){
                $address .= ','.$patdata['postal_code'];
            }
            $patdata['address']=$address;           
            if($patdata['address']!='')
            {
                $client_detail.='Clients Address:'.$patdata['address'].'<br>';
            }
            $client_detail.='Date of Birth:'.$patdata['dob'].'<br>';
            $client_detail.='Insurance Name:'.$insurence_name.'<br>';
            $client_detail.='Policy Number:'.$policy_number.'';
            $content.=$client_detail;
            
        $content.="</p></b>
        <br>
        <h2 style='text-align: center;'>Receipt for Payment</h2> 
        <table style='width:100%' cellspacing='0px' cellpadding='10px' border='1'> 
            <tr>
                <th>Date</th>
                <th>Code</th>
                <th>Code Type</th>
                <th>Amount</th>
            </tr>";
            $content.=$table;
            

        $content.="</table>  
    </div> "; 
    $content.="<div style='text-align: center;margin-top:10px;'>
            <button style='background: #007bff;color: white;border-color: #007bff;padding: 10px;' type='button' onclick='goHomeportal()' id='returnhome'>Return Home</button>
            &nbsp;&nbsp;<button type='button' style='background: #007bff;color: white;border-color: #007bff;padding: 10px;' id='genpdfrep'>Download PDF</button>
            <form action='../interface/customized/generate_pdf.php' method='post' id='pdfForm'>
                <input type='hidden' id='content' name='content'>       
                
            </form>
    </div>";
    echo $content;
    die();
}
?>

    <title><?php echo xlt('Record Payment'); ?></title>
    <style>
        .dehead {
            color: #000000;
            font-weight: bold
        }
        .detail {
            padding: 1px 1px;
            color: #000000;
            font-weight: normal
        }
        
        /**laoder */
        /* Main loader overlay */
.loader-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6); /* Darker background */
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

/* Stylish spinning loader */
.loader {
    width: 50px;
    height: 50px;
    border: 6px solid transparent;
    border-top: 6px solid #3498db;
    border-right: 6px solid #f39c12;
    border-radius: 50%;
    animation: spin 0.8s ease-in-out infinite;
    box-shadow: 0 0 10px rgba(52, 152, 219, 0.6);
}

/* Rotation animation */
@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Processing text */
#processing-text {
    margin-top: 16px;
    color: #ffffff;
    font-size: 18px;
    font-weight: 500;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    text-shadow: 1px 1px 2px #000;
}

    </style>
    <script src="<?php echo $GLOBALS['assets_static_relative']; ?>/jquery-creditcardvalidator/jquery.creditCardValidator.js"></script>
    <script src="<?php echo $GLOBALS['webroot'] ?>/library/textformat.js?v=<?php echo $v_js_includes; ?>"></script>
    <script>
       var chargeMsg = <?php
    $amsg = xl('Payment successful. You will receive a notification once it is applied to your invoice. Thank you!');
    echo json_encode($amsg);
?>;
        var publicKey = <?php echo json_encode($cryptoGen->decryptStandard($GLOBALS['gateway_public_key'])); ?>;
        var apiKey = <?php echo json_encode($cryptoGen->decryptStandard($GLOBALS['gateway_api_key'])); ?>;
        function calctotal() {
            var flag = 0;
            var f = document.forms["invoiceForm"];
            var total = 0;
            for (var i = 0; i < f.elements.length; ++i) {
                var elem = f.elements[i];
                var ename = elem.name;
                if (ename.indexOf('form_upay[') == 0 || ename.indexOf('form_bpay[') == 0) {
                    if (elem.value.length > 0) {
                        total += Number(elem.value);
                        if (total < 0) flag = 1;
                    }
                }
            }
            f.form_paytotal.value = Number(total).toFixed(2);
            if (flag) {
                $('#invoiceForm')[0].reset();
                alert(<?php echo xlj('Negative payments not accepted'); ?>)
            }
            return true;
        }

        function coloring() {
            for (var i = 1; ; ++i) {
                if (document.getElementById('paying_' + i)) {
                    paying = document.getElementById('paying_' + i).value * 1;
                    patient_balance = document.getElementById('duept_' + i).innerHTML * 1;
                    if (patient_balance > 0 && paying > 0) {
                        if (paying > patient_balance) {
                            document.getElementById('paying_' + i).style.background = '#FF0000';
                        }
                        else if (paying < patient_balance) {
                            document.getElementById('paying_' + i).style.background = '#99CC00';
                        }
                        else if (paying == patient_balance) {
                            document.getElementById('paying_' + i).style.background = '#ffffff';
                        }
                    }
                    else {
                        document.getElementById('paying_' + i).style.background = '#ffffff';
                    }
                }
                else {
                    break;
                }
            }
        }

        function CheckVisible(MakeBlank) {//Displays and hides the check number text box.
            if (document.getElementById('form_method').options[document.getElementById('form_method').selectedIndex].value == 'check_payment' ||
                document.getElementById('form_method').options[document.getElementById('form_method').selectedIndex].value == 'bank_draft') {
                document.getElementById('check_number').disabled = false;
            }
            else {
                document.getElementById('check_number').disabled = true;
            }
        }

        function validate() {
            var f = document.forms["invoiceForm"];
            ok = -1;
            //no checks taken here....
            issue = 'no';
            if (document.getElementById('radio_type_of_payment_self1').checked == false 
                && document.getElementById('radio_type_of_payment2').checked == false) {
                alert("<?php //echo addslashes( xl('Please Select Type Of Payment.')) ?>");
                return false;
            }
            if (document.getElementById('radio_type_of_payment_self1').checked == true) {
                for (var i = 0; i < f.elements.length; ++i) {
                    var elem = f.elements[i];
                    var ename = elem.name;
                    if (ename.indexOf('form_upay[0') == 0) //Today is this text box.
                    {
                        if (elem.value * 1 > 0) {//A warning message, if the amount is posted with out encounter.
                            if (confirm(<?php echo xlj('Are you sure to post for today?'); ?>)) {
                                ok = 1;
                            }
                            else {
                                elem.focus();
                                return false;
                            }
                        }
                        break;
                    }
                }
            }
            else if (document.getElementsByName('form_paytotal')[0].value <= 0)//total 0
            {
                alert(<?php echo xlj('Invalid Total!'); ?>)
                return false;
            }
            if (ok == -1) {
                //if (confirm(<?php echo xlj('Payment Validated: Save?'); ?>)) {
                    return true;
                //}
                // else {
                //     return false;
                // }
            }
        }

        function cursor_pointer() {//Point the cursor to the latest encounter(Today)
            var f = document.forms["invoiceForm"];
            var total = 0;
            for (var i = 0; i < f.elements.length; ++i) {
                var elem = f.elements[i];
                var ename = elem.name;
                if (ename.indexOf('form_upay[') == 0) {
                    elem.focus();
                    break;
                }
            }
        }

        function make_it_hide_enc_pay() {
            document.getElementById('td_head_insurance_payment').style.display = "none";
            document.getElementById('td_head_patient_co_pay').style.display = "none";
            document.getElementById('td_head_co_pay').style.display = "none";
            document.getElementById('td_head_insurance_balance').style.display = "none";
            for (var i = 1; ; ++i) {
                var td_inspaid_elem = document.getElementById('td_inspaid_' + i)
                var td_patient_copay_elem = document.getElementById('td_patient_copay_' + i)
                var td_copay_elem = document.getElementById('td_copay_' + i)
                var balance_elem = document.getElementById('balance_' + i)
                if (td_inspaid_elem) {
                    td_inspaid_elem.style.display = "none";
                    td_patient_copay_elem.style.display = "none";
                    td_copay_elem.style.display = "none";
                    balance_elem.style.display = "none";
                }
                else {
                    break;
                }
            }
            document.getElementById('td_total_4').style.display = "none";
            document.getElementById('td_total_7').style.display = "none";
            document.getElementById('td_total_8').style.display = "none";
            document.getElementById('td_total_6').style.display = "none";

            document.getElementById('table_display').width = "420px";
        }

        function make_visible() {
            document.getElementById('td_head_rep_doc').style.display = "";
            document.getElementById('td_head_description').style.display = "";
            document.getElementById('td_head_total_charge').style.display = "none";
            document.getElementById('td_head_insurance_payment').style.display = "none";
            document.getElementById('td_head_patient_payment').style.display = "none";
            document.getElementById('td_head_patient_co_pay').style.display = "none";
            document.getElementById('td_head_co_pay').style.display = "none";
            document.getElementById('td_head_insurance_balance').style.display = "none";
            document.getElementById('td_head_patient_balance').style.display = "none";
            for (var i = 1; ; ++i) {
                var td_charges_elem = document.getElementById('td_charges_' + i)
                var td_inspaid_elem = document.getElementById('td_inspaid_' + i)
                var td_ptpaid_elem = document.getElementById('td_ptpaid_' + i)
                var td_patient_copay_elem = document.getElementById('td_patient_copay_' + i)
                var td_copay_elem = document.getElementById('td_copay_' + i)
                var balance_elem = document.getElementById('balance_' + i)
                var duept_elem = document.getElementById('duept_' + i)
                if (td_charges_elem) {
                    td_charges_elem.style.display = "none";
                    td_inspaid_elem.style.display = "none";
                    td_ptpaid_elem.style.display = "none";
                    td_patient_copay_elem.style.display = "none";
                    td_copay_elem.style.display = "none";
                    balance_elem.style.display = "none";
                    duept_elem.style.display = "none";
                }
                else {
                    break;
                }
            }
            document.getElementById('td_total_7').style.display = "";
            document.getElementById('td_total_8').style.display = "";
            document.getElementById('td_total_1').style.display = "none";
            document.getElementById('td_total_2').style.display = "none";
            document.getElementById('td_total_3').style.display = "none";
            document.getElementById('td_total_4').style.display = "none";
            document.getElementById('td_total_5').style.display = "none";
            document.getElementById('td_total_6').style.display = "none";

            document.getElementById('table_display').width = "505px";
        }

        function make_it_hide() {
            document.getElementById('td_head_rep_doc').style.display = "none";
            document.getElementById('td_head_description').style.display = "none";
            document.getElementById('td_head_total_charge').style.display = "";
            document.getElementById('td_head_insurance_payment').style.display = "";
            document.getElementById('td_head_patient_payment').style.display = "";
            document.getElementById('td_head_patient_co_pay').style.display = "";
            document.getElementById('td_head_co_pay').style.display = "";
            document.getElementById('td_head_insurance_balance').style.display = "";
            document.getElementById('td_head_patient_balance').style.display = "";
            for (var i = 1; ; ++i) {
                var td_charges_elem = document.getElementById('td_charges_' + i)
                var td_inspaid_elem = document.getElementById('td_inspaid_' + i)
                var td_ptpaid_elem = document.getElementById('td_ptpaid_' + i)
                var td_patient_copay_elem = document.getElementById('td_patient_copay_' + i)
                var td_copay_elem = document.getElementById('td_copay_' + i)
                var balance_elem = document.getElementById('balance_' + i)
                var duept_elem = document.getElementById('duept_' + i)
                if (td_charges_elem) {
                    td_charges_elem.style.display = "";
                    td_inspaid_elem.style.display = "";
                    td_ptpaid_elem.style.display = "";
                    td_patient_copay_elem.style.display = "";
                    td_copay_elem.style.display = "";
                    balance_elem.style.display = "";
                    duept_elem.style.display = "";
                }
                else {
                    break;
                }
            }
            document.getElementById('td_total_1').style.display = "";
            document.getElementById('td_total_2').style.display = "";
            document.getElementById('td_total_3').style.display = "";
            document.getElementById('td_total_4').style.display = "";
            document.getElementById('td_total_5').style.display = "";
            document.getElementById('td_total_6').style.display = "";
            document.getElementById('td_total_7').style.display = "";
            document.getElementById('td_total_8').style.display = "";

            document.getElementById('table_display').width = "100%";
        }

        function make_visible_radio() {
            document.getElementById('tr_radio1').style.display = "";
            document.getElementById('tr_radio2').style.display = "none";
        }

        function make_hide_radio() {
            document.getElementById('tr_radio1').style.display = "none";
            document.getElementById('tr_radio2').style.display = "";
        }

        function make_visible_row() {
            document.getElementById('table_display').style.display = "";
            document.getElementById('table_display_prepayment').style.display = "none";
        }

        function make_hide_row() {
            document.getElementById('table_display').style.display = "none";
            document.getElementById('table_display_prepayment').style.display = "";
        }

        function make_self() {
            make_visible_row();
            make_it_hide();
            make_it_hide_enc_pay();
            document.getElementById('radio_type_of_payment_self1').checked = true;
            cursor_pointer();
        }

        function make_insurance() {
            make_visible_row();
            make_it_hide();
            cursor_pointer();
           // document.getElementById('radio_type_of_payment1').checked = true;
        }

        $('#paySubmit').click(function (e) {
            e.preventDefault();e.stopPropagation();
            $("#mode").val("portal-save");
            let inv_values = JSON.stringify(getFormObj('invoiceForm'));
            let extra_values = JSON.stringify(getFormObj('paymentForm'));
            let extra = "&inv_values=" + encodeURIComponent(inv_values) + "&extra_values=" + encodeURIComponent(extra_values);
            let flag = 0
            let liburl = './lib/paylib.php';
            $.ajax({
                type: "POST",
                url: liburl,
                data: $("#invoiceForm").serialize() + extra,
                beforeSend: function (xhr) {
                    if (validateCC() !== true) return false;
                    if ($('#cardCode').val() == "" || $('#cardHolderName').val() == "" || $('#expYear').val() == "" || $('#expMonth').val() == "") {
                        alert(<?php echo xlj('Invalid Credit Card Values: Please correct'); ?>)
                        return false;
                    }
                    if (validate() != true) {
                        flag = 1;
                        alert(<?php echo xlj('Validation error: Fix and resubmit. This popup info is preserved!'); ?>)
                        return false;
                    }
                    $("#openPayModal .close").click()
                },
                error: function (qXHR, textStatus, errorThrow) {
                    console.log("There was an error:" + errorThrow);
                },
                success: function (templateHtml, textStatus, jqXHR) {
                    let msg = <?php $amsg = xl('Payment successfully sent for review and posting to your account.') . "\n" .
                        xl("You will be notified when the payment transaction is confirmed.") . "\n" .
                        xl('Until then you will continue to see payment details here.') . "\n" . xl('Thank You.');
                        echo json_encode($amsg); // backward compatable 5.0.1
                    ?>;
                    alert(msg);
                    window.location.reload(false);
                }
            });
            if (flag) {
                $("#openPayModal .close").click();
            }
        });

       $('#card_payment_btn').on('click', function () {
            let total = $("#form_paytotal").val();
            if (Number(total) < 1) {
                let error = <?php echo json_encode("Please enter a payment amount"); ?>;
                alert(error);
                return false;
            }

            // Correct way to show Bootstrap modal
            $('#openPayModal').modal('show'); // not .modal.show
        });

        $('#openPayModal').on('show.bs.modal', function () {
            let total = $("#form_paytotal").val();
            if (Number(total) < 1) {
                let error = <?php echo json_encode("Please enter a payment amount"); ?>;
                alert(error);
                return false;
            }
            $("#payTotal").text(total);
            $("#paymentAmount").val(total);
        });


        $("#invoiceForm").on('submit', function (e) {
                       
            e.preventDefault();
            let thisform = this;
            $("#mode").val("review-save");
            let inv_values = JSON.stringify(getFormObj('invoiceForm'));
            let extra_values = JSON.stringify(getFormObj('paymentForm'));
            let extra = "&inv_values=" + inv_values + "&extra_values=" + extra_values;

            let flag = 0
            let liburl = '<?php echo $GLOBALS["webroot"] ?>/portal/lib/paylib.php';
            $.ajax({
                type: "POST",
                url: liburl,
                data: $("#invoiceForm").serialize() + extra,
                beforeSend: function (xhr) {
                    if (validate() != true) {
                        flag = 1;
                        alert(<?php echo xlj('Validation error: Fix and resubmit.'); ?>)
                        return false;
                    }
                },
                error: function (xhr, textStatus, error) {
                    alert(<?php echo xlj('There is a Post error'); ?>)
                    console.log("There was an error:" + textStatus);
                    return false;
                },
                success: function (templateHtml, textStatus, jqXHR) {
                    // if(type=='portal')
                    // {
                    //     $("#type").val('portal');
                    // }                    
                    thisform.submit();
                   
                }
            });
        });

        function getFormObj(formId) {
            let formObj = {};
            let inputs = $('#' + formId).serializeArray();
            $.each(inputs, function (i, input) {
                formObj[input.name] = input.value;
            });
            return formObj;
        }

        function formRepopulate(jsondata) {
            let data = $.parseJSON(jsondata);
            $.each(data, function (name, val) {
                let $el = $('[name="' + name + '"]'),
                    type = $el.attr('type');
                switch (type) {
                    case 'checkbox':
                        $el.prop('checked', true);
                        break;
                    case 'radio':
                        $el.filter('[value="' + val + '"]').prop('checked', true);
                        break;
                    default:
                        $el.val(val);
                }
            });
        }

        function getAuth() {
            let authnum = document.getElementById("check_number").value;
            authnum = prompt(<?php echo xlj('Please enter card comfirmation authorization'); ?>, authnum);
            if (authnum != null) {
                document.getElementById("check_number").value = authnum;
            }
        }
    </script>

    <body class="skin-blue" onunload='imclosing()' onLoad="cursor_pointer();" style="text-align: center; margin: auto;">
        <div class="loader-overlay" style="display:none;">
                <div class="loader"></div>
                <div id="processing-text">Processing Payment...</div>
        </div>            
        <div>            
            <form id="invoiceForm" method='post' action='<?php echo $GLOBALS["webroot"] ?>/portal/portal_payment.php'>
                    <input type='hidden' name='form_pid' value='<?php echo attr($pid) ?>'/>
                    <input type='hidden' name='form_save' value='<?php echo xla('Invoice'); ?>'/>
                    <input type="hidden" name="type" id="type">
                    <input type='hidden' name='table_args_success' id='table_args_success'>
                    <input type="hidden" name="payment_success" id="payment_success">
                    <table>
                        <tr height="10">
                            <td colspan="3">&nbsp;</td>
                        </tr>
                        <tr>
                            <td colspan='3' align='center' class='text'>
                                <b><?php echo xlt('Accept Payment for'); ?>&nbsp;:&nbsp;&nbsp;<?php
                                echo text($patdata['fname']) . " " .
                                    text($patdata['lname']) . " " .
                                    text($patdata['mname']) . " (" .
                                    text($patdata['pid']) . ")" ?></b>
                                <?php $NameNew = $patdata['fname'] . " " . $patdata['lname'] . " " . $patdata['mname']; ?>
                            </td>
                            <!--
                            <?php
                            if($patdata['stripe_payment_id']!='' && $patdata['stripe_customer_id']!='')
                            {
                                $auto_checked=$patdata['enable_auto_payment']&&$patdata['enable_auto_payment']==1?'checked':'';
                            ?>
                            <td>
                                <input type="checkbox" id="enable_auto_payment" <?php echo $auto_checked ?>>Auto Payment
                            </td>
                            <?php
                            }
                            ?>
                            -->
                        </tr>
                        <tr height="15">
                            <td colspan='3'></td>
                        </tr>
                        <tr>
                            <td class='text'>
                                <?php echo xlt('Payment Method'); ?>:
                            </td>
                            <td colspan='2'><select name="form_method" id="form_method" class="form-control" onChange='CheckVisible("yes")'>
                                    <?php
                                    $query1112 = "SELECT * FROM list_options where list_id=?  ORDER BY seq, title ";
                                    $bres1112 = sqlStatement($query1112, array('payment_method'));
                                    while ($brow1112 = sqlFetchArray($bres1112)) {
                                        if ($brow1112['option_id'] != 'credit_card' || $brow1112['option_id'] == 'debit' || $brow1112['option_id'] == 'bank_draft') {
                                            continue;
                                        }
                                        echo "<option value='" . attr($brow1112['option_id']) . "'>" .
                                            text(xl_list_label($brow1112['title'])) . "</option>";
                                    }
                                    ?>
                                </select></td>
                        </tr>
                    
                            <?php
                                $hide = 'hidden';
                                echo '<tr class="hidden">';
                            ?>
                            <td class='text' valign="middle">
                                <?php echo xlt('Patient Coverage'); ?>:
                            </td>
                            <td class='text' colspan="2">
                                <input type="radio" name="radio_type_of_coverage" checked id="radio_type_of_coverage1"
                                    value="self"/>
                                <?php echo xlt('Self'); ?>
                                <!-- <input type="radio" name="radio_type_of_coverage" id="radio_type_of_coverag2" value="insurance"
                                    checked="checked"
                                    onClick="make_hide_radio();make_insurance();"/>
                                <?php echo xlt('Insurance'); ?> -->
                            </td>
                        </tr>
                        <tr height="5">
                            <td colspan='3'></td>
                        </tr>
                        <tr id="tr_radio1" style="display: none">
                            <!-- For radio Insurance -->
                            <td class='text' valign="top">
                                <?php echo xlt('Payment against'); ?>:
                            </td>
                            <td class='text' colspan="2">
                                <input type="radio" name="radio_type_of_payment" id="radio_type_of_payment_self1"
                                    value="cash"/>
                                <?php echo xlt('Encounter Payment'); ?>
                            </td>
                        </tr>
                        <tr id="tr_radio2">
                            <!-- For radio self -->
                            <td class='text' valign="top"><?php echo xlt('Payment against'); ?>:</td>
                            <td class='text' colspan="2">
                                <!-- <input type="radio" name="radio_type_of_payment" id="radio_type_of_payment1" class="<?php echo $hide ? $hide : ''; ?>"
                                    value="copay" onClick="make_visible_row();cursor_pointer();"/> -->
                                <?php echo !$hide ? xlt('Co Pay') : ''; ?>
                                <input type="radio" name="radio_type_of_payment" id="radio_type_of_payment2" checked="checked"
                                    value="invoice_balance" /><?php echo xlt('Invoice Balance'); ?>
                                <!-- <input type="radio" name="radio_type_of_payment" id="radio_type_of_payment4" value="pre_payment"
                                    onClick="make_hide_row();"/><?php echo xlt('Pre Pay'); ?> -->
                            </td>
                        </tr>
                        <tr height="15">
                            <td colspan='3'></td>
                        </tr>
                    </table>
                    <table width="20%" border="0" cellspacing="0" cellpadding="0" id="table_display_prepayment" style="margin-bottom: 10px; display: none">
                        <tr>
                            <td class='detail'><?php echo xlt('Pre Payment'); ?></td>
                            <td><input class="form-control" type='text' id= 'form_prepayment' name='form_prepayment' style=''/></td>
                        </tr>
                    </table>
                    <table id="table_display" style="background: #eee;" class="table table-sm table-striped table-bordered w-100">
                        <thead>
                        </thead>
                        <tbody>
                        <tr bgcolor="#cccccc" id="tr_head">
                            <td class="dehead" width="60">
                                <?php echo xlt('DOS') ?>
                            </td>
                            <!-- <td class="dehead" width="120">
                                <?php echo xlt('Visit Reason') ?>
                            </td> -->
                            <td class="dehead" align="center" width="70" id="td_head_total_charge">
                                <?php echo xlt('Total Charge') ?>
                            </td>
                            <td class="dehead" align="center" width="70" id="td_head_rep_doc" style='display: none'>
                                <?php echo xlt('Report/ Form') ?>
                            </td>
                            <td class="dehead" align="center" width="200" id="td_head_description" style='display: none'>
                                <?php echo xlt('Description') ?>
                            </td>
                            <td class="dehead" align="center" width="70" id="td_head_insurance_payment">
                                <?php echo xlt('Insurance Payment') ?>
                            </td>
                            <td class="dehead" align="center" width="70" id="td_head_patient_payment">
                                <?php echo xlt('Patient Payment') ?>
                            </td>
                            <td class="dehead" align="center" width="55" id="td_head_patient_co_pay">
                                <?php echo xlt('Co Pay Paid') ?>
                            </td>
                            <!-- <td class="dehead" align="center" width="55" id="td_head_co_pay">
                                <?php echo xlt('Required Co Pay') ?>
                            </td> -->
                            <!-- <td class="dehead" align="center" width="70" id="td_head_insurance_balance">
                                <?php echo xlt('Insurance Balance') ?>
                            </td> -->
                            <td class="dehead" align="center" width="70" id="td_head_patient_balance">
                                <?php echo xlt('Patient Balance') ?>
                            </td>
                            <td class="dehead" align="center" width="70" id="td_head_payment_category">
                                <?php echo xlt('Payment Categories') ?>
                            </td>
                            <td class="dehead" align="center" width="50">
                                <?php echo xlt('Paying') ?>
                            </td>
                        </tr>
                        <?php
                        $encs = array();
                        $payment_code_array=["Cancellation Fee","Late Fee","Deductible","Coinsurance","Copay","Out of Network Fee","Paid Offline"];
                        // Get the unbilled service charges and payments by encounter for this patient.
                        //
                        $query = "SELECT fe.encounter, fe.reason, b.code_type, b.code, b.modifier, b.fee," .
                            "LEFT(fe.date, 10) AS encdate ,fe.last_level_closed " . "FROM  form_encounter AS fe left join billing AS b  on " .
                            "b.pid = ? AND b.activity = 1  AND " . "b.code_type != 'TAX' AND b.fee != 0 " . "AND fe.pid = b.pid AND fe.encounter = b.encounter " .
                            "where fe.pid = ? " . "ORDER BY b.encounter";
                        
                        $bres = sqlStatement($query, array($pid, $pid));
                        //
                        while ($brow = sqlFetchArray($bres)) {
                            $key = (int)$brow['encounter'];
                            $code=$brow['code'];                
                            if (empty($encs[$key])) {
                                $encs[$key] = array('encounter' => $brow['encounter'], 'date' => $brow['encdate'], 'last_level_closed' => $brow['last_level_closed'], 'charges' => 0, 'payments' => 0, 'reason' => $brow['reason']);
                            }
                            if($code!='' && in_array($code,$payment_code_array))
                            {
                                $encs[$key]['code'] .= $code.' ';
                            }
                            
                            if ($brow['code_type'] === 'COPAY') {
                            // $encs[$key]['payments'] -= $brow['fee'];
                            } else {
                                $encs[$key]['charges'] += $brow['fee'];
                                // Add taxes.
                                $sql_array = array();
                                $query = "SELECT taxrates FROM codes WHERE " . "code_type = ? AND " . "code = ? AND ";
                                array_push($sql_array, $code_types[$brow['code_type']]['id'], $brow['code']);
                                if ($brow['modifier']) {
                                    $query .= "modifier = ?";
                                    array_push($sql_array, $brow['modifier']);
                                } else {
                                    $query .= "(modifier IS NULL OR modifier = '')";
                                }

                                $query .= " LIMIT 1";
                                $trow = sqlQuery($query, $sql_array);
                                $encs[$key]['charges'] += calcTaxes($trow, $brow['fee']);
                            }
                        }
                        // Do the same for unbilled product sales.
                        //
                        $query = "SELECT fe.encounter, fe.reason, s.drug_id, s.fee, " .
                            "LEFT(fe.date, 10) AS encdate,fe.last_level_closed " .
                            "FROM form_encounter AS fe left join drug_sales AS s " .
                            "on s.pid = ? AND s.fee != 0 " .
                            "AND fe.pid = s.pid AND fe.encounter = s.encounter " .
                            "where fe.pid = ? " . "ORDER BY s.encounter";

                        $dres = sqlStatement($query, array($pid, $pid));
                        //
                        while ($drow = sqlFetchArray($dres)) {
                            $key = (int)$drow['encounter'];
                            if (empty($encs[$key])) {
                                $encs[$key] = array(
                                    'encounter' => $drow['encounter'], 'date' => $drow['encdate'],
                                    'last_level_closed' => $drow['last_level_closed'],
                                    'charges' => 0, 'payments' => 0
                                );
                            }

                            $encs[$key]['charges'] += $drow['fee'];
                            // Add taxes.
                            $trow = sqlQuery(
                                "SELECT taxrates FROM drug_templates WHERE drug_id = ? " .
                                "ORDER BY selector LIMIT 1",
                                array($drow['drug_id'])
                            );
                            $encs[$key]['charges'] += calcTaxes($trow, $drow['fee']);
                        }

                        ksort($encs, SORT_NUMERIC);
                        
                        foreach ($encs as $key => $value) {
                            $enc = $value['encounter'];
                            $reason = isset($value['reason'])&&$value['reason']!=''?strip_tags($value['reason']):'';
                            $dispdate = $value['date'];
                            $code   = isset($value['code'])?$value['code']:'';
                            $inscopay = BillingUtilities::getCopay($pid, $dispdate);
                            $patcopay = BillingUtilities::getPatientCopay($pid, $enc);
                            // Insurance Payment
                            //
                            $drow = sqlQuery(
                                "SELECT  SUM(pay_amount) AS payments, " .
                                "SUM(adj_amount) AS adjustments FROM ar_activity WHERE " .
                                "deleted IS NULL AND pid = ? and encounter = ? AND " .
                                "payer_type != 0 AND account_code != 'PCP'",
                                array($pid, $enc)
                            );
                            $dpayment = $drow['payments'];
                            $dadjustment = $drow['adjustments'];
                            // Patient Payment
                            //
                            $drow = sqlQuery(
                                "SELECT  SUM(pay_amount) AS payments, SUM(adj_amount) AS adjustments " .
                                "FROM ar_activity WHERE deleted IS NULL AND pid = ? and encounter = ? and " .
                                "payer_type = 0 and account_code != 'PCP'",
                                array($pid, $enc)
                            );
                            $dpayment_pat = $drow['payments'];

                            // NumberOfInsurance
                            //
                            $ResultNumberOfInsurance = sqlStatement(
                                "SELECT COUNT( DISTINCT TYPE ) NumberOfInsurance FROM insurance_data where pid = ? and provider>0 ",
                                array($pid)
                            );
                            $RowNumberOfInsurance = sqlFetchArray($ResultNumberOfInsurance);
                            $NumberOfInsurance = $RowNumberOfInsurance['NumberOfInsurance'] * 1;
                            $NumberOfInsurance=0;
                            $duept = 0;
                            if ((($NumberOfInsurance == 0 || $value['last_level_closed'] == 4 || $NumberOfInsurance == $value['last_level_closed']))) { // Patient balance
                                $brow = sqlQuery("SELECT SUM(fee) AS amount FROM billing WHERE " . "pid = ? and encounter = ? AND activity = 1", array($pid, $enc
                                ));
                                $srow = sqlQuery("SELECT SUM(fee) AS amount FROM drug_sales WHERE " . "pid = ? and encounter = ? ", array($pid, $enc
                                ));
                                $drow = sqlQuery(
                                    "SELECT SUM(pay_amount) AS payments, SUM(adj_amount) AS adjustments " .
                                    "FROM ar_activity WHERE deleted IS NULL AND pid = ? and encounter = ? ",
                                    array($pid, $enc)
                                );
                                $duept = $brow['amount'] + $srow['amount'] - $drow['payments'] - $drow['adjustments'];
                            }

                            echoLine("form_upay[$enc]", $dispdate, $value['charges'], $dpayment_pat, ($dpayment + $dadjustment), $duept, ($enc . ': ' . $reason), $inscopay, $patcopay,$code);
                        }

                        // Continue with display of the data entry form.
                        ?>
                        <tr>
                            <td class="dehead" align="center"><?php echo xlt('Total'); ?></td>
                            <!-- <td class="dehead" id='td_total_1' align="center"></td> -->
                            <td class="dehead" id='td_total_2' align="center"><?php echo text(bucks($sum_charges)) ?></td>
                            <td class="dehead" id='td_total_3' align="center"><?php echo text(bucks($sum_inspaid)) ?></td>
                            <td class="dehead" id='td_total_4' align="center"><?php echo text(bucks($sum_ptpaid)) ?></td>
                            <td class="dehead" id='td_total_5' align="center"><?php echo text(bucks($sum_patcopay)) ?></td>
                            <!-- <td class="dehead" id='td_total_6' align="center"><?php echo text(bucks($sum_copay)) ?></td> -->
                            <!-- <td class="dehead" id='td_total_7' align="center"><?php echo text(bucks($sum_balance)) ?></td> -->
                            <td class="dehead" id='td_total_8' align="center"><?php echo text(bucks($sum_duept)) ?></td>                
                            <td class="dehead" id='td_total_9' align="center"></td> 
                            <td class="dehead" align="center">
                                <input class="form-control" name='form_paytotal' id='form_paytotal' value='' style='color: #3b9204;' readonly />
                            </td>
                        </tr>
                    </table>
                    <?php
                    if (isset($ccdata["cardHolderName"])) {
                        echo '<div class="col-5"><div class="card panel-default height">';
                        if (!isset($_SESSION['authUserID'])) {
                            echo '<div class="card-heading">' . xlt("Payment Information") .
                                '<span style="color: #cc0000"><em> ' . xlt("Pending Auth since") . ': </em>' . text($edata["date"]) . '</span></div>';
                        } else {
                            echo '<div class="card-heading">' . xlt("Audit Payment") .
                                '<span style="color: #cc0000"><em> ' . xlt("Pending since") . ': </em>' . text($edata["date"]) . '</span>' ;
                                //' <button type="button" class="btn btn-warning btn-sm" onclick="getAuth()">' . xlt("Authorize") . '</button></div>';
                        }
                    } else {
                        echo '<div style="display:none" class="col-6"><div class="card panel-default height">' .
                            '<div class="card-heading">' . xlt("Payment Information") . ' </div>';
                    }
                    ?>
                    <div class="card-body">
                        <span class="font-weight-bold"><?php echo xlt('Card Name'); ?>: </span><span id="cn"><?php echo text($ccdata["cc_type"]) ?></span><br />
                        <span class="font-weight-bold"><?php echo xlt('Name on Card'); ?>: </span><span id="nc"><?php echo text($ccdata["cardHolderName"]) ?></span>
                        <span class="font-weight-bold"><?php echo xlt('Card Holder Zip'); ?>: </span><span id="czip"><?php echo text($ccdata["zip"]) ?></span><br />
                        <span class="font-weight-bold"><?php echo xlt('Card Number'); ?>: </span><span id="ccn">
                    <?php
                    if (isset($_SESSION['authUserID']) || isset($ccdata["transId"])) {
                        echo text($ccdata["cardNumber"]) . "</span><br />";
                    } else {
                        echo "**********  " . text(substr($ccdata["cardNumber"], -4)) . "</span><br />";
                    }
                    ?>
                    <?php
                    if (!isset($ccdata["transId"])) { ?>
                            <span class="font-weight-bold"><?php echo xlt('Exp Date'); ?>:  </span><span id="ed"><?php echo text($ccdata["month"]) . "/" . text($ccdata["year"]) ?></span>
                            <span class="font-weight-bold"><?php echo xlt('CVV'); ?>:  </span><span id="cvvpin"><?php echo text($ccdata["cardCode"]) ?></span><br />
                    <?php } else { ?>
                            <span class="font-weight-bold"><?php echo xlt('Transaction Id'); ?>:  </span><span id="ed"><?php echo text($ccdata["transId"]) . "/" . text($ccdata["year"]) ?></span>
                            <span class="font-weight-bold"><?php echo xlt('Authorization'); ?>:  </span><span id="cvvpin"><?php echo text($ccdata["authCode"]) ?></span><br />
                    <?php } ?>
                    <span class="font-weight-bold"><?php echo xlt('Charge Total'); ?>:  </span><span id="ct"><?php echo text($invdata["form_paytotal"]) ?></span><br />
                    </div>
                    </div>
                    </div>
                    <div>
                    <?php
                    if (!isset($_SESSION['authUserID'])) {
                        if (!isset($ccdata["cardHolderName"])) {
                            if ($GLOBALS['payment_gateway'] == 'Sphere') {
                                echo SpherePayment::renderSphereHtml('patient');
                            } else {
                                
                                echo '<button type="button" class="btn btn-primary invoicebtn" id="autopayinvoice">' . xlt("Pay Invoice") . '</button>';
                                echo '<button type="button" class="btn btn-primary invoicebtn" id="card_payment_btn">' . xlt("Pay Invoice") . '</button>';
                            
                            }
                        } else {
                            echo '<h4><span class="bg-danger">' . xlt("Locked Payment Pending") . '</span></h4>';
                        }
                    } else {
                        echo "<button type='submit' class='btn btn-success' form='invoiceForm'>" . xlt('Post Payment') . "</button>";
                    }
                    ?>
                    </div>
                    <input type="hidden" name="hidden_patient_code" id="hidden_patient_code" value="<?php echo attr($pid); ?>"/>
                    <input type='hidden' name='mode' id='mode' value=''/>
            </form>
        </div>    
           
        <!-- credit payment modal -->
        <div id="openPayModal" class="modal fade" role="dialog">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4><?php echo xlt('Submit Payment for Authorization'); ?></h4>
                        <!--<button type="button" class="close" data-dismiss="modal">&times;</button>-->
                    </div>
                    <div class="modal-body">
                        <?php if ($GLOBALS['payment_gateway'] != 'Stripe' && $GLOBALS['payment_gateway'] != 'Sphere') { ?>
                        <form id='paymentForm' method='post' action='<?php echo $GLOBALS["webroot"] ?>/portal/lib/paylib.php'>
                            <fieldset>
                                <div class="form-group">
                                    <label label-default="label-default"
                                        class="control-label"><?php echo xlt('Name on Card'); ?></label>
                                    <div class="controls">
                                        <input name="cardHolderName" id="cardHolderName" type="text" class="form-control" pattern="\w+ \w+.*" title="<?php echo xla('Fill your first and last name'); ?>" value="<?php echo attr($patdata['fname']) . ' ' . attr($patdata['lname']) ?>" />
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="control-label"><?php echo xlt('Card Number'); ?></label>
                                    <div class="controls">
                                        <div class="row">
                                            <div class="col-sm-12">
                                                <input name="cardNumber" id="cardNumber" type="text" class="form-control inline col-sm-4" autocomplete="off" maxlength="19" pattern="\d" onchange="validateCC()" title="<?php echo xla('Card Number'); ?>" value="" />&nbsp;&nbsp;
                                                <h4 name="cardtype" id="cardtype" style="display: inline-block; color:#cc0000;"><?php echo xlt('Validating') ?></h4>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label label-default="label-default"><?php echo xlt('Card Expiry Date and Card Holders Zip'); ?></label>
                                    <div class="controls">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <select name="month" id="expMonth" class="form-control">
                                                    <option value=""><?php echo xlt('Select Month'); ?></option>
                                                    <option value="01"><?php echo xlt('January'); ?></option>
                                                    <option value="02"><?php echo xlt('February'); ?></option>
                                                    <option value="03"><?php echo xlt('March'); ?></option>
                                                    <option value="04"><?php echo xlt('April'); ?></option>
                                                    <option value="05"><?php echo xlt('May'); ?></option>
                                                    <option value="06"><?php echo xlt('June'); ?></option>
                                                    <option value="07"><?php echo xlt('July'); ?></option>
                                                    <option value="08"><?php echo xlt('August'); ?></option>
                                                    <option value="09"><?php echo xlt('September'); ?></option>
                                                    <option value="10"><?php echo xlt('October'); ?></option>
                                                    <option value="11"><?php echo xlt('November'); ?></option>
                                                    <option value="12"><?php echo xlt('December'); ?></option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <select name="year" id="expYear" class="form-control">
                                                    <option value=""><?php echo xlt('Select Year'); ?></option>
                                                    <option value="2019">2019</option>
                                                    <option value="2020">2020</option>
                                                    <option value="2021">2021</option>
                                                    <option value="2022">2022</option>
                                                    <option value="2023">2023</option>
                                                    <option value="2024">2024</option>
                                                    <option value="2025">2025</option>
                                                    <option value="2026">2026</option>
                                                    <option value="2027">2027</option>
                                                    <option value="2028">2028</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <input name="zip" id="cczip" type="text" class="form-control" pattern="\d" title="<?php echo xla('Enter Your Zip'); ?>" placeholder="<?php echo xla('Card Holder Zip'); ?>" value="<?php echo attr($patdata['postal_code']) ?>"/>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label label-default="label-default" class="control-label"><?php echo xlt('Card CVV'); ?></label>
                                    <div class="controls">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <input name="cardCode" id="cardCode" type="text" class="form-control" autocomplete="off" maxlength="4" onfocus="validateCC()" title="<?php echo xla('Three or four digits at back of your card'); ?>" value="" />
                                            </div>
                                            <div class="col-md-3">
                                                <img src='./images/img_cvc.png' style='height: 40px; width: auto' />
                                            </div>
                                            <div class="col-md-6">
                                                <h4 style="display: inline-block;"><?php echo xlt('Payment Amount'); ?>:&nbsp;
                                                    <span class="font-weight-bold"><span id="payTotal"></span></span></h4>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <input type='hidden' name='pid' id='pid' value='<?php echo attr($pid) ?>'/>
                                <input type='hidden' name='mode' id='mode' value=''/>
                                <input type='hidden' name='cc_type' id='cc_type' value=''/>
                                <input type='hidden' name='payment' id='paymentAmount' value=''/>
                                <input type='hidden' name='invValues' id='invValues' value=''/>
                                <input type="hidden" name="dataValue" id="dataValue" />
                                <input type="hidden" name="dataDescriptor" id="dataDescriptor" />
                            </fieldset>
                        </form>
                        <?php } else { ?>
                            <form method="post" name="payment-form" id="payment-form">
                                <fieldset>
                                    <div class="form-group">
                                        <label label-default="label-default"><?php echo xlt('Name on Card'); ?></label>
                                        <div class="controls">
                                            <input name="cardHolderName" id="cardHolderName" type="text" class="form-control" pattern="\w+ \w+.*" title="<?php echo xla('Fill your first and last name'); ?>" value="<?php echo attr($patdata['fname']) . ' ' . attr($patdata['lname']) ?>" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="card-element"><?php echo xlt('Credit or Debit Card') ?></label>
                                        <div class="form-group" id="card-element"></div>
                                        <div id="card-errors" role="alert"></div>
                                    </div>
                                    <div class="col-md-6">
                                        <h4 style="display: inline-block;"><?php echo xlt('Payment Amount'); ?>:&nbsp;
                                            <strong><span id="payTotal"></span></strong></h4>
                                    </div>
                                    <input type='hidden' name='mode' id='mode' value=''/>
                                    <input type='hidden' name='cc_type' id='cc_type' value=''/>
                                    <input type='hidden' name='payment' id='paymentAmount' value=''/>
                                    <input type='hidden' name='invValues' id='invValues' value=''/>
                                </fieldset>
                            </form>
                        <?php } ?>
                    </div>
                    <!-- Body  -->
                    <div class="modal-footer">
                        <div class="button-group">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo xlt('Cancel'); ?></button>
                            <?php
                            if ($GLOBALS['payment_gateway'] == 'InHouse') { ?>
                                <button id="paySubmit" class="btn btn-primary"><?php echo xlt('Send Payment'); ?></button>
                            <?php } elseif ($GLOBALS['payment_gateway'] == 'AuthorizeNet') { ?>
                                <button id="payAurhorizeNet" class="btn btn-primary"
                                        onclick="sendPaymentDataToAnet(event)"><?php echo xlt('Pay Now'); ?></button>
                            <?php }
                            if ($GLOBALS['payment_gateway'] == 'Stripe') { ?>
                                <button id="stripeSubmit" class="btn btn-primary"><?php echo xlt('Pay Now'); ?></button>
                                                    <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
            if (typeof jsondata !== 'undefined') {
                        formRepopulate(jsondata);
            }

            calctotal();   
            var ccerr = <?php echo xlj('Invalid Credit Card Number'); ?>
            // In House CC Validation
            function validateCC() {
                var result = $('#cardNumber').validateCreditCard();
                var r = (result.card_type == null ? '' : result.card_type.name.toUpperCase())
                var v = (result.valid == true ? ' Valid Card Number' : ' Invalid Card Number')
                if (result.valid === true) {
                    document.getElementById("cardtype").style.color = "#00aa00";
                } else {
                    document.getElementById("cardtype").style.color = "#aa0000";
                }
                $('#cardtype').text(r + v);
                $('#cc_type').val(r);
                if (!result.valid) {
                    alert(ccerr);
                    return false;
                }
                else {
                    return true;
                }
            }
        </script>

        <?php if ($GLOBALS['payment_gateway'] == 'AuthorizeNet' && isset($_SESSION['patient_portal_onsite_two'])) {
            // Include Authorize.Net dependency to tokenize card.
            // Will return a token to use for payment request keeping
            // credit info off the server.
            ?>
            <script>
                function sendPaymentDataToAnet(e) {
                    e.preventDefault();
                    const authData = {};
                    authData.clientKey = publicKey;
                    authData.apiLoginID = apiKey;

                    const cardData = {};
                    cardData.cardNumber = document.getElementById("cardNumber").value;
                    cardData.month = document.getElementById("expMonth").value;
                    cardData.year = document.getElementById("expYear").value;
                    cardData.cardCode = document.getElementById("cardCode").value;
                    cardData.fullName = document.getElementById("cardHolderName").value;
                    cardData.zip = document.getElementById("cczip").value;

                    const secureData = {};
                    secureData.authData = authData;
                    secureData.cardData = cardData;

                    Accept.dispatchData(secureData, acceptResponseHandler);

                    function acceptResponseHandler(response) {
                        if (response.messages.resultCode === "Error") {
                            let i = 0;
                            let errorMsg = '';
                            while (i < response.messages.message.length) {
                                errorMsg = errorMsg + response.messages.message[i].code + ": " +response.messages.message[i].text;
                                console.log(errorMsg);
                                i = i + 1;
                            }
                            alert(errorMsg);
                        } else {
                            paymentFormUpdate(response.opaqueData);
                        }
                    }
                }

                function paymentFormUpdate(opaqueData) {
                    // this is card tokenized
                    document.getElementById("dataDescriptor").value = opaqueData.dataDescriptor;
                    document.getElementById("dataValue").value = opaqueData.dataValue;
                    let oForm = document.forms['paymentForm'];
                    oForm.elements['mode'].value = "AuthorizeNet";
                    let inv_values = JSON.stringify(getFormObj('invoiceForm'));
                    document.getElementById("invValues").value = inv_values;

                    // empty out the fields before submitting to server.
                    document.getElementById("cardNumber").value = "";
                    document.getElementById("expMonth").value = "";
                    document.getElementById("expYear").value = "";
                    document.getElementById("cardCode").value = "";

                    // Submit payment to server
                    fetch('./lib/paylib.php', {
                        method: 'POST',
                        body: new FormData(oForm)
                    }).then(function(response) {
                        if (!response.ok) {
                            throw Error(response.statusText);
                        }
                        return response.text();
                    }).then(function(data) {
                        if(data !== 'ok') {
                            alert(data);
                            return;
                        }
                        alert(chargeMsg);
                        window.location.reload(false);
                    }).catch(function(error) {
                        alert(error)
                    });
                }
            </script>
        <?php }  // end authorize.net ?>

        <?php if ($GLOBALS['payment_gateway'] == 'Stripe' && isset($_SESSION['patient_portal_onsite_two'])) { // Begin Include Stripe ?>
           <script>
$(function(){
    $(".invoicebtn").hide();
    if($("#enable_auto_payment").is(":checked")) {
        $("#autopayinvoice").show();
    }
    else{
        $("#card_payment_btn").show();
    }
});

const stripe = Stripe(publicKey);
const elements = stripe.elements();

// Custom styling can be passed to options when creating an Element.
const style = {
    base: {
        color: '#32325d',
        lineHeight: '1.2rem',
        fontSmoothing: 'antialiased',
        fontSize: '16px',
        '::placeholder': {
            color: '#8e8e8e'
        }
    },
    invalid: {
        color: '#fa755a',
        iconColor: '#fa755a'
    }
};

// Create an instance of the card Element.
const card = elements.create('card', {style: style});
// Add an instance of the card Element into the card-element <div>.
card.mount('#card-element');

// Handle real-time validation errors from the card Element.
card.addEventListener('change', function (event) {
    let displayError = document.getElementById('card-errors');
    if (event.error) {
        displayError.textContent = event.error.message;
    } else {
        displayError.textContent = '';
    }
});

// Handle form submission.
let form = document.getElementById('stripeSubmit');
form.addEventListener('click', function (event) {
    $("#stripeSubmit").prop('disabled', true);
    event.preventDefault();
    save_token();
});

// Submit the form with the token ID.
function stripeTokenHandler(token) {
    let oForm = document.forms['payment-form'];
    oForm.elements['mode'].value = "Stripe";

    let inv_values = JSON.stringify(getFormObj('invoiceForm'));
    document.getElementById("invValues").value = inv_values;

    let hiddenInput = document.createElement('input');
    hiddenInput.setAttribute('type', 'hidden');
    hiddenInput.setAttribute('name', 'stripeToken');
    hiddenInput.setAttribute('value', token.id);
    oForm.appendChild(hiddenInput);
    $(".loader-overlay").show();
    
    // Submit payment to server
    fetch('./lib/paylib.php', {
        method: 'POST',
        body: new FormData(oForm)
    }).then(function(response) {
        if (!response.ok) {
            $(".loader-overlay").hide();
            throw Error(response.statusText);
        }
        return response.text();
    }).then(function(data) {
        $(".loader-overlay").hide();
        if(data !== 'ok') {
            showAlert(data, 'error');
            return;
        }
        // Show success alert and wait for user acknowledgment
        showAlert(chargeMsg, 'success', function() {
            $("#processing-text").text('Please wait for the receipt');
            $("#invoiceForm").submit();
        });
    }).catch(function(error) {
        $(".loader-overlay").hide();
        showAlert('Payment failed: ' + error, 'error');
    });
}

function save_token() {
    stripe.createToken(card).then(function (result) {
        if (result.error) {
            $("#stripeSubmit").removeAttr('disabled');
            // Inform the user if there was an error.
            let errorElement = document.getElementById('card-errors');
            errorElement.textContent = result.error.message;
        } else {
            // Send the token to server.
            var token1 = result.token;
            var token_id = token1.id;
            var pid = '<?php echo $pid; ?>';
            
            $.ajax({
                "async": true,
                "crossDomain": true,
                "url": "../interface/customized/stripe_payment.php?token_save=true",
                "method": "POST",
                data: {
                    'token': token_id,
                    'pid': pid
                },
                success: function(response) {
                    $("#stripeSubmit").removeAttr('disabled');
                    make_stripe_payment();
                },
                error: function (xhr, status, error) {
                    $(".loader-overlay").hide();
                    $("#stripeSubmit").removeAttr('disabled');
                    showAlert('Token save failed: ' + error, 'error');
                }
            });
        }
    });
}

function make_stripe_payment() {
    let total = $("#form_paytotal").val();
    if(Number(total) < 1) {
        showAlert('Patient has no fees to pay', 'error');
        return false;
    }
    
    $("#payTotal").text(total);
    $("#paymentAmount").val(total);
    var amount = total * 100;
    var pid = '<?php echo $pid; ?>';
    
    $.ajax({
        "async": true,
        "crossDomain": true,
        "url": "../interface/customized/stripe_payment.php?make_payment=true",
        "method": "POST",
        data: {
            'amount': amount,
            'pid': pid
        },
        beforeSend: function () {
            $(".loader-overlay").show();
        },
        success: function(response) {
            console.log(response);
            $(".loader-overlay").hide();
            try {
                var data = JSON.parse(response);
                console.log(data);
                var status = data.status;
                
                if(status == 'success') {
                    var table_args_success = data.table_args_success;
                    $("#payment_success").val('1');
                    $("#table_args_success").val(table_args_success);
                    
                    // Show success alert and proceed after user acknowledgment
                    showAlert(chargeMsg || 'Payment successful!', 'success', function() {
                        $("#processing-text").text('Please wait for the receipt');
                        $("#invoiceForm").submit();
                    });
                } else {
                    showAlert(data.message || 'Payment failed', 'error');
                }
            } catch(e) {
                showAlert('Invalid response from server', 'error');
            }
        },
        error: function (xhr, status, error) {
            $(".loader-overlay").hide();
            showAlert('Payment request failed: ' + error, 'error');
        }
    });
}

$(document).on('click', '#autopayinvoice', function() {
    make_stripe_payment();
});

$(document).on('click', '#enable_auto_payment', function() {
    var value = 0;
    if($(this).is(":checked")) {
        value = 1;
        $("#autopayinvoice").show();
        $("#card_payment_btn").hide();
    } else {
        $("#autopayinvoice").hide();
        $("#card_payment_btn").show();
    }
    var pid = '<?php echo $pid; ?>';
    $.ajax({
        "async": true,
        "crossDomain": true,
        "url": "../interface/customized/stripe_payment.php?autopayment_enable=true",
        "method": "POST",
        data: {
            'pid': pid,
            'value': value
        },
        success: function(response) {
            // Handle response if needed
        },
        error: function(xhr, status, error) {
            showAlert('Auto payment setting failed: ' + error, 'error');
        }
    });
});

// Enhanced Alert System
(function() {
    // 1) Create & append the alert container HTML
    const alertContainer = document.createElement('div');
    alertContainer.id = 'custom-alert';
    alertContainer.className = 'custom-alert hidden';
    alertContainer.innerHTML = `
        <div id="custom-alert-message" class="custom-alert-text"></div>
        <div class="custom-alert-buttons">
            <button id="custom-alert-ok" class="custom-alert-button">OK</button>
        </div>
    `;
    document.body.appendChild(alertContainer);

    // 2) Inject the CSS styles
    const alertStyles = document.createElement('style');
    alertStyles.innerHTML = `
        .custom-alert {
            position: fixed;
            top: 40px;
            right: 20px;
            z-index: 10000;
            background-color: #2b9b2b;
            color: #fff;
            padding: 25px 30px;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.3);
            font-size: 16px;
            font-weight: 500;
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 300px;
            max-width: 400px;
            animation: alertSlideIn 0.3s ease-out;
        }
        .custom-alert.error { 
            background-color: #e74c3c; 
        }
        .custom-alert.hidden { 
            display: none; 
        }
        .custom-alert-text {
            line-height: 1.5;
            margin-bottom: 10px;
        }
        .custom-alert-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .custom-alert-button {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            background-color: #ffffff;
            color: #2b9b2b;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.2s ease;
            min-width: 70px;
        }
        .custom-alert-button:hover {
            background-color: #f0f0f0;
            transform: translateY(-1px);
        }
        .custom-alert.error .custom-alert-button { 
            color: #e74c3c; 
        }
        .custom-alert-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            z-index: 9999;
            display: none;
        }
        @keyframes alertSlideIn {
            from { 
                opacity: 0; 
                transform: translate(-50%, -50%) scale(0.8); 
            }
            to { 
                opacity: 1; 
                transform: translate(-50%, -50%) scale(1); 
            }
        }
    `;
    document.head.appendChild(alertStyles);

    // Create overlay
    const overlay = document.createElement('div');
    overlay.className = 'custom-alert-overlay';
    overlay.id = 'custom-alert-overlay';
    document.body.appendChild(overlay);

    // 3) Grab references
    const alertBox = document.getElementById('custom-alert');
    const alertMsg = document.getElementById('custom-alert-message');
    const alertOK = document.getElementById('custom-alert-ok');
    const alertOverlay = document.getElementById('custom-alert-overlay');

    let currentCallback = null;

    // 4) Wire up OK button to hide alert
    function hideAlert() {
        alertBox.classList.add('hidden');
        alertOverlay.style.display = 'none';
        if (currentCallback && typeof currentCallback === 'function') {
            currentCallback();
            currentCallback = null;
        }
    }

    alertOK.addEventListener('click', hideAlert);
    alertOverlay.addEventListener('click', hideAlert);

    // 5) Export showAlert globally
    window.showAlert = function(message, type = 'success', callback = null) {
        // Remove existing classes
        alertBox.classList.remove('hidden', 'error');
        
        // Add error class if needed
        if (type === 'error') {
            alertBox.classList.add('error');
        }
        
        // Set message
        alertMsg.textContent = message;
        
        // Store callback
        currentCallback = callback;
        
        // Show overlay and alert
        alertOverlay.style.display = 'block';
        alertBox.classList.remove('hidden');
        
        // Focus on OK button for keyboard accessibility
        setTimeout(() => {
            alertOK.focus();
        }, 100);
    };

    // Allow closing with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && !alertBox.classList.contains('hidden')) {
            hideAlert();
        }
    });
})();
</script>
        <?php } ?>

        <?php
        if ($GLOBALS['payment_gateway'] == 'Sphere' && isset($_SESSION['patient_portal_onsite_two'])) {
            echo (new SpherePayment('patient', $pid))->renderSphereJs();
        }
        ?>

    </body>
