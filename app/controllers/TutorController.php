<?php

/**
 * Perfil público de un tutor: sus datos, sus estadísticas y las tutorías que
 * tiene publicadas. Se llega desde Buscar Tutor (index.php?r=perfil-tutor&id=<id_usuario>).
 */
final class TutorController extends Controller
{
    /** Valoraciones que se muestran por vez en el perfil y tope de "Ver más". */
    private const VALORACIONES_POR_PAGINA = 5;
    private const MAX_PAGINAS_VALORACIONES = 20;

    public function perfil()
    {
        $idTutor = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) && strlen($_GET['id']) <= 10
            ? (int) $_GET['id']
            : 0;
        $idUsuario = Session::userId();
        $esPropio = $idTutor === (int) $idUsuario;

        try {
            $database = Database::getConnection();
            $perfil = $idTutor > 0 ? (new User($database))->findPerfilPublico($idTutor) : false;

            $ofertas = new OfertaTutoria($database);
            $esTutor = $perfil !== false && ($esPropio || $ofertas->resumenDeTutor($idTutor)['total'] > 0);

            if (!$esTutor) {
                $this->flash('error', 'Ese perfil de tutor no está disponible.');
                $this->redirect('index.php?r=buscar-tutor', 303);
            }

            $solicitudes = new SolicitudTutoria($database);
            $estadisticas = $solicitudes->resumenDeTutor($idTutor);
            $tutorias = $ofertas->listarActivasDeTutor($idTutor);

            // Las que el alumno ya pidió se marcan para no ofrecerlas otra vez
            $vigentes = $esPropio ? [] : $solicitudes->idsOfertasVigentes($idUsuario, $idTutor);
            foreach ($tutorias as $i => $tutoria) {
                $tutorias[$i]['ya_solicitada'] = isset($vigentes[(int) $tutoria['id_tutoria']]);
            }
        } catch (PDOException $exception) {
            error_log('Error al cargar el perfil del tutor: ' . $exception->getMessage());
            $this->flash('error', 'No se pudo cargar el perfil del tutor. Intentá nuevamente más tarde.');
            $this->redirect('index.php?r=buscar-tutor', 303);
        }

        // Aparte del resto: si los enlaces no se pueden leer, el perfil se muestra sin ellos
        $enlaces = [];
        try {
            foreach ((new EnlaceUsuario($database))->listarDeUsuario($idTutor) as $tipo => $url) {
                // Se vuelven a validar al mostrarlos, por si una fila se cargó sin pasar por la aplicación
                $segura = EnlaceUsuario::normalizarUrl($tipo, $url);
                if ($segura !== null) {
                    $enlaces[$tipo] = $segura;
                }
            }
        } catch (PDOException $exception) {
            error_log('Error al cargar los enlaces del tutor: ' . $exception->getMessage());
        }

        // Valoraciones, también aparte: sin su tabla el perfil se muestra sin esa sección.
        // Se muestran de a POR_PAGINA; "Ver más" pide la página siguiente (?vp=2) y trae todas hasta ella.
        $pagina = isset($_GET['vp']) && is_string($_GET['vp']) && ctype_digit($_GET['vp'])
            ? max(1, min(self::MAX_PAGINAS_VALORACIONES, (int) $_GET['vp']))
            : 1;
        $valoraciones = ['disponible' => false, 'resumen' => null, 'lista' => [], 'pagina' => $pagina, 'hayMas' => false];
        try {
            $modeloValoraciones = new Valoracion($database);
            $resumen = $modeloValoraciones->resumenDeTutor($idTutor);
            $lista = $resumen['total'] > 0
                ? $modeloValoraciones->listarDeTutor($idTutor, self::VALORACIONES_POR_PAGINA * $pagina)
                : [];
            $valoraciones = [
                'disponible' => true,
                'resumen' => $resumen,
                'lista' => $lista,
                'pagina' => $pagina,
                'hayMas' => $resumen['total'] > count($lista) && $pagina < self::MAX_PAGINAS_VALORACIONES,
            ];
        } catch (PDOException $exception) {
            error_log('Error al cargar las valoraciones del tutor: ' . $exception->getMessage());
        }

        $this->render('tutores/perfil', [
            'valoraciones' => $valoraciones,
            'perfil' => $perfil,
            'enlaces' => $enlaces,
            'estadisticas' => $estadisticas,
            'tutorias' => $tutorias,
            'esPropio' => $esPropio,
        ]);
    }
}
