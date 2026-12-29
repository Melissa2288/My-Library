<?php
require_once "config/conexion.php";
iniciar_sesion();
if (isset($_SESSION["usuario_id"])) { header("Location: index.php"); exit; }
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
  <div>
    <a class="boton" href="login.php">Iniciar sesión</a>
    <a class="boton" href="registro.php">Registrarse</a>
  </div>
</body>
</html>
