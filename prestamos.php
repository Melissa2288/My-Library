<?php
require_once "config/conexion.php";
iniciar_sesion();
requerir_sesion("login.php");

$yo = (int)$_SESSION["usuario_id"];
$id = (int)($_GET["id"] ?? 0);

$l = q("SELECT l.*, u.nombre AS duena FROM libros l LEFT JOIN usuarios u ON u.id=l.propietario_id WHERE l.id=? AND l.eliminado=0", [$id])->fetch();
if (!$l) {
    render_pagina_error("Libro no encontrado", "El libro solicitado no existe o fue eliminado.");
}
$puede = puede_gestionar_libro($l);
$token = csrf_token();
$errores = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!$puede) {
        flash_set("error", "Solo la dueña del libro o un administrador puede gestionar préstamos.");
        header("Location: prestamos.php?id=$id");
        exit;
    }
    if (!verificar_csrf()) {
        flash_set("error", "La sesión del formulario venció. Intenta de nuevo.");
        header("Location: prestamos.php?id=$id");
        exit;
    }

    $activo = q("SELECT * FROM prestamos WHERE libro_id=? AND fecha_devolucion IS NULL ORDER BY id DESC LIMIT 1", [$id])->fetch();

    if (isset($_POST["devolver"])) {
        if (!$activo) {
            flash_set("info", "Este libro ya fue marcado como devuelto.");
        } else {
            $nota = null;
            if ($activo["es_externo"] && trim((string)($_POST["nota"] ?? "")) !== "") {
                $n = (int)$_POST["nota"];
                if ($n < 1 || $n > 5) {
                    $errores[] = "La calificación externa debe estar entre 1 y 5.";
                } else {
                    $nota = $n;
                }
            }
            if (!$errores) {
                q("UPDATE prestamos SET fecha_devolucion=CURDATE(), calificacion_externa=IF(es_externo, ?, NULL) WHERE id=?",
                  [$nota, $activo["id"]]);
                registrar("editar", "prestamos", $id);
                flash_set("exito", "Devolución registrada de {$activo['prestado_a']}.");
                header("Location: prestamos.php?id=$id");
                exit;
            }
        }
    } else {
        $a = cortar_texto($_POST["prestado_a"] ?? "", 100);
        if ($activo) {
            flash_set("aviso", "Este libro ya está prestado a {$activo['prestado_a']}. Registra primero su devolución.");
            header("Location: prestamos.php?id=$id");
            exit;
        }
        if (!$a) {
            $errores[] = "Escribe el nombre de la persona a quien prestas el libro.";
        } else {
            q("INSERT INTO prestamos (libro_id, registrado_por, prestado_a, es_externo, fecha_prestamo) VALUES (?,?,?,?,CURDATE())",
              [$id, $yo, $a, isset($_POST["es_externo"]) ? 1 : 0]);
            registrar("crear", "prestamos", $id);
            flash_set("exito", "Préstamo registrado a nombre de \"$a\".");
            header("Location: prestamos.php?id=$id");
            exit;
        }
    }
}

$lista = q("SELECT * FROM prestamos WHERE libro_id=? ORDER BY id DESC", [$id])->fetchAll();
$activo = q("SELECT * FROM prestamos WHERE libro_id=? AND fecha_devolucion IS NULL ORDER BY id DESC LIMIT 1", [$id])->fetch();
$sugerencias = q("SELECT DISTINCT prestado_a FROM prestamos ORDER BY prestado_a")->fetchAll(PDO::FETCH_COLUMN);
$usuariosNombres = q("SELECT nombre FROM usuarios WHERE estado='aprobado' ORDER BY nombre")->fetchAll(PDO::FETCH_COLUMN);
$prestatarios = array_values(array_unique(array_merge($usuariosNombres, $sugerencias)));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Préstamos: <?= e($l["titulo"]) ?> - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
</head>
<body>
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="libro.php?id=<?= $id ?>">&lsaquo; Volver al libro</a>
  </nav>

  <h1>Préstamos</h1>
  <p class="subtitulo-pagina"><strong><?= e($l["titulo"]) ?></strong> · Dueña: <?= e($l["duena"] ?? "Compartido") ?></p>

  <?= flash_html() ?>
  <?php if ($errores): ?>
    <div class="avisos" role="alert">
      <?php foreach ($errores as $err): ?><div class="aviso aviso-error"><?= e($err) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($puede): ?>
    <form method="post" class="panel-caja">
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <?php if (!$activo): ?>
        <h2>Registrar nuevo préstamo</h2>
        <div class="campos-dos">
          <label>¿A quién se lo prestas?
            <input name="prestado_a" list="lista-personas" placeholder="Nombre de la persona" required maxlength="100">
          </label>
          <label class="casilla-confirmar">
            <input type="checkbox" name="es_externo" value="1"> Es una persona de afuera (permite registrar su calificación al devolver)
          </label>
        </div>
        <datalist id="lista-personas">
          <?php foreach ($prestatarios as $nom): ?><option value="<?= e($nom) ?>"><?php endforeach; ?>
        </datalist>
        <button type="submit">Registrar préstamo</button>
      <?php else: ?>
        <?php
          $dias = (int)(new DateTime($activo["fecha_prestamo"]))->diff(new DateTime())->days;
        ?>
        <h2>Libro actualmente prestado</h2>
        <div class="estado-prestamo prestado">
          Prestado a <strong><?= e($activo["prestado_a"]) ?></strong><?= $activo["es_externo"] ? " (externo)" : "" ?>
          desde <?= e($activo["fecha_prestamo"]) ?> (hace <?= $dias ?> <?= $dias === 1 ? "día" : "días" ?>)
        </div>
        <?php if ($activo["es_externo"]): ?>
          <label>Calificación de <?= e($activo["prestado_a"]) ?> (opcional)
            <select name="nota">
              <option value="">Sin calificación</option>
              <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= str_repeat("★", $i) ?> (<?= $i ?>/5)</option><?php endfor; ?>
            </select>
          </label>
        <?php endif; ?>
        <div>
          <button type="submit" name="devolver" value="1"
                  data-confirm="¿Confirmas que <?= e($activo["prestado_a"]) ?> ya devolvió &quot;<?= e($l["titulo"]) ?>&quot;?"
                  data-confirm-titulo="Registrar devolución"
                  data-confirm-ok="Sí, devuelto">Registrar devolución</button>
        </div>
      <?php endif; ?>
    </form>
  <?php else: ?>
    <div class="aviso aviso-info">Solo la dueña del libro (<?= e($l["duena"] ?? "Compartido") ?>) o un administrador puede registrar préstamos o devoluciones.</div>
  <?php endif; ?>

  <h2>Historial de préstamos</h2>
  <?php if (!$lista): ?>
    <p class="texto-suave">Este libro aún no ha sido prestado.</p>
  <?php else: ?>
    <div class="lista-tarjetas">
      <?php foreach ($lista as $p): ?>
        <article class="tarjeta-fila">
          <div>
            <strong><?= e($p["prestado_a"]) ?></strong>
            <?= $p["es_externo"] ? '<span class="chip chip-suave">Externo</span>' : '' ?>
            <?php if ($p["fecha_devolucion"] === null): ?>
              <span class="chip chip-alerta">Pendiente de devolución</span>
            <?php endif; ?>
            <br>
            <small class="texto-suave">
              Desde <?= e($p["fecha_prestamo"]) ?> hasta <?= e($p["fecha_devolucion"] ?? "sin devolver") ?>
            </small>
          </div>
          <?php if ($p["calificacion_externa"]): ?>
            <span class="estrellas"><?= str_repeat("★", (int)$p["calificacion_externa"]) ?></span>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</body>
</html>
