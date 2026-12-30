<?php
require_once "config/conexion.php";
iniciar_sesion();
if (isset($_SESSION["usuario_id"])) { header("Location: index.php"); exit; }

$msg = "";
$correo = "";
$sinAdmin = !hay_admin_aprobado();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $correo = strtolower(trim($_POST["correo"] ?? ""));
    $clave = $_POST["clave"] ?? "";

    $sql = $pdo->prepare("SELECT * FROM usuarios WHERE LOWER(correo) = ?");
    $sql->execute([$correo]);
    $u = $sql->fetch();

    if (!$u || !password_verify($clave, $u["password_hash"])) {
        $msg = "Correo o contraseña incorrectos. Revisa si hay algún error de escritura.";
    } elseif ($u["estado"] === "pendiente") {
        $msg = "Tu cuenta aún está pendiente de aprobación por el administrador.";
    } elseif ($u["estado"] !== "aprobado") {
        $msg = "Tu solicitud de acceso no fue aprobada.";
    } else {
        session_regenerate_id(true);
        $_SESSION["usuario_id"] = $u["id"];
        $_SESSION["nombre"] = $u["nombre"];
        $_SESSION["rol"] = $u["rol"];
        header("Location: index.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ingresar - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
</head>
<body class="acceso">
  <h1>Iniciar sesión</h1>
  <?php if ($sinAdmin): ?>
    <div class="aviso aviso-info" role="status">
      No hay administrador creado todavía. <a href="registro.php"><strong>Crea la primera cuenta aquí</strong></a>.
    </div>
  <?php endif; ?>
  <?php if ($msg): ?>
    <div class="aviso aviso-error" role="alert"><?= e($msg) ?></div>
  <?php endif; ?>
  <form method="post">
    <label>Correo
      <input type="email" name="correo" value="<?= e($correo) ?>" autocomplete="email" required maxlength="150">
    </label>
    <label>Contraseña
      <input type="password" name="clave" autocomplete="current-password" required>
    </label>
    <button type="submit">Ingresar</button>
  </form>
  <p class="acceso-enlaces">
    <a href="registro.php">Crear cuenta</a> · <a href="bienvenida.php">Inicio</a>
  </p>
</body>
</html>
