<?php
/**
 * corona_form new.php
 */

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/api.inc.php");
require_once("$srcdir/patient.inc.php");
require_once("$srcdir/options.inc.php");

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Core\Header;

formHeader(xlt("Corona Form"));

$formid = isset($_GET['id']) ? intval($_GET['id']) : 0;
$obj = $formid ? formFetch("corona_form", $formid) : [];

$patient_name = "";
$dob = "";

if (is_numeric($pid)) {
    $result = getPatientData($pid, "fname,lname,DOB");
    if ($result) {
        $patient_name = $result['fname'] . " " . $result['lname'];
        $dob = $result['DOB'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php Header::setupHeader(); ?>
    <!-- Bootstrap CSS CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <!-- Optional Bootstrap Bundle JS with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .form-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            max-width: 800px;
            margin: 20px auto;
            overflow: hidden;
        }
        
        .form-header {
            background: linear-gradient(135deg, #2c5aa0 0%, #1e3a8a 100%);
            color: white;
            padding: 20px 30px;
            text-align: center;
            margin: 0;
        }
        
        .form-header h2 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        
        .form-body {
            padding: 30px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            color: #374151;
            font-size: 14px;
        }
        
        .form-control {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 14px;
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
            background-color: #ffffff;
        }
        
        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            outline: none;
        }
        
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-col {
            flex: 1;
        }
        
        .radio-group {
            display: flex;
            gap: 20px;
            margin-top: 6px;
        }
        
        .radio-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .radio-item input[type="radio"] {
            margin: 0;
        }
        
        .radio-item label {
            margin: 0;
            font-weight: normal;
            cursor: pointer;
        }
        
        .readonly-info {
            background-color: #f3f4f6;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 10px 12px;
            color: #6b7280;
            font-size: 14px;
        }
        
        .btn-group {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }
        
        .btn {
            padding: 10px 24px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 14px;
            border: none;
            cursor: pointer;
            transition: all 0.15s ease-in-out;
        }
        
        .btn-primary {
            background-color: #2563eb;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #1d4ed8;
        }
        
        .btn-secondary {
            background-color: #6b7280;
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: #4b5563;
        }
        
        .patient-info {
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 25px;
        }
        
        .patient-info h4 {
            margin: 0 0 10px 0;
            color: #1e40af;
            font-size: 16px;
        }
        
        .patient-details {
            display: flex;
            gap: 30px;
        }
        
        .patient-detail {
            display: flex;
            flex-direction: column;
        }
        
        .patient-detail .label {
            font-size: 12px;
            color: #6b7280;
            font-weight: 500;
            margin-bottom: 2px;
        }
        
        .patient-detail .value {
            font-size: 14px;
            color: #1f2937;
            font-weight: 600;
        }
    </style>

    <title><?php echo xlt("COVID-19 Vaccine Registration Form"); ?></title>
</head>
<body class="body_top">

<div class="form-container">
    <div class="form-header">
        <h2><?php echo xlt('COVID-19 Vaccine Registration Form'); ?></h2>
    </div>
    
    <div class="form-body">
        <!-- Patient Information Display -->
        <div class="patient-info">
            <h4>Patient Information</h4>
            <div class="patient-details">
                <div class="patient-detail">
                    <span class="label"><?php echo xlt('Client Name'); ?></span>
                    <span class="value"><?php echo text($patient_name); ?></span>
                </div>
                <div class="patient-detail">
                    <span class="label"><?php echo xlt('Date of Birth'); ?></span>
                    <span class="value"><?php echo text($dob); ?></span>
                </div>
            </div>
        </div>

        <form method="post" name="my_form" action="<?php echo $rootdir; ?>/forms/corona_form/save.php?id=<?php echo attr_url($formid); ?>">
            <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>" />
            <input type="hidden" name="client_name" value="<?php echo attr($patient_name); ?>">
            <input type="hidden" name="birthdate" value="<?php echo attr($dob); ?>">

            <!-- Name Section -->
            <div class="form-row">
                <div class="form-col">
                    <label for="firstname"><?php echo xlt('First Name'); ?></label>
                    <input type="text" class="form-control" id="firstname" name="firstname" 
                           value="<?php echo attr($obj['firstname'] ?? ''); ?>" placeholder="First Name">
                </div>
                <div class="form-col">
                    <label for="lastname"><?php echo xlt('Last Name'); ?></label>
                    <input type="text" class="form-control" id="lastname" name="lastname" 
                           value="<?php echo attr($obj['lastname'] ?? ''); ?>" placeholder="Last Name">
                </div>
            </div>

            <!-- National Security Number and Birth Date -->
            <div class="form-row">
                <div class="form-col">
                    <label for="national_sec_numb"><?php echo xlt('National Security Number'); ?></label>
                    <input type="text" class="form-control" id="national_sec_numb" name="national_sec_numb" 
                           value="<?php echo attr($obj['national_sec_numb'] ?? ''); ?>" placeholder="XXX-XX-XXXX">
                </div>
                <div class="form-col">
                    <label for="birthdate_input"><?php echo xlt('Birth Date'); ?></label>
                    <input type="date" class="form-control" id="birthdate_input" name="birthdate" 
                           value="<?php echo attr($obj['birthdate'] ?? ''); ?>">
                </div>
            </div>

            <!-- Gender -->
            <div class="form-group">
                <label><?php echo xlt('Gender'); ?></label>
                <?php $gender = $obj['gender'] ?? ''; ?>
                <div class="radio-group">
                    <div class="radio-item">
                        <input type="radio" name="gender" id="genderFemale" value="Female" 
                               <?php echo ($gender === 'Female') ? 'checked' : ''; ?>>
                        <label for="genderFemale"><?php echo xlt('Female'); ?></label>
                    </div>
                    <div class="radio-item">
                        <input type="radio" name="gender" id="genderMale" value="Male" 
                               <?php echo ($gender === 'Male') ? 'checked' : ''; ?>>
                        <label for="genderMale"><?php echo xlt('Male'); ?></label>
                    </div>
                </div>
            </div>

            <!-- Email and Phone -->
            <div class="form-row">
                <div class="form-col">
                    <label for="email"><?php echo xlt('Email'); ?></label>
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?php echo attr($obj['email'] ?? ''); ?>" placeholder="example@example.com">
                </div>
                <div class="form-col">
                    <label for="phone_numnber"><?php echo xlt('Phone Number'); ?></label>
                    <input type="text" class="form-control" id="phone_numnber" name="phone_numnber" 
                           value="<?php echo attr($obj['phone_numnber'] ?? ''); ?>" placeholder="(000) 000-0000">
                </div>
            </div>

            <!-- Address -->
            <div class="form-group">
                <label for="street_add"><?php echo xlt('Address'); ?></label>
                <input type="text" class="form-control" id="street_add" name="street_add" 
                       value="<?php echo attr($obj['street_add'] ?? ''); ?>" placeholder="Street Address">
            </div>

            <div class="form-group">
                <input type="text" class="form-control" id="street_add_line2" name="street_add_line2" 
                       value="<?php echo attr($obj['street_add_line2'] ?? ''); ?>" placeholder="Street Address Line 2">
            </div>

            <!-- City and State/Province -->
            <div class="form-row">
                <div class="form-col">
                    <label for="city"><?php echo xlt('City'); ?></label>
                    <input type="text" class="form-control" id="city" name="city" 
                           value="<?php echo attr($obj['city'] ?? ''); ?>" placeholder="City">
                </div>
                <div class="form-col">
                    <label for="state"><?php echo xlt('State / Province'); ?></label>
                    <input type="text" class="form-control" id="state" name="state" 
                           value="<?php echo attr($obj['state'] ?? ''); ?>" placeholder="State / Province">
                </div>
            </div>

            <!-- Postal Code -->
            <div class="form-group">
                <label for="pincode"><?php echo xlt('Postal / Zip Code'); ?></label>
                <input type="text" class="form-control" id="pincode" name="pincode" 
                       value="<?php echo attr($obj['pincode'] ?? ''); ?>" placeholder="Postal / Zip Code" style="max-width: 300px;">
            </div>

            <!-- Insurance Information -->
            <div class="form-row">
                <div class="form-col">
                    <label for="insurance_company"><?php echo xlt('Insurance Company'); ?></label>
                    <input type="text" class="form-control" id="insurance_company" name="insurance_company" 
                           value="<?php echo attr($obj['insurance_company'] ?? ''); ?>" placeholder="Insurance Company">
                </div>
                <div class="form-col">
                    <label for="insurance_id"><?php echo xlt('Insurance ID'); ?></label>
                    <input type="text" class="form-control" id="insurance_id" name="insurance_id" 
                           value="<?php echo attr($obj['insurance_id'] ?? ''); ?>" placeholder="Insurance ID">
                </div>
            </div>

            <!-- Form Actions -->
            <div class="btn-group">
                <button type="button" class="btn btn-secondary" onclick="parent.closeTab(window.name, false)">
                    <?php echo xla('Cancel'); ?>
                </button>
                <button type="submit" class="btn btn-primary">
                    <?php echo xla('Next'); ?>
                </button>
            </div>

        </form>
    </div>
</div>

<?php formFooter(); ?>
</body>
</html>