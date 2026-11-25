<?php
require_once('include/rentworks_api.php');

function gui_alert_rentworks(): string
{
    $status = api_status();

    $alert = [
        'pcode' => $status ? 1 : 0,
        'pmsg' => $status ? "Api RentWorks online!" : "Api RentWorks error!",
        'html' => ''
    ];

    return json_encode($alert);
}

function json_alert_rentworks(): string
{
    $status = api_status();
    $badge = ($status ? "badge badge-danger" : "badge badge-success");
    $message = ($status ? "Api RentWorks online!" : "Api RentWorks offline!");
    $alert = [
        'pcode' => $status ? 1 : 0,
        'pmsg' => $message,
        'html' => '<span class="' . $badge . '">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</span>'
    ];

    return json_encode($alert);
}

function html_alert(): string
{
    $alert = json_decode(gui_alert_rentworks(), true);
    $badge = ($alert['pcode'] === 0) ? "badge badge-danger" : "badge badge-success";
    return '<span class="' . $badge . '">' . htmlspecialchars($alert["pmsg"], ENT_QUOTES, 'UTF-8') . '</span>';
}

function json_alert(): string
{
    return json_encode(gui_alert_rentworks());
}

echo html_alert();
?>