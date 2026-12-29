<?php
// Sirve portadas almacenadas en la tabla `imagenes` (usado en Vercel serverless)
require_once __DIR__ . "/../config/conexion.php";

$id = strtolower(trim((string)($_GET["id"] ?? "")));
if (!preg_match('/^[a-f0-9]{16,32}$/', $id)) {
    http_response_code(400);
    exit;
}

$img = q("SELECT mime, datos FROM imagenes WHERE id = ? LIMIT 1", [$id])->fetch();
if (!$img) {
    http_response_code(404);
    exit;
}

$permitidos = ["image/jpeg", "image/png", "image/webp"];
$mime = in_array($img["mime"], $permitidos, true) ? $img["mime"] : "application/octet-stream";

header("Content-Type: " . $mime);
header("Content-Length: " . strlen($img["datos"]));
header("Cache-Control: public, max-age=86400, immutable");
echo $img["datos"];
