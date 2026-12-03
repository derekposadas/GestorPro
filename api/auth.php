<?php
require_once __DIR__ . '/bootstrap.php';

// POST: iniciar sesión · GET: sesión actual · DELETE: cerrar sesión
switch (metodo()) {
    case 'POST':
        $data = leer_json();
        $email = trim((string)($data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');

        $stmt = db()->prepare('SELECT id, nombre, email, rol, password FROM usuarios WHERE email = ? AND activo = 1');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if (!$usuario || !password_correcta($password, $usuario)) {
            error_api('Email o contraseña incorrectos', 401);
        }
        unset($usuario['password']);
        $usuario['id'] = (int)$usuario['id'];

        iniciar_sesion();
        session_regenerate_id(true);
        $_SESSION['usuario'] = $usuario;
        responder(['success' => true, 'usuario' => $usuario]);

    case 'GET':
        $usuario = usuario_actual();
        responder($usuario ? ['loggedIn' => true, 'usuario' => $usuario] : ['loggedIn' => false]);

    case 'DELETE':
        iniciar_sesion();
        $_SESSION = [];
        session_destroy();
        responder(['success' => true]);

    default:
        error_api('Método no permitido', 405);
}

// Comprueba la contraseña. Las cuentas antiguas guardadas con MD5 se
// convierten a bcrypt la primera vez que inician sesión correctamente.
function password_correcta(string $password, array $usuario): bool
{
    $guardada = $usuario['password'];
    $esMd5 = (bool)preg_match('/^[a-f0-9]{32}$/', $guardada);

    $ok = $esMd5 ? hash_equals($guardada, md5($password)) : password_verify($password, $guardada);
    if ($ok && ($esMd5 || password_needs_rehash($guardada, PASSWORD_DEFAULT))) {
        $stmt = db()->prepare('UPDATE usuarios SET password = ? WHERE id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $usuario['id']]);
    }
    return $ok;
}
