<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class VentasTest extends TestCase
{
    private static function stock(int $producto): int
    {
        return (int)conexion_tests()->query("SELECT stock FROM productos WHERE id = $producto")->fetchColumn();
    }

    public function testCalculaElTotalConLosPreciosDeLaBaseDeDatos(): void
    {
        $api = ApiClient::como('carlos@tienda.com');
        $stockAntes = self::stock(3);

        // El navegador intenta poner precio y total propios: se ignoran
        [$status, $venta] = $api->post('ventas.php', [
            'cliente_id' => 1,
            'usuario_id' => 1,
            'total' => 0.01,
            'items' => [
                ['producto_id' => 3, 'cantidad' => 2, 'precio_unitario' => 0.01],
                ['producto_id' => 4, 'cantidad' => 1],
                ['producto_id' => 3, 'cantidad' => 1],
            ],
        ]);

        $this->assertSame(201, $status);
        $this->assertSame(72.96, $venta['total']); // 3 × 19,99 + 12,99
        $this->assertSame($stockAntes - 3, self::stock(3));

        [, $detalle] = $api->get("ventas.php?id={$venta['id']}");
        $this->assertSame('Carlos Vendedor', $detalle['vendedor']);
        $this->assertSame('19.99', $detalle['detalles'][0]['precio_unitario']);
        $this->assertSame(3, $detalle['detalles'][0]['cantidad']);
    }

    public function testNoVendeMasUnidadesDeLasQueHay(): void
    {
        $api = ApiClient::como('carlos@tienda.com');
        $stockAntes = self::stock(10);

        [$status, $body] = $api->post('ventas.php', ['items' => [
            ['producto_id' => 1, 'cantidad' => 1],
            ['producto_id' => 10, 'cantidad' => $stockAntes + 1],
        ]]);

        $this->assertSame(409, $status);
        $this->assertStringStartsWith('Stock insuficiente de Cable HDMI 2m', $body['error']);
        $this->assertSame($stockAntes, self::stock(10));
    }

    public function testRechazaVentasVaciasOConDatosIncorrectos(): void
    {
        $api = ApiClient::como('carlos@tienda.com');

        [$status] = $api->post('ventas.php', ['items' => []]);
        $this->assertSame(400, $status);

        [$status] = $api->post('ventas.php', ['items' => [['producto_id' => 1, 'cantidad' => 0]]]);
        $this->assertSame(400, $status);

        [$status] = $api->post('ventas.php', ['items' => [['producto_id' => 999, 'cantidad' => 1]]]);
        $this->assertSame(404, $status);
    }

    public function testElPersonalDeAlmacenNoRegistraVentas(): void
    {
        [$status] = ApiClient::como('laura@tienda.com')->post('ventas.php', ['items' => [['producto_id' => 1, 'cantidad' => 1]]]);
        $this->assertSame(403, $status);
    }

    public function testCancelarUnaVentaDevuelveElStock(): void
    {
        $vendedor = ApiClient::como('carlos@tienda.com');
        [, $venta] = $vendedor->post('ventas.php', ['items' => [['producto_id' => 6, 'cantidad' => 2]]]);
        $stockTrasVenta = self::stock(6);

        [$status] = $vendedor->put("ventas.php?id={$venta['id']}", ['estado' => 'cancelada']);
        $this->assertSame(403, $status, 'Solo un administrador cancela ventas');

        $admin = ApiClient::como('admin@tienda.com');
        [$status] = $admin->put("ventas.php?id={$venta['id']}", ['estado' => 'cancelada']);
        $this->assertSame(200, $status);
        $this->assertSame($stockTrasVenta + 2, self::stock(6));

        [$status] = $admin->put("ventas.php?id={$venta['id']}", ['estado' => 'cancelada']);
        $this->assertSame(409, $status);
        $this->assertSame($stockTrasVenta + 2, self::stock(6));
    }

    public function testFiltraPorFechasYEstado(): void
    {
        $api = ApiClient::como('admin@tienda.com');
        $hoy = date('Y-m-d');
        $hace30 = date('Y-m-d', strtotime('-30 days'));

        [, $canceladas] = $api->get("ventas.php?desde=$hace30&hasta=$hoy&estado=cancelada");
        $this->assertNotEmpty($canceladas);
        $this->assertSame(['cancelada'], array_values(array_unique(array_column($canceladas, 'estado'))));

        [$status] = $api->get('ventas.php?desde=ayer');
        $this->assertSame(400, $status);
    }
}
