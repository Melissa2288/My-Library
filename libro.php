<?php
require_once "config/conexion.php";
iniciar_sesion();
requerir_sesion("login.php");

$yo = (int)$_SESSION["usuario_id"];
$id = (int)($_GET["id"] ?? 0);

$l = q("SELECT l.*, u.nombre AS duena FROM libros l LEFT JOIN usuarios u ON u.id=l.propietario_id WHERE l.id=? AND l.eliminado=0", [$id])->fetch();
if (!$l) {
    render_pagina_error("Libro no encontrado", "El libro que buscas no existe o fue eliminado de la biblioteca.");
}
$compartido = $l["propietario_id"] === null;
$soyDuena = !$compartido && (int)$l["propietario_id"] === $yo;
$token = csrf_token();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        flash_set("error", "La sesión del formulario venció. Intenta nuevamente.");
        header("Location: libro.php?id=$id");
        exit;
    }

    if (isset($_POST["estado"])) {
        $estado = $_POST["estado"];
        if (!in_array($estado, ["pendiente", "leyendo", "leido"], true)) {
            flash_set("error", "Estado de lectura no válido.");
        } else {
            $abierta = q("SELECT id, fecha_inicio FROM lecturas WHERE libro_id=? AND usuario_id=? AND estado<>'leido' ORDER BY id DESC LIMIT 1", [$id, $yo])->fetch();
            $inicio = $abierta["fecha_inicio"] ?? (($estado === "leyendo" || $estado === "leido") ? date("Y-m-d") : null);
            $fin = $estado === "leido" ? date("Y-m-d") : null;
            if ($abierta) {
                q("UPDATE lecturas SET estado=?, fecha_inicio=?, fecha_fin=? WHERE id=?", [$estado, $inicio, $fin, $abierta["id"]]);
                registrar("editar", "lecturas", $id);
            } else {
                q("INSERT INTO lecturas (libro_id, usuario_id, estado, fecha_inicio, fecha_fin) VALUES (?,?,?,?,?)", [$id, $yo, $estado, $inicio, $fin]);
                registrar("crear", "lecturas", $id);
            }
            $etiquetas = ["pendiente" => "Pendiente", "leyendo" => "Leyendo", "leido" => "Leído"];
            flash_set("exito", "Estado de lectura actualizado a: " . $etiquetas[$estado] . ".");
        }
    } elseif (isset($_POST["calificacion"])) {
        $nota = (int)($_POST["calificacion"] ?? 0);
        if ($nota < 1 || $nota > 5) {
            flash_set("error", "Selecciona una calificación entre 1 y 5 estrellas.");
        } else {
            $tipo = "miembro";
            if ($soyDuena) {
                $hay = q("SELECT COUNT(*) FROM resenas WHERE libro_id=? AND tipo='principal'", [$id])->fetchColumn();
                $tipo = $hay ? "relectura" : "principal";
            }
            $texto = $compartido ? null : (trim((string)($_POST["texto"] ?? "")) ?: null);
            $dup = q("SELECT id FROM resenas WHERE libro_id=? AND usuario_id=? AND calificacion=? AND (texto <=> ?) AND fecha >= (NOW() - INTERVAL 15 SECOND) LIMIT 1",
                     [$id, $yo, $nota, $texto])->fetchColumn();
            if ($dup) {
                flash_set("info", "Tu reseña ya estaba publicada.");
            } else {
                q("INSERT INTO resenas (libro_id, usuario_id, tipo, texto, calificacion) VALUES (?,?,?,?,?)", [$id, $yo, $tipo, $texto, $nota]);
                registrar("crear", "resenas", $id);
                flash_set("exito", "¡Tu reseña fue publicada!");
            }
        }
    }
    header("Location: libro.php?id=$id");
    exit;
}

$estadoActual = q("SELECT estado FROM lecturas WHERE libro_id=? AND usuario_id=? ORDER BY id DESC LIMIT 1", [$id, $yo])->fetchColumn() ?: "pendiente";
$resenas = q("SELECT r.*, u.nombre FROM resenas r JOIN usuarios u ON u.id=r.usuario_id WHERE r.libro_id=? ORDER BY FIELD(r.tipo,'principal','relectura','miembro'), r.fecha DESC", [$id])->fetchAll();
$externas = q("SELECT prestado_a, calificacion_externa, fecha_devolucion FROM prestamos WHERE libro_id=? AND calificacion_externa IS NOT NULL ORDER BY id DESC", [$id])->fetchAll();
$lectores = q("SELECT u.nombre, COUNT(*) AS veces FROM lecturas x JOIN usuarios u ON u.id=x.usuario_id WHERE x.libro_id=? AND x.estado='leido' GROUP BY u.id, u.nombre ORDER BY u.nombre", [$id])->fetchAll();
$prestamoActivo = q("SELECT prestado_a, es_externo, fecha_prestamo FROM prestamos WHERE libro_id=? AND fecha_devolucion IS NULL ORDER BY id DESC LIMIT 1", [$id])->fetch();

$suma = 0; $totalNotas = 0;
foreach ($resenas as $r) { $suma += (int)$r["calificacion"]; $totalNotas++; }
foreach ($externas as $x) { $suma += (int)$x["calificacion_externa"]; $totalNotas++; }
$promedio = $totalNotas > 0 ? round($suma / $totalNotas, 1) : null;
$tienePortada = portada_disponible($l["portada"]);

function etiqueta_tipo($t) {
    return ["principal" => "Reseña de la dueña", "relectura" => "Relectura", "miembro" => "Familia"][$t] ?? $t;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($l["titulo"]) ?> - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
</head>
<body class="pagina-libro-vista">
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="index.php">&lsaquo; Volver a la biblioteca</a>
    <div>
      <a class="boton boton-secundario" href="prestamos.php?id=<?= $id ?>">Préstamos</a>
      <a class="boton" href="editar.php?id=<?= $id ?>">Editar</a>
    </div>
  </nav>

  <?= flash_html() ?>

  <div class="libro-pliego libro-pliego-pagina">
    <article class="pagina pagina-izq">
      <div class="pagina-contenido">
        <div class="libro-cabecera-info">
          <div class="portada-marco">
            <?php if ($tienePortada): ?>
              <img src="<?= e($l["portada"]) ?>" alt="Portada de <?= e($l["titulo"]) ?>" data-titulo="<?= e($l["titulo"]) ?>">
            <?php else: ?>
              <span class="sin"><?= e($l["titulo"]) ?></span>
            <?php endif; ?>
          </div>
          <div class="libro-metadatos">
            <h1><?= e($l["titulo"]) ?></h1>
            <p class="libro-autor"><?= e($l["autor"] ?: "Autor sin especificar") ?></p>
            <div class="libro-chips">
              <?php if ($l["genero"]): ?><span class="chip"><?= e($l["genero"]) ?></span><?php endif; ?>
              <?php if ($l["anio"]): ?><span class="chip"><?= e($l["anio"]) ?></span><?php endif; ?>
              <span class="chip chip-duena"><?= e($l["duena"] ?? "Compartido") ?></span>
            </div>
            <?php if ($promedio !== null): ?>
              <p class="libro-promedio">
                <span class="estrellas"><?= str_repeat("★", (int)round($promedio)) . str_repeat("☆", 5 - (int)round($promedio)) ?></span>
                <strong><?= $promedio ?></strong> <small>(<?= $totalNotas ?> <?= $totalNotas === 1 ? "calificación" : "calificaciones" ?>)</small>
              </p>
            <?php endif; ?>
            <p class="libro-detalle"><strong>Ubicación:</strong> <?= e($l["ubicacion"] ?: "Sin especificar") ?></p>
            <?php if ($l["isbn"]): ?>
              <p class="libro-detalle"><strong>ISBN:</strong> <code><?= e(formatear_isbn($l["isbn"])) ?></code></p>
            <?php endif; ?>
            <?php if ($prestamoActivo): ?>
              <div class="estado-prestamo prestado">
                Prestado a <strong><?= e($prestamoActivo["prestado_a"]) ?></strong><?= $prestamoActivo["es_externo"] ? " (externo)" : "" ?> desde <?= e($prestamoActivo["fecha_prestamo"]) ?>
              </div>
            <?php else: ?>
              <div class="estado-prestamo disponible">Disponible en casa</div>
            <?php endif; ?>
          </div>
        </div>

        <section class="libro-sinopsis">
          <h2>Información y sinopsis</h2>
          <?php if ($l["informacion"]): ?>
            <p><?= nl2br(e($l["informacion"])) ?></p>
          <?php else: ?>
            <p class="texto-suave">Este libro aún no tiene sinopsis registrada.</p>
          <?php endif; ?>
        </section>
      </div>
      <div class="pagina-numero" aria-hidden="true">I · Información</div>
    </article>

    <div class="lomo-central" aria-hidden="true"></div>

    <article class="pagina pagina-der">
      <div class="pagina-contenido">
        <section class="libro-lecturas">
          <h2>Mi lectura</h2>
          <form method="post" class="form-estado-libro">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="estado-opciones" role="group" aria-label="Estado de lectura">
              <?php foreach (["pendiente" => "Pendiente", "leyendo" => "Leyendo", "leido" => "Leído"] as $val => $txt): ?>
                <button type="submit" name="estado" value="<?= $val ?>" class="estado-pill <?= $estadoActual === $val ? "activo" : "" ?>"><?= $txt ?></button>
              <?php endforeach; ?>
            </div>
          </form>
          <p class="libro-detalle"><strong>Lectores (<?= count($lectores) ?>):</strong></p>
          <?php if ($lectores): ?>
            <div class="lectores-lista">
              <?php foreach ($lectores as $x): ?>
                <span class="chip"><?= e($x["nombre"]) ?>: <?= (int)$x["veces"] ?> <?= $x["veces"] == 1 ? "vez" : "veces" ?></span>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="texto-suave">Todavía nadie lo ha marcado como leído.</p>
          <?php endif; ?>
        </section>

        <section class="libro-resenas">
          <h2>Reseñas</h2>
          <div class="resenas-lista">
            <?php foreach ($resenas as $r): ?>
              <article class="resena-entrada">
                <div class="resena-cabecera">
                  <strong><?= e($r["nombre"]) ?></strong>
                  <span class="chip chip-suave"><?= e(etiqueta_tipo($r["tipo"])) ?></span>
                  <span class="estrellas"><?= str_repeat("★", (int)$r["calificacion"]) . str_repeat("☆", 5 - (int)$r["calificacion"]) ?></span>
                </div>
                <?php if ($r["texto"]): ?><p><?= nl2br(e($r["texto"])) ?></p><?php endif; ?>
                <small class="texto-suave"><?= e($r["fecha"]) ?></small>
              </article>
            <?php endforeach; ?>
            <?php foreach ($externas as $x): ?>
              <article class="resena-entrada resena-externa">
                <div class="resena-cabecera">
                  <strong><?= e($x["prestado_a"]) ?></strong>
                  <span class="chip chip-suave">Lector externo</span>
                  <span class="estrellas"><?= str_repeat("★", (int)$x["calificacion_externa"]) . str_repeat("☆", 5 - (int)$x["calificacion_externa"]) ?></span>
                </div>
                <?php if ($x["fecha_devolucion"]): ?><small class="texto-suave">Devuelto el <?= e($x["fecha_devolucion"]) ?></small><?php endif; ?>
              </article>
            <?php endforeach; ?>
            <?php if (!$resenas && !$externas): ?>
              <p class="texto-suave">Sé la primera persona en dejar una reseña.</p>
            <?php endif; ?>
          </div>

          <form method="post" class="form-resena-libro">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <h3>Escribir una reseña</h3>
            <div class="selector-estrellas" aria-label="Calificación de 1 a 5 estrellas">
              <input type="hidden" name="calificacion" value="">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <button type="button" class="estrella-btn" data-valor="<?= $i ?>" aria-label="<?= $i ?> estrellas">★</button>
              <?php endfor; ?>
              <span class="estrella-texto">Elige una calificación</span>
            </div>
            <?php if (!$compartido): ?>
              <textarea name="texto" placeholder="Tu reseña sobre el libro" maxlength="4000"></textarea>
            <?php else: ?>
              <p class="texto-suave">En libros compartidos se registra únicamente la calificación con estrellas.</p>
            <?php endif; ?>
            <button type="submit">Publicar reseña</button>
          </form>
        </section>
      </div>
      <div class="pagina-numero" aria-hidden="true">II · Reseñas</div>
    </article>
  </div>
</body>
</html>
