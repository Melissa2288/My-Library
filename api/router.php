<?php
// Front controller único para Vercel (evita el límite de funciones serverless en el plan Hobby)
$raiz = dirname(__DIR__);
$uri = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/";
$ruta = ltrim($uri, "/");

if ($ruta === "") {
    $ruta = "index.php";
}

// Lista blanca estricta de rutas PHP permitidas
$permitidas = [
    "index.php"           => "index.php",
    "bienvenida.php"      => "bienvenida.php",
    "login.php"           => "login.php",
    "registro.php"        => "registro.php",
    "logout.php"          => "logout.php",
    "agregar.php"         => "agregar.php",
    "editar.php"          => "editar.php",
    "libro.php"           => "libro.php",
    "prestamos.php"       => "prestamos.php",
    "admin/usuarios.php"  => "admin/usuarios.php",
    "admin/historial.php" => "admin/historial.php",
    "api/libro.php"       => "api/libro.php",
    "api/buscar_isbn.php" => "api/buscar_isbn.php",
    "api/portada.php"     => "api/portada.php",
];

// Atajos limpios sin .php
if (!isset($permitidas[$ruta]) && isset($permitidas[$ruta . ".php"])) {
    $ruta .= ".php";
}

if (!isset($permitidas[$ruta])) {
    require_once $raiz . "/config/conexion.php";
    render_pagina_error("Página no encontrada", "La dirección solicitada no existe.", "/index.php", "Volver a la biblioteca", 404, "/");
}

$destino = $raiz . "/" . $permitidas[$ruta];
if (!is_file($destino)) {
    http_response_code(404);
    die("Archivo no encontrado.");
}

// Ajusta el directorio de trabajo para que los require y rutas relativas sigan funcionando igual que en XAMPP
chdir(dirname($destino));
$_SERVER["SCRIPT_NAME"] = "/" . $ruta;
require $destino;
