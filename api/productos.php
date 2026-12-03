<?php
require_once __DIR__ . '/bootstrap.php';

// Todos pueden consultar el catálogo; solo administración y almacén lo modifican
const SELECT_PRODUCTO = 'SELECT p.id, p.nombre, p.descripcion, p.precio, p.stock, p.stock_minimo, p.categoria_id, c.nombre AS categoria
                         FROM productos p LEFT JOIN categorias c ON p.categoria_id = c.id';

switch (metodo()) {
    case 'GET':
        requiere_rol();
        if (isset($_GET['id'])) {
            $stmt = db()->prepare(SELECT_PRODUCTO . ' WHERE p.id = ?');
            $stmt->execute([id_param()]);
            responder($stmt->fetch() ?: error_api('Producto no encontrado', 404));
        }
        $sql = SELECT_PRODUCTO . ' WHERE p.nombre LIKE ?';
        $params = ['%' . trim((string)($_GET['buscar'] ?? '')) . '%'];
        $categoria = filter_input(INPUT_GET, 'categoria', FILTER_VALIDATE_INT);
        if ($categoria) {
            $sql .= ' AND p.categoria_id = ?';
            $params[] = $categoria;
        }
        $stmt = db()->prepare($sql . ' ORDER BY p.nombre');
        $stmt->execute($params);
        responder($stmt->fetchAll());

    case 'POST':
        requiere_rol('admin', 'almacen');
        $stmt = db()->prepare('INSERT INTO productos (nombre, descripcion, precio, stock, stock_minimo, categoria_id) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute(datos_producto(leer_json()));
        responder(['success' => true, 'id' => (int)db()->lastInsertId()], 201);

    case 'PUT':
        requiere_rol('admin', 'almacen');
        $id = id_param();
        $stmt = db()->prepare('UPDATE productos SET nombre = ?, descripcion = ?, precio = ?, stock = ?, stock_minimo = ?, categoria_id = ? WHERE id = ?');
        $stmt->execute([...datos_producto(leer_json()), $id]);
        existe('productos', $id);
        responder(['success' => true]);

    case 'DELETE':
        requiere_rol('admin', 'almacen');
        $id = id_param();
        try {
            $stmt = db()->prepare('DELETE FROM productos WHERE id = ?');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            if (es_referenciado($e)) {
                error_api('El producto aparece en ventas registradas y no se puede eliminar', 409);
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0) {
            error_api('Producto no encontrado', 404);
        }
        responder(['success' => true]);

    default:
        error_api('Método no permitido', 405);
}

function datos_producto(array $data): array
{
    $categoria = entero_opcional($data, 'categoria_id');
    if ($categoria !== null) {
        existe('categorias', $categoria, 'La categoría no existe');
    }
    return [
        texto($data, 'nombre', 150),
        texto($data, 'descripcion', 2000, false),
        importe($data, 'precio'),
        entero($data, 'stock', 0, 0),
        entero($data, 'stock_minimo', 0, 5),
        $categoria,
    ];
}

function existe(string $tabla, int $id, string $mensaje = 'Producto no encontrado'): void
{
    $stmt = db()->prepare("SELECT 1 FROM $tabla WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        error_api($mensaje, 404);
    }
}
