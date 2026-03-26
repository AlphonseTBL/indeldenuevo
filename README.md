# Sistema de citas - Psicología

Este proyecto ahora usa un flujo autenticado para estudiantes:

- Solo usuarios con rol `estudiante` pueden crear citas.
- El registro valida matrícula contra la tabla `estudiantes` precargada.
- La tabla `citas` ya no guarda nombre/apellidos/correo/teléfono, solo referencia a `id_usuario`.

## Archivos clave

- `db_init.sql` - esquema completo con `usuarios`, `estudiantes`, `citas`, `horarios`, etc.
- `register.php` - registro público de estudiantes (requiere matrícula existente).
- `login.php` - autenticación para estudiantes y staff.
- `index.php` - portada de acceso con opciones de iniciar sesión y registro.
- `dashboard.php` - menú principal dinámico por rol.
- `CitasPsi.php` - formulario de cita protegido por sesión (rol estudiante).
- `submit.php` - valida sesión/horario y guarda la cita.
- `admin.php` - panel de administración y gestión de horarios/citas.
- `css/modern.css` - estilo visual moderno para flujo de acceso y menú.

## Puesta en marcha rápida

1. Editar `config.php` con credenciales reales de MySQL.
2. Crear la base de datos ejecutando:

```bash
mysql -u root -p < db_init.sql
```

3. Precargar catálogo de estudiantes en `estudiantes` (paso obligatorio para que el registro funcione):

```sql
INSERT INTO estudiantes (matricula, nombre, apellidos, carrera)
VALUES
('A0001','Ana','Pérez','Psicología'),
('A0002','Luis','Ramírez','Psicología');
```

4. Levantar el proyecto en servidor PHP (XAMPP/Apache/Nginx+PHP).
5. Flujo esperado:
	- Abrir `index.php`.
	- Estudiante crea cuenta en `register.php` con matrícula válida.
	- Inicia sesión en `login.php`.
	- Ingresa al `dashboard.php` con opciones según su rol.
	- Agenda cita en `CitasPsi.php`.

## Notas

- `CitasPsi.html` redirige automáticamente a `CitasPsi.php` por compatibilidad.
- Las consultas usan sentencias preparadas para reducir riesgo de inyección SQL.

