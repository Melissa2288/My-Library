<?php
require_once "config/conexion.php";
iniciar_sesion();
if (isset($_SESSION["usuario_id"])) { header("Location: index.php"); exit; }

$msg = "";
$tipo = "error";
$nombre = "";
$correo = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nombre = trim($_POST["nombre"] ?? "");
    $correo = strtolower(trim($_POST["correo"] ?? ""));
    $clave  = $_POST["clave"] ?? "";
    $clave2 = $_POST["clave2"] ?? "";

    if ($nombre === "" || mb_strlen($nombre) > 100) {
        $msg = "Escribe tu nombre (máximo 100 caracteres).";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $msg = "El correo electrónico no parece válido.";
    } elseif (strlen($clave) < 8) {
        $msg = "La contraseña debe tener al menos 8 caracteres.";
    } elseif ($clave !== $clave2) {
        $msg = "Las dos contraseñas no coinciden. Revísalas antes de enviar.";
    } else {
        try {
            $sql = $pdo->prepare("INSERT INTO usuarios (nombre, correo, password_hash) VALUES (?, ?, ?)");
            $sql->execute([$nombre, $correo, password_hash($clave, PASSWORD_DEFAULT)]);
            $tipo = "exito";
            $msg = "Solicitud enviada. Espera la aprobación del administrador para ingresar.";
            $nombre = "";
            $correo = "";
        } catch (PDOException $ex) {
            $msg = $ex->getCode() == 23000 ? "Ese correo ya está registrado. Intenta iniciar sesión." : "No se pudo registrar. Intenta de nuevo.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Registro - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
</head>
<body class="acceso">
  <h1>Crear cuenta</h1>
  <?php if ($msg): ?>
    <div class="aviso aviso-<?= $tipo ?>" role="<?= $tipo === "error" ? "alert" : "status" ?>"><?= e($msg) ?></div>
  <?php endif; ?>
  <form method="post">
    <label>Nombre
      <input name="nombre" value="<?= e($nombre) ?>" autocomplete="name" required maxlength="100">
    </label>
    <label>Correo
      <input type="email" name="correo" value="<?= e($correo) ?>" autocomplete="email" required maxlength="150">
    </label>
    <label>Contraseña (mínimo 8 caracteres)
      <input type="password" name="clave" autocomplete="new-password" required minlength="8">
    </label>
    <label>Repite la contraseña
      <input type="password" name="clave2" autocomplete="new-password" required minlength="8">
    </label>
    <button type="submit">Registrarme</button>
  </form>
  <p class="acceso-enlaces">
    <a href="login.php">Volver a ingresar</a> · <a href="bienvenida.php">Inicio</a>
  </p>
</body>
</html>
