<?php
require_once "../config/conexion.php";
iniciar_sesion();

if (!es_admin()) {
    header("Location: ../index.php");
    exit;
}

$yo = (int)$_SESSION["usuario_id"];
$token = csrf_token();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificar_csrf()) {
        flash_set("error", "La sesión del formulario venció. Recarga la página e intenta de nuevo.");
        header("Location: usuarios.php");
        exit;
    }

    $accion = $_POST["accion"] ?? "";
    $usuarioId = (int)($_POST["id"] ?? 0);

    // Compatibilidad con botones antiguos que envían estado directo
    if ($accion === "" && isset($_POST["estado"])) {
        $accion = "estado";
    }

    $objetivo = $usuarioId > 0
        ? q("SELECT id, nombre, correo, rol, estado FROM usuarios WHERE id = ? LIMIT 1", [$usuarioId])->fetch()
        : null;

    if (!$objetivo) {
        flash_set("error", "Ese usuario ya no existe.");
        header("Location: usuarios.php");
        exit;
    }

    $totalAdmins = contar_admins_aprobados();
    $esUnicoAdmin = ($objetivo["rol"] === "admin" && $objetivo["estado"] === "aprobado" && $totalAdmins <= 1);

    if ($accion === "estado") {
        $estado = $_POST["estado"] ?? "";
        if (!in_array($estado, ["aprobado", "rechazado", "pendiente"], true)) {
            flash_set("error", "Estado no válido.");
        } elseif ($esUnicoAdmin && $estado !== "aprobado") {
            flash_set("error", "No puedes desactivar ni rechazar al único administrador activo.");
        } else {
            q("UPDATE usuarios SET estado = ? WHERE id = ?", [$estado, $usuarioId]);
            if ($estado === "aprobado") {
                registrar("aprobar", "usuarios", $usuarioId, $objetivo);
                flash_set("exito", "Usuario \"{$objetivo['nombre']}\" aprobado correctamente.");
            } elseif ($estado === "rechazado") {
                registrar("rechazar", "usuarios", $usuarioId, $objetivo);
                flash_set("exito", "Usuario \"{$objetivo['nombre']}\" rechazado.");
            } else {
                registrar("editar", "usuarios", $usuarioId, $objetivo);
                flash_set("exito", "Usuario \"{$objetivo['nombre']}\" movido a pendientes.");
            }
        }
    } elseif ($accion === "editar") {
        $nombre = trim($_POST["nombre"] ?? "");
        $correo = strtolower(trim($_POST["correo"] ?? ""));
        $rol = $_POST["rol"] ?? "";
        $estado = $_POST["estado"] ?? "";
        $nuevaClave = $_POST["nueva_clave"] ?? "";

        if ($nombre === "" || mb_strlen($nombre) > 100) {
            flash_set("error", "El nombre es obligatorio (máximo 100 caracteres).");
        } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 150) {
            flash_set("error", "El correo electrónico no es válido.");
        } elseif (!in_array($rol, ["admin", "miembro"], true)) {
            flash_set("error", "Rol no válido.");
        } elseif (!in_array($estado, ["pendiente", "aprobado", "rechazado"], true)) {
            flash_set("error", "Estado no válido.");
        } elseif ($nuevaClave !== "" && strlen($nuevaClave) < 8) {
            flash_set("error", "Si cambias la contraseña, debe tener mínimo 8 caracteres.");
        } elseif ($esUnicoAdmin && ($rol !== "admin" || $estado !== "aprobado")) {
            flash_set("error", "No puedes quitar el rol de administrador ni desactivar al único administrador activo.");
        } else {
            $dup = q("SELECT id FROM usuarios WHERE LOWER(correo) = ? AND id <> ? LIMIT 1", [$correo, $usuarioId])->fetchColumn();
            if ($dup) {
                flash_set("error", "Ese correo ya lo está usando otro usuario.");
            } else {
                if ($nuevaClave !== "") {
                    q("UPDATE usuarios SET nombre = ?, correo = ?, rol = ?, estado = ?, password_hash = ? WHERE id = ?",
                      [$nombre, $correo, $rol, $estado, password_hash($nuevaClave, PASSWORD_DEFAULT), $usuarioId]);
                } else {
                    q("UPDATE usuarios SET nombre = ?, correo = ?, rol = ?, estado = ? WHERE id = ?",
                      [$nombre, $correo, $rol, $estado, $usuarioId]);
                }
                registrar("editar", "usuarios", $usuarioId, $objetivo);
                if ($usuarioId === $yo) {
                    $_SESSION["nombre"] = $nombre;
                    $_SESSION["rol"] = $rol;
                }
                $extraClave = $nuevaClave !== "" ? " (contraseña actualizada)" : "";
                flash_set("exito", "Usuario \"$nombre\" actualizado$extraClave.");
            }
        }
    } elseif ($accion === "eliminar") {
        if ($usuarioId === $yo) {
            flash_set("error", "No puedes eliminar tu propia cuenta mientras tienes la sesión abierta.");
        } elseif ($esUnicoAdmin) {
            flash_set("error", "No puedes eliminar al único administrador activo.");
        } else {
            try {
                $pdo->beginTransaction();
                // Preserva los libros convirtiéndolos en compartidos
                $librosReasignados = q("UPDATE libros SET propietario_id = NULL WHERE propietario_id = ?", [$usuarioId])->rowCount();
                // Reasigna autoría de registros de préstamos al administrador que elimina
                q("UPDATE prestamos SET registrado_por = ? WHERE registrado_por = ?", [$yo, $usuarioId]);
                // Elimina lecturas, reseñas e historial propios del usuario para liberar llaves foráneas
                q("DELETE FROM lecturas WHERE usuario_id = ?", [$usuarioId]);
                q("DELETE FROM resenas WHERE usuario_id = ?", [$usuarioId]);
                q("DELETE FROM historial WHERE usuario_id = ?", [$usuarioId]);
                q("DELETE FROM usuarios WHERE id = ?", [$usuarioId]);
                registrar("eliminar", "usuarios", $usuarioId, $objetivo);
                $pdo->commit();

                $nota = $librosReasignados > 0
                    ? " Sus $librosReasignados libro(s) pasaron a ser Compartidos."
                    : "";
                flash_set("exito", "Usuario \"{$objetivo['nombre']}\" eliminado.$nota");
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash_set("error", "No se pudo eliminar el usuario. Intenta nuevamente.");
            }
        }
    } else {
        flash_set("error", "Acción no válida.");
    }

    header("Location: usuarios.php");
    exit;
}

$pendientes = q("SELECT id, nombre, correo, rol, estado FROM usuarios WHERE estado = 'pendiente' ORDER BY id DESC")->fetchAll();
$aprobados = q("SELECT id, nombre, correo, rol, estado FROM usuarios WHERE estado = 'aprobado' ORDER BY rol ASC, nombre ASC")->fetchAll();
$rechazados = q("SELECT id, nombre, correo, rol, estado FROM usuarios WHERE estado = 'rechazado' ORDER BY id DESC")->fetchAll();
$totalAdmins = contar_admins_aprobados();

function render_editor_usuario($u, $token, $yo, $totalAdmins) {
    $esYo = ((int)$u["id"] === $yo);
    $esUnicoAdmin = ($u["rol"] === "admin" && $u["estado"] === "aprobado" && $totalAdmins <= 1);
    $librosPropios = (int)q("SELECT COUNT(*) FROM libros WHERE propietario_id = ? AND eliminado = 0", [$u["id"]])->fetchColumn();
    ?>
    <details class="editor-usuario">
      <summary class="boton boton-secundario boton-chico">Editar</summary>
      <form method="post" class="editor-usuario-form">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$u["id"] ?>">
        <input type="hidden" name="accion" value="editar">
        <div class="campos-dos">
          <label>Nombre
            <input name="nombre" value="<?= e($u["nombre"]) ?>" required maxlength="100">
          </label>
          <label>Correo
            <input type="email" name="correo" value="<?= e($u["correo"]) ?>" required maxlength="150">
          </label>
        </div>
        <div class="campos-tres">
          <label>Rol
            <select name="rol" <?= $esUnicoAdmin ? 'disabled' : '' ?>>
              <option value="miembro" <?= $u["rol"] === "miembro" ? "selected" : "" ?>>Miembro</option>
              <option value="admin" <?= $u["rol"] === "admin" ? "selected" : "" ?>>Administrador</option>
            </select>
            <?php if ($esUnicoAdmin): ?>
              <input type="hidden" name="rol" value="admin">
            <?php endif; ?>
          </label>
          <label>Estado
            <select name="estado" <?= $esUnicoAdmin ? 'disabled' : '' ?>>
              <option value="pendiente" <?= $u["estado"] === "pendiente" ? "selected" : "" ?>>Pendiente</option>
              <option value="aprobado" <?= $u["estado"] === "aprobado" ? "selected" : "" ?>>Aprobado</option>
              <option value="rechazado" <?= $u["estado"] === "rechazado" ? "selected" : "" ?>>Rechazado</option>
            </select>
            <?php if ($esUnicoAdmin): ?>
              <input type="hidden" name="estado" value="aprobado">
            <?php endif; ?>
          </label>
          <label>Nueva contraseña (opcional)
            <input type="password" name="nueva_clave" minlength="8" placeholder="Dejar vacío para no cambiar" autocomplete="new-password">
          </label>
        </div>
        <?php if ($esUnicoAdmin): ?>
          <p class="texto-suave nota-chica">Este es el único administrador activo; para cambiar su rol o desactivarlo, primero nombra otro administrador.</p>
        <?php endif; ?>
        <div class="acciones-form">
          <button type="submit">Guardar cambios</button>
        </div>
      </form>
      <?php if (!$esYo && !$esUnicoAdmin): ?>
        <form method="post" class="editor-usuario-borrar">
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <input type="hidden" name="id" value="<?= (int)$u["id"] ?>">
          <input type="hidden" name="accion" value="eliminar">
          <button type="submit" class="boton-peligro boton-chico"
                  data-confirm="¿Eliminar definitivamente a &quot;<?= e($u["nombre"]) ?>&quot; (<?= e($u["correo"]) ?>)?<?= $librosPropios > 0 ? " Sus $librosPropios libro(s) pasarán a ser Compartidos." : "" ?> Sus lecturas y reseñas también se eliminarán."
                  data-confirm-titulo="Eliminar usuario"
                  data-confirm-ok="Sí, eliminar"
                  data-peligro="1">Eliminar usuario</button>
        </form>
      <?php endif; ?>
    </details>
    <?php
}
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
  <p class="subtitulo-pagina texto-suave">Aprueba solicitudes, edita datos/roles/contraseñas o elimina cuentas. Si eliminas a alguien, sus libros pasan a ser compartidos.</p>
  <?= flash_html() ?>

  <h2>Solicitudes pendientes (<?= count($pendientes) ?>)</h2>
  <?php if (!$pendientes): ?>
    <p class="texto-suave">No hay solicitudes pendientes.</p>
  <?php else: ?>
    <div class="lista-tarjetas">
      <?php foreach ($pendientes as $p): ?>
        <article class="tarjeta-usuario">
          <div class="tarjeta-usuario-cab">
            <div>
              <strong><?= e($p["nombre"]) ?></strong><br>
              <small class="texto-suave"><?= e($p["correo"]) ?></small>
            </div>
            <div class="usuario-acciones">
              <form method="post" class="form-inline">
                <input type="hidden" name="id" value="<?= (int)$p["id"] ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <input type="hidden" name="accion" value="estado">
                <button type="submit" name="estado" value="aprobado" class="boton-chico"
                        data-confirm="¿Aprobar el acceso de <?= e($p["nombre"]) ?> (<?= e($p["correo"]) ?>)?"
                        data-confirm-titulo="Aprobar usuario"
                        data-confirm-ok="Sí, aprobar">Aprobar</button>
                <button type="submit" name="estado" value="rechazado" class="boton-peligro boton-chico"
                        data-confirm="¿Rechazar la solicitud de <?= e($p["nombre"]) ?> (<?= e($p["correo"]) ?>)?"
                        data-confirm-titulo="Rechazar usuario"
                        data-confirm-ok="Sí, rechazar"
                        data-peligro="1">Rechazar</button>
              </form>
            </div>
          </div>
          <?php render_editor_usuario($p, $token, $yo, $totalAdmins); ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h2>Miembros activos (<?= count($aprobados) ?>)</h2>
  <div class="lista-tarjetas">
    <?php foreach ($aprobados as $a): ?>
      <article class="tarjeta-usuario">
        <div class="tarjeta-usuario-cab">
          <div>
            <strong><?= e($a["nombre"]) ?></strong>
            <?php if ((int)$a["id"] === $yo): ?><span class="chip chip-suave">Tú</span><?php endif; ?>
            <br>
            <small class="texto-suave"><?= e($a["correo"]) ?></small>
          </div>
          <span class="chip <?= $a["rol"] === "admin" ? "chip-duena" : "chip-suave" ?>">
            <?= $a["rol"] === "admin" ? "Admin" : "Miembro" ?>
          </span>
        </div>
        <?php render_editor_usuario($a, $token, $yo, $totalAdmins); ?>
      </article>
    <?php endforeach; ?>
  </div>

  <?php if ($rechazados): ?>
    <h2>Solicitudes rechazadas (<?= count($rechazados) ?>)</h2>
    <div class="lista-tarjetas">
      <?php foreach ($rechazados as $r): ?>
        <article class="tarjeta-usuario">
          <div class="tarjeta-usuario-cab">
            <div>
              <strong><?= e($r["nombre"]) ?></strong><br>
              <small class="texto-suave"><?= e($r["correo"]) ?></small>
            </div>
            <div class="usuario-acciones">
              <form method="post" class="form-inline">
                <input type="hidden" name="id" value="<?= (int)$r["id"] ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <input type="hidden" name="accion" value="estado">
                <button type="submit" name="estado" value="aprobado" class="boton-chico"
                        data-confirm="¿Reactivar y aprobar a <?= e($r["nombre"]) ?>?"
                        data-confirm-titulo="Aprobar usuario"
                        data-confirm-ok="Sí, aprobar">Aprobar</button>
              </form>
              <span class="chip chip-suave">Rechazado</span>
            </div>
          </div>
          <?php render_editor_usuario($r, $token, $yo, $totalAdmins); ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</body>
</html>
