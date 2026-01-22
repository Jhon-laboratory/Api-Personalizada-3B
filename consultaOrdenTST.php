<?php
header("Content-Type: application/json; charset=utf-8");

// -------- CONFIGURACIÓN DE CLIENTES --------
$CLIENTES = [
    "CLIENTE_3B" => []
];

// -------- CONTROL POR IP (rate limiting) --------
$ip = $_SERVER['REMOTE_ADDR'];
$archivo = sys_get_temp_dir() . "/consultaOrdenTST_{$ip}.txt";
$ahora = time();
$espera = 15; // segundos entre consultas

if (file_exists($archivo)) {
    $ultimo = (int)file_get_contents($archivo);
    if ($ahora - $ultimo < $espera) {
        $restante = $espera - ($ahora - $ultimo);
        echo json_encode(["error" => "Debes esperar $restante segundos antes de consultar de nuevo"]);
        exit;
    }
}
file_put_contents($archivo, $ahora);

// -------- OBTENER API KEY --------
$apikey = trim($_GET['apikey'] ?? '');
if (!$apikey) {
    echo json_encode(["error" => "Falta API KEY"]);
    exit;
}

if (!isset($CLIENTES[$apikey])) {
    echo json_encode(["error" => "API KEY inválida"]);
    exit;
}

// -------- OBTENER PO --------
$po = trim(urldecode($_GET['orden'] ?? ''));
if (!$po) {
    echo json_encode(["error" => "Falta parámetro 'orden'"]);
    exit;
}

// -------- FUNCIONES --------

// Obtener token TST usando password grant
function obtenerTokenTST() {
    $url = "https://mingle-sso.inforcloudsuite.com:443/RANSA_TST/as/token.oauth2";
    $data = [
        "grant_type" => "password",
        "username" => "RANSA_TST#zKM6WLk33qzWesfHcA0Xc4u_etqWF7OnX6inwPviMfuEni9I6CHYSz1jF_PFHzPuNb-4BZp7j6W1jl2ujN4d5g",
        "password" => "aZ6nyQMcIMGrJicZ6p4_yPUaINQxwkv6Q6D2k_6PAZ5wkF4TyON5_SUDGMoAjwmd26gJ2x5II3mT0BaAufeGPg",
        "client_id" => "RANSA_TST~Ll7USdXKSR4x8W8tzfvRrv1yVwMz-yK9vFS88j-pE7Y",
        "client_secret" => "LLsqqum2MqCXndi4bT98BKDEdYx9Iz1AOORu19DV7zT2UjB_Hz0fRQVvBhXMKHyGCa0kCudzAoCPcsqCUvcbBg"
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $resp = curl_exec($ch);
    if ($resp === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ["error" => "cURL falló al obtener token", "mensaje_curl" => $error];
    }

    curl_close($ch);

    $json = json_decode($resp, true);
    if (!isset($json['access_token'])) {
        return ["error" => "No se obtuvo token", "respuesta" => $json];
    }

    return ["token" => $json['access_token']];
}

// Consultar PO en TST
function consultarInforPOTST($po) {
    $tokenResult = obtenerTokenTST();
    if (isset($tokenResult['error'])) return $tokenResult;

    $token = $tokenResult['token'];
    $po_clean = rawurlencode($po);

    $urlInfor = "https://mingle-ionapi.inforcloudsuite.com/RANSA_TST/WM/wmwebservice_rest/" .
        "RANSA_TST_RANSA_TST_SCE_PRD_0_wmwhse6/purchaseorders/" . $po_clean;

    $ch = curl_init($urlInfor);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $token",
        "x-infor-tenantID: RANSA_TST",
        "Accept: application/json"
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $resp = curl_exec($ch);
    if ($resp === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ["error" => "cURL falló al consultar Infor", "mensaje_curl" => $error];
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode != 200) {
        return ["error" => "HTTP $httpCode", "respuesta" => $resp];
    }

    $data = json_decode($resp, true);

    // Validar cliente: storerkey = 3B
    if (!isset($data['storerkey']) || strtoupper($data['storerkey']) !== "3B") {
        return ["error" => "No autorizado: esta PO no pertenece al cliente 3B"];
    }

    // Eliminar campos sensibles
    unset($data["bcountry"], $data["baddress3"], $data["bfax1"], $data["addwho"]);

    return $data;
}

// -------- EJECUTAR CONSULTA --------
$resultado = consultarInforPOTST($po);
echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
