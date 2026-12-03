# Desplegar la demo online

La demo pública usa dos servicios con plan gratuito:

- **Render**: ejecuta la aplicación a partir del `Dockerfile`.
- **Aiven**: aloja la base de datos MySQL.

## Modo demo

Con `DEMO_MODE=true` la aplicación:

- carga `database.sql` sola la primera vez que recibe una petición, si la base de datos está vacía;
- vuelve a cargar los datos de ejemplo cada `DEMO_RESET_HORAS` horas (24 por defecto), para que la demo esté limpia aunque los visitantes borren cosas;
- no deja cambiar ni borrar las tres cuentas de prueba.

## Variables de entorno

| Variable | Descripción |
| --- | --- |
| `DB_HOST`, `DB_PORT` | Servidor MySQL |
| `DB_NAME` | Base de datos (en Aiven, `defaultdb`) |
| `DB_USER`, `DB_PASS` | Usuario y contraseña |
| `DB_SSL_CA` | Contenido del certificado de la autoridad (`ca.pem`) para conectar por SSL |
| `DB_SSL_VERIFY` | `false` desactiva la comprobación del nombre del servidor (por defecto `true`) |
| `DEMO_MODE` | `true` activa el modo demo |
| `DEMO_RESET_HORAS` | Horas entre reinicios de los datos (por defecto 24) |
| `PORT` | Puerto de Apache; Render lo asigna solo |

## Pasos

1. **Aiven**:
   - En [console.aiven.io](https://console.aiven.io), crea un servicio **MySQL** con el plan **Free**.
   - Cuando esté en marcha, apunta del apartado *Connection information* el host, el puerto, el usuario y la contraseña.
   - Descarga el **CA certificate**.
2. **Render**:
   - En [dashboard.render.com](https://dashboard.render.com), elige **New → Blueprint** y selecciona este repositorio. Render lee `render.yaml`.
   - Rellena `DB_HOST`, `DB_PORT`, `DB_USER` y `DB_PASS` con los datos de Aiven.
   - En `DB_SSL_CA`, pega el contenido completo del certificado.
3. Al abrir la URL de Render, la primera petición crea las tablas y los datos de ejemplo.

En el plan gratuito, Render detiene el servicio tras 15 minutos sin visitas, así que la primera carga después de un rato tarda unos 30-60 segundos.
