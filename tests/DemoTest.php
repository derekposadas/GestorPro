<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Servidor con DEMO_MODE=true sobre una base de datos que empieza vacía
final class DemoTest extends TestCase
{
    public function testCargaLosDatosDeEjemploEnUnaBaseDeDatosVacia(): void
    {
        $admin = ApiClient::como('admin@tienda.com', '1234', DEMO_URL);
        [$status, $productos] = $admin->get('productos.php');
        $this->assertSame(200, $status);
        $this->assertNotEmpty($productos);

        $nombre = conexion_tests('gestorpro_demo')->query("SELECT nombre FROM usuarios WHERE id = 3")->fetchColumn();
        $this->assertSame('Laura Almacén', $nombre);
    }

    public function testLasCuentasDePruebaNoSePuedenModificar(): void
    {
        $admin = ApiClient::como('admin@tienda.com', '1234', DEMO_URL);
        [$status, $body] = $admin->put('usuarios.php?id=2', [
            'nombre' => 'Carlos', 'email' => 'carlos@tienda.com', 'password' => 'otra-clave', 'rol' => 'vendedor', 'activo' => 0,
        ]);
        $this->assertSame(403, $status);
        $this->assertSame('En la demo no se pueden modificar las cuentas de prueba', $body['error']);

        [$status] = $admin->delete('usuarios.php?id=3');
        $this->assertSame(403, $status);

        // Las cuentas nuevas sí se pueden gestionar
        [$status, $body] = $admin->post('usuarios.php', [
            'nombre' => 'Visitante', 'email' => 'visitante@tienda.com', 'password' => 'visitante-1', 'rol' => 'vendedor', 'activo' => 1,
        ]);
        $this->assertSame(201, $status);
        [$status] = $admin->delete('usuarios.php?id=' . $body['id']);
        $this->assertSame(200, $status);
    }

    public function testReiniciaLosDatosCuandoCaducan(): void
    {
        $admin = ApiClient::como('admin@tienda.com', '1234', DEMO_URL);
        [$status, $body] = $admin->post('clientes.php', ['nombre' => 'Cliente temporal']);
        $this->assertSame(201, $status);

        $pdo = conexion_tests('gestorpro_demo');
        $pdo->exec('UPDATE demo_estado SET cargado_en = NOW() - INTERVAL 25 HOUR');

        [$status, $clientes] = $admin->get('clientes.php');
        $this->assertSame(200, $status);
        $this->assertNotContains('Cliente temporal', array_column($clientes, 'nombre'));
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM demo_estado WHERE cargado_en > NOW() - INTERVAL 1 HOUR')->fetchColumn());
    }
}
