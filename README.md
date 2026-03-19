# Formulario de citas - Psicología

Archivos añadidos al proyecto:

- `CitasPsi.html` — formulario de entrada (ya actualizado).
- `style.css` — estilos para el formulario.
- `config.php` — configuración de conexión a MySQL (editar credenciales).
- `submit.php` — handler PHP que valida y guarda la solicitud en la BD.
- `db_init.sql` — script SQL para crear la base de datos y la tabla.

Instrucciones rápidas:

1. Editar `config.php` y poner los valores correctos de conexión (host, user, pass).

2. Crear la base de datos y la tabla ejecutando desde un shell donde `mysql` esté disponible:

```bash
mysql -u root -p < db_init.sql
```

3. Colocar los archivos en un servidor con PHP (por ejemplo, en `htdocs` de XAMPP o en un sitio Apache/PHP). Asegúrese de que el servidor web tenga permisos para acceder a los archivos.

4. Abrir `CitasPsi.html` en el navegador (ej.: http://localhost/indeldenuevo/CitasPsi.html) y enviar una solicitud. El handler guardará los datos en la tabla `citas`.

Notas de seguridad:
- Este ejemplo usa sentencias preparadas para prevenir inyección SQL. Aún así, en producción valide y sanee más según sea necesario y use HTTPS.

Administración (CRUD) de citas:

- `admin.php` — lista las solicitudes de citas. Nota: `admin.php` requiere autenticación (use `login.php`).
- `edit.php` — formulario para asignar o quitar `fecha_cita` a una cita.
- `update.php` — handler que guarda la fecha/hora asignada.
- `delete.php` — elimina una cita.

Acceso rápido:

1. Abrir `admin.php` en su navegador (ej.: http://localhost/indeldenuevo/admin.php).
2. Hacer clic en "Asignar fecha" para abrir el editor y usar el control de fecha/hora.
3. Guardar para que la fecha se almacene en `fecha_cita`.

Si ya tiene la base de datos creada, para añadir la columna `fecha_cita` a la tabla existente puede ejecutar:

```sql
ALTER TABLE citas ADD COLUMN fecha_cita DATETIME DEFAULT NULL;
```

