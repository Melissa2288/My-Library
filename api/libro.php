<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../config/conexion.php";
iniciar_sesion();

if (!isset($_SESSION["usuario_id"])) {
    http_response_code(401);
    echo json_encode(["ok" => false, "error" => "Debes iniciar sesión."], JSON_UNESCAPED_UNICODE);
    exit;
}

$yo = (int)$_SESSION["usuario_id"];
$id = (int)($_REQUEST["id"] ?? 0);

function payload_libro($id, $yo) {
    $l = q("SELECT l.*, u.nombre AS duena
            FROM libros l
            LEFT JOIN usuarios u ON u.id = l.propietario_id
            WHERE l.id = ? AND l.eliminado = 0", [$id])->fetch();
    if (!$l) return null;

    $estadoActual = q("SELECT estado FROM lecturas WHERE libro_id = ? AND usuario_id = ? ORDER BY id DESC LIMIT 1", [$id, $yo])->fetchColumn() ?: "pendiente";
    $resenas = q("SELECT r.id, r.tipo, r.texto, r.calificacion, r.fecha, u.nombre, r.usuario_id
                  FROM resenas r
                  JOIN usuarios u ON u.id = r.usuario_id
                  WHERE r.libro_id = ?
                  ORDER BY FIELD(r.tipo,'principal','relectura','miembro'), r.fecha DESC", [$id])->fetchAll();
    $externas = q("SELECT prestado_a, calificacion_externa, fecha_devolucion
                   FROM prestamos
                   WHERE libro_id = ? AND calificacion_externa IS NOT NULL
                   ORDER BY id DESC", [$id])->fetchAll();
    $lectores = q("SELECT u.nombre, COUNT(*) AS veces
                   FROM lecturas x
                   JOIN usuarios u ON u.id = x.usuario_id
                   WHERE x.libro_id = ? AND x.estado = 'leido'
                   GROUP BY u.id, u.nombre
                   ORDER BY u.nombre", [$id])->fetchAll();
    $prestamoActivo = q("SELECT id, prestado_a, es_externo, fecha_prestamo
                         FROM prestamos
                         WHERE libro_id = ? AND fecha_devolucion IS NULL
                         ORDER BY id DESC LIMIT 1", [$id])->fetch() ?: null;

    $suma = 0;
    $totalNotas = 0;
    foreach ($resenas as $r) { $suma += (int)$r["calificacion"]; $totalNotas++; }
    foreach ($externas as $x) { $suma += (int)$x["calificacion_externa"]; $totalNotas++; }
    $promedio = $totalNotas > 0 ? round($suma / $totalNotas, 1) : null;

    return [
        "ok" => true,
        "token" => csrf_token(),
        "libro" => [
            "id" => (int)$l["id"],
            "titulo" => $l["titulo"],
            "autor" => $l["autor"],
            "isbn" => $l["isbn"],
            "isbn_fmt" => formatear_isbn($l["isbn"]),
            "genero" => $l["genero"],
            "anio" => $l["anio"],
            "informacion" => $l["informacion"],
            "portada" => portada_disponible($l["portada"]) ? $l["portada"] : null,
            "ubicacion" => $l["ubicacion"],
            "duena" => $l["duena"] ?? "Compartido",
            "compartido" => $l["propietario_id"] === null,
            "soy_duena" => $l["propietario_id"] !== null && (int)$l["propietario_id"] === $yo,
            "puede_gestionar" => puede_gestionar_libro($l),
            "puede_eliminar" => puede_eliminar_libro($l),
            "promedio" => $promedio,
            "total_calificaciones" => $totalNotas,
        ],
        "estado_actual" => $estadoActual,
        "prestamo_activo" => $prestamoActivo,
        "lectores" => $lectores,
        "resenas" => $resenas,
        "externas" => $externas,
    ];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        http_response_code(403);
        echo json_encode(["ok" => false, "error" => "Tu sesión del formulario venció. Recarga la página e intenta de nuevo."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $l = q("SELECT * FROM libros WHERE id = ? AND eliminado = 0", [$id])->fetch();
    if (!$l) {
        http_response_code(404);
        echo json_encode(["ok" => false, "error" => "Libro no encontrado."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $accion = $_POST["accion"] ?? "";
    $mensaje = "";

    if ($accion === "estado") {
        $estado = $_POST["estado"] ?? "";
        if (!in_array($estado, ["pendiente", "leyendo", "leido"], true)) {
            http_response_code(422);
            echo json_encode(["ok" => false, "error" => "Estado de lectura no válido."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $abierta = q("SELECT id, fecha_inicio FROM lecturas WHERE libro_id = ? AND usuario_id = ? AND estado <> 'leido' ORDER BY id DESC LIMIT 1", [$id, $yo])->fetch();
        $inicio = $abierta["fecha_inicio"] ?? (($estado === "leyendo" || $estado === "leido") ? date("Y-m-d") : null);
        $fin = $estado === "leido" ? date("Y-m-d") : null;
        if ($abierta) {
            q("UPDATE lecturas SET estado = ?, fecha_inicio = ?, fecha_fin = ? WHERE id = ?", [$estado, $inicio, $fin, $abierta["id"]]);
            registrar("editar", "lecturas", $id);
        } else {
            q("INSERT INTO lecturas (libro_id, usuario_id, estado, fecha_inicio, fecha_fin) VALUES (?,?,?,?,?)", [$id, $yo, $estado, $inicio, $fin]);
            registrar("crear", "lecturas", $id);
        }
        $etiquetas = ["pendiente" => "Pendiente", "leyendo" => "Leyendo", "leido" => "Leído"];
        $mensaje = "Estado guardado: " . $etiquetas[$estado] . ".";
    } elseif ($accion === "resena") {
        $nota = (int)($_POST["calificacion"] ?? 0);
        if ($nota < 1 || $nota > 5) {
            http_response_code(422);
            echo json_encode(["ok" => false, "error" => "Elige una calificación entre 1 y 5 estrellas."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $compartido = $l["propietario_id"] === null;
        $soyDuena = !$compartido && (int)$l["propietario_id"] === $yo;
        $tipo = "miembro";
        if ($soyDuena) {
            $hay = q("SELECT COUNT(*) FROM resenas WHERE libro_id = ? AND tipo = 'principal'", [$id])->fetchColumn();
            $tipo = $hay ? "relectura" : "principal";
        }
        $texto = $compartido ? null : (trim((string)($_POST["texto"] ?? "")) ?: null);

        // Evita doble envío accidental idéntico en menos de 15 segundos
        $dup = q("SELECT id FROM resenas WHERE libro_id = ? AND usuario_id = ? AND calificacion = ? AND (texto <=> ?) AND fecha >= (NOW() - INTERVAL 15 SECOND) LIMIT 1",
                 [$id, $yo, $nota, $texto])->fetchColumn();
        if ($dup) {
            echo json_encode(array_merge(payload_libro($id, $yo), ["mensaje" => "Tu reseña ya se había guardado."]), JSON_UNESCAPED_UNICODE);
            exit;
        }

        q("INSERT INTO resenas (libro_id, usuario_id, tipo, texto, calificacion) VALUES (?,?,?,?,?)",
          [$id, $yo, $tipo, $texto, $nota]);
        registrar("crear", "resenas", $id);
        $mensaje = "¡Reseña publicada!";
    } else {
        http_response_code(400);
        echo json_encode(["ok" => false, "error" => "Acción no válida."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = payload_libro($id, $yo);
    $data["mensaje"] = $mensaje;
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$data = payload_libro($id, $yo);
if (!$data) {
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Libro no encontrado."], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode($data, JSON_UNESCAPED_UNICODE);
