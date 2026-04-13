# Sistema de citas - Psicología

Este proyecto ahora usa un flujo autenticado para estudiantes:

- Solo usuarios con rol `alumnos` pueden crear citas.
- La autenticación se realiza de forma externa.
- La tabla `citas` ya no guarda nombre/apellidos/correo/teléfono, solo referencia a `id_usuario`.

## Archivos clave

- `db_init.sql` - esquema completo con `usuarios`, `citas`, `horarios`, etc.
- `index.php` - redirección directa al panel.
- `config.php` - configuración de base de datos y URL de login externo (`EXTERNAL_LOGIN_URL`).
- `dashboard.php` - menú principal dinámico por rol.
- `CitasPsi.php` - formulario de cita protegido por sesión (rol alumnos).
- `submit.php` - valida sesión/horario y guarda la cita.
- `admin.php` - panel de administración y gestión de horarios/citas.
- `css/modern.css` - estilo visual moderno para flujo de acceso y menú.

## Puesta en marcha rápida

1. Editar `config.php` con credenciales reales de MySQL.
2. Crear la base de datos ejecutando:

```bash
mysql -u root -p < db_init.sql
```

3. Levantar el proyecto en servidor PHP (XAMPP/Apache/Nginx+PHP).
4. Flujo esperado:
	- Abrir `index.php`.
	- Si no hay sesión local, el sistema redirige al login externo (`EXTERNAL_LOGIN_URL`).
	- Ingresa al `dashboard.php` con opciones según su rol.
	- Agenda cita en `CitasPsi.php`.

## Notas

- `CitasPsi.html` redirige automáticamente a `CitasPsi.php` por compatibilidad.
- Las consultas usan sentencias preparadas para reducir riesgo de inyección SQL.

