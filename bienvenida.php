<?php
require_once "config/conexion.php";
iniciar_sesion();
if (isset($_SESSION["usuario_id"])) { header("Location: index.php"); exit; }
$sinAdmin = !hay_admin_aprobado();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bienvenidos - Biblioteca Lancheros</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/tema.js"></script>
</head>
<body class="acceso">
  <p>Bienvenidos a la</p>
  <h1>Biblioteca Lancheros</h1>
  <p>Los libros de la casa y las historias de quienes los han leído.</p>
  <?php if ($sinAdmin): ?>
    <div class="aviso aviso-info" role="status">
      Aún no hay administrador configurado. Pulsa <strong>Crear administrador</strong> para empezar.
    </div>
    <div>
      <a class="boton" href="registro.php">Crear administrador</a>
      <a class="boton boton-secundario" href="login.php">Iniciar sesión</a>
    </div>
  <?php else: ?>
    <div>
      <a class="boton" href="login.php">Iniciar sesión</a>
      <a class="boton" href="registro.php">Registrarse</a>
    </div>
  <?php endif; ?>
</body>
</html>
