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
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log('[GestorPro] Conexión fallida: ' . $e->getMessage());
            responder(['error' => 'No se puede conectar con la base de datos'], 503);
        }
    }
    return $pdo;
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
    $https = ($_SERVER['HTTPS'] ?? '') === 'on';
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
