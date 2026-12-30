<?php
require_once "../config/conexion.php";
iniciar_sesion();
if (!es_admin()) { header("Location: ../index.php"); exit; }
$token = csrf_token();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        flash_set("error", "La sesión del formulario venció. Recarga la página e intenta de nuevo.");
        header("Location: historial.php");
        exit;
    }
    $id = (int)($_POST["id"] ?? 0);
    if ($id > 0) {
        $titulo = q("SELECT titulo FROM libros WHERE id=?", [$id])->fetchColumn();
        if ($titulo !== false) {
            q("UPDATE libros SET eliminado=0 WHERE id=?", [$id]);
            registrar("recuperar", "libros", $id);
            flash_set("exito", "Libro \"$titulo\" recuperado correctamente.");
        } else {
            flash_set("error", "No se encontró el libro a recuperar.");
        }
    }
    header("Location: historial.php");
    exit;
}

$filtroAccion = $_GET["accion"] ?? "";
$accionesValidas = ["crear", "editar", "eliminar", "recuperar", "aprobar", "rechazar"];
$sql = "SELECT h.*, u.nombre, COALESCE(l.titulo, p.nombre) AS titulo, l.eliminado
        FROM historial h
        JOIN usuarios u ON u.id=h.usuario_id
        LEFT JOIN libros l ON l.id=h.registro_id AND h.tabla<>'usuarios'
        LEFT JOIN usuarios p ON p.id=h.registro_id AND h.tabla='usuarios'";
$params = [];
if (in_array($filtroAccion, $accionesValidas, true)) {
    $sql .= " WHERE h.accion = ?";
    $params[] = $filtroAccion;
}
$sql .= " ORDER BY h.id DESC LIMIT 150";
$filas = q($sql, $params)->fetchAll();
$mostradosRecuperar = [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Historial - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/tema.js"></script>
</head>
<body>
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="../index.php">&lsaquo; Volver a la biblioteca</a>
  </nav>

  <h1>Historial de cambios</h1>
  <?= flash_html() ?>

  <div class="filtros-linea">
    <a class="chip <?= $filtroAccion === "" ? "chip-duena" : "chip-suave" ?>" href="historial.php">Todos</a>
    <?php foreach ($accionesValidas as $ac): ?>
      <a class="chip <?= $filtroAccion === $ac ? "chip-duena" : "chip-suave" ?>" href="historial.php?accion=<?= $ac ?>"><?= ucfirst($ac) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (!$filas): ?>
    <p class="texto-suave">No hay registros para mostrar.</p>
  <?php else: ?>
    <div class="lista-tarjetas">
      <?php foreach ($filas as $f):
        $puedeRecuperar = $f["accion"] === "eliminar"
            && $f["tabla"] === "libros"
            && $f["eliminado"]
            && !isset($mostradosRecuperar[$f["registro_id"]]);
        if ($puedeRecuperar) $mostradosRecuperar[$f["registro_id"]] = true;
        $snap = $f["datos_anteriores"] ? json_decode($f["datos_anteriores"], true) : null;
      ?>
        <article class="tarjeta-fila">
          <div>
            <span class="chip <?= $f["accion"] === "eliminar" ? "chip-alerta" : "chip-suave" ?>"><?= e(ucfirst($f["accion"])) ?></span>
            <strong><?= e($f["nombre"]) ?></strong> en <?= e($f["tabla"]) ?>:
            <em>"<?= e($f["titulo"] ?? ($snap["nombre"] ?? ("#" . $f["registro_id"]))) ?>"</em>
            <br>
            <small class="texto-suave"><?= e($f["fecha"]) ?></small>
            <?php if (is_array($snap) && isset($snap["titulo"])): ?>
              <details class="detalle-json">
                <summary>Ver datos anteriores</summary>
                <p><strong>Título:</strong> <?= e($snap["titulo"]) ?> · <strong>Autor:</strong> <?= e($snap["autor"] ?? "-") ?> · <strong>Año:</strong> <?= e($snap["anio"] ?? "-") ?></p>
              </details>
            <?php elseif (is_array($snap) && isset($snap["correo"])): ?>
              <details class="detalle-json">
                <summary>Ver datos anteriores</summary>
                <p><strong>Nombre:</strong> <?= e($snap["nombre"] ?? "-") ?> · <strong>Correo:</strong> <?= e($snap["correo"]) ?> · <strong>Rol:</strong> <?= e($snap["rol"] ?? "-") ?> · <strong>Estado:</strong> <?= e($snap["estado"] ?? "-") ?></p>
              </details>
            <?php endif; ?>
          </div>
          <?php if ($puedeRecuperar): ?>
            <form method="post">
              <input type="hidden" name="token" value="<?= e($token) ?>">
              <input type="hidden" name="id" value="<?= (int)$f["registro_id"] ?>">
              <button type="submit"
                      data-confirm="¿Restaurar &quot;<?= e($f["titulo"] ?? "este libro") ?>&quot; a la biblioteca?"
                      data-confirm-titulo="Recuperar libro"
                      data-confirm-ok="Sí, recuperar">Recuperar</button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</body>
</html>
