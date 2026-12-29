CREATE DATABASE IF NOT EXISTS biblioteca_lancheros CHARACTER SET utf8mb4;
USE biblioteca_lancheros;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  correo VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('admin','miembro') DEFAULT 'miembro',
  estado ENUM('pendiente','aprobado','rechazado') DEFAULT 'pendiente'
);
CREATE TABLE IF NOT EXISTS libros (
  id INT AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(200) NOT NULL,
  autor VARCHAR(150),
  isbn VARCHAR(20) NULL UNIQUE,
  genero VARCHAR(80),
  anio SMALLINT,
  informacion TEXT,
  portada VARCHAR(255),
  ubicacion VARCHAR(80),
  propietario_id INT NULL,
  eliminado BOOLEAN DEFAULT FALSE,
  FOREIGN KEY (propietario_id) REFERENCES usuarios(id)
);
CREATE TABLE IF NOT EXISTS lecturas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libro_id INT NOT NULL,
  usuario_id INT NOT NULL,
  estado ENUM('pendiente','leyendo','leido') DEFAULT 'pendiente',
  fecha_inicio DATE,
  fecha_fin DATE,
  FOREIGN KEY (libro_id) REFERENCES libros(id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);
CREATE TABLE IF NOT EXISTS resenas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libro_id INT NOT NULL,
  usuario_id INT NOT NULL,
  tipo ENUM('principal','relectura','miembro') NOT NULL,
  texto TEXT,
  calificacion TINYINT NOT NULL CHECK (calificacion BETWEEN 1 AND 5),
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (libro_id) REFERENCES libros(id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);
CREATE TABLE IF NOT EXISTS prestamos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libro_id INT NOT NULL,
  registrado_por INT NOT NULL,
  prestado_a VARCHAR(100) NOT NULL,
  es_externo BOOLEAN DEFAULT FALSE,
  calificacion_externa TINYINT CHECK (calificacion_externa BETWEEN 1 AND 5),
  fecha_prestamo DATE NOT NULL,
  fecha_devolucion DATE,
  FOREIGN KEY (libro_id) REFERENCES libros(id),
  FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
);
CREATE TABLE IF NOT EXISTS historial (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  accion ENUM('crear','editar','eliminar','recuperar','aprobar','rechazar') NOT NULL,
  tabla VARCHAR(50) NOT NULL,
  registro_id INT NOT NULL,
  datos_anteriores TEXT,
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);
CREATE TABLE IF NOT EXISTS sesiones (
  id VARCHAR(128) PRIMARY KEY,
  datos MEDIUMTEXT NOT NULL,
  actualizado INT UNSIGNED NOT NULL,
  INDEX idx_sesiones_actualizado (actualizado)
);
CREATE TABLE IF NOT EXISTS imagenes (
  id VARCHAR(32) PRIMARY KEY,
  mime VARCHAR(40) NOT NULL,
  datos MEDIUMBLOB NOT NULL,
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP
);
