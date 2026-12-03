# GestorPro

[![CI](https://github.com/derekposadas/gestorpro/actions/workflows/ci.yml/badge.svg)](https://github.com/derekposadas/gestorpro/actions/workflows/ci.yml)

Gestión de inventario y ventas para una tienda: catálogo con alertas de stock, registro de ventas, clientes, usuarios con roles y un panel con los datos del mes.

**Stack:** JavaScript (sin frameworks) · PHP 8 · MySQL · Chart.js · PHPUnit · Docker

![Panel](docs/capturas/dashboard.png)

## Qué hace

- **Panel**: ventas e ingresos del mes, ingresos de los últimos 7 días, productos más vendidos, últimas ventas y alertas de stock.
- **Productos**: alta, edición y baja, búsqueda por nombre y filtro por categoría. El stock se colorea según el mínimo de cada producto.
- **Ventas**: varias líneas por venta, detalle de cada venta y cancelación (devuelve las unidades al stock). Filtros por fechas y estado.
- **Clientes** y **usuarios** (estos, solo para administradores).
- Se adapta al móvil, con menú lateral desplegable.

| Detalle de una venta | Móvil |
|---|---|
| ![Detalle de venta](docs/capturas/detalle_venta.png) | <img src="docs/capturas/movil_dashboard.png" width="260" alt="Panel en el móvil"> |

### Roles

| | Admin | Vendedor | Almacén |
|---|:-:|:-:|:-:|
| Ver panel, catálogo, ventas y clientes | ✓ | ✓ | ✓ |
| Crear, editar y eliminar productos | ✓ | | ✓ |
| Registrar ventas y gestionar clientes | ✓ | ✓ | |
| Cancelar ventas | ✓ | | |
| Gestionar usuarios | ✓ | | |

Los permisos se comprueban en la API, no solo en la interfaz.

## Seguridad y reglas de negocio

- **Sesión obligatoria** en todos los endpoints y control de **roles** en el servidor.
- **Contraseñas con bcrypt** (`password_hash`). Las cuentas antiguas guardadas con MD5 se convierten solas la primera vez que inician sesión.
- **El total de una venta lo calcula el servidor** con los precios de la base de datos; el navegador solo envía productos y cantidades.
- **El stock no puede quedar en negativo**: la venta bloquea las filas de los productos (`SELECT … FOR UPDATE`) dentro de una transacción y se rechaza si no hay unidades suficientes.
- Consultas preparadas con PDO, validación de todos los datos de entrada y errores de integridad traducidos a mensajes claros (por ejemplo, no se puede borrar un producto que ya se ha vendido).
- Los datos se escapan antes de pintarlos en la página (sin XSS), la cookie de sesión es `HttpOnly` y `SameSite=Strict`, y la API solo acepta cuerpos JSON.
- Los errores internos se registran en el log del servidor y nunca se envían al navegador.

## Arrancar

### Con Docker (recomendado)

```bash
docker compose up -d
```

Abre http://localhost:8080. La primera vez se crea la base de datos con datos de ejemplo.

### Demo online

Pruébala en **[gestorpro-pp4u.onrender.com](https://gestorpro-pp4u.onrender.com)** con las cuentas de prueba de abajo (la primera carga puede tardar un minuto).

El modo demo (`DEMO_MODE=true`) carga los datos de ejemplo solo, los reinicia cada 24 horas y protege las cuentas de prueba. Los pasos para publicarlo gratis en Render y Aiven están en [docs/despliegue.md](docs/despliegue.md).

### Con XAMPP

1. Copia el proyecto en `C:\xampp\htdocs\gestorpro` y arranca **Apache** y **MySQL** desde el panel de XAMPP.
2. En http://localhost/phpmyadmin, pestaña **SQL**, pega el contenido de `database.sql` y pulsa **Continuar**.
3. Abre http://localhost/gestorpro.

Por defecto se conecta a MySQL en `localhost` con el usuario `root` sin contraseña, como viene XAMPP. Para otros datos, define las variables de entorno `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y `DB_PASS`.

### Cuentas de prueba

| Rol | Email | Contraseña |
|---|---|---|
| Admin | `admin@tienda.com` | `1234` |
| Vendedor | `carlos@tienda.com` | `1234` |
| Almacén | `laura@tienda.com` | `1234` |

Los usuarios nuevos necesitan una contraseña de al menos 8 caracteres.

## Tests

31 tests de integración que levantan la aplicación con el servidor de PHP y la prueban contra un MySQL real: permisos, cálculo de totales, control de stock, cancelaciones, validaciones y migración de contraseñas.

```bash
composer install
vendor/bin/phpunit
```

Por defecto usan MySQL en `127.0.0.1:3306` con `root`/`root` (se configura con `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USER` y `TEST_DB_PASS`). **Borran y vuelven a crear la base de datos `inventario_db`**, así que no los lances contra una base de datos con datos reales. Para tener un MySQL de pruebas:

```bash
docker run -d --name gestorpro-test -e MYSQL_ROOT_PASSWORD=root -p 3306:3306 mysql:8.4
```

GitHub Actions ejecuta los tests y comprueba el arranque con Docker en cada push.

## API

Todas las rutas devuelven JSON y, salvo el inicio de sesión, requieren sesión.

| Ruta | Métodos | Quién |
|---|---|---|
| `api/auth.php` | `POST` iniciar sesión · `GET` sesión actual · `DELETE` cerrar sesión | Todos |
| `api/dashboard.php` | `GET` | Todos |
| `api/productos.php` | `GET` (`?buscar=`, `?categoria=`, `?id=`) · `POST` · `PUT ?id=` · `DELETE ?id=` | Escritura: admin, almacén |
| `api/categorias.php` | `GET` | Todos |
| `api/ventas.php` | `GET` (`?desde=`, `?hasta=`, `?estado=`, `?id=`) · `POST` · `PUT ?id=` (cancelar) | Alta: admin, vendedor · Cancelar: admin |
| `api/clientes.php` | `GET` · `POST` · `PUT ?id=` · `DELETE ?id=` | Escritura: admin, vendedor |
| `api/usuarios.php` | `GET` · `POST` · `PUT ?id=` · `DELETE ?id=` | Admin |

## Estructura

```
├── index.html          Interfaz (HTML, CSS y JavaScript)
├── api/
│   ├── bootstrap.php   Configuración, conexión, sesión, permisos y validación
│   └── *.php           Un archivo por recurso
├── database.sql        Tablas y datos de ejemplo
├── tests/              Tests de integración (PHPUnit)
├── Dockerfile
└── docker-compose.yml
```

## Licencia

[MIT](LICENSE)

## Autor

**Derek Posadas Saucedo** · [Portfolio](https://derekposadas.github.io) · [GitHub](https://github.com/derekposadas)
