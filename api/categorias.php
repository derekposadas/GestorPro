<?php
require_once __DIR__ . '/bootstrap.php';

requiere_rol();
if (metodo() !== 'GET') {
    error_api('Método no permitido', 405);
}
responder(db()->query('SELECT id, nombre, descripcion FROM categorias ORDER BY nombre')->fetchAll());
