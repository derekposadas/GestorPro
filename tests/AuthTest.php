<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    public function testIniciaSesionYDevuelveElUsuarioSinContrasena(): void
    {
        $api = new ApiClient();
        [$status, $body, $cabeceras] = $api->post('auth.php', ['email' => 'admin@tienda.com', 'password' => '1234']);

        $this->assertSame(200, $status);
        $this->assertSame('admin', $body['usuario']['rol']);
        $this->assertArrayNotHasKey('password', $body['usuario']);

        $cookie = implode("\n", array_filter($cabeceras, fn ($c) => stripos($c, 'Set-Cookie:') === 0));
        $this->assertStringContainsStringIgnoringCase('HttpOnly', $cookie);
        $this->assertStringContainsStringIgnoringCase('SameSite=Strict', $cookie);

        [, $sesion] = $api->get('auth.php');
        $this->assertTrue($sesion['loggedIn']);
    }

    public function testRechazaUnaContrasenaIncorrecta(): void
    {
        [$status, $body] = (new ApiClient())->post('auth.php', ['email' => 'admin@tienda.com', 'password' => 'otra']);

        $this->assertSame(401, $status);
        $this->assertSame('Email o contraseña incorrectos', $body['error']);
    }

    public function testCierraLaSesion(): void
    {
        $api = ApiClient::como('carlos@tienda.com');
        $api->delete('auth.php');

        [$status] = $api->get('productos.php');
        $this->assertSame(401, $status);
    }

    public function testConvierteLasContrasenasMd5ABcrypt(): void
    {
        $pdo = conexion_tests();
        $pdo->exec("INSERT INTO usuarios (nombre, email, password, rol) VALUES ('Antiguo', 'md5@tienda.com', MD5('clave-antigua'), 'vendedor')");

        ApiClient::como('md5@tienda.com', 'clave-antigua');

        $hash = $pdo->query("SELECT password FROM usuarios WHERE email = 'md5@tienda.com'")->fetchColumn();
        $this->assertStringStartsWith('$2y$', $hash);
        ApiClient::como('md5@tienda.com', 'clave-antigua');
    }

    public static function rutasProtegidas(): array
    {
        return [['dashboard.php'], ['productos.php'], ['categorias.php'], ['clientes.php'], ['ventas.php'], ['usuarios.php']];
    }

    #[DataProvider('rutasProtegidas')]
    public function testSinSesionNoSeAccedeALosDatos(string $ruta): void
    {
        [$status] = (new ApiClient())->get($ruta);
        $this->assertSame(401, $status);
    }

    public function testRechazaPeticionesQueNoSonJson(): void
    {
        $api = ApiClient::como('admin@tienda.com');
        [$status] = $api->request('POST', 'clientes.php', ['nombre' => 'X'], 'application/x-www-form-urlencoded');
        $this->assertSame(415, $status);
    }
}
