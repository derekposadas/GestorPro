<?php
declare(strict_types=1);

// Cliente HTTP mínimo que guarda la cookie de sesión entre peticiones
final class ApiClient
{
    private string $cookies;

    public function __construct(private string $base = API_URL)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'gp');
    }

    public function __destruct()
    {
        @unlink($this->cookies);
    }

    public static function como(string $email, string $password = '1234', string $base = API_URL): self
    {
        $cliente = new self($base);
        [$status] = $cliente->post('auth.php', ['email' => $email, 'password' => $password]);
        if ($status !== 200) {
            throw new RuntimeException("No se pudo iniciar sesión como $email");
        }
        return $cliente;
    }

    /** @return array{0:int,1:mixed} estado HTTP y cuerpo decodificado */
    public function request(string $metodo, string $ruta, ?array $body = null, string $tipo = 'application/json'): array
    {
        $ch = curl_init($this->base . '/' . $ruta);
        $cabeceras = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_HEADERFUNCTION => function ($ch, $linea) use (&$cabeceras) {
                $cabeceras[] = trim($linea);
                return strlen($linea);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: $tipo"]);
        }
        $respuesta = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, json_decode((string)$respuesta, true), $cabeceras];
    }

    public function get(string $ruta): array { return $this->request('GET', $ruta); }
    public function post(string $ruta, array $body): array { return $this->request('POST', $ruta, $body); }
    public function put(string $ruta, array $body): array { return $this->request('PUT', $ruta, $body); }
    public function delete(string $ruta): array { return $this->request('DELETE', $ruta); }
}
