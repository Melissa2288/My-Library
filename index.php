<?php
require_once "config/conexion.php";
iniciar_sesion();
requerir_sesion("bienvenida.php");

$q = trim($_GET["q"] ?? "");
$dueno = $_GET["dueno"] ?? "";
$generoFiltro = trim($_GET["genero"] ?? "");
$filtrando = $q !== "" || $dueno !== "" || $generoFiltro !== "";

$base = "SELECT l.*, u.nombre AS duena,
         (SELECT ROUND(AVG(r.calificacion), 1) FROM resenas r WHERE r.libro_id = l.id) AS promedio,
         (SELECT p.prestado_a FROM prestamos p WHERE p.libro_id = l.id AND p.fecha_devolucion IS NULL ORDER BY p.id DESC LIMIT 1) AS prestado_a
         FROM libros l
         LEFT JOIN usuarios u ON u.id = l.propietario_id
         WHERE l.eliminado = 0";
$sql = $base;
$params = [];

if ($q !== "") {
    $qIsbn = normalizar_isbn($q);
    $sql .= " AND (l.titulo LIKE ? OR l.autor LIKE ? OR l.genero LIKE ?";
    array_push($params, "%$q%", "%$q%", "%$q%");
    if ($qIsbn) {
        $sql .= " OR l.isbn LIKE ?";
        $params[] = "%$qIsbn%";
    }
    $sql .= ")";
}
if ($generoFiltro !== "") {
    $sql .= " AND l.genero = ?";
    $params[] = $generoFiltro;
}
if ($dueno === "compartido") {
    $sql .= " AND l.propietario_id IS NULL";
} elseif ($dueno !== "" && ctype_digit((string)$dueno)) {
    $sql .= " AND l.propietario_id = ?";
    $params[] = (int)$dueno;
}

$libros = q($sql . " ORDER BY l.titulo", $params)->fetchAll();
$populares = q($base . " ORDER BY (SELECT COUNT(*) FROM lecturas x WHERE x.libro_id = l.id AND x.estado = 'leido') DESC, l.id DESC LIMIT 10")->fetchAll();
$generos = q("SELECT DISTINCT genero FROM libros WHERE eliminado = 0 AND genero IS NOT NULL AND genero <> '' ORDER BY genero LIMIT 14")->fetchAll();
$usuarios = q("SELECT id, nombre FROM usuarios WHERE estado='aprobado' ORDER BY nombre")->fetchAll();
$token = csrf_token();

function tarjeta($l) {
    $tienePortada = portada_disponible($l["portada"]);
    ?>
  <a class="tomo" href="libro.php?id=<?= (int)$l["id"] ?>" data-libro-id="<?= (int)$l["id"] ?>" data-titulo="<?= e($l["titulo"]) ?>">
    <span class="cubierta">
      <?php if ($tienePortada): ?>
        <img src="<?= e($l["portada"]) ?>" alt="Portada de <?= e($l["titulo"]) ?>" data-titulo="<?= e($l["titulo"]) ?>" loading="lazy">
      <?php else: ?>
        <span class="sin"><?= e($l["titulo"]) ?></span>
      <?php endif; ?>
      <?php if (!empty($l["prestado_a"])): ?>
        <span class="insignia-prestado" title="Prestado a <?= e($l["prestado_a"]) ?>">Prestado</span>
      <?php endif; ?>
    </span>
    <strong><?= e($l["titulo"]) ?></strong>
    <span class="autor"><?= e($l["autor"] ?: "Sin autor") ?></span>
    <small>
      <?= e($l["duena"] ?? "Compartido") ?>
      <?php if (!empty($l["promedio"])): ?>
        · <span class="estrellas-mini">★ <?= e($l["promedio"]) ?></span>
      <?php endif; ?>
    </small>
  </a>
<?php } ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
  <script src="assets/escaner.js" defer></script>
  <script src="assets/lector-libro.js" defer></script>
</head>
<body class="inicio"
      data-csrf="<?= e($token) ?>"
      data-usuario-id="<?= (int)$_SESSION["usuario_id"] ?>"
      data-usuarios="<?= e(json_encode($usuarios, JSON_UNESCAPED_UNICODE)) ?>">
  <nav class="columna" aria-label="Navegación principal">
    <a href="index.php">Inicio</a>
    <a href="agregar.php">Agregar libro</a>
    <button type="button" class="nav-escaner" data-abrir-escaner="catalogo">Escanear ISBN</button>
    <?php if (es_admin()): ?>
      <a href="admin/usuarios.php">Usuarios</a>
      <a href="admin/historial.php">Historial</a>
    <?php endif; ?>
    <a class="salir" href="logout.php">Cerrar sesión</a>
  </nav>

  <main>
    <header>
      <h1>Biblioteca Lancheros</h1>
      <p>Bienvenida a casa, <?= e($_SESSION["nombre"]) ?></p>
    </header>

    <?= flash_html() ?>

    <form class="buscador" method="get" action="index.php">
      <input name="q" value="<?= e($q) ?>" placeholder="Buscar por título, autor, género o ISBN" aria-label="Buscar libros">
      <select name="dueno" aria-label="Filtrar por dueña">
        <option value="">Todos</option>
        <option value="compartido" <?= $dueno === "compartido" ? "selected" : "" ?>>Compartidos</option>
        <?php foreach ($usuarios as $u): ?>
          <option value="<?= (int)$u["id"] ?>" <?= $dueno == $u["id"] ? "selected" : "" ?>><?= e($u["nombre"]) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit">Buscar</button>
      <button type="button" class="boton-secundario" data-abrir-escaner="catalogo" title="Escanear código de barras de un libro">Escanear</button>
      <?php if ($filtrando): ?>
        <a class="boton boton-secundario" href="index.php">Limpiar</a>
      <?php endif; ?>
    </form>

    <div class="generos" aria-label="Filtrar por género">
      <a href="index.php" class="<?= $generoFiltro === "" && !$filtrando ? "activo" : "" ?>"><i></i>Todos</a>
      <?php foreach ($generos as $g): ?>
        <a href="index.php?genero=<?= urlencode($g["genero"]) ?>" class="<?= $generoFiltro === $g["genero"] ? "activo" : "" ?>"><i></i><?= e($g["genero"]) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if (!$filtrando && $populares): ?>
      <div class="titulo">
        <h2>Populares en la familia</h2>
        <span>
          <button type="button" aria-label="Anterior" onclick="carrusel.scrollBy({left:-340,behavior:'smooth'})">&lsaquo;</button>
          <button type="button" aria-label="Siguiente" onclick="carrusel.scrollBy({left:340,behavior:'smooth'})">&rsaquo;</button>
        </span>
      </div>
      <div class="fila" id="carrusel"><?php foreach ($populares as $l) tarjeta($l); ?></div>

      <section class="destacado">
        <div class="pila" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
        <div>
          <h2>Nuestra colección</h2>
          <p>Los libros de la casa, sus historias y lo que cada quien pensó al leerlos. Haz clic en cualquier libro para abrirlo.</p>
          <a class="boton" href="#coleccion">Ver todo</a>
        </div>
        <ul>
          <li><a href="index.php?dueno=compartido">Libros compartidos</a></li>
          <li><a href="index.php?dueno=<?= (int)$_SESSION["usuario_id"] ?>">Mis libros</a></li>
          <li><a href="agregar.php">Sumar un libro nuevo</a></li>
        </ul>
      </section>
    <?php endif; ?>

    <h2 id="coleccion">
      <?php if ($generoFiltro !== ""): ?>
        Género: <?= e($generoFiltro) ?>
      <?php elseif ($filtrando): ?>
        Resultados (<?= count($libros) ?>)
      <?php else: ?>
        Toda la colección
      <?php endif; ?>
    </h2>
    <div class="rejilla">
      <?php foreach ($libros as $l) tarjeta($l); ?>
    </div>
    <?php if (!$libros): ?>
      <div class="vacio">
        <p>No encontramos libros con ese filtro.</p>
        <p>
          <?php if ($filtrando): ?><a class="boton boton-secundario" href="index.php">Ver toda la colección</a><?php endif; ?>
          <a class="boton" href="agregar.php<?= $q !== "" && normalizar_isbn($q) && isbn_valido(normalizar_isbn($q)) ? "?isbn=" . urlencode(normalizar_isbn($q)) : "" ?>">Agregar un libro</a>
        </p>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
