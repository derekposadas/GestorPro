<?php
require_once __DIR__ . '/bootstrap.php';

const MAX_UNIDADES_LINEA = 1000;

switch (metodo()) {
    case 'GET':
        requiere_rol();
        isset($_GET['id']) ? detalle_venta(id_param()) : listar_ventas();

    case 'POST':
        $usuario = requiere_rol('admin', 'vendedor');
        registrar_venta(leer_json(), $usuario['id']);

    case 'PUT':
        requiere_rol('admin');
        $data = leer_json();
        if (($data['estado'] ?? '') !== 'cancelada') {
            error_api('Solo se puede cambiar el estado a cancelada');
        }
        cancelar_venta(id_param());

    default:
        error_api('Método no permitido', 405);
}

function fecha_param(string $nombre, string $defecto): string
{
    $valor = $_GET[$nombre] ?? '';
    if ($valor === '') {
        return $defecto;
    }
    $fecha = DateTime::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        error_api("La fecha '$nombre' debe tener el formato AAAA-MM-DD");
    }
    return $valor;
}

function listar_ventas(): never
{
    $sql = 'SELECT v.id, c.nombre AS cliente, u.nombre AS vendedor, v.total, v.estado, v.creado_en
            FROM ventas v
            LEFT JOIN clientes c ON v.cliente_id = c.id
            LEFT JOIN usuarios u ON v.usuario_id = u.id
            WHERE v.creado_en >= ? AND v.creado_en < ? + INTERVAL 1 DAY';
    $params = [fecha_param('desde', date('Y-m-01')), fecha_param('hasta', date('Y-m-d'))];

    $estado = $_GET['estado'] ?? '';
    if ($estado !== '') {
        if (!in_array($estado, ['completada', 'pendiente', 'cancelada'], true)) {
            error_api('Estado no válido');
        }
        $sql .= ' AND v.estado = ?';
        $params[] = $estado;
    }
    $stmt = db()->prepare($sql . ' ORDER BY v.creado_en DESC, v.id DESC');
    $stmt->execute($params);
    responder($stmt->fetchAll());
}

function detalle_venta(int $id): never
{
    $stmt = db()->prepare('SELECT v.id, v.cliente_id, c.nombre AS cliente, u.nombre AS vendedor, v.total, v.estado, v.creado_en
                           FROM ventas v
                           LEFT JOIN clientes c ON v.cliente_id = c.id
                           LEFT JOIN usuarios u ON v.usuario_id = u.id
                           WHERE v.id = ?');
    $stmt->execute([$id]);
    $venta = $stmt->fetch() ?: error_api('Venta no encontrada', 404);

    $lineas = db()->prepare('SELECT vd.producto_id, p.nombre AS producto, vd.cantidad, vd.precio_unitario
                             FROM venta_detalles vd JOIN productos p ON vd.producto_id = p.id
                             WHERE vd.venta_id = ? ORDER BY vd.id');
    $lineas->execute([$id]);
    $venta['detalles'] = $lineas->fetchAll();
    responder($venta);
}

// Registra una venta. Los precios y el total se calculan aquí con los datos
// de la base de datos (nunca con los que envía el navegador) y el stock se
// bloquea durante la transacción para que dos ventas a la vez no lo dejen en negativo.
function registrar_venta(array $data, int $usuarioId): never
{
    $items = $data['items'] ?? null;
    if (!is_array($items) || count($items) === 0) {
        error_api('La venta debe tener al menos un producto');
    }

    // Agrupa las líneas repetidas del mismo producto
    $cantidades = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            error_api('Línea de venta no válida');
        }
        $producto = entero($item, 'producto_id', 1);
        $cantidad = entero($item, 'cantidad', 1);
        $cantidades[$producto] = ($cantidades[$producto] ?? 0) + $cantidad;
        if ($cantidades[$producto] > MAX_UNIDADES_LINEA) {
            error_api('Como máximo ' . MAX_UNIDADES_LINEA . ' unidades por producto');
        }
    }

    $clienteId = entero_opcional($data, 'cliente_id');
    $db = db();
    $db->beginTransaction();
    try {
        if ($clienteId !== null) {
            $stmt = $db->prepare('SELECT 1 FROM clientes WHERE id = ?');
            $stmt->execute([$clienteId]);
            if (!$stmt->fetchColumn()) {
                error_api('El cliente no existe', 404);
            }
        }

        $marcas = implode(',', array_fill(0, count($cantidades), '?'));
        $stmt = $db->prepare("SELECT id, nombre, precio, stock FROM productos WHERE id IN ($marcas) ORDER BY id FOR UPDATE");
        $stmt->execute(array_keys($cantidades));
        $productos = [];
        foreach ($stmt->fetchAll() as $p) {
            $productos[(int)$p['id']] = $p;
        }

        $totalCentimos = 0;
        foreach ($cantidades as $id => $cantidad) {
            $p = $productos[$id] ?? error_api("El producto $id no existe", 404);
            if ((int)$p['stock'] < $cantidad) {
                error_api("Stock insuficiente de {$p['nombre']}: quedan {$p['stock']} unidades", 409);
            }
            $totalCentimos += (int)round((float)$p['precio'] * 100) * $cantidad;
        }
        $total = number_format($totalCentimos / 100, 2, '.', '');

        $stmt = $db->prepare("INSERT INTO ventas (cliente_id, usuario_id, total, estado) VALUES (?, ?, ?, 'completada')");
        $stmt->execute([$clienteId, $usuarioId, $total]);
        $ventaId = (int)$db->lastInsertId();

        $linea = $db->prepare('INSERT INTO venta_detalles (venta_id, producto_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)');
        $stock = $db->prepare('UPDATE productos SET stock = stock - ? WHERE id = ?');
        foreach ($cantidades as $id => $cantidad) {
            $linea->execute([$ventaId, $id, $cantidad, $productos[$id]['precio']]);
            $stock->execute([$cantidad, $id]);
        }
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
    responder(['success' => true, 'id' => $ventaId, 'total' => (float)$total], 201);
}

// Cancela una venta y devuelve sus unidades al stock.
// (Si error_api() corta la ejecución dentro de la transacción, MySQL la
// deshace al cerrarse la conexión.)
function cancelar_venta(int $id): never
{
    $db = db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT estado FROM ventas WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $estado = $stmt->fetchColumn();
        if ($estado === false) {
            error_api('Venta no encontrada', 404);
        }
        if ($estado === 'cancelada') {
            error_api('La venta ya estaba cancelada', 409);
        }
        $db->prepare('UPDATE productos p
                      JOIN (SELECT producto_id, SUM(cantidad) AS unidades FROM venta_detalles
                            WHERE venta_id = ? GROUP BY producto_id) vd ON vd.producto_id = p.id
                      SET p.stock = p.stock + vd.unidades')->execute([$id]);
        $db->prepare("UPDATE ventas SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
    responder(['success' => true]);
}
