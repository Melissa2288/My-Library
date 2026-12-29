<?php
require_once "config/conexion.php";
iniciar_sesion();
requerir_sesion("login.php");

$token = csrf_token();
$usuarios = q("SELECT id, nombre FROM usuarios WHERE estado='aprobado' ORDER BY nombre")->fetchAll();
$generosSug = sugerencias_campo("genero");
$ubicacionesSug = sugerencias_campo("ubicacion");
$errores = [];
$yaEnviado = false;

$form = [
    "isbn" => normalizar_isbn($_GET["isbn"] ?? "") ?? "",
    "titulo" => "",
    "autor" => "",
    "genero" => "",
    "anio" => "",
    "informacion" => "",
    "ubicacion" => "",
    "propietario_id" => (string)$_SESSION["usuario_id"],
    "portada_url" => "",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $yaEnviado = true;
    foreach (["titulo", "autor", "genero", "anio", "informacion", "ubicacion", "propietario_id", "portada_url"] as $c) {
        $form[$c] = trim((string)($_POST[$c] ?? ""));
    }
    $form["isbn"] = normalizar_isbn($_POST["isbn"] ?? "") ?? "";

    if (!verificar_csrf()) {
        $errores[] = "La sesión del formulario venció. Vuelve a intentar guardar.";
    }

    $titulo = cortar_texto($form["titulo"], 200);
    if (!$titulo) {
        $errores[] = "Falta el título del libro.";
    }

    $autor = cortar_texto($form["autor"], 150);
    $genero = cortar_texto($form["genero"], 80);
    $ubicacion = cortar_texto($form["ubicacion"], 80);
    $informacion = trim($form["informacion"]) ?: null;
    $isbn = $form["isbn"] !== "" ? $form["isbn"] : null;

    if ($isbn !== null && !isbn_valido($isbn)) {
        $errores[] = "El código ISBN no es válido (revisa si algún dígito está mal escrito o vuelve a escanear).";
    } elseif ($isbn !== null) {
        $dup = q("SELECT id, titulo, eliminado FROM libros WHERE isbn = ? LIMIT 1", [$isbn])->fetch();
        if ($dup) {
            $errores[] = $dup["eliminado"]
                ? "Ese ISBN pertenece al libro eliminado \"{$dup['titulo']}\". Un administrador puede recuperarlo en Historial."
                : "Ya existe un libro registrado con ese ISBN: \"{$dup['titulo']}\".";
        }
    } else {
        // Aviso suave por posible duplicado de título + autor
        $dupTitulo = q("SELECT id, titulo FROM libros WHERE eliminado = 0 AND LOWER(titulo) = LOWER(?) AND (LOWER(COALESCE(autor,'')) = LOWER(?)) LIMIT 1",
                       [$titulo ?? "", $autor ?? ""])->fetch();
        if ($dupTitulo && empty($_POST["confirmar_duplicado"])) {
            $errores[] = "Ya existe un libro llamado \"{$dupTitulo['titulo']}\" del mismo autor. Si es una edición diferente, vuelve a guardarlo marcando la casilla de confirmación.";
        }
    }

    [$okAnio, $anioVal] = validar_anio($form["anio"]);
    if (!$okAnio) $errores[] = $anioVal;

    [$okDuena, $duenaId] = validar_propietario($form["propietario_id"]);
    if (!$okDuena) $errores[] = $duenaId;

    $portada = null;
    if (!$errores) {
        $tieneArchivo = isset($_FILES["portada"]) && ($_FILES["portada"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($tieneArchivo) {
            [$okImg, $rutaImg, $errImg] = validar_portada_archivo($_FILES["portada"]);
            if (!$okImg) $errores[] = $errImg;
            else $portada = $rutaImg;
        } elseif ($form["portada_url"] !== "") {
            [$okUrl, $rutaUrl] = descargar_portada_url($form["portada_url"]);
            if ($okUrl) $portada = $rutaUrl;
            // Si falla la descarga automática de portada externa, permitimos guardar el libro sin romper el flujo
        }
    }

    if (!$errores) {
        try {
            $pdo->beginTransaction();
            $sql = $pdo->prepare("INSERT INTO libros (titulo, autor, isbn, genero, anio, informacion, portada, ubicacion, propietario_id) VALUES (?,?,?,?,?,?,?,?,?)");
            $sql->execute([$titulo, $autor, $isbn, $genero, $anioVal, $informacion, $portada, $ubicacion, $duenaId]);
            $nuevoId = (int)$pdo->lastInsertId();
            registrar("crear", "libros", $nuevoId);
            $pdo->commit();
            flash_set("exito", "¡Libro \"$titulo\" guardado correctamente!");
            header("Location: libro.php?id=$nuevoId");
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($ex->getCode() == 23000) {
                $errores[] = "Ese código ISBN ya está registrado en la biblioteca.";
            } else {
                $errores[] = "No se pudo guardar el libro. Revisa los datos e intenta de nuevo.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Agregar libro - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
  <script src="assets/escaner.js" defer></script>
</head>
<body>
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="index.php">&lsaquo; Volver a la biblioteca</a>
  </nav>

  <h1>Agregar libro</h1>

  <?= flash_html() ?>

  <?php if ($errores): ?>
    <div class="avisos" role="alert">
      <?php foreach ($errores as $err): ?>
        <div class="aviso aviso-error"><?= e($err) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="formulario-libro" data-form-libro data-proteger-cambios <?= $yaEnviado ? 'data-ya-enviado="1"' : '' ?>>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="portada_url" value="<?= e($form["portada_url"]) ?>">

    <section class="bloque-escaner">
      <div class="bloque-escaner-texto">
        <strong>¿Tienes el libro en la mano?</strong>
        <span class="texto-suave">Escanea su código de barras para llenar título, autor, año, sinopsis y portada automáticamente.</span>
      </div>
      <div class="escaner-manual-fila">
        <input name="isbn" value="<?= e($form["isbn"]) ?>" placeholder="ISBN (10 o 13 dígitos)" maxlength="20" inputmode="numeric" autocomplete="off">
        <button type="button" class="boton-secundario" data-buscar-isbn>Buscar ISBN</button>
        <button type="button" data-escanear-form>Escanear cámara</button>
      </div>
      <div data-estado-isbn></div>
    </section>

    <div class="campos-dos">
      <label>Título *
        <input name="titulo" value="<?= e($form["titulo"]) ?>" placeholder="Ej: Los Juegos del Hambre" required maxlength="200">
      </label>
      <label>Autor
        <input name="autor" value="<?= e($form["autor"]) ?>" placeholder="Ej: Suzanne Collins" maxlength="150">
      </label>
    </div>

    <div class="campos-tres">
      <label>Género
        <input name="genero" list="lista-generos" value="<?= e($form["genero"]) ?>" placeholder="Ej: Fantasía" maxlength="80">
      </label>
      <label>Año de publicación
        <input type="number" name="anio" value="<?= e($form["anio"]) ?>" placeholder="Ej: 2015" min="1000" max="<?= (int)date("Y") + 2 ?>">
      </label>
      <label>Ubicación (repisa)
        <input name="ubicacion" list="lista-ubicaciones" value="<?= e($form["ubicacion"]) ?>" placeholder="Ej: Repisa 1 de librería 2" maxlength="80">
      </label>
    </div>

    <datalist id="lista-generos">
      <?php foreach ($generosSug as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?>
    </datalist>
    <datalist id="lista-ubicaciones">
      <?php foreach ($ubicacionesSug as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?>
    </datalist>

    <label>Información / sinopsis
      <textarea name="informacion" placeholder="Resumen o datos del libro…" rows="5" maxlength="10000"><?= e($form["informacion"]) ?></textarea>
    </label>

    <div class="campos-dos">
      <label>¿De quién es este libro?
        <select name="propietario_id">
          <option value="" <?= $form["propietario_id"] === "" ? "selected" : "" ?>>Compartido (toda la familia)</option>
          <?php foreach ($usuarios as $u): ?>
            <option value="<?= (int)$u["id"] ?>" <?= $form["propietario_id"] == $u["id"] ? "selected" : "" ?>><?= e($u["nombre"]) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Portada (JPG, PNG o WEBP, máx. 2 MB)
        <input type="file" name="portada" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-preview="vista-portada">
        <small class="aviso-archivo texto-error"></small>
      </label>
    </div>

    <div class="vista-previa-wrap">
      <img id="vista-portada" class="vista-previa-portada" src="<?= e($form["portada_url"]) ?>" alt="Vista previa de portada" <?= $form["portada_url"] ? "" : "hidden" ?>>
    </div>

    <?php if ($errores && !$form["isbn"] && str_contains(implode(" ", $errores), "mismo autor")): ?>
      <label class="casilla-confirmar">
        <input type="checkbox" name="confirmar_duplicado" value="1"> Confirmo que es una edición diferente y quiero registrarlo igual.
      </label>
    <?php endif; ?>

    <div class="acciones-form">
      <a class="boton boton-secundario" href="index.php">Cancelar</a>
      <button type="submit">Guardar libro</button>
    </div>
  </form>
</body>
</html>
