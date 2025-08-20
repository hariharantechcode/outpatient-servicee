<?php
/**
 * corona_form report.php
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 */

require_once(dirname(__FILE__) . '/../../globals.php');
require_once($GLOBALS["srcdir"] . "/api.inc.php");

function corona_form_report($pid, $encounter, $cols, $id)
{
    $count = 0;
    $data = formFetch("corona_form", $id);
    if ($data) {
        echo "<table class='table'><tr>";
        foreach ($data as $key => $value) {
            if (
                in_array($key, ["id", "pid", "user", "groupname", "authorized", "activity", "date", "encounter"]) ||
                $value === "" ||
                $value === "0000-00-00" ||
                $value === "0000-00-00 00:00:00"
            ) {
                continue;
            }

            if ($value === "on") {
                $value = "Yes";
            }

            $keyLabel = ucwords(str_replace("_", " ", $key));
            echo "<td><strong>" . xlt($keyLabel) . ":</strong> " . text($value) . "</td>";
            $count++;

            if ($count == $cols) {
                echo "</tr><tr>";
                $count = 0;
            }
        }
        echo "</tr></table>";
    } else {
        echo "<p>" . xlt("No data found for this form.") . "</p>";
    }
}
