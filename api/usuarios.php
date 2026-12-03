<?php
require_once __DIR__ . '/bootstrap.php';

// Gestión de cuentas: solo administradores
$admin = requiere_rol('admin');

switch (metodo()) {
    case 'GET':
        responder(db()->query('SELECT id, nombre, email, rol, activo, creado_en FROM usuarios ORDER BY id')->fetchAll());

    case 'POST':
        $data = leer_json();
        [$nombre, $email, $rol, $activo] = datos_usuario($data);
        $password = password_valida($data, true);
        try {
            $stmt = db()->prepare('INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$nombre, $email, password_hash($password, PASSWORD_DEFAULT), $rol, $activo]);
        } catch (PDOException $e) {
            if (es_duplicado($e)) {
                error_api('Ya existe un usuario con ese email', 409);
            }
            throw $e;
        }
        responder(['success' => true, 'id' => (int)db()->lastInsertId()], 201);

    case 'PUT':
        $id = id_param();
        proteger_cuenta_demo($id);
        $data = leer_json();
        [$nombre, $email, $rol, $activo] = datos_usuario($data);
        // Evita que un administrador se quede fuera por error
        if ($id === $admin['id'] && ($rol !== 'admin' || !$activo)) {
            error_api('No puedes quitarte el rol de administrador ni desactivar tu propia cuenta');
        }
        $campos = 'nombre = ?, email = ?, rol = ?, activo = ?';
        $params = [$nombre, $email, $rol, $activo];
        $password = password_valida($data, false);
        if ($password !== null) {
            $campos .= ', password = ?';
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }
        $params[] = $id;
        try {
            db()->prepare("UPDATE usuarios SET $campos WHERE id = ?")->execute($params);
        } catch (PDOException $e) {
            if (es_duplicado($e)) {
                error_api('Ya existe un usuario con ese email', 409);
            }
            throw $e;
        }
        if ($id === $admin['id']) {
            $_SESSION['usuario'] = ['id' => $id, 'nombre' => $nombre, 'email' => $email, 'rol' => $rol];
        }
        responder(['success' => true]);

    case 'DELETE':
        $id = id_param();
        proteger_cuenta_demo($id);
        if ($id === $admin['id']) {
            error_api('No puedes eliminar tu propia cuenta');
        }
        try {
            $stmt = db()->prepare('DELETE FROM usuarios WHERE id = ?');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            if (es_referenciado($e)) {
                error_api('El usuario tiene ventas registradas. Desactívalo en lugar de eliminarlo', 409);
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0) {
            error_api('Usuario no encontrado', 404);
        }
        responder(['success' => true]);

    default:
        error_api('Método no permitido', 405);
}

function datos_usuario(array $data): array
{
    $rol = $data['rol'] ?? '';
    if (!in_array($rol, ROLES, true)) {
        error_api('Rol no válido');
    }
    return [
        texto($data, 'nombre', 100),
        email($data, 'email'),
        $rol,
        empty($data['activo']) ? 0 : 1,
    ];
}

function password_valida(array $data, bool $obligatoria): ?string
{
    $password = (string)($data['password'] ?? '');
    if ($password === '') {
        return $obligatoria ? error_api('La contraseña es obligatoria') : null;
    }
    if (mb_strlen($password) < 8) {
        error_api('La contraseña debe tener al menos 8 caracteres');
    }
    return $password;
}

// En la demo pública las cuentas de prueba no se pueden cambiar ni borrar,
// para que cualquier visitante pueda seguir entrando con ellas.
function proteger_cuenta_demo(int $id): void
{
    if (!DEMO_MODE) {
        return;
    }
    $email = db()->prepare('SELECT email FROM usuarios WHERE id = ?');
    $email->execute([$id]);
    if (in_array($email->fetchColumn(), CUENTAS_DEMO, true)) {
        error_api('En la demo no se pueden modificar las cuentas de prueba', 403);
    }
}
