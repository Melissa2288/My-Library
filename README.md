# Biblioteca Lancheros

Catálogo familiar de libros en PHP + MySQL con:
- Escáner de código de barras (ISBN) desde cámara, foto o lector USB con autocompletado desde Google Books / Open Library.
- Lector en pantalla completa con animación 3D de libro abriéndose (información y reseñas).
- Prevención de errores humanos (validación ISBN, detección de duplicados, confirmaciones, protección contra doble envío, `data-proteger-cambios` y mensajes flash).
- Compatibilidad tanto con **XAMPP local** como con **Vercel (`vercel-php`) + MySQL en la nube**.

---

## Despliegue en GitHub + Vercel

### 1. Subir el proyecto a GitHub
Crea un repositorio vacío en [GitHub](https://github.com/new) (por ejemplo `biblioteca-lancheros`) y luego ejecuta en esta carpeta:

```bash
git remote add origin https://github.com/TU_USUARIO/biblioteca-lancheros.git
git branch -M main
git push -u origin main
```

### 2. Crear una base de datos MySQL en la nube (gratis)
Vercel no incluye MySQL, así que necesitas un proveedor compatible con MySQL (ambos ofrecen plan gratuito y HTTPS/TLS):
- **TiDB Cloud Serverless** (`tidbcloud.com`, puerto `4000`, `DB_SSL=1`), o
- **Aiven for MySQL** (`aiven.io`, `DB_SSL=1`).

Luego importa el archivo [`database/schema.sql`](database/schema.sql) en esa base de datos (esto crea también las tablas `sesiones` e `imagenes` usadas en Vercel para que los inicios de sesión y portadas subidas no se pierdan).

> **Consejo para el primer usuario admin:** después de registrarte desde la web (`registro.php`), aprueba tu cuenta ejecutando en el panel SQL de tu base en la nube:
> ```sql
> UPDATE usuarios SET rol = 'admin', estado = 'aprobado' WHERE correo = 'tu-correo@ejemplo.com';
> ```

### 3. Importar en Vercel
1. Entra a [Vercel](https://vercel.com/new) → **Add New Project** → selecciona tu repositorio de GitHub.
2. Antes de hacer clic en **Deploy**, abre **Environment Variables** y agrega:
   - `DB_HOST`
   - `DB_PORT` (ej. `4000` en TiDB Cloud, o el puerto que indique tu proveedor)
   - `DB_NAME` (`biblioteca_lancheros` o el nombre de tu BD)
   - `DB_USER`
   - `DB_PASS`
   - `DB_SSL` = `1`
3. Pulsa **Deploy**. Vercel generará tu dominio `https://tu-proyecto.vercel.app` con HTTPS (esto además habilita la **cámara en vivo** del escáner desde el celular).

### Notas de funcionamiento en Vercel
- `vercel.json` usa **un único punto de entrada** (`api/router.php`) con `vercel-php@0.7.4` (PHP 8.3) para no exceder el límite de funciones del plan Hobby.
- `/assets/` y `/uploads/` se sirven directo desde el CDN de Vercel.
- En Vercel, las **sesiones** se guardan automáticamente en la tabla `sesiones` y las **portadas nuevas** en la tabla `imagenes` (servidas por `api/portada.php?id=...`).
- En **XAMPP local** (`localhost`), todo sigue funcionando igual sin variables de entorno.
