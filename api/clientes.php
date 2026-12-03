<?php
require_once __DIR__ . '/bootstrap.php';

// Todos consultan; administración y ventas dan de alta, editan y eliminan
switch (metodo()) {
    case 'GET':
        requiere_rol();
        responder(db()->query('SELECT id, nombre, email, telefono, direccion, creado_en FROM clientes ORDER BY nombre')->fetchAll());

    case 'POST':
        requiere_rol('admin', 'vendedor');
        $stmt = db()->prepare('INSERT INTO clientes (nombre, email, telefono, direccion) VALUES (?, ?, ?, ?)');
        $stmt->execute(datos_cliente(leer_json()));
        responder(['success' => true, 'id' => (int)db()->lastInsertId()], 201);

    case 'PUT':
        requiere_rol('admin', 'vendedor');
        $id = id_param();
        $stmt = db()->prepare('UPDATE clientes SET nombre = ?, email = ?, telefono = ?, direccion = ? WHERE id = ?');
        $stmt->execute([...datos_cliente(leer_json()), $id]);
        $existe = db()->prepare('SELECT 1 FROM clientes WHERE id = ?');
        $existe->execute([$id]);
        if (!$existe->fetchColumn()) {
            error_api('Cliente no encontrado', 404);
        }
        responder(['success' => true]);

    case 'DELETE':
        requiere_rol('admin', 'vendedor');
        try {
            $stmt = db()->prepare('DELETE FROM clientes WHERE id = ?');
            $stmt->execute([id_param()]);
        } catch (PDOException $e) {
            if (es_referenciado($e)) {
                error_api('El cliente tiene ventas registradas y no se puede eliminar', 409);
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0) {
            error_api('Cliente no encontrado', 404);
        }
        responder(['success' => true]);

    default:
        error_api('Método no permitido', 405);
}

function datos_cliente(array $data): array
{
    $telefono = texto($data, 'telefono', 20, false);
    if ($telefono !== null && !preg_match('/^[0-9 +()-]{6,20}$/', $telefono)) {
        error_api('El teléfono no es válido');
    }
    return [
        texto($data, 'nombre', 150),
        email($data, 'email', false),
        $telefono,
        texto($data, 'direccion', 255, false),
    ];
}
