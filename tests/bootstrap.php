<?php
// Prepara los tests de la API:
//  1. Carga database.sql en un MySQL de pruebas (se borra y se crea de nuevo).
//  2. Arranca el servidor integrado de PHP con la aplicación.
// Conexión configurable con TEST_DB_HOST, TEST_DB_PORT, TEST_DB_USER y TEST_DB_PASS.

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/ApiClient.php';

$host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
$port = getenv('TEST_DB_PORT') ?: '3306';
$user = getenv('TEST_DB_USER') ?: 'root';
$pass = getenv('TEST_DB_PASS') ?: 'root';

$pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS inventario_db');
$pdo->exec(file_get_contents(__DIR__ . '/../database.sql'));

// La base de datos de la demo empieza vacía: la aplicación la carga sola
$pdo->exec('DROP DATABASE IF EXISTS gestorpro_demo');
$pdo->exec('CREATE DATABASE gestorpro_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = null;

// Arranca el servidor integrado de PHP con las variables de entorno indicadas
function arrancar_servidor(int $puerto, string $entorno): void
{
    $raiz = escapeshellarg(dirname(__DIR__));
    $log = escapeshellarg(sys_get_temp_dir() . "/gestorpro-tests-$puerto.log");
    $pid = (int)shell_exec("$entorno php -S 127.0.0.1:$puerto -t $raiz > $log 2>&1 & echo $!");
    register_shutdown_function(fn () => posix_kill($pid, SIGTERM) ?: exec("kill $pid"));

    // Espera a que el servidor acepte conexiones
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', $puerto)) {
            return;
        }
        usleep(100_000);
    }
}

$puerto = (int)(getenv('TEST_HTTP_PORT') ?: '8765');
$entorno = "DB_HOST=$host DB_PORT=$port DB_USER=$user DB_PASS=" . escapeshellarg($pass);
arrancar_servidor($puerto, $entorno);
arrancar_servidor($puerto + 1, "$entorno DB_NAME=gestorpro_demo DEMO_MODE=true");

define('API_URL', "http://127.0.0.1:$puerto/api");
define('DEMO_URL', 'http://127.0.0.1:' . ($puerto + 1) . '/api');

function conexion_tests(string $base = 'inventario_db'): PDO
{
    $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TEST_DB_PORT') ?: '3306';
    return new PDO("mysql:host=$host;port=$port;dbname=$base;charset=utf8mb4",
        getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASS') ?: 'root',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
