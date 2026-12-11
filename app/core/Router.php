<?php

final class Router
{
    private $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    public function dispatch($route)
    {
        $route = is_string($route) ? trim($route, "/ \t\n\r\0\x0B") : '';

        if (!isset($this->routes[$route])) {
            http_response_code(404);
            exit('Página no encontrada.');
        }

        list($controllerName, $method, $auth) = $this->routes[$route];

        if ($auth !== null && !Session::isAuthenticated()) {
            if ($auth === 'api') {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'No hay una sesión activa.']);
                exit();
            }

            header('Location: index.php', true, 303);
            exit();
        }

        // Si el admin inactivó la cuenta mientras estaba conectado, se cierra su sesión
        if ($auth !== null && !$this->cuentaActiva()) {
            Session::destroy();
            Session::start();
            $_SESSION['login_error'] = 'Tu cuenta fue suspendida. Si creés que es un error, contactá a un administrador.';

            if ($auth === 'api') {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Tu cuenta fue suspendida.']);
                exit();
            }

            header('Location: index.php', true, 303);
            exit();
        }

        // Cada rol solo accede a su área: el admin al panel admin y el resto a los dashboards.
        if ($auth === 'admin' && !Session::isAdmin()) {
            header('Location: index.php?r=dashboard', true, 303);
            exit();
        }

        if ($auth === 'page' && Session::isAdmin()) {
            header('Location: index.php?r=admin', true, 303);
            exit();
        }

        if ($auth !== null) {
            // Evita que el navegador muestre páginas privadas cacheadas tras cerrar sesión.
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }

        // Todo POST debe venir de este sitio y traer el token CSRF de la sesión
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (!Csrf::origenValido() || (!in_array($route, self::POST_SIN_TOKEN, true) && !Csrf::esValido()))) {
            $this->rechazarPost($route, $auth);
        }

        (new $controllerName())->$method();
    }

    /**
     * POST que no llevan token porque se envían desde una página estática (public/*.html),
     * que no puede incluirlo. Siguen sujetos a la comprobación del origen.
     * 'contacto' es público y solo registra una consulta: no toca la cuenta de nadie.
     */
    private const POST_SIN_TOKEN = ['contacto'];

    /**
     * Responde a un POST sin token válido (sesión vencida, pestaña vieja o ataque CSRF):
     * JSON si lo pidió un fetch; si no, vuelve a una página segura con un aviso.
     */
    private function rechazarPost($route, $auth)
    {
        $mensaje = 'Tu sesión venció o la solicitud no es válida. Recargá la página e intentá de nuevo.';

        $esFetch = $auth === 'api' || $auth === 'admin'
            || isset($_SERVER['HTTP_X_CSRF_TOKEN'])
            || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

        if ($esFetch) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $mensaje]);
            exit();
        }

        if (Session::isAuthenticated()) {
            $_SESSION['flash'] = ['tipo' => 'error', 'mensaje' => $mensaje];
            $destino = Session::isAdmin() ? 'index.php?r=admin' : 'index.php?r=dashboard';
        } elseif ($route === 'registro') {
            $_SESSION['registro_error'] = $mensaje;
            $destino = 'index.php?r=registro';
        } else {
            $_SESSION['login_error'] = $mensaje;
            $destino = 'index.php';
        }

        header('Location: ' . $destino, true, 303);
        exit();
    }

    /**
     * ¿La cuenta de la sesión sigue activa? Una consulta por clave primaria por petición.
     * Si la base no responde no se expulsa a nadie: la propia página mostrará el error.
     */
    private function cuentaActiva()
    {
        try {
            return (new User(Database::getConnection()))->estaActivo(Session::userId());
        } catch (PDOException $exception) {
            error_log('No se pudo verificar la cuenta de la sesión: ' . $exception->getMessage());
            return true;
        }
    }
}
