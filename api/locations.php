<?php

header("Content-Type: application/json; charset=UTF-8");
header("X-Content-Type-Options: nosniff");

function respond($status, $success, $message, $data = []) {
    http_response_code($status);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "source" => "PSGC Cloud API",
        "data" => $data
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}

/* ALLOW GET REQUESTS ONLY */
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    respond(405, false, "Method not allowed.");
}

/* API CONFIGURATION */
$baseUrl = "https://psgc.cloud/api/v2";

$type = $_GET["type"] ?? "regions";
$code = $_GET["code"] ?? "";

if (!is_string($type) || !is_string($code)) {
    respond(400, false, "Invalid request parameters.");
}

$code = trim($code);

/* VALIDATE PSGC CODE */
if ($type !== "regions" &&
    !preg_match('/^[0-9]{2,10}$/D', $code)) {
    respond(400, false, "Invalid location code.");
}

/* SELECT API ENDPOINT */
switch ($type) {

    case "regions":
        $endpoint = "/regions";
        break;

    case "provinces":
        $endpoint = "/regions/" . $code . "/provinces";
        break;

    case "municipalities":
        $endpoint = "/provinces/" . $code .
                    "/cities-municipalities";
        break;

    case "region_municipalities":
        $endpoint = "/regions/" . $code .
                    "/cities-municipalities";
        break;

    case "barangays":
        $endpoint = "/cities-municipalities/" .
                    $code . "/barangays";
        break;

    default:
        respond(400, false, "Invalid location type.");
}

/* CHECK CURL EXTENSION */
if (!function_exists("curl_init")) {
    respond(
        503,
        false,
        "PHP cURL extension is not enabled."
    );
}

/* CONNECT TO EXTERNAL PSGC API */
$url = $baseUrl . $endpoint;

$curl = curl_init($url);

curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => [
        "Accept: application/json"
    ],
    CURLOPT_USERAGENT => "PBMS-V2-Location-API/1.0"
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlError = curl_error($curl);

curl_close($curl);

/* HANDLE CONNECTION ERRORS */
if ($response === false || $httpCode !== 200) {

    error_log(
        "PSGC API Error: HTTP " .
        $httpCode . " " . $curlError
    );

    respond(
        502,
        false,
        "Unable to retrieve locations. Please try again or enter your address manually."
    );
}

/* DECODE JSON RESPONSE */
$decoded = json_decode($response, true);

if (json_last_error() !== JSON_ERROR_NONE ||
    !is_array($decoded)) {

    respond(
        502,
        false,
        "Invalid response from location API."
    );
}

/* SUPPORT STRUCTURED API RESPONSES */
$locations = $decoded["data"] ?? $decoded;

if (!is_array($locations) ||
    array_values($locations) !== $locations) {

    respond(
        502,
        false,
        "Unexpected location data."
    );
}

/* FORMAT LOCATION DATA */
$result = [];

foreach ($locations as $location) {

    if (!is_array($location) ||
        !isset($location["code"], $location["name"]) ||
        !is_scalar($location["code"]) ||
        !is_string($location["name"])) {
        continue;
    }

    $locationCode = (string)$location["code"];

    if (!preg_match('/^[0-9]{2,10}$/D', $locationCode)) {
        continue;
    }

  
       //FIX INCORRECT SPECIAL CHARACTER ENCODING
  

    $locationName = strtr($location["name"], [
        "\u{00C3}\u{00B1}" => "\u{00F1}",
        "\u{00C3}\u{0091}" => "\u{00D1}",
        "\u{00C3}\u{2018}" => "\u{00D1}",
        "\u{00C3}\u{00A9}" => "\u{00E9}",
        "\u{00C3}\u{00A1}" => "\u{00E1}",
        "\u{00C3}\u{00AD}" => "\u{00ED}",
        "\u{00C3}\u{00B3}" => "\u{00F3}",
        "\u{00C3}\u{00BA}" => "\u{00FA}",
        "\u{00C3}\u{00BC}" => "\u{00FC}"
    ]);

    $result[] = [
        "code" => $locationCode,
        "name" => trim($locationName)
    ];
}

if (!empty($locations) && empty($result)) {
    respond(502, false, "Invalid location records.");
}

/* SORT LOCATIONS ALPHABETICALLY */
usort($result, function ($a, $b) {
    return strcasecmp($a["name"], $b["name"]);
});

/* RETURN JSON RESPONSE */
respond(
    200,
    true,
    "Locations retrieved successfully.",
    $result
);