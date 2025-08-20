<?php
include_once("../../globals.php");
include_once("$srcdir/api.inc");

$formid = $_GET['id'] ?? 0;
$thispid = $_GET['pid'] ?? 0;

// Fetch existing form data if editing
$form_data = sqlQuery("SELECT * FROM corano_form WHERE id = ?", [$formid]);
?>

<form method="post" action="save.php" onsubmit="return top.restoreSession()">
  <input type="hidden" name="id" value="<?= attr($formid) ?>">
  <input type="hidden" name="pid" value="<?= attr($thispid) ?>">

  First Name: <input type="text" name="firstname" value="<?= attr($form_data['firstname'] ?? '') ?>"><br>
  Last Name: <input type="text" name="lastname" value="<?= attr($form_data['lastname'] ?? '') ?>"><br>
  <!-- Add more fields here -->
  
  <input type="submit" value="Save">
</form>
