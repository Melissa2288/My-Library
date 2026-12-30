<?php
// Configuración de base de datos compatible con XAMPP local y Vercel + MySQL en la nube
if (defined("BL_CONEXION_CARGADA")) {
    return;
}
define("BL_CONEXION_CARGADA", true);

function en_vercel() {
    $v = getenv("VERCEL");
    return $v === "1" || strtolower((string)$v) === "true";
}

function es_https() {
    if (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") return true;
    $proto = strtolower((string)($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? ""));
    return $proto === "https";
}

function usar_almacen_imagenes_bd() {
    $modo = strtolower((string)(getenv("ALMACEN_IMAGENES") ?: ""));
    if ($modo === "db" || $modo === "bd") return true;
    if ($modo === "local" || $modo === "archivo") return false;
    return en_vercel();
}

function usar_sesiones_bd() {
    $modo = strtolower((string)(getenv("USAR_BD_SESIONES") ?: ""));
    if ($modo === "1" || $modo === "true") return true;
    if ($modo === "0" || $modo === "false") return false;
    return en_vercel();
}

$dbHost = getenv("DB_HOST") ?: "localhost";
$dbPort = getenv("DB_PORT") ?: "3306";
$dbName = getenv("DB_NAME") ?: "biblioteca_lancheros";
$dbUser = getenv("DB_USER") !== false ? getenv("DB_USER") : "root";
$dbPass = getenv("DB_PASS") !== false ? getenv("DB_PASS") : "";
$dbSsl  = getenv("DB_SSL");
$dbSslCa = getenv("DB_SSL_CA");

$dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4";
$opcionesPdo = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_TIMEOUT => 8,
];

if ($dbSslCa && is_file($dbSslCa)) {
    $opcionesPdo[PDO::MYSQL_ATTR_SSL_CA] = $dbSslCa;
} elseif ($dbSsl === "1" || strtolower((string)$dbSsl) === "true" || (en_vercel() && $dbSsl !== "0")) {
    foreach (["/etc/ssl/certs/ca-certificates.crt", "/etc/pki/tls/certs/ca-bundle.crt"] as $caSistema) {
        if (is_file($caSistema)) {
            $opcionesPdo[PDO::MYSQL_ATTR_SSL_CA] = $caSistema;
            break;
        }
    }
    $opcionesPdo[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $opcionesPdo);
} catch (PDOException $e) {
    http_response_code(500);
    die("No se pudo conectar a la base de datos. Revisa la configuración de MySQL.");
}

// ---------- Sesiones persistentes en MySQL (necesario en Vercel serverless) ----------

class SesionesPDO implements SessionHandlerInterface {
    private $pdo;
    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }
    public function open($path, $name): bool {
        return true;
    }
    public function close(): bool {
        return true;
    }
    public function read($id): string {
        $st = $this->pdo->prepare("SELECT datos FROM sesiones WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $val = $st->fetchColumn();
        return $val === false ? "" : (string)$val;
    }
    public function write($id, $data): bool {
        $st = $this->pdo->prepare(
            "INSERT INTO sesiones (id, datos, actualizado) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE datos = VALUES(datos), actualizado = VALUES(actualizado)"
        );
        return $st->execute([$id, $data, time()]);
    }
    public function destroy($id): bool {
        $st = $this->pdo->prepare("DELETE FROM sesiones WHERE id = ?");
        return $st->execute([$id]);
    }
    public function gc($max_lifetime): int {
        $st = $this->pdo->prepare("DELETE FROM sesiones WHERE actualizado < ?");
        $st->execute([time() - (int)$max_lifetime]);
        return $st->rowCount();
    }
}

function iniciar_sesion() {
    global $pdo;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (usar_sesiones_bd()) {
        session_set_save_handler(new SesionesPDO($pdo), true);
    }
    $params = session_get_cookie_params();
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "domain" => $params["domain"] ?? "",
        "secure" => es_https(),
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

// ---------- Helpers generales ----------

function e($t) {
    return htmlspecialchars((string)($t ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function q($sql, $p = []) {
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}

function csrf_token() {
    if (empty($_SESSION["token"])) {
        $_SESSION["token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["token"];
}

function verificar_csrf($token = null) {
    $enviado = $token ?? ($_POST["token"] ?? "");
    return isset($_SESSION["token"]) && is_string($enviado) && hash_equals($_SESSION["token"], $enviado);
}

function requerir_sesion($destino = "login.php") {
    if (!isset($_SESSION["usuario_id"])) {
        header("Location: $destino");
        exit;
    }
}

function es_admin() {
    return ($_SESSION["rol"] ?? "") === "admin";
}

function hay_admin_aprobado() {
    return (int)q("SELECT COUNT(*) FROM usuarios WHERE rol = 'admin' AND estado = 'aprobado'")->fetchColumn() > 0;
}

function contar_admins_aprobados() {
    return (int)q("SELECT COUNT(*) FROM usuarios WHERE rol = 'admin' AND estado = 'aprobado'")->fetchColumn();
}

function puede_gestionar_libro($libro) {
    $yo = $_SESSION["usuario_id"] ?? null;
    if (!$yo) return false;
    return $libro["propietario_id"] === null
        || (int)$libro["propietario_id"] === (int)$yo
        || es_admin();
}

function puede_eliminar_libro($libro) {
    $yo = $_SESSION["usuario_id"] ?? null;
    if (!$yo) return false;
    return ($libro["propietario_id"] !== null && (int)$libro["propietario_id"] === (int)$yo)
        || es_admin();
}

// ---------- Mensajes flash (PRG) ----------

function flash_set($tipo, $texto) {
    $_SESSION["flash"][] = ["tipo" => $tipo, "texto" => $texto];
}

function flash_get() {
    $mensajes = $_SESSION["flash"] ?? [];
    unset($_SESSION["flash"]);
    return $mensajes;
}

function flash_html() {
    $mensajes = flash_get();
    if (!$mensajes) return "";
    $out = '<div class="avisos">';
    foreach ($mensajes as $m) {
        $tipo = in_array($m["tipo"], ["exito", "error", "aviso", "info"], true) ? $m["tipo"] : "info";
        $role = $tipo === "error" ? "alert" : "status";
        $out .= '<div class="aviso aviso-' . $tipo . '" role="' . $role . '">' . e($m["texto"]) . '</div>';
    }
    return $out . '</div>';
}

// ---------- Auditoría ----------

function registrar($accion, $tabla, $registro, $datosAnteriores = null) {
    global $pdo;
    $usuarioId = $_SESSION["usuario_id"] ?? null;
    if (!$usuarioId) return;
    $json = $datosAnteriores === null
        ? null
        : (is_string($datosAnteriores) ? $datosAnteriores : json_encode($datosAnteriores, JSON_UNESCAPED_UNICODE));
    $pdo->prepare("INSERT INTO historial (usuario_id, accion, tabla, registro_id, datos_anteriores) VALUES (?,?,?,?,?)")
        ->execute([$usuarioId, $accion, $tabla, (int)$registro, $json]);
}

// ---------- Validación de datos de libros ----------

function normalizar_isbn($valor) {
    $limpio = strtoupper(preg_replace('/[^0-9Xx]/', '', (string)$valor));
    return $limpio === "" ? null : $limpio;
}

function isbn_valido($isbn) {
    if ($isbn === null || $isbn === "") return true;
    $len = strlen($isbn);
    if ($len === 10) {
        if (!preg_match('/^\d{9}[\dX]$/', $isbn)) return false;
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $d = $isbn[$i] === 'X' ? 10 : (int)$isbn[$i];
            $suma += $d * (10 - $i);
        }
        return $suma % 11 === 0;
    }
    if ($len === 13) {
        if (!preg_match('/^\d{13}$/', $isbn)) return false;
        $suma = 0;
        for ($i = 0; $i < 12; $i++) {
            $suma += (int)$isbn[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $check = (10 - ($suma % 10)) % 10;
        return $check === (int)$isbn[12];
    }
    return false;
}

function formatear_isbn($isbn) {
    if (!$isbn) return "";
    if (strlen($isbn) === 13 && (str_starts_with($isbn, "978") || str_starts_with($isbn, "979"))) {
        return substr($isbn, 0, 3) . "-" . substr($isbn, 3, 1) . "-" . substr($isbn, 4, 4) . "-" . substr($isbn, 8, 4) . "-" . substr($isbn, 12, 1);
    }
    return $isbn;
}

function validar_anio($valor) {
    $txt = trim((string)$valor);
    if ($txt === "") return [true, null];
    if (!ctype_digit($txt)) return [false, "El año debe contener solo números."];
    $anio = (int)$txt;
    $max = (int)date("Y") + 2;
    if ($anio < 1000 || $anio > $max) {
        return [false, "El año debe estar entre 1000 y $max."];
    }
    return [true, $anio];
}

function validar_propietario($valor) {
    $txt = trim((string)$valor);
    if ($txt === "") return [true, null];
    if (!ctype_digit($txt)) return [false, "Dueña seleccionada no válida."];
    $id = (int)$txt;
    $existe = q("SELECT id FROM usuarios WHERE id = ? AND estado = 'aprobado'", [$id])->fetchColumn();
    if (!$existe) return [false, "La dueña seleccionada no existe o no está aprobada."];
    return [true, $id];
}

function cortar_texto($valor, $maxLen) {
    $txt = trim((string)$valor);
    if ($txt === "") return null;
    return function_exists("mb_substr") ? mb_substr($txt, 0, $maxLen, "UTF-8") : substr($txt, 0, $maxLen);
}

// ---------- Portadas (disco local en XAMPP o tabla `imagenes` en Vercel) ----------

function portada_disponible($ruta) {
    if (!$ruta) return false;
    $rel = ltrim(str_replace("\\", "/", $ruta), "/");
    if (preg_match('/^api\/portada\.php\?id=([a-f0-9]{16,32})$/', $rel)) {
        return true;
    }
    if (str_contains($rel, "..")) return false;
    $base = dirname(__DIR__);
    return is_file($base . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $rel));
}

function guardar_imagen_portada($bytes, $mime, $ext, $dirUploads = null) {
    global $pdo;
    $id = bin2hex(random_bytes(8));

    if (usar_almacen_imagenes_bd()) {
        $st = $pdo->prepare("INSERT INTO imagenes (id, mime, datos) VALUES (?, ?, ?)");
        $st->bindValue(1, $id);
        $st->bindValue(2, $mime);
        $st->bindValue(3, $bytes, PDO::PARAM_LOB);
        if (!$st->execute()) {
            return [false, null, "No se pudo guardar la portada en la base de datos."];
        }
        return [true, "api/portada.php?id=" . $id, null];
    }

    $carpeta = $dirUploads ?? (dirname(__DIR__) . DIRECTORY_SEPARATOR . "uploads");
    if (!is_dir($carpeta)) {
        @mkdir($carpeta, 0755, true);
    }
    $nombre = $id . "." . $ext;
    $destino = $carpeta . DIRECTORY_SEPARATOR . $nombre;
    if (file_put_contents($destino, $bytes) === false) {
        return [false, null, "No se pudo guardar la portada en el servidor."];
    }
    return [true, "uploads/" . $nombre, null];
}

function validar_portada_archivo($file, $dirUploads = null) {
    if (!$file || ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [true, null, null];
    }
    $err = $file["error"];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return [false, null, "La portada es demasiado grande. Máximo 2 MB."];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return [false, null, "Hubo un error al subir la portada. Intenta de nuevo."];
    }
    if (($file["size"] ?? 0) > 2 * 1024 * 1024) {
        return [false, null, "La portada no debe pesar más de 2 MB."];
    }
    $tipos = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    $mime = @mime_content_type($file["tmp_name"]);
    $info = @getimagesize($file["tmp_name"]);
    if (!isset($tipos[$mime]) || !$info) {
        return [false, null, "La portada debe ser una imagen JPG, PNG o WEBP válida."];
    }
    $bytes = @file_get_contents($file["tmp_name"]);
    if ($bytes === false || strlen($bytes) === 0) {
        return [false, null, "No se pudo leer la imagen subida."];
    }
    return guardar_imagen_portada($bytes, $mime, $tipos[$mime], $dirUploads);
}

function descargar_portada_url($url, $dirUploads = null) {
    $url = trim((string)$url);
    if ($url === "") return [true, null, null];
    $url = preg_replace('/^http:\/\//i', 'https://', $url);
    $partes = parse_url($url);
    if (!$partes || ($partes["scheme"] ?? "") !== "https" || empty($partes["host"])) {
        return [false, null, "URL de portada no válida."];
    }
    $host = strtolower($partes["host"]);
    $permitidos = [
        "covers.openlibrary.org",
        "books.google.com",
        "books.googleusercontent.com",
    ];
    if (!in_array($host, $permitidos, true)) {
        return [false, null, "Origen de portada no permitido."];
    }
    if (!extension_loaded("curl")) {
        return [false, null, "No está disponible la descarga automática de portadas en PHP."];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => "BibliotecaLancheros/1.0",
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $bytes = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $tipoFinal = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    // Verifica host tras redirección para evitar SSRF
    $hostFinal = strtolower(parse_url((string)$tipoFinal, PHP_URL_HOST) ?? "");
    $permitidosFinal = array_merge($permitidos, ["archive.org", "ia800501.us.archive.org", "lh3.googleusercontent.com"]);
    $okHost = in_array($hostFinal, $permitidosFinal, true) || str_ends_with($hostFinal, ".archive.org") || str_ends_with($hostFinal, ".googleusercontent.com");
    if (!$okHost || $http !== 200 || !$bytes || strlen($bytes) < 500 || strlen($bytes) > 2 * 1024 * 1024) {
        return [false, null, "No se pudo descargar la portada automáticamente."];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($bytes);
    $tipos = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    if (!isset($tipos[$mime])) {
        return [false, null, "La portada descargada no es un formato de imagen válido."];
    }
    return guardar_imagen_portada($bytes, $mime, $tipos[$mime], $dirUploads);
}

// ---------- Respuestas de página de error amigable ----------

function render_pagina_error($titulo, $mensaje, $volverUrl = "index.php", $volverTexto = "Volver a la biblioteca", $codigo = 404, $prefijoAssets = "") {
    http_response_code($codigo);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo) ?> - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="<?= e($prefijoAssets) ?>assets/style.css">
  <script src="<?= e($prefijoAssets) ?>assets/tema.js"></script>
</head>
<body class="acceso">
  <h1><?= e($titulo) ?></h1>
  <div class="aviso aviso-error" role="alert"><?= e($mensaje) ?></div>
  <p><a class="boton" href="<?= e($volverUrl) ?>"><?= e($volverTexto) ?></a></p>
</body>
</html>
    <?php
    exit;
}

function sugerencias_campo($columna) {
    $permitidas = ["genero", "ubicacion", "autor"];
    if (!in_array($columna, $permitidas, true)) return [];
    return q("SELECT DISTINCT $columna FROM libros WHERE eliminado = 0 AND $columna IS NOT NULL AND $columna <> '' ORDER BY $columna")->fetchAll(PDO::FETCH_COLUMN);
}
