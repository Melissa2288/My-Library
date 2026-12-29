<?php
require_once "../config/conexion.php";
iniciar_sesion();

if (!es_admin()) {
    header("Location: ../index.php");
    exit;
}
$token = csrf_token();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        flash_set("error", "La sesión del formulario venció. Recarga la página e intenta de nuevo.");
        header("Location: usuarios.php");
        exit;
    }
    $estado = $_POST["estado"] ?? "";
    $usuario = (int)($_POST["id"] ?? 0);
    if (in_array($estado, ["aprobado", "rechazado"], true) && $usuario > 0) {
        $nombreUsr = q("SELECT nombre FROM usuarios WHERE id = ?", [$usuario])->fetchColumn();
        $sql = $pdo->prepare("UPDATE usuarios SET estado = ? WHERE id = ? AND estado = 'pendiente'");
        $sql->execute([$estado, $usuario]);
        if ($sql->rowCount()) {
            registrar($estado === "aprobado" ? "aprobar" : "rechazar", "usuarios", $usuario);
            $verbo = $estado === "aprobado" ? "aprobado" : "rechazado";
            flash_set("exito", "Usuario \"$nombreUsr\" $verbo correctamente.");
        } else {
            flash_set("info", "Ese usuario ya había sido procesado.");
        }
    }
    header("Location: usuarios.php");
    exit;
}

$pendientes = q("SELECT id, nombre, correo FROM usuarios WHERE estado = 'pendiente' ORDER BY id DESC")->fetchAll();
$aprobados = q("SELECT id, nombre, correo, rol FROM usuarios WHERE estado = 'aprobado' ORDER BY nombre")->fetchAll();
$rechazados = q("SELECT id, nombre, correo FROM usuarios WHERE estado = 'rechazado' ORDER BY id DESC LIMIT 10")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Usuarios - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/tema.js"></script>
</head>
<body>
  <nav class="barra-nav">
    <a class="boton boton-secundario" href="../index.php">&lsaquo; Volver a la biblioteca</a>
  </nav>

  <h1>Gestión de usuarios</h1>
  <?= flash_html() ?>

  <h2>Solicitudes pendientes (<?= count($pendientes) ?>)</h2>
  <?php if (!$pendientes): ?>
    <p class="texto-suave">No hay solicitudes pendientes.</p>
  <?php else: ?>
    <div class="lista-tarjetas">
      <?php foreach ($pendientes as $p): ?>
        <form method="post" class="tarjeta-fila">
          <div>
            <strong><?= e($p["nombre"]) ?></strong><br>
            <small class="texto-suave"><?= e($p["correo"]) ?></small>
          </div>
          <div>
            <input type="hidden" name="id" value="<?= (int)$p["id"] ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <button type="submit" name="estado" value="aprobado"
                    data-confirm="¿Aprobar el acceso de <?= e($p["nombre"]) ?> (<?= e($p["correo"]) ?>)?"
                    data-confirm-titulo="Aprobar usuario"
                    data-confirm-ok="Sí, aprobar">Aprobar</button>
            <button type="submit" name="estado" value="rechazado" class="boton-peligro"
                    data-confirm="¿Rechazar la solicitud de <?= e($p["nombre"]) ?> (<?= e($p["correo"]) ?>)?"
                    data-confirm-titulo="Rechazar usuario"
                    data-confirm-ok="Sí, rechazar"
                    data-peligro="1">Rechazar</button>
          </div>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h2>Miembros activos (<?= count($aprobados) ?>)</h2>
  <div class="lista-tarjetas">
    <?php foreach ($aprobados as $a): ?>
      <div class="tarjeta-fila">
        <div>
          <strong><?= e($a["nombre"]) ?></strong><br>
          <small class="texto-suave"><?= e($a["correo"]) ?></small>
        </div>
        <span class="chip <?= $a["rol"] === "admin" ? "chip-duena" : "chip-suave" ?>"><?= $a["rol"] === "admin" ? "Admin" : "Miembro" ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($rechazados): ?>
    <h2>Solicitudes rechazadas recientes</h2>
    <div class="lista-tarjetas">
      <?php foreach ($rechazados as $r): ?>
        <div class="tarjeta-fila">
          <div>
            <strong><?= e($r["nombre"]) ?></strong><br>
            <small class="texto-suave"><?= e($r["correo"]) ?></small>
          </div>
          <span class="chip chip-suave">Rechazado</span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</body>
</html>
