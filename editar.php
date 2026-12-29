<?php
require_once "config/conexion.php";
iniciar_sesion();
requerir_sesion("login.php");

$id = (int)($_GET["id"] ?? 0);
$l = q("SELECT * FROM libros WHERE id=? AND eliminado=0", [$id])->fetch();
if (!$l) {
    render_pagina_error("Libro no encontrado", "El libro que intentas editar no existe o fue eliminado.");
}

$token = csrf_token();
$puedeEliminar = puede_eliminar_libro($l);
$prestamoActivo = q("SELECT prestado_a FROM prestamos WHERE libro_id=? AND fecha_devolucion IS NULL LIMIT 1", [$id])->fetchColumn();
$usuarios = q("SELECT id, nombre FROM usuarios WHERE estado='aprobado' ORDER BY nombre")->fetchAll();
$generosSug = sugerencias_campo("genero");
$ubicacionesSug = sugerencias_campo("ubicacion");
$errores = [];

$form = [
    "titulo" => $l["titulo"] ?? "",
    "autor" => $l["autor"] ?? "",
    "isbn" => $l["isbn"] ?? "",
    "genero" => $l["genero"] ?? "",
    "anio" => $l["anio"] ?? "",
    "informacion" => $l["informacion"] ?? "",
    "ubicacion" => $l["ubicacion"] ?? "",
    "propietario_id" => $l["propietario_id"] === null ? "" : (string)$l["propietario_id"],
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        $errores[] = "La sesión del formulario venció. Recarga la página e intenta de nuevo.";
    } elseif (isset($_POST["eliminar"])) {
        if (!$puedeEliminar) {
            $errores[] = "Solo la dueña del libro o un administrador puede eliminarlo.";
        } else {
            q("UPDATE libros SET eliminado=1 WHERE id=?", [$id]);
            registrar("eliminar", "libros", $id, $l);
            flash_set("exito", "El libro \"{$l['titulo']}\" fue movido al historial. Un administrador puede recuperarlo si fue un error.");
            header("Location: index.php");
            exit;
        }
    } else {
        foreach (array_keys($form) as $c) {
            $form[$c] = trim((string)($_POST[$c] ?? ""));
        }
        $form["isbn"] = normalizar_isbn($form["isbn"]) ?? "";

        $titulo = cortar_texto($form["titulo"], 200);
        if (!$titulo) $errores[] = "Falta el título del libro.";

        $autor = cortar_texto($form["autor"], 150);
        $genero = cortar_texto($form["genero"], 80);
        $ubicacion = cortar_texto($form["ubicacion"], 80);
        $informacion = trim($form["informacion"]) ?: null;
        $isbn = $form["isbn"] !== "" ? $form["isbn"] : null;

        if ($isbn !== null && !isbn_valido($isbn)) {
            $errores[] = "El código ISBN no es válido (revisa los dígitos).";
        } elseif ($isbn !== null) {
            $dup = q("SELECT id, titulo FROM libros WHERE isbn=? AND id<>? LIMIT 1", [$isbn, $id])->fetch();
            if ($dup) {
                $errores[] = "Ese código ISBN ya está asignado a \"{$dup['titulo']}\".";
            }
        }

        [$okAnio, $anioVal] = validar_anio($form["anio"]);
        if (!$okAnio) $errores[] = $anioVal;

        [$okDuena, $duenaId] = validar_propietario($form["propietario_id"]);
        if (!$okDuena) $errores[] = $duenaId;

        $portada = $l["portada"];
        if (!empty($_POST["quitar_portada"])) {
            $portada = null;
        }
        if (!$errores && isset($_FILES["portada"]) && ($_FILES["portada"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$okImg, $rutaImg, $errImg] = validar_portada_archivo($_FILES["portada"]);
            if (!$okImg) $errores[] = $errImg;
            else $portada = $rutaImg;
        }

        if (!$errores) {
            q("UPDATE libros SET titulo=?, autor=?, isbn=?, genero=?, anio=?, informacion=?, ubicacion=?, portada=?, propietario_id=? WHERE id=?",
              [$titulo, $autor, $isbn, $genero, $anioVal, $informacion, $ubicacion, $portada, $duenaId, $id]);
            registrar("editar", "libros", $id, $l);
            flash_set("exito", "Cambios guardados en \"$titulo\".");
            header("Location: libro.php?id=$id");
            exit;
        }
    }
}
$tienePortada = portada_disponible($l["portada"]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Editar: <?= e($l["titulo"]) ?> - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
  <script src="assets/escaner.js" defer></script>
</head>
<body>
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="libro.php?id=<?= $id ?>">&lsaquo; Volver al libro</a>
  </nav>

  <h1>Editar libro</h1>

  <?php if ($errores): ?>
    <div class="avisos" role="alert">
      <?php foreach ($errores as $err): ?>
        <div class="aviso aviso-error"><?= e($err) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="formulario-libro" data-form-libro data-libro-id="<?= $id ?>" data-solo-local="1" data-proteger-cambios>
    <input type="hidden" name="token" value="<?= e($token) ?>">

    <section class="bloque-escaner">
      <div class="bloque-escaner-texto">
        <strong>Código de barras (ISBN)</strong>
        <span class="texto-suave">Puedes escanear o escribir el ISBN para identificar este libro sin duplicados.</span>
      </div>
      <div class="escaner-manual-fila">
        <input name="isbn" value="<?= e($form["isbn"]) ?>" placeholder="ISBN (10 o 13 dígitos)" maxlength="20" inputmode="numeric" autocomplete="off">
        <button type="button" class="boton-secundario" data-buscar-isbn>Validar</button>
        <button type="button" data-escanear-form>Escanear</button>
      </div>
      <div data-estado-isbn></div>
    </section>

    <div class="campos-dos">
      <label>Título *
        <input name="titulo" value="<?= e($form["titulo"]) ?>" required maxlength="200">
      </label>
      <label>Autor
        <input name="autor" value="<?= e($form["autor"]) ?>" maxlength="150">
      </label>
    </div>

    <div class="campos-tres">
      <label>Género
        <input name="genero" list="lista-generos" value="<?= e($form["genero"]) ?>" maxlength="80">
      </label>
      <label>Año
        <input type="number" name="anio" value="<?= e($form["anio"]) ?>" min="1000" max="<?= (int)date("Y") + 2 ?>">
      </label>
      <label>Ubicación
        <input name="ubicacion" list="lista-ubicaciones" value="<?= e($form["ubicacion"]) ?>" maxlength="80">
      </label>
    </div>

    <datalist id="lista-generos">
      <?php foreach ($generosSug as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?>
    </datalist>
    <datalist id="lista-ubicaciones">
      <?php foreach ($ubicacionesSug as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?>
    </datalist>

    <label>Información / sinopsis
      <textarea name="informacion" rows="6" maxlength="10000"><?= e($form["informacion"]) ?></textarea>
    </label>

    <div class="campos-dos">
      <label>Dueña
        <select name="propietario_id">
          <option value="" <?= $form["propietario_id"] === "" ? "selected" : "" ?>>Compartido</option>
          <?php foreach ($usuarios as $u): ?>
            <option value="<?= (int)$u["id"] ?>" <?= $form["propietario_id"] == $u["id"] ? "selected" : "" ?>><?= e($u["nombre"]) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Nueva portada (JPG, PNG o WEBP, máx. 2 MB)
        <input type="file" name="portada" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-preview="vista-portada">
        <small class="aviso-archivo texto-error"></small>
      </label>
    </div>

    <div class="vista-previa-wrap">
      <img id="vista-portada" class="vista-previa-portada" src="<?= $tienePortada ? e($l["portada"]) : "" ?>" alt="Portada actual" <?= $tienePortada ? "" : "hidden" ?>>
      <?php if ($l["portada"] && !$tienePortada): ?>
        <p class="aviso aviso-aviso">La imagen de portada anterior no se encontró en la carpeta <code>uploads/</code>. Puedes subir una nueva.</p>
      <?php endif; ?>
      <?php if ($l["portada"]): ?>
        <label class="casilla-confirmar"><input type="checkbox" name="quitar_portada" value="1"> Quitar portada actual</label>
      <?php endif; ?>
    </div>

    <div class="acciones-form">
      <a class="boton boton-secundario" href="libro.php?id=<?= $id ?>">Cancelar</a>
      <button type="submit" name="guardar" value="1">Guardar cambios</button>
    </div>

    <?php if ($puedeEliminar): ?>
      <section class="zona-peligro">
        <div>
          <strong>Eliminar este libro</strong>
          <p class="texto-suave">
            Se moverá al historial (un administrador podrá recuperarlo).
            <?php if ($prestamoActivo): ?>
              <strong>Atención:</strong> actualmente está prestado a <?= e($prestamoActivo) ?>.
            <?php endif; ?>
          </p>
        </div>
        <button type="submit" name="eliminar" value="1" class="boton-peligro"
                data-confirm="¿Seguro que deseas eliminar &quot;<?= e($l["titulo"]) ?>&quot;?<?= $prestamoActivo ? " Actualmente figura como prestado a " . e($prestamoActivo) . "." : "" ?>"
                data-confirm-titulo="Eliminar libro"
                data-confirm-ok="Sí, eliminar"
                data-peligro="1">Eliminar libro</button>
      </section>
    <?php endif; ?>
  </form>
</body>
</html>
