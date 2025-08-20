<?php

/**
 * corona_form save.php
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 */

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/api.inc.php");
require_once("$srcdir/forms.inc.php");

use OpenEMR\Common\Csrf\CsrfUtils;

// CSRF check
if (!CsrfUtils::verifyCsrfToken($_POST["csrf_token_form"])) {
    CsrfUtils::csrfNotVerified();
}

// Encounter check
if (!$encounter) {
    die(xlt("Internal error: we do not seem to be in an encounter!"));
}

$id = (int)($_GET["id"] ?? '');

$sets = "
    date = NOW(),
    pid = ?,
    encounter = ?,
    user = ?,
    groupname = ?,
    authorized = ?,
    activity = 1,
    firstname = ?,
    lastname = ?,
    national_sec_numb = ?,
    birthdate = ?,
    gender = ?,
    email = ?,
    phone_numnber = ?,
    street_add = ?,
    street_add_line2 = ?,
    state = ?,
    city = ?,
    pincode = ?,
    insurance_company = ?,
    insurance_id = ?
";

$params = [
    $_SESSION["pid"],
    $encounter,
    $_SESSION["authUser"],
    $_SESSION["authGroup"],
    $userauthorized,
    $_POST["firstname"],
    $_POST["lastname"],
    $_POST["national_sec_numb"],
    $_POST["birthdate"],
    $_POST["gender"],
    $_POST["email"],
    $_POST["phone_numnber"],
    $_POST["street_add"],
    $_POST["street_add_line2"],
    $_POST["state"],
    $_POST["city"],
    $_POST["pincode"],
    $_POST["insurance_company"],
    $_POST["insurance_id"]
];

if (empty($id)) {
    // Insert new record
    $newid = sqlInsert("INSERT INTO corona_form SET $sets", $params);

    // Register form in OpenEMR
    addForm($encounter, "Corona Form", $newid, "corona_form", $_SESSION["pid"], $userauthorized);
} else {
    // Update existing
    $params[] = $id;
    sqlStatement("UPDATE corona_form SET $sets WHERE id = ?", $params);
}

// Redirect back to encounter
formHeader("Redirecting....");
formJump();
formFooter();
