<?php

/**
 * Modelo de la tabla `enlace_usuario`: enlaces externos del perfil (LinkedIn, GitHub).
 *
 * Son direcciones que escribe un usuario y ven otros, así que solo se guardan
 * después de normalizarlas con normalizarUrl(): https, dominio del tipo, sin
 * credenciales ni puerto, y sin parámetros ni fragmento.
 */
final class EnlaceUsuario
{
    public const MAX_URL = 255;

    /**
     * Tipos admitidos: etiqueta e icono para mostrarlos, dominio al que debe pertenecer
     * la URL y un ejemplo para los mensajes de error.
     */
    public const TIPOS = [
        'linkedin' => [
            'etiqueta' => 'LinkedIn', 'icono' => 'bi-linkedin', 'dominio' => 'linkedin.com',
            'ejemplo' => 'https://www.linkedin.com/in/tu-usuario',
        ],
        'github' => [
            'etiqueta' => 'GitHub', 'icono' => 'bi-github', 'dominio' => 'github.com',
            'ejemplo' => 'https://github.com/tu-usuario',
        ],
    ];

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /**
     * Valida y normaliza la URL de un enlace. Devuelve la URL lista para guardar,
     * o null si no es válida para ese tipo. Una cadena vacía también da null:
     * quien llama decide si eso significa "quitar el enlace".
     *
     * Acepta que se pegue sin "https://" (linkedin.com/in/ana) y mejora "http://".
     */
    public static function normalizarUrl($tipo, $url)
    {
        if (!isset(self::TIPOS[$tipo]) || !is_string($url)) {
            return null;
        }

        $url = trim($url);
        if ($url === '' || preg_match('/[\s\x00-\x1F\x7F]/u', $url)) {
            return null;
        }

        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        $partes = parse_url($url);
        if ($partes === false || empty($partes['scheme']) || empty($partes['host'])) {
            return null;
        }

        // Solo web (nada de javascript:, data:, ftp:...), sin usuario:clave@ ni puerto
        if (!in_array(strtolower($partes['scheme']), ['http', 'https'], true)
            || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])) {
            return null;
        }

        // El host es el dominio del tipo o un subdominio suyo (ar.linkedin.com)
        $host = strtolower(rtrim($partes['host'], '.'));
        $dominio = self::TIPOS[$tipo]['dominio'];
        if ($host !== $dominio && substr($host, -strlen($dominio) - 1) !== '.' . $dominio) {
            return null;
        }

        // Tiene que apuntar a un perfil, no a la portada del sitio
        $ruta = isset($partes['path']) ? $partes['path'] : '';
        if (trim($ruta, '/') === '' || !preg_match('#^/[A-Za-z0-9._~%/-]+$#', $ruta)) {
            return null;
        }

        $normalizada = 'https://' . $host . $ruta;

        return strlen($normalizada) <= self::MAX_URL ? $normalizada : null;
    }

    /**
     * Enlaces de un usuario como [tipo => url], en el orden de TIPOS.
     */
    public function listarDeUsuario($idUsuario)
    {
        $statement = $this->database->prepare(
            'SELECT tipo, url FROM enlace_usuario WHERE id_usuario = :id_usuario'
        );
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        $statement->execute();

        $guardados = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

        $enlaces = [];
        foreach (array_keys(self::TIPOS) as $tipo) {
            if (isset($guardados[$tipo])) {
                $enlaces[$tipo] = $guardados[$tipo];
            }
        }

        return $enlaces;
    }

    /**
     * Guarda los enlaces del usuario de una sola vez: [tipo => url normalizada o null].
     * Con null (o '') se quita el enlace de ese tipo; los tipos que no vienen
     * en el arreglo no se tocan. Las URL deben haber pasado por normalizarUrl().
     */
    public function guardarDeUsuario($idUsuario, array $enlaces)
    {
        $propia = !$this->database->inTransaction();
        if ($propia) {
            $this->database->beginTransaction();
        }

        try {
            $quitar = $this->database->prepare(
                'DELETE FROM enlace_usuario WHERE id_usuario = :id_usuario AND tipo = :tipo'
            );
            $guardar = $this->database->prepare(
                'INSERT INTO enlace_usuario (id_usuario, tipo, url)
                 VALUES (:id_usuario, :tipo, :url)
                 ON DUPLICATE KEY UPDATE url = VALUES(url)'
            );

            foreach ($enlaces as $tipo => $url) {
                if (!isset(self::TIPOS[$tipo])) {
                    continue;
                }

                if ($url === null || $url === '') {
                    $quitar->execute(['id_usuario' => (int) $idUsuario, 'tipo' => $tipo]);
                } else {
                    $guardar->execute(['id_usuario' => (int) $idUsuario, 'tipo' => $tipo, 'url' => $url]);
                }
            }

            if ($propia) {
                $this->database->commit();
            }
        } catch (PDOException $exception) {
            if ($propia && $this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}
