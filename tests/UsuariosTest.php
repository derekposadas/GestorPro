<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class UsuariosTest extends TestCase
{
    public function testSoloLosAdministradoresGestionanUsuarios(): void
    {
        [$status] = ApiClient::como('carlos@tienda.com')->get('usuarios.php');
        $this->assertSame(403, $status);

        [$status] = ApiClient::como('carlos@tienda.com')->post('usuarios.php', [
            'nombre' => 'Intruso', 'email' => 'intruso@tienda.com', 'password' => 'contrasena', 'rol' => 'admin', 'activo' => 1,
        ]);
        $this->assertSame(403, $status);
    }

    public function testCreaUnUsuarioQuePuedeIniciarSesion(): void
    {
        $admin = ApiClient::como('admin@tienda.com');
        [$status] = $admin->post('usuarios.php', [
            'nombre' => 'Marta Ventas', 'email' => 'marta@tienda.com', 'password' => 'segura-123', 'rol' => 'vendedor', 'activo' => 1,
        ]);
        $this->assertSame(201, $status);

        $hash = conexion_tests()->query("SELECT password FROM usuarios WHERE email = 'marta@tienda.com'")->fetchColumn();
        $this->assertTrue(password_verify('segura-123', $hash));
        ApiClient::como('marta@tienda.com', 'segura-123');

        [$status, $body] = $admin->post('usuarios.php', [
            'nombre' => 'Otra', 'email' => 'marta@tienda.com', 'password' => 'segura-123', 'rol' => 'vendedor', 'activo' => 1,
        ]);
        $this->assertSame(409, $status);
        $this->assertSame('Ya existe un usuario con ese email', $body['error']);
    }

    public function testExigeContrasenasDeOchoCaracteres(): void
    {
        [$status] = ApiClient::como('admin@tienda.com')->post('usuarios.php', [
            'nombre' => 'Corta', 'email' => 'corta@tienda.com', 'password' => '123', 'rol' => 'vendedor', 'activo' => 1,
        ]);
        $this->assertSame(400, $status);
    }

    public function testUnAdministradorNoPuedeBloquearse(): void
    {
        $admin = ApiClient::como('admin@tienda.com');

        [$status] = $admin->delete('usuarios.php?id=1');
        $this->assertSame(400, $status);

        [$status] = $admin->put('usuarios.php?id=1', ['nombre' => 'Admin', 'email' => 'admin@tienda.com', 'rol' => 'vendedor', 'activo' => 1]);
        $this->assertSame(400, $status);
    }

    public function testUnUsuarioDesactivadoNoEntra(): void
    {
        $admin = ApiClient::como('admin@tienda.com');
        $admin->post('usuarios.php', ['nombre' => 'Temporal', 'email' => 'temporal@tienda.com', 'password' => 'temporal-1', 'rol' => 'almacen', 'activo' => 0]);

        [$status] = (new ApiClient())->post('auth.php', ['email' => 'temporal@tienda.com', 'password' => 'temporal-1']);
        $this->assertSame(401, $status);
    }

    public function testNoEliminaUsuariosConVentas(): void
    {
        [$status] = ApiClient::como('admin@tienda.com')->delete('usuarios.php?id=2');
        $this->assertSame(409, $status);
    }
}
