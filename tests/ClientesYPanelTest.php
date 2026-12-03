<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ClientesYPanelTest extends TestCase
{
    public function testGestionaClientes(): void
    {
        $api = ApiClient::como('carlos@tienda.com');

        [$status, $creado] = $api->post('clientes.php', ['nombre' => 'Tienda Sol', 'email' => 'sol@example.com', 'telefono' => '+34 600 000 000']);
        $this->assertSame(201, $status);

        [$status] = $api->put("clientes.php?id={$creado['id']}", ['nombre' => 'Tienda Sol SL', 'email' => 'no-es-un-email']);
        $this->assertSame(400, $status);

        [$status] = $api->delete("clientes.php?id={$creado['id']}");
        $this->assertSame(200, $status);

        [$status] = $api->delete('clientes.php?id=1');
        $this->assertSame(409, $status, 'Un cliente con ventas no se elimina');
    }

    public function testElPanelResumeElNegocio(): void
    {
        [$status, $panel] = ApiClient::como('laura@tienda.com')->get('dashboard.php');

        $this->assertSame(200, $status);
        $this->assertCount(7, $panel['ventas_semana']);
        $this->assertSame(date('Y-m-d'), end($panel['ventas_semana'])['dia']);
        $this->assertContains('Cable HDMI 2m', array_column($panel['alertas_stock'], 'nombre'));
        $this->assertLessThanOrEqual(5, count($panel['top_productos']));
        $this->assertIsFloat($panel['ingresos_mes']);
    }

    public function testListaLasCategorias(): void
    {
        [, $categorias] = ApiClient::como('carlos@tienda.com')->get('categorias.php');
        $this->assertSame(['Alimentación', 'Electrónica', 'Hogar', 'Ropa'], array_column($categorias, 'nombre'));
    }
}
