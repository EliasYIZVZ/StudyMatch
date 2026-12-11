<?php

/**
 * Mini marco de pruebas de Study Match (sin dependencias: no hace falta Composer).
 *
 * Cada archivo de tests/unit y tests/http registra pruebas con prueba('nombre', function () { ... }).
 * Dentro se usan las comprobaciones esperar*(). Una prueba falla si una comprobación falla
 * o si lanza una excepción; las demás siguen corriendo.
 */

final class Resultados
{
    public static $ok = 0;
    public static $fallos = [];
    public static $grupo = '';
    public static $filtro = '';
    public static $actual = '';
    public static $falloActual = false;
}

class FalloDePrueba extends Exception
{
}

function grupo($nombre)
{
    Resultados::$grupo = $nombre;
    echo "\n" . $nombre . "\n";
}

function prueba($nombre, callable $cuerpo)
{
    if (Resultados::$filtro !== '' && stripos(Resultados::$grupo . ' ' . $nombre, Resultados::$filtro) === false) {
        return;
    }

    Resultados::$actual = Resultados::$grupo . ' > ' . $nombre;
    Resultados::$falloActual = false;

    try {
        $cuerpo();
    } catch (FalloDePrueba $e) {
        registrarFallo($e->getMessage());
    } catch (Throwable $e) {
        registrarFallo('Excepción ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }

    if (Resultados::$falloActual) {
        echo "  [FALLA] $nombre\n";
    } else {
        Resultados::$ok++;
        echo "  [ok]    $nombre\n";
    }
}

function registrarFallo($mensaje)
{
    Resultados::$falloActual = true;
    Resultados::$fallos[] = Resultados::$actual . "\n      " . str_replace("\n", "\n      ", $mensaje);
}

function esperar($condicion, $mensaje)
{
    if (!$condicion) {
        throw new FalloDePrueba($mensaje);
    }
}

function esperarIgual($esperado, $real, $mensaje)
{
    if ($esperado !== $real) {
        throw new FalloDePrueba($mensaje . "\n      esperado: " . var_export($esperado, true) . "\n      recibido: " . var_export($real, true));
    }
}

function esperarContiene($aguja, $texto, $mensaje)
{
    if (!is_string($texto) || mb_strpos($texto, $aguja) === false) {
        throw new FalloDePrueba($mensaje . "\n      se esperaba encontrar: " . $aguja . "\n      en: " . mb_substr((string) $texto, 0, 300));
    }
}

function esperarNoContiene($aguja, $texto, $mensaje)
{
    if (is_string($texto) && mb_strpos($texto, $aguja) !== false) {
        throw new FalloDePrueba($mensaje . "\n      no debía aparecer: " . $aguja);
    }
}

/** Cliente HTTP con sesión propia (una "persona" navegando). */
final class Cliente
{
    private $base;
    private $cookies;
    private $token = null;

    public function __construct($base)
    {
        $this->base = rtrim($base, '/');
        $this->cookies = tempnam(sys_get_temp_dir(), 'smtest');
    }

    public function __destruct()
    {
        if (is_file($this->cookies)) {
            @unlink($this->cookies);
        }
    }

    /** GET de index.php?r=... (o de cualquier ruta relativa). Nunca sigue redirecciones. */
    public function get($ruta, array $consulta = [], array $cabeceras = [])
    {
        return $this->pedir('GET', $this->url($ruta, $consulta), null, $cabeceras);
    }

    /**
     * POST. Con $conToken (por defecto) agrega el token CSRF de la sesión actual;
     * lo busca en la página indicada por $paginaToken.
     */
    public function post($ruta, array $datos = [], $conToken = true, array $cabeceras = [], $paginaToken = 'dashboard')
    {
        if ($conToken) {
            $datos['csrf_token'] = $this->token($paginaToken);
        }

        return $this->pedir('POST', $this->url($ruta), http_build_query($datos), $cabeceras);
    }

    /** POST como lo hace fetch(): con la cabecera X-CSRF-Token. */
    public function postFetch($ruta, array $datos = [], $conToken = true, $paginaToken = 'dashboard')
    {
        $cabeceras = ['X-Requested-With: XMLHttpRequest'];
        if ($conToken) {
            $cabeceras[] = 'X-CSRF-Token: ' . $this->token($paginaToken);
        }

        return $this->pedir('POST', $this->url($ruta), http_build_query($datos), $cabeceras);
    }

    /** Token CSRF de la sesión (leído de la etiqueta <meta> de una página). */
    public function token($pagina = 'dashboard')
    {
        if ($this->token === null) {
            $respuesta = $this->get($pagina);
            if (!preg_match('/<meta name="csrf-token" content="([0-9a-f]+)"/', $respuesta->cuerpo, $m)
                && !preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $respuesta->cuerpo, $m)) {
                throw new FalloDePrueba("No se encontró el token CSRF en '$pagina' (estado {$respuesta->estado}).");
            }
            $this->token = $m[1];
        }

        return $this->token;
    }

    public function olvidarToken()
    {
        $this->token = null;
    }

    /** Inicia sesión por la pantalla de login. Devuelve la respuesta del POST. */
    public function iniciarSesion($correo, $clave)
    {
        $this->olvidarToken();
        $respuesta = $this->post('login', ['email' => $correo, 'password' => $clave], true, [], '');
        $this->olvidarToken();

        return $respuesta;
    }

    public function cerrarSesion()
    {
        $this->olvidarToken();
        $r = $this->get('logout');
        $this->olvidarToken();

        return $r;
    }

    private function url($ruta, array $consulta = [])
    {
        if ($ruta === '') {
            $url = $this->base . '/index.php';
        } elseif (strpos($ruta, 'index.php') === 0 || strpos($ruta, '/') === 0) {
            $url = $this->base . '/' . ltrim($ruta, '/');
        } else {
            $url = $this->base . '/index.php?r=' . $ruta;
        }

        if ($consulta) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($consulta);
        }

        return $url;
    }

    private function pedir($metodo, $url, $cuerpo, array $cabeceras)
    {
        $ch = curl_init($url);
        $cabecerasRespuesta = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_HEADERFUNCTION => function ($ch, $linea) use (&$cabecerasRespuesta) {
                if (strpos($linea, ':') !== false) {
                    list($k, $v) = explode(':', $linea, 2);
                    $cabecerasRespuesta[strtolower(trim($k))] = trim($v);
                }
                return strlen($linea);
            },
        ]);
        if ($cuerpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
        }

        $texto = curl_exec($ch);
        if ($texto === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new FalloDePrueba("No se pudo conectar con el servidor de pruebas: $error");
        }
        $estado = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return new Respuesta($estado, $cabecerasRespuesta, $texto);
    }
}

final class Respuesta
{
    public $estado;
    public $cabeceras;
    public $cuerpo;

    public function __construct($estado, array $cabeceras, $cuerpo)
    {
        $this->estado = $estado;
        $this->cabeceras = $cabeceras;
        $this->cuerpo = $cuerpo;
    }

    public function cabecera($nombre)
    {
        $nombre = strtolower($nombre);

        return isset($this->cabeceras[$nombre]) ? $this->cabeceras[$nombre] : null;
    }

    public function destino()
    {
        return $this->cabecera('location');
    }

    public function json()
    {
        $datos = json_decode($this->cuerpo, true);
        if (!is_array($datos)) {
            throw new FalloDePrueba('La respuesta no es JSON (estado ' . $this->estado . '): ' . mb_substr($this->cuerpo, 0, 200));
        }

        return $datos;
    }
}

/**
 * Datos de prueba: se crean directo en la base temporal (no pasan por la aplicación),
 * así cada prueba arma exactamente la situación que necesita.
 */
final class Datos
{
    public const CLAVE = 'Prueba-1234';

    private static $n = 0;

    private static $conexion = null;

    /** Una única conexión (lastInsertId depende de ella). */
    public static function bd()
    {
        if (self::$conexion === null) {
            self::$conexion = Database::getConnection();
        }

        return self::$conexion;
    }

    /** @return array ['id' => int, 'correo' => string, 'nombre' => string] */
    public static function usuario($nombre = null, $rol = 'usuario', $estado = 'activo')
    {
        self::$n++;
        $nombre = $nombre ?: 'Usuario Prueba ' . self::$n;
        $correo = 'u' . self::$n . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '@alumnos.frh.utn.edu.ar';

        $s = self::bd()->prepare(
            'INSERT INTO usuarios (nombre_usuario, password_usuario, correo_usuario, rol_usuario, estado_usuario)
             VALUES (:n, :p, :c, :r, :e)'
        );
        $s->execute(['n' => $nombre, 'p' => password_hash(self::CLAVE, PASSWORD_DEFAULT), 'c' => $correo, 'r' => $rol, 'e' => $estado]);

        return ['id' => (int) self::bd()->lastInsertId(), 'correo' => $correo, 'nombre' => $nombre];
    }

    public static function admin()
    {
        return self::usuario('Admin Prueba', 'admin');
    }

    /** Id de una materia activa cualquiera (la base trae materias de ejemplo). */
    public static function materia()
    {
        $id = self::bd()->query('SELECT m.id_materia FROM materia m JOIN carreras c ON c.id_carrera = m.id_carrera WHERE c.activa = 1 ORDER BY m.id_materia LIMIT 1')->fetchColumn();
        if ($id === false) {
            throw new FalloDePrueba('La base de pruebas no tiene materias activas.');
        }

        return (int) $id;
    }

    public static function oferta($idTutor, $estado = 'activa', $precio = 0)
    {
        $s = self::bd()->prepare(
            "INSERT INTO oferta_tutoria (id_tutor, id_materia, disponibilidad, modalidad, descripcion, precio, estado)
             VALUES (:t, :m, 'Lunes 18hs', 'Virtual', 'Oferta de prueba', :p, :e)"
        );
        $s->execute(['t' => $idTutor, 'm' => self::materia(), 'p' => $precio, 'e' => $estado]);

        return (int) self::bd()->lastInsertId();
    }

    public static function solicitud($idOferta, $idAlumno, $estado = 'pendiente')
    {
        $s = self::bd()->prepare('INSERT INTO solicitud_tutoria (id_oferta, id_alumno, estado, mensaje) VALUES (:o, :a, :e, \'Hola\')');
        $s->execute(['o' => $idOferta, 'a' => $idAlumno, 'e' => $estado]);

        return (int) self::bd()->lastInsertId();
    }

    /** Escenario completo: tutor con oferta y un alumno con una solicitud en el estado pedido. */
    public static function tutoria($estado = 'aceptada')
    {
        $tutor = self::usuario('Tutor ' . (self::$n + 1));
        $alumno = self::usuario('Alumno ' . (self::$n + 1));
        $oferta = self::oferta($tutor['id']);
        $solicitud = self::solicitud($oferta, $alumno['id'], $estado);

        return ['tutor' => $tutor, 'alumno' => $alumno, 'oferta' => $oferta, 'solicitud' => $solicitud];
    }

    /** El límite de intentos de login es por IP: todas las pruebas salen de 127.0.0.1, así que se vacía. */
    public static function limpiarIntentosLogin()
    {
        self::bd()->exec('DELETE FROM intento_login');
    }

    public static function contar($sql, array $params = [])
    {
        $s = self::bd()->prepare($sql);
        $s->execute($params);

        return (int) $s->fetchColumn();
    }

    public static function valor($sql, array $params = [])
    {
        $s = self::bd()->prepare($sql);
        $s->execute($params);

        return $s->fetchColumn();
    }
}

/** Entra con un usuario nuevo y devuelve [cliente, usuario]. */
function sesionDe(array $usuario)
{
    global $BASE_URL;
    Datos::limpiarIntentosLogin();
    $cliente = new Cliente($BASE_URL);
    $r = $cliente->iniciarSesion($usuario['correo'], Datos::CLAVE);
    esperar($r->estado === 303, 'No se pudo iniciar sesión con el usuario de prueba (estado ' . $r->estado . ').');

    return $cliente;
}

function clienteAnonimo()
{
    global $BASE_URL;

    return new Cliente($BASE_URL);
}
