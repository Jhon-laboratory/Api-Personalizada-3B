<?php
header("Content-Type: application/json; charset=utf-8");

// -------- CONFIGURACIÓN DE CLIENTES --------
$CLIENTES = [
    "CLIENTE_3B" => [
        // Cliente autorizado
    ]
];

// -------- CONTROL POR IP (rate limiting) --------
$ip = $_SERVER['REMOTE_ADDR'];
$archivo = sys_get_temp_dir() . "/consultaOrden_{$ip}.txt";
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

// *** SIN VALIDACIÓN DE FORMATO, ACEPTA CUALQUIER ORDEN ***


// -------- FUNCIONES --------

// Obtener token de Infor
function obtenerToken() {
    $url = "https://mingle-sso.inforcloudsuite.com:443/RANSA_PRD/as/token.oauth2";
    $data = [
        "grant_type" => "password",
        "username" => "RANSA_PRD#MOKINRdXbbD00lZK_lHS_yZbVA0LzN00UB4nSN5kWrsbQ-lohV8eqjuau329XpqRFWc7Njaro_GmYJg1Sv9eyQ",
        "password" => "xWU0qhiUWucTns-GQWPLAG9DGwIFpezHmEr1Opslt3FMZ6MZ39jkSjg_2JjRNVmgUkzLPbPvsyOSgGrJE1sAGg",
        "client_id" => "RANSA_PRD~pjoQpgw_5-hD4-u0xG3tlmUWyhrVnq7uwSuvbgo6dZg",
        "client_secret" => "fQSXR0FtOVgGBSBSj9CAcMrQonRZXOAb0sQQLncClxD2AKVnPMKqx2JnPkmRC6AF1nN-_ANZCokwAe6woFnxYQ"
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


// ----------------------
// CONSULTA PURCHASE ORDER
// ----------------------
function consultarInforPO($po) {
    $tokenResult = obtenerToken();
    if (isset($tokenResult['error'])) return $tokenResult;

    $token = $tokenResult['token'];

    $po_clean = rawurlencode($po);

    // ENDPOINT FINAL
    $urlInfor =
        "https://mingle-ionapi.inforcloudsuite.com/RANSA_PRD/WM/wmwebservice_rest/" .
        "RANSA_PRD_RANSA_PRD_SCE_PRD_0_wmwhse6/purchaseorders/" . $po_clean;

    $ch = curl_init($urlInfor);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $token",
        "x-infor-tenantID: RANSA_PRD",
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

    // VALIDAR CLIENTE ("storerkey" debe ser "3B")
    if (isset($data['storerkey']) && strtoupper($data['storerkey']) !== "3B") {
        return ["error" => "No autorizado: esta PO no pertenece al cliente 3B"];
    }

    // ELIMINAR CAMPOS SENSIBLES
    unset($data["bcountry"], $data["baddress3"], $data["bfax1"], $data["addwho"]);

    return $data;
}


// -------- EJECUTAR CONSULTA --------
$resultado = consultarInforPO($po);
echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
