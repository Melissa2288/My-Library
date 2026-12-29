<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../config/conexion.php";
iniciar_sesion();

if (!isset($_SESSION["usuario_id"])) {
    http_response_code(401);
    echo json_encode(["ok" => false, "error" => "Debes iniciar sesión."], JSON_UNESCAPED_UNICODE);
    exit;
}

$isbnCrudo = $_GET["isbn"] ?? "";
$isbn = normalizar_isbn($isbnCrudo);
$excluirId = (int)($_GET["excluir_id"] ?? 0);

if (!$isbn) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Ingresa o escanea un código ISBN."], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isbn_valido($isbn)) {
    http_response_code(422);
    echo json_encode([
        "ok" => false,
        "isbn" => $isbn,
        "error" => "El código $isbn no parece un ISBN-10 o ISBN-13 válido (el dígito verificador no coincide). Revisa los números o vuelve a escanear."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. Buscar duplicado en nuestra biblioteca
$sqlLocal = "SELECT l.id, l.titulo, l.autor, l.isbn, l.genero, l.anio, l.portada, l.ubicacion, l.eliminado, u.nombre AS duena
             FROM libros l
             LEFT JOIN usuarios u ON u.id = l.propietario_id
             WHERE l.isbn = ?";
$paramsLocal = [$isbn];
if ($excluirId > 0) {
    $sqlLocal .= " AND l.id <> ?";
    $paramsLocal[] = $excluirId;
}
$local = q($sqlLocal, $paramsLocal)->fetch();
if ($local) {
    $local["portada_ok"] = portada_disponible($local["portada"]);
    $local["isbn_fmt"] = formatear_isbn($local["isbn"]);
    echo json_encode([
        "ok" => true,
        "isbn" => $isbn,
        "isbn_fmt" => formatear_isbn($isbn),
        "encontrado_local" => true,
        "eliminado" => (bool)$local["eliminado"],
        "libro" => $local,
        "mensaje" => $local["eliminado"]
            ? "Este código pertenece a un libro eliminado en el historial: \"{$local['titulo']}\"."
            : "Este libro ya está registrado en la biblioteca: \"{$local['titulo']}\"."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Solo chequeo local (p.ej. al editar un libro)
if (isset($_GET["solo_local"])) {
    echo json_encode([
        "ok" => true,
        "isbn" => $isbn,
        "isbn_fmt" => formatear_isbn($isbn),
        "encontrado_local" => false
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Consultar APIs externas (Google Books y Open Library) desde el servidor
function http_get_json($url) {
    if (!extension_loaded("curl")) return null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 2,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_USERAGENT => "BibliotecaLancheros/1.0",
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$raw) return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function extraer_anio($texto) {
    if (preg_match('/\b(1\d{3}|20\d{2})\b/', (string)$texto, $m)) {
        return (int)$m[1];
    }
    return null;
}

$datos = [
    "titulo" => "",
    "autor" => "",
    "genero" => "",
    "anio" => null,
    "informacion" => "",
    "portada_url" => "",
    "fuente" => ""
];
$externoOk = false;

// Google Books suele traer buenas sinopsis en español
$gb = http_get_json("https://www.googleapis.com/books/v1/volumes?q=isbn:" . urlencode($isbn));
if (is_array($gb)) {
    $externoOk = true;
    $item = $gb["items"][0]["volumeInfo"] ?? null;
    if ($item) {
        $datos["titulo"] = trim((string)($item["title"] ?? ""));
        if (!empty($item["subtitle"])) {
            $datos["titulo"] .= ": " . trim((string)$item["subtitle"]);
        }
        $datos["autor"] = implode(", ", array_filter($item["authors"] ?? []));
        $datos["genero"] = implode(" - ", array_slice(array_filter($item["categories"] ?? []), 0, 2));
        $datos["anio"] = extraer_anio($item["publishedDate"] ?? "");
        $datos["informacion"] = trim(strip_tags((string)($item["description"] ?? "")));
        $img = $item["imageLinks"]["thumbnail"] ?? ($item["imageLinks"]["smallThumbnail"] ?? "");
        if ($img) {
            $img = preg_replace('/^http:\/\//i', 'https://', $img);
            $img = preg_replace('/&edge=curl/i', '', $img);
            $datos["portada_url"] = $img;
        }
        $datos["fuente"] = "Google Books";
    }
}

// Open Library para completar campos faltantes o si Google Books no lo tenía
$ol = http_get_json("https://openlibrary.org/api/books?bibkeys=" . urlencode("ISBN:" . $isbn) . "&format=json&jscmd=data");
if (is_array($ol)) {
    $externoOk = true;
    $entry = $ol["ISBN:$isbn"] ?? null;
    if ($entry) {
        if ($datos["titulo"] === "") {
            $datos["titulo"] = trim((string)($entry["title"] ?? ""));
            if (!empty($entry["subtitle"])) {
                $datos["titulo"] .= ": " . trim((string)$entry["subtitle"]);
            }
        }
        if ($datos["autor"] === "" && !empty($entry["authors"])) {
            $datos["autor"] = implode(", ", array_filter(array_map(fn($a) => $a["name"] ?? "", $entry["authors"])));
        }
        if ($datos["genero"] === "" && !empty($entry["subjects"])) {
            $datos["genero"] = implode(" - ", array_slice(array_filter(array_map(fn($s) => is_array($s) ? ($s["name"] ?? "") : $s, $entry["subjects"])), 0, 2));
        }
        if (!$datos["anio"]) {
            $datos["anio"] = extraer_anio($entry["publish_date"] ?? "");
        }
        if ($datos["informacion"] === "" && !empty($entry["notes"])) {
            $datos["informacion"] = is_array($entry["notes"]) ? ($entry["notes"]["value"] ?? "") : (string)$entry["notes"];
        }
        if ($datos["portada_url"] === "") {
            $cov = $entry["cover"]["large"] ?? ($entry["cover"]["medium"] ?? ($entry["cover"]["small"] ?? ""));
            if ($cov) $datos["portada_url"] = preg_replace('/^http:\/\//i', 'https://', $cov);
        }
        $datos["fuente"] = $datos["fuente"] ? $datos["fuente"] . " + Open Library" : "Open Library";
    }
}

$encontradoExterno = $datos["titulo"] !== "";

echo json_encode([
    "ok" => true,
    "isbn" => $isbn,
    "isbn_fmt" => formatear_isbn($isbn),
    "encontrado_local" => false,
    "encontrado_externo" => $encontradoExterno,
    "externo_ok" => $externoOk,
    "datos" => $datos
], JSON_UNESCAPED_UNICODE);
