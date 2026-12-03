<?php
// ============================================
// Base común de la API: configuración, conexión, sesión,
// respuestas JSON, control de acceso y validación.
// ============================================

declare(strict_types=1);

// Configuración: variables de entorno o, si no existen, los valores de XAMPP
function env(string $name, string $default): string
{
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'inventario_db'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
// Certificado de la autoridad (PEM) para conectar por SSL, p. ej. con Aiven
define('DB_SSL_CA', env('DB_SSL_CA', ''));

// Modo demo: carga los datos de ejemplo si faltan y los reinicia cada DEMO_RESET_HORAS
define('DEMO_MODE', filter_var(env('DEMO_MODE', 'false'), FILTER_VALIDATE_BOOLEAN));
define('DEMO_RESET_HORAS', max(1, (int)env('DEMO_RESET_HORAS', '24')));
define('DEMO_SQL', env('DEMO_SQL', __DIR__ . '/../database.sql'));

const ROLES = ['admin', 'vendedor', 'almacen'];

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Cualquier error no controlado se registra en el log del servidor
// y el cliente recibe un mensaje genérico, sin detalles internos.
set_exception_handler(function (Throwable $e): void {
    error_log('[GestorPro] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['error' => 'Error interno del servidor']);
});

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $opciones = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (DB_SSL_CA !== '') {
            $opciones[PDO::MYSQL_ATTR_SSL_CA] = ruta_certificado(DB_SSL_CA);
            // Comprueba que el certificado del servidor corresponde a DB_HOST (DB_SSL_VERIFY=false lo desactiva)
            $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = filter_var(env('DB_SSL_VERIFY', 'true'), FILTER_VALIDATE_BOOLEAN);
        }
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
        } catch (PDOException $e) {
            error_log('[GestorPro] Conexión fallida: ' . $e->getMessage());
            responder(['error' => 'No se puede conectar con la base de datos'], 503);
        }
        if (DEMO_MODE) {
            preparar_demo($pdo);
        }
    }
    return $pdo;
}

// PDO necesita el certificado en un fichero: se guarda una vez en el directorio temporal
function ruta_certificado(string $pem): string
{
    $ruta = sys_get_temp_dir() . '/gestorpro-ca-' . md5($pem) . '.pem';
    if (!is_file($ruta)) {
        file_put_contents($ruta, str_replace('\\n', "\n", $pem), LOCK_EX);
    }
    return $ruta;
}

// ---------- Modo demo ----------

const CUENTAS_DEMO = ['admin@tienda.com', 'carlos@tienda.com', 'laura@tienda.com'];
const TABLAS_DEMO = ['venta_detalles', 'ventas', 'productos', 'categorias', 'clientes', 'usuarios', 'demo_estado'];

// Carga database.sql si la base de datos está vacía o si la última carga es
// más antigua que DEMO_RESET_HORAS. Un bloqueo con nombre evita que dos
// peticiones simultáneas la carguen a la vez.
function preparar_demo(PDO $pdo): void
{
    if (!demo_caducada($pdo)) {
        return;
    }
    $pdo->query("SELECT GET_LOCK('gestorpro_demo', 30)")->fetchColumn();
    try {
        if (demo_caducada($pdo)) {
            cargar_datos_demo($pdo);
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('gestorpro_demo')")->fetchColumn();
    }
}

function demo_caducada(PDO $pdo): bool
{
    try {
        $cargado = $pdo->query('SELECT cargado_en FROM demo_estado WHERE id = 1')->fetchColumn();
    } catch (PDOException) {
        return true; // la tabla aún no existe
    }
    if ($cargado === false) {
        return true;
    }
    $limite = $pdo->query('SELECT NOW() - INTERVAL ' . DEMO_RESET_HORAS . ' HOUR')->fetchColumn();
    return $cargado < $limite;
}

function cargar_datos_demo(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (TABLAS_DEMO as $tabla) {
        $pdo->exec("DROP TABLE IF EXISTS `$tabla`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    foreach (sentencias_sql((string)file_get_contents(DEMO_SQL)) as $sentencia) {
        $pdo->exec($sentencia);
    }
    $pdo->exec('CREATE TABLE demo_estado (id TINYINT PRIMARY KEY, cargado_en DATETIME NOT NULL)');
    $pdo->exec('INSERT INTO demo_estado VALUES (1, NOW())');
    error_log('[GestorPro] Datos de la demo cargados');
}

// Divide el script en sentencias. Se omiten los comentarios y las líneas
// CREATE DATABASE / USE, porque la demo usa la base de datos de DB_NAME.
function sentencias_sql(string $sql): array
{
    $lineas = [];
    foreach (preg_split('/\R/', $sql) as $linea) {
        $linea = preg_replace('/\s--\s.*$/', '', $linea); // comentario al final de la línea
        $limpia = trim($linea);
        if ($limpia === '' || str_starts_with($limpia, '--')
            || preg_match('/^(CREATE DATABASE|USE)\b/i', $limpia)) {
            continue;
        }
        $lineas[] = $linea;
    }
    $sentencias = preg_split('/;\s*$/m', implode("\n", $lineas));
    return array_values(array_filter(array_map('trim', $sentencias), fn ($s) => $s !== ''));
}

function responder(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function error_api(string $mensaje, int $status = 400): never
{
    responder(['error' => $mensaje], $status);
}

function metodo(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function id_param(): int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        error_api('Falta un id válido');
    }
    return $id;
}

// Cuerpo JSON de la petición. Exigir application/json impide que otra web
// envíe la petición con un formulario normal (protección CSRF).
function leer_json(): array
{
    $tipo = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($tipo, 'application/json') !== 0) {
        error_api('Se esperaba un cuerpo JSON', 415);
    }
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($data)) {
        error_api('JSON no válido');
    }
    return $data;
}

// ---------- Sesión y permisos ----------

function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Detrás de un proxy (Render) la petición llega por HTTP y el proxy lo indica en X-Forwarded-Proto
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('gestorpro');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function usuario_actual(): ?array
{
    iniciar_sesion();
    return $_SESSION['usuario'] ?? null;
}

// Exige sesión iniciada y, si se indican, uno de los roles permitidos
function requiere_rol(string ...$roles): array
{
    $usuario = usuario_actual();
    if (!$usuario) {
        error_api('Inicia sesión para continuar', 401);
    }
    if ($roles && !in_array($usuario['rol'], $roles, true)) {
        error_api('No tienes permiso para esta acción', 403);
    }
    return $usuario;
}

// ---------- Validación ----------

function texto(array $data, string $campo, int $max, bool $obligatorio = true): ?string
{
    $valor = trim((string)($data[$campo] ?? ''));
    if ($valor === '') {
        if ($obligatorio) {
            error_api("El campo $campo es obligatorio");
        }
        return null;
    }
    if (mb_strlen($valor) > $max) {
        error_api("El campo $campo admite como máximo $max caracteres");
    }
    return $valor;
}

function entero(array $data, string $campo, int $min = 0, ?int $porDefecto = null): int
{
    $valor = $data[$campo] ?? $porDefecto;
    if (filter_var($valor, FILTER_VALIDATE_INT) === false || (int)$valor < $min) {
        error_api("El campo $campo debe ser un número entero mayor o igual que $min");
    }
    return (int)$valor;
}

function entero_opcional(array $data, string $campo): ?int
{
    $valor = $data[$campo] ?? null;
    if ($valor === null || $valor === '') {
        return null;
    }
    return entero($data, $campo, 1);
}

function importe(array $data, string $campo): string
{
    $valor = $data[$campo] ?? null;
    if (!is_numeric($valor) || (float)$valor < 0 || (float)$valor > 99999999) {
        error_api("El campo $campo debe ser un importe válido");
    }
    return number_format((float)$valor, 2, '.', '');
}

function email(array $data, string $campo, bool $obligatorio = true): ?string
{
    $valor = texto($data, $campo, 150, $obligatorio);
    if ($valor !== null && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
        error_api('El email no es válido');
    }
    return $valor;
}

// Errores de integridad de MySQL traducidos a mensajes para el usuario
function es_duplicado(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? 0) === 1062;
}

function es_referenciado(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? 0) === 1451;
}
