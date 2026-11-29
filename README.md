# EduPro Química

## Desarrollo local

1. Inicia Apache y MySQL en XAMPP.
2. Importa `database/schema.sql` en phpMyAdmin. En una instalación XAMPP local, el catálogo usa `127.0.0.1`, base `edupro_quimica`, usuario `root` y contraseña vacía por defecto.
3. Abre `http://localhost/Cursos.com.mx/index.html`.
4. Instala dependencias con `npm ci`, compila la interfaz React con `npm run build:react` y abre Administración → **Catálogo React + BD**.
5. Inicia sesión con una cuenta cuyo rol sea `admin` para crear, editar y eliminar cursos. La lectura del catálogo es pública; las escrituras requieren sesión administrativa y token CSRF.

Para cambiar la conexión, define `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y `DB_PASSWORD` en el entorno del servidor. No guardes contraseñas de base de datos en archivos públicos.

## Pruebas

- `npm test`: pruebas de componentes React e integración de PubChem con `fetch` simulado.
- `C:\xampp\php\php.exe tests\php\CourseRepositoryTest.php`: prueba de integración CRUD contra la base `edupro_quimica`; el test usa una transacción y revierte sus cambios.
