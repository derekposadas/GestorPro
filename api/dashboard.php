<?php
require_once __DIR__ . '/bootstrap.php';

requiere_rol();
$db = db();

$mes = $db->query("
    SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS ingresos
    FROM ventas
    WHERE estado = 'completada' AND creado_en >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
")->fetch();

$valor = function (string $sql) use ($db): int {
    return (int)$db->query($sql)->fetchColumn();
};

// Ingresos de los últimos 7 días, incluidos los días sin ventas
$porDia = $db->query("
    SELECT DATE(creado_en) AS dia, SUM(total) AS total
    FROM ventas
    WHERE estado = 'completada' AND creado_en >= CURDATE() - INTERVAL 6 DAY
    GROUP BY DATE(creado_en)
")->fetchAll(PDO::FETCH_KEY_PAIR);
$semana = [];
for ($i = 6; $i >= 0; $i--) {
    $dia = date('Y-m-d', strtotime("-$i days"));
    $semana[] = ['dia' => $dia, 'total' => (float)($porDia[$dia] ?? 0)];
}

$top = $db->query("
    SELECT p.nombre, SUM(vd.cantidad) AS unidades
    FROM venta_detalles vd
    JOIN productos p ON vd.producto_id = p.id
    JOIN ventas v ON vd.venta_id = v.id
    WHERE v.estado = 'completada'
    GROUP BY p.id, p.nombre
    ORDER BY unidades DESC
    LIMIT 5
")->fetchAll();

$ultimas = $db->query("
    SELECT v.id, c.nombre AS cliente, v.total, v.estado, v.creado_en
    FROM ventas v
    LEFT JOIN clientes c ON v.cliente_id = c.id
    ORDER BY v.creado_en DESC, v.id DESC
    LIMIT 5
")->fetchAll();

$alertas = $db->query('SELECT id, nombre, stock, stock_minimo FROM productos WHERE stock <= stock_minimo ORDER BY stock')->fetchAll();

responder([
    'ventas_mes' => (int)$mes['total'],
    'ingresos_mes' => (float)$mes['ingresos'],
    'total_productos' => $valor('SELECT COUNT(*) FROM productos'),
    'stock_bajo' => count($alertas),
    'total_clientes' => $valor('SELECT COUNT(*) FROM clientes'),
    'ventas_semana' => $semana,
    'top_productos' => $top,
    'ultimas_ventas' => $ultimas,
    'alertas_stock' => $alertas,
]);
