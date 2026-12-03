<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ProductosTest extends TestCase
{
    private const PRODUCTO = [
        'nombre' => 'Monitor 27"', 'descripcion' => 'IPS 1440p', 'precio' => 229.9,
        'stock' => 7, 'stock_minimo' => 2, 'categoria_id' => 1,
    ];

    public function testAlmacenCreaEditaYEliminaUnProducto(): void
    {
        $api = ApiClient::como('laura@tienda.com');

        [$status, $creado] = $api->post('productos.php', self::PRODUCTO);
        $this->assertSame(201, $status);
        $id = $creado['id'];

        [$status] = $api->put("productos.php?id=$id", ['precio' => 199.5, 'stock' => 3] + self::PRODUCTO);
        $this->assertSame(200, $status);

        [, $producto] = $api->get("productos.php?id=$id");
        $this->assertSame('199.50', $producto['precio']);
        $this->assertSame(3, $producto['stock']);
        $this->assertSame('Electrónica', $producto['categoria']);

        [$status] = $api->delete("productos.php?id=$id");
        $this->assertSame(200, $status);
        [$status] = $api->get("productos.php?id=$id");
        $this->assertSame(404, $status);
    }

    public function testUnVendedorNoPuedeModificarElCatalogo(): void
    {
        [$status] = ApiClient::como('carlos@tienda.com')->post('productos.php', self::PRODUCTO);
        $this->assertSame(403, $status);
    }

    public function testValidaLosDatos(): void
    {
        $api = ApiClient::como('admin@tienda.com');

        [$status, $body] = $api->post('productos.php', ['nombre' => ''] + self::PRODUCTO);
        $this->assertSame(400, $status);
        $this->assertSame('El campo nombre es obligatorio', $body['error']);

        [$status] = $api->post('productos.php', ['precio' => -3] + self::PRODUCTO);
        $this->assertSame(400, $status);

        [$status] = $api->post('productos.php', ['stock' => 'muchos'] + self::PRODUCTO);
        $this->assertSame(400, $status);

        [$status, $body] = $api->post('productos.php', ['categoria_id' => 999] + self::PRODUCTO);
        $this->assertSame(404, $status);
        $this->assertSame('La categoría no existe', $body['error']);
    }

    public function testNoEliminaUnProductoConVentas(): void
    {
        [$status, $body] = ApiClient::como('admin@tienda.com')->delete('productos.php?id=1');
        $this->assertSame(409, $status);
        $this->assertStringContainsString('ventas', $body['error']);
    }

    public function testBuscaPorNombreYCategoria(): void
    {
        $api = ApiClient::como('carlos@tienda.com');

        [, $lista] = $api->get('productos.php?buscar=' . urlencode('ratón'));
        $this->assertSame(['Ratón Óptico'], array_column($lista, 'nombre'));

        [, $lista] = $api->get('productos.php?categoria=4');
        $this->assertEqualsCanonicalizing(['Café Molido 500g', 'Aceite de Oliva 1L'], array_column($lista, 'nombre'));
    }
}
