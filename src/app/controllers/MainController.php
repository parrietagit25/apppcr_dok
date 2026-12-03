<?php
// app/controllers/MainController.php
require_once __DIR__ . '/../helpers/session.php';
app_session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Rrhh.php';
require_once __DIR__ . '/../models/Telemetria.php';

$pdo = Database::connect();
$userModel = new User($pdo);

$pdo_rrhh = Database::connect(); 
$class_rrhh = new Rrhh($pdo_rrhh);

// Permitir acceso sin sesión solo para documentación
if (isset($_GET['documentacion'])) {
    require_once __DIR__ . '/../views/documentacion.php';
    exit();
}

if (!isset($_SESSION['code'])) {
    header('Location: /app/views/salir.php');
    exit();
}

/* nombre de usuario */
$nombre = $userModel->nombre_colaborador();
$tipo_usuario = $userModel->get_tyte_user();
$codeSesion = trim($_SESSION['code'] ?? '');
$tiene_acceso_rrhh = (
    (int) $tipo_usuario === 1
    || (int) $tipo_usuario === 4
    || in_array($codeSesion, ['001404', '001688'], true)
);
$puede_manual_supervisor = $tiene_acceso_rrhh || (int) $tipo_usuario === 6;
$puede_manual_mantenimiento = $tiene_acceso_rrhh || (int) $tipo_usuario === 5;
$_SESSION['type_user'] = $tipo_usuario;

if (isset($_GET['telemetria_contexto']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!isset($_SESSION['code'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'No autenticado']);
        exit();
    }
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) {
        $data = [];
    }
    Telemetria::guardarContextoCliente($pdo, $data);
    echo json_encode(['ok' => true]);
    exit();
}

/* update frase de la semana */
if (isset($_POST['boton_frase_semana'])) {
    try {
        $class_rrhh->update_frase($_POST['frase_semana'], $_POST['id_frase']);
    } catch (\Throwable $th) {
        echo 'Error en el controlador actualizar frase';
    }
    
}

/* Frase de la semana*/
$frase = $class_rrhh->frase_semana();
/* listado de cumplea;os */
if (isset($_GET['cumple'])) {

    function obtenerMesEnEspanol($mesIngles) {
        $meses = [
            'January' => 'Enero',
            'February' => 'Febrero',
            'March' => 'Marzo',
            'April' => 'Abril',
            'May' => 'Mayo',
            'June' => 'Junio',
            'July' => 'Julio',
            'August' => 'Agosto',
            'September' => 'Septiembre',
            'October' => 'Octubre',
            'November' => 'Noviembre',
            'December' => 'Diciembre'
        ];
        return $meses[$mesIngles] ?? $mesIngles;
    }

    $cumple = $class_rrhh->dia_cumple();
    require_once __DIR__ . '/../views/cumple.php';
    exit();
}

if (isset($_GET['manual_colaborador'])) {
    require_once __DIR__ . '/../views/manuales/manual_colaborador.php';
    exit();
}

if (isset($_GET['manual_supervisor'])) {
    if (!$puede_manual_supervisor) {
        header('Location: ' . BASE_URL_CONTROLLER . '/MainController.php?manual_colaborador=1');
        exit();
    }
    require_once __DIR__ . '/../views/manuales/manual_supervisor.php';
    exit();
}

if (isset($_GET['manual_mantenimiento'])) {
    if (!$puede_manual_mantenimiento) {
        header('Location: ' . BASE_URL_CONTROLLER . '/MainController.php');
        exit();
    }
    require_once __DIR__ . '/../views/manuales/manual_mantenimiento.php';
    exit();
}

if (isset($_GET['mantenimineto'])) {
    require_once __DIR__ . '/../views/mantenimiento.php';
    exit();
}

if (!function_exists('foto_carnet_numero_colaborador')) {
    /**
     * Nombre de archivo de foto de carnet: número de colaborador (código sin el prefijo 00).
     * Coincide con imagen_carnet/{numero}.jpeg usado en el carnet.
     */
    function foto_carnet_numero_colaborador($codigo_empleado) {
        $codigo = preg_replace('/\D/', '', (string) $codigo_empleado);
        if ($codigo === '') {
            return '';
        }
        return strlen($codigo) > 2 ? substr($codigo, 2) : $codigo;
    }
}

if (!function_exists('foto_carnet_guardar_jpeg')) {
    function foto_carnet_guardar_jpeg($tmpPath, $destPath, &$error_message) {
        $error_message = '';
        $info = @getimagesize($tmpPath);
        if (!is_array($info) || empty($info[2])) {
            $error_message = 'El archivo no es una imagen válida.';
            return false;
        }

        $src = null;
        switch ((int) $info[2]) {
            case IMAGETYPE_JPEG:
                $src = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false;
                break;
            case IMAGETYPE_PNG:
                $src = function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false;
                break;
            case IMAGETYPE_WEBP:
                $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false;
                break;
            case IMAGETYPE_GIF:
                $src = function_exists('imagecreatefromgif') ? @imagecreatefromgif($tmpPath) : false;
                break;
            default:
                $error_message = 'Formato no permitido. Use JPG, PNG, WEBP o GIF.';
                return false;
        }

        if (!$src) {
            $error_message = 'No se pudo leer la imagen. Verifique el archivo e inténtelo de nuevo.';
            return false;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $max = 1200;
        $nw = $w;
        $nh = $h;
        if ($w > $max || $h > $max) {
            $ratio = min($max / $w, $max / $h);
            $nw = max(1, (int) round($w * $ratio));
            $nh = max(1, (int) round($h * $ratio));
        }

        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $ok = imagejpeg($dst, $destPath, 88);
        imagedestroy($dst);
        if (!$ok) {
            $error_message = 'No se pudo guardar la foto en el servidor.';
            return false;
        }
        return true;
    }
}

if (isset($_GET['mantenimiento_usuarios'])) {

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['actualizar_foto_colaborador'])) {
            $code = trim((string) ($_POST['codigo_empleado'] ?? ''));
            $numero = foto_carnet_numero_colaborador($code);
            $file = $_FILES['foto_colaborador'] ?? null;
            $errorUpload = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

            if ($numero === '') {
                echo "<div class='alert alert-danger'>Código de colaborador inválido.</div>";
            } elseif ($errorUpload === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
                echo "<div class='alert alert-danger'>Seleccione una imagen para registrar o actualizar la foto.</div>";
            } elseif ($errorUpload === UPLOAD_ERR_INI_SIZE || $errorUpload === UPLOAD_ERR_FORM_SIZE) {
                echo "<div class='alert alert-danger'>La imagen es demasiado grande. Use un archivo de menor tamaño.</div>";
            } elseif ($errorUpload !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                echo "<div class='alert alert-danger'>Error al subir la imagen. Inténtelo de nuevo.</div>";
            } elseif (($file['size'] ?? 0) > 8 * 1024 * 1024) {
                echo "<div class='alert alert-danger'>La imagen no puede superar 8 MB.</div>";
            } else {
                $imagesDir = realpath(__DIR__ . '/../../public/images');
                if ($imagesDir === false) {
                    echo "<div class='alert alert-danger'>No se encontró el directorio de imágenes.</div>";
                } else {
                    $destDir = $imagesDir . DIRECTORY_SEPARATOR . 'imagen_carnet';
                    if (!is_dir($destDir) && !@mkdir($destDir, 0775, true)) {
                        echo "<div class='alert alert-danger'>No se pudo preparar el directorio de fotos.</div>";
                    } else {
                        $destPath = $destDir . DIRECTORY_SEPARATOR . $numero . '.jpeg';
                        $errorFoto = '';
                        if (foto_carnet_guardar_jpeg($file['tmp_name'], $destPath, $errorFoto)) {
                            echo "<div class='alert alert-success'>Foto del colaborador " . htmlspecialchars($numero) . " registrada/actualizada correctamente.</div>";
                        } else {
                            echo "<div class='alert alert-danger'>" . htmlspecialchars($errorFoto ?: 'No se pudo guardar la foto.') . "</div>";
                        }
                    }
                }
            }
        } elseif (isset($_POST['actualizar_estatus_empleado'])) {
            $code = $_POST['codigo_empleado'] ?? '';
            $estatus = $_POST['estatus_empleado'] ?? '';
            if ($code !== '' && $estatus !== '') {
                $resultado = $userModel->actualizar_estatus_empleado($code, $estatus);
                if ($resultado) {
                    echo "<div class='alert alert-success'>Estatus del colaborador actualizado correctamente.</div>";
                } else {
                    echo "<div class='alert alert-danger'>Error al actualizar el estatus.</div>";
                }
            }
        } elseif (isset($_POST['actualizar_departamento_empleado'])) {
            $code = trim((string) ($_POST['codigo_empleado'] ?? ''));
            $departamento = trim((string) ($_POST['nombre_departamento'] ?? ''));
            if ($code !== '' && $departamento !== '') {
                $resultado = $userModel->actualizar_departamento_empleado($code, $departamento);
                if ($resultado) {
                    echo "<div class='alert alert-success'>Departamento actualizado correctamente.</div>";
                } else {
                    echo "<div class='alert alert-danger'>Error al actualizar el departamento.</div>";
                }
            } else {
                echo "<div class='alert alert-danger'>Debe indicar el departamento.</div>";
            }
        } elseif (isset($_POST['codigo_empleado']) && isset($_POST['nueva_password'])) {
            $code = $_POST['codigo_empleado'];
            $pass = $_POST['nueva_password'];

            $resultado = $userModel->actualizar_colaborador($pass, $code);

            if ($resultado) {
                echo "<div class='alert alert-success'>Regsitro Actualizado.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al actalizar.</div>";
            }
        }
    }

    $usuarios = $userModel->usuarios();
    $estatus_empleados = $userModel->get_estatus_empleados_distinct();
    $departamentos_lista = $userModel->get_departamentos_distinct();
    require_once __DIR__ . '/../views/mantenimiento_usuarios.php';
    exit();
}

if (isset($_GET['mantenimiento_encargados'])) {
    
    // Asignar supervisor (type_user = 6)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_encargado'])) {
        $code = $_POST['codigo_usuario'];
        
        if (!empty($code)) {
            $resultado = $userModel->asignar_tipo_encargado($code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Usuario asignado como supervisor correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al asignar supervisor.</div>";
            }
        }
    }

    // Remover supervisor (regresar a type_user = 2)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover_encargado'])) {
        $code = $_POST['codigo_usuario'];
        
        if (!empty($code)) {
            // Primero desactivar todas las relaciones de personal a cargo
            $personal_cargo = $userModel->get_personal_a_cargo($code);
            foreach ($personal_cargo as $relacion) {
                $userModel->remover_personal_a_cargo($relacion['id']);
            }
            
            // Luego remover el tipo de supervisor
            $resultado = $userModel->remover_tipo_encargado($code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Supervisor removido correctamente. Todas las relaciones de personal a cargo fueron desactivadas.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al remover supervisor.</div>";
            }
        }
    }

    // Asignar personal a cargo a un supervisor
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_personal_cargo'])) {
        $supervisor_code = $_POST['supervisor_code'] ?? '';
        $colaborador_code = $_POST['colaborador_code'] ?? '';
        
        if (!empty($supervisor_code) && !empty($colaborador_code)) {
            $resultado = $userModel->asignar_personal_a_cargo($supervisor_code, $colaborador_code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Personal a cargo asignado correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al asignar personal a cargo. Puede que ya esté asignado.</div>";
            }
        } else {
            echo "<div class='alert alert-danger'>Faltan datos para asignar personal a cargo.</div>";
        }
    }

    // Remover personal a cargo de un supervisor
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover_personal_cargo'])) {
        $id_relacion = $_POST['id_relacion'] ?? 0;
        
        if (!empty($id_relacion)) {
            $resultado = $userModel->remover_personal_a_cargo($id_relacion);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Personal a cargo removido correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al remover personal a cargo.</div>";
            }
        }
    }

    $usuarios = $userModel->usuarios_encargados();
    $usuarios_disponibles = $userModel->usuarios_disponibles_para_encargado();
    require_once __DIR__ . '/../views/mantenimiento_encargados.php';
    exit();
}

// Endpoint para obtener colaboradores disponibles para asignar
if (isset($_GET['obtener_colaboradores_disponibles'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    $supervisor_code = $_GET['supervisor_code'] ?? '';
    
    if (!empty($supervisor_code)) {
        $colaboradores = $userModel->colaboradores_disponibles_para_asignar($supervisor_code);
        echo json_encode([
            'success' => true,
            'colaboradores' => $colaboradores
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Código de supervisor no proporcionado'
        ]);
    }
    exit();
}

// ============================================
// NUEVO SISTEMA R-ENCARGADOS (PARALELO)
// ============================================

if (isset($_GET['mantenimiento_r_encargados'])) {
    
    // Solo admin puede acceder (tipo_usuario == 1)
    $tipo_usuario_actual = $userModel->get_tyte_user();
    if ($tipo_usuario_actual != 1) {
        header("Location: " . BASE_URL_CONTROLLER . "/MainController.php");
        exit();
    }
    
    // Asignar supervisor (type_user = 6)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_encargado'])) {
        $code = $_POST['codigo_usuario'];
        
        if (!empty($code)) {
            $resultado = $userModel->asignar_tipo_encargado($code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Usuario asignado como supervisor correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al asignar supervisor.</div>";
            }
        }
    }

    // Remover supervisor (regresar a type_user = 2)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover_encargado'])) {
        $code = $_POST['codigo_usuario'];
        
        if (!empty($code)) {
            // Primero desactivar todas las relaciones de personal a cargo
            $personal_cargo = $userModel->get_personal_a_cargo($code);
            foreach ($personal_cargo as $relacion) {
                $userModel->remover_personal_a_cargo($relacion['id']);
            }
            
            // Luego remover el tipo de supervisor
            $resultado = $userModel->remover_tipo_encargado($code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Supervisor removido correctamente. Todas las relaciones de personal a cargo fueron desactivadas.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al remover supervisor.</div>";
            }
        }
    }

    // Asignar personal a cargo a un supervisor
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_personal_cargo'])) {
        $supervisor_code = $_POST['supervisor_code'] ?? '';
        $colaborador_code = $_POST['colaborador_code'] ?? '';
        
        if (!empty($supervisor_code) && !empty($colaborador_code)) {
            $resultado = $userModel->asignar_personal_a_cargo($supervisor_code, $colaborador_code);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Personal a cargo asignado correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al asignar personal a cargo. Puede que ya esté asignado.</div>";
            }
        } else {
            echo "<div class='alert alert-danger'>Faltan datos para asignar personal a cargo.</div>";
        }
    }

    // Remover personal a cargo de un supervisor
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover_personal_cargo'])) {
        $id_relacion = $_POST['id_relacion'] ?? 0;
        
        if (!empty($id_relacion)) {
            $resultado = $userModel->remover_personal_a_cargo($id_relacion);
            
            if ($resultado) {
                echo "<div class='alert alert-success'>Personal a cargo removido correctamente.</div>";
            } else {
                echo "<div class='alert alert-danger'>Error al remover personal a cargo.</div>";
            }
        }
    }

    $usuarios = $userModel->usuarios_encargados();
    $usuarios_disponibles = $userModel->usuarios_disponibles_para_encargado();
    require_once __DIR__ . '/../views/mantenimiento_r_encargados.php';
    exit();
}

// Endpoint para obtener colaboradores disponibles para asignar (R-)
if (isset($_GET['obtener_colaboradores_disponibles_r'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    $supervisor_code = $_GET['supervisor_code'] ?? '';
    
    if (!empty($supervisor_code)) {
        $colaboradores = $userModel->colaboradores_disponibles_para_asignar($supervisor_code);
        echo json_encode([
            'success' => true,
            'colaboradores' => $colaboradores
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Código de supervisor no proporcionado'
        ]);
    }
    exit();
}

// Endpoint para autocompletado de usuarios
if (isset($_GET['buscar_usuarios_autocomplete'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    try {
        $termino = $_GET['q'] ?? '';
        
        if (!empty($termino) && strlen(trim($termino)) >= 2) {
            $usuarios = $userModel->buscar_usuarios_autocomplete($termino);
            echo json_encode($usuarios, JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([]);
        }
    } catch (Exception $e) {
        error_log("Error en buscar_usuarios_autocomplete endpoint: " . $e->getMessage());
        echo json_encode(['error' => 'Error al buscar usuarios']);
    }
    exit();
}

if (isset($_GET['mantenimiento_vacaciones'])) {
    $vacaciones = $class_rrhh->reporte_vacaciones();
    require_once __DIR__ . '/../views/mantenimiento_vacaciones.php';
    exit();
}

if (isset($_GET['mantenimiento_cumple'])) {
    $codeSesion = trim($_SESSION['code'] ?? '');
    $tiene_acceso_mant_cumple = (
        $tipo_usuario == 1
        || $tipo_usuario == 4
        || $tipo_usuario == 5
        || in_array($codeSesion, ['001404', '001688'], true)
    );
    if (!$tiene_acceso_mant_cumple) {
        header('Location: ' . BASE_URL_CONTROLLER . '/MainController.php');
        exit();
    }

    $mensaje_cumple = '';
    $mensaje_cumple_tipo = 'info';
    $cumple_config_disponible = $class_rrhh->cumpleConfigTablaDisponible();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_cumple'], $_POST['codigo_empleado'])) {
        $codigoCumple = trim((string) $_POST['codigo_empleado']);
        $accion = (string) $_POST['accion_cumple'];
        if ($codigoCumple !== '') {
            if ($accion === 'ocultar') {
                $ok = $class_rrhh->guardarVisibilidadCumple($codigoCumple, false, $codeSesion, 'Oculto desde Mant Cumple');
                $mensaje_cumple = $ok
                    ? 'Colaborador quitado de la lista pública de cumpleaños.'
                    : 'No se pudo ocultar. Verifique que exista la tabla cumple_config.';
                $mensaje_cumple_tipo = $ok ? 'success' : 'danger';
            } elseif ($accion === 'mostrar') {
                $ok = $class_rrhh->guardarVisibilidadCumple($codigoCumple, true, $codeSesion);
                $mensaje_cumple = $ok
                    ? 'Colaborador visible nuevamente en la lista de cumpleaños.'
                    : 'No se pudo restaurar la visibilidad.';
                $mensaje_cumple_tipo = $ok ? 'success' : 'danger';
            }
        }
    }

    $cumple_mantenimiento = $class_rrhh->listarCumpleanerosMantenimiento();
    require_once __DIR__ . '/../views/mantenimiento_cumple.php';
    exit();
}

if (isset($_GET['mantenimiento_correo'])) {
    if (!$puede_manual_mantenimiento) {
        header('Location: ' . BASE_URL_CONTROLLER . '/MainController.php');
        exit();
    }

    require_once __DIR__ . '/../helpers/resend_env.php';
    require_once __DIR__ . '/../core/MailService.php';

    $mensaje_correo = '';
    $mensaje_correo_tipo = 'info';
    $email_destino_default = '';

    $stmtEmail = $pdo->prepare(
        'SELECT email FROM empleados WHERE codigo_empleado = :code LIMIT 1'
    );
    $stmtEmail->execute([':code' => $codeSesion]);
    $rowEmail = $stmtEmail->fetch(PDO::FETCH_ASSOC);
    if ($rowEmail && !empty($rowEmail['email'])) {
        $email_destino_default = trim((string) $rowEmail['email']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_prueba_correo'])) {
        $email_destino = trim((string) ($_POST['email_destino'] ?? ''));
        $asunto = 'Prueba Resend — apppcr.net';
        $cuerpo = '<p>Este es un correo de prueba enviado desde <strong>apppcr.net</strong> mediante Resend.</p>'
            . '<p><strong>Fecha:</strong> ' . htmlspecialchars(date('d/m/Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p><strong>Usuario sesión:</strong> ' . htmlspecialchars($codeSesion, ENT_QUOTES, 'UTF-8')
            . ' — ' . htmlspecialchars((string) $nombre, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>Si recibió este mensaje, el envío de correos está funcionando correctamente.</p>';

        $resultado = MailService::enviar($email_destino, [], $asunto, $cuerpo);
        if ($resultado === true) {
            $mensaje_correo = 'Correo de prueba enviado a ' . $email_destino . '. Revise la bandeja de entrada (y spam).';
            $mensaje_correo_tipo = 'success';
        } else {
            $mensaje_correo = $resultado;
            $mensaje_correo_tipo = 'danger';
        }
        $email_destino_default = $email_destino;
    }

    $resend_api_valor = resend_env('RESEND_API_KEY', '');
    $resend_api_configurada = trim($resend_api_valor) !== '';
    $resend_from_email = resend_env('RESEND_FROM_EMAIL', 'notificaciones@automarket.com.pa');
    $resend_from_name = resend_env('RESEND_FROM_NAME', 'AM Gente notificaciones');

    $env_candidatos = ['/var/www/secrets/.env', __DIR__ . '/../../.env'];
    $env_archivo_ruta = $env_candidatos[0];
    foreach ($env_candidatos as $candidato) {
        if (is_readable($candidato)) {
            $env_archivo_ruta = $candidato;
            break;
        }
    }
    $env_archivo_existe = is_readable($env_archivo_ruta);
    $env_getenv_valor = getenv('RESEND_API_KEY');
    $env_getenv_activo = $env_getenv_valor !== false && trim((string) $env_getenv_valor) !== '';
    $env_getenv_len = $env_getenv_activo ? strlen(trim((string) $env_getenv_valor)) : 0;

    $env_archivo_tiene_key = false;
    $env_archivo_key_len = 0;
    if ($env_archivo_existe) {
        $varsArchivo = function_exists('dotenv_vars_from_disk') ? dotenv_vars_from_disk() : [];
        if (isset($varsArchivo['RESEND_API_KEY']) && trim($varsArchivo['RESEND_API_KEY']) !== '') {
            $env_archivo_tiene_key = true;
            $env_archivo_key_len = strlen(trim($varsArchivo['RESEND_API_KEY']));
        } elseif (is_readable($env_archivo_ruta)) {
            $raw = file_get_contents($env_archivo_ruta);
            if ($raw !== false && preg_match('/RESEND_API_KEY\s*=\s*(\S+)/', $raw, $m)) {
                $env_archivo_tiene_key = true;
                $env_archivo_key_len = strlen(trim($m[1], "\"'"));
            }
        }
    }

    require_once __DIR__ . '/../views/mantenimiento_correo.php';
    exit();
}

if (isset($_GET['cambiar_estado_usuario'])) {

    $codigo = $_POST['codigo_empleado'];
    $estadoActual = (int) $_POST['estado_actual'];
    $nuevoEstado = $estadoActual === 1 ? 0 : 1;

    $resultado = $userModel->cambiarEstadoUsuario($codigo, $nuevoEstado);
    $usuarios = $userModel->usuarios();
    $estatus_empleados = $userModel->get_estatus_empleados_distinct();
    $departamentos_lista = $userModel->get_departamentos_distinct();
    require_once __DIR__ . '/../views/mantenimiento_usuarios.php';
    exit();
}

if (isset($_GET['cambiar_estado_usuario_encargado'])) {

    $codigo = $_POST['codigo_empleado'];
    $estadoActual = (int) $_POST['estado_actual'];
    $nuevoEstado = $estadoActual === 1 ? 0 : 1;

    $resultado = $userModel->cambiarEstadoUsuario($codigo, $nuevoEstado);
    $usuarios = $userModel->usuarios_encargados();
    require_once __DIR__ . '/../views/mantenimiento_encargados.php';
    exit();
}

if (isset($_GET['mantenimiento_usuarios_no_listados'])) {

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_usuario'])) {
        // Generar código automáticamente si está vacío o es muy largo
        $codigo_input = $_POST['codigo_empleado'] ?? '';
        if (empty($codigo_input) || strlen($codigo_input) > 6) {
            $codigo = 'E' . (time() % 100000); // Máximo 6 caracteres
        } else {
            $codigo = substr($codigo_input, 0, 6); // Limitar a 6 caracteres
        }
        
        $nombre = $_POST['nombre'];
        $apellido = $_POST['apellido'];
        $fecha_nacimiento = $_POST['fecha_nacimiento'];
        $password = $_POST['password'];
        
        // Nuevos campos
        $cedula = $_POST['cedula'] ?? '';
        $email = $_POST['email'] ?? '';
        $telefono1 = $_POST['telefono1'] ?? '';
        $telefono2 = $_POST['telefono2'] ?? '';
        $direccion1 = $_POST['direccion1'] ?? '';
        $estado_civil = $_POST['estado_civil'] ?? '';
        $nombre_departamento = $_POST['nombre_departamento'] ?? '';
        $nombre_cargo = $_POST['nombre_cargo'] ?? '';
        $fecha_ingreso = $_POST['fecha_ingreso'] ?? '';
        $salario_pactado = $_POST['salario_pactado'] ?? 0;
        $estatus_empleado = $_POST['estatus_empleado'] ?? 'A';
        $seguro_social = $_POST['seguro_social'] ?? '';
        $sexo = $_POST['sexo'] ?? '';
        $nacionalidad = $_POST['nacionalidad'] ?? 'Panameña';

        // Estado y tipo por defecto
        $stat = 1;
        $type_user = 2;

        // Usar versión simplificada que maneja campos NOT NULL
        require_once __DIR__ . '/../models/User_simple.php';
        $userSimple = new UserSimple($pdo);
        $resultado = $userSimple->registrar_usuario_simple($codigo, $nombre, $apellido, $fecha_nacimiento, $password, $cedula, $email, $telefono1, $nombre_departamento, $nombre_cargo, $fecha_ingreso, $salario_pactado, $estatus_empleado, $seguro_social, $sexo, $nacionalidad, $stat, $type_user);

        if ($resultado) {
            echo "<div class='alert alert-success'>Usuario registrado exitosamente como externo con código: <strong>" . $codigo . "</strong></div>";
        } else {
            echo "<div class='alert alert-danger'>Error al registrar el usuario. Verifique que todos los campos requeridos estén presentes y que el código no esté duplicado.</div>";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_password'])) {
        $code = $_POST['codigo_empleado'];
        $pass = $_POST['nueva_password'];

        $resultado = $userModel->actualizar_colaborador($pass, $code);

        if ($resultado) {
            echo "<div class='alert alert-success'>Regsitro Actualizado.</div>";
        } else {
            echo "<div class='alert alert-danger'>Error al actalizar.</div>";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_usuario'])) {
        
        $code = $_POST['codigo_empleado'];
        $nombre = $_POST['nombre'];
        $apellido = $_POST['apellido'];
        $fecha_nacimiento = trim((string) ($_POST['fecha_nacimiento'] ?? ''));
        if ($fecha_nacimiento === '') {
            $fecha_nacimiento = null;
        }
        
        // Nuevos campos
        $cedula = $_POST['cedula'] ?? '';
        $email = $_POST['email'] ?? '';
        $telefono1 = $_POST['telefono1'] ?? '';
        $telefono2 = $_POST['telefono2'] ?? '';
        $direccion1 = $_POST['direccion1'] ?? '';
        $estado_civil = $_POST['estado_civil'] ?? '';
        $nombre_departamento = $_POST['nombre_departamento'] ?? '';
        $nombre_cargo = $_POST['nombre_cargo'] ?? '';
        $fecha_ingreso = trim((string) ($_POST['fecha_ingreso'] ?? ''));
        if ($fecha_ingreso === '') {
            $fecha_ingreso = null;
        }
        $salario_pactado = $_POST['salario_pactado'] ?? 0;
        $estatus_empleado = $_POST['estatus_empleado'] ?? 'A';
        $seguro_social = $_POST['seguro_social'] ?? '';
        $sexo = $_POST['sexo'] ?? '';
        $nacionalidad = $_POST['nacionalidad'] ?? 'Panameña';

        $resultado = $userModel->editar_usuario_completo($code, $nombre, $apellido, $fecha_nacimiento, $cedula, $email, $telefono1, $telefono2, $direccion1, $estado_civil, $nombre_departamento, $nombre_cargo, $fecha_ingreso, $salario_pactado, $estatus_empleado, $seguro_social, $sexo, $nacionalidad);
        if ($resultado) {
            echo "<div class='alert alert-success'>Registro Actualizado.</div>";
        } else {
            echo "<div class='alert alert-danger'>Error al actualizar.</div>";
        }
    }

    $usuarios_no_listados = $userModel->usuarios_no_listados();
    require_once __DIR__ . '/../views/mantenimiento_usuarios_no_listados.php';
    exit();
}

if (isset($_GET['mantenimiento_permisos'])) {

    $solicitudes = $class_rrhh->obtenerSolicitudesUnificadas();

    require_once __DIR__ . '/../views/mantenimiento_permisos.php';
    exit();
}

if (isset($_GET['ia'])) {

    require_once __DIR__ . '/../views/ia.php';
    exit();
}

if (isset($_GET['poliza'])) {

    require_once __DIR__ . '/../views/poliza.php';
    exit();
    
}

if (isset($_GET['n_poliza'])) {

    require_once __DIR__ . '/../views/n_poliza.php';
    exit();
    
}

if (isset($_GET['mi_carnet_n_poliza'])) {

    require_once __DIR__ . '/../views/mi_carnet_n_poliza.php';
    exit();
    
}

if (isset($_GET['info_poliza'])) {

    require_once __DIR__ . '/../views/info_mapfre.php';
    exit();
    
}

if (isset($_GET['telemedicina'])) {

    require_once __DIR__ . '/../views/telemedicina.php';
    exit();
    
}

if (isset($_GET['instructivos_buscar_colaborador'])) {
    header('Content-Type: application/json; charset=utf-8');
    $tiene_acceso_rrhh_json = ((int) $tipo_usuario === 1 || (int) $tipo_usuario === 4
        || in_array(trim($_SESSION['code'] ?? ''), ['001404', '001688'], true));
    if (!$tiene_acceso_rrhh_json) {
        http_response_code(403);
        echo json_encode([]);
        exit();
    }
    require_once __DIR__ . '/../models/Instructivos.php';
    $instructivosModel = new Instructivos($pdo);
    $termino = $_GET['q'] ?? '';
    echo json_encode(
        $instructivosModel->buscarColaboradores($termino),
        JSON_UNESCAPED_UNICODE
    );
    exit();
}

if (isset($_GET['instructivos_disponibles_json'])) {
    header('Content-Type: application/json; charset=utf-8');
    $tiene_acceso_rrhh_json = ((int) $tipo_usuario === 1 || (int) $tipo_usuario === 4
        || in_array(trim($_SESSION['code'] ?? ''), ['001404', '001688'], true));
    if (!$tiene_acceso_rrhh_json) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No autorizado']);
        exit();
    }
    require_once __DIR__ . '/../models/Instructivos.php';
    $instructivosModel = new Instructivos($pdo);
    $doc = $_GET['documento'] ?? '';
    if (!$instructivosModel->codigoValido($doc) || !empty(Instructivos::DOCUMENTOS[$doc]['publico'])) {
        echo json_encode(['success' => false, 'message' => 'Documento inválido']);
        exit();
    }
    echo json_encode([
        'success' => true,
        'colaboradores' => $instructivosModel->listarColaboradoresDisponibles($doc),
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

if (isset($_GET['instructivos_asignar_json']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $tiene_acceso_rrhh_json = ((int) $tipo_usuario === 1 || (int) $tipo_usuario === 4
        || in_array(trim($_SESSION['code'] ?? ''), ['001404', '001688'], true));
    if (!$tiene_acceso_rrhh_json) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No autorizado']);
        exit();
    }
    require_once __DIR__ . '/../models/Instructivos.php';
    $instructivosModel = new Instructivos($pdo);
    $codigo_sesion = trim($_SESSION['code'] ?? '');
    $doc = $_POST['documento_codigo'] ?? '';
    $codigo_colab = $_POST['codigo_empleado'] ?? '';
    $errorAsignacion = $instructivosModel->mensajeErrorAsignacion($doc, $codigo_colab);
    if ($errorAsignacion !== null) {
        echo json_encode(['success' => false, 'message' => $errorAsignacion], JSON_UNESCAPED_UNICODE);
        exit();
    }
    if ($instructivosModel->asignar($doc, $codigo_colab, $codigo_sesion)) {
        echo json_encode([
            'success' => true,
            'message' => 'Colaborador asignado correctamente.',
            'codigo_empleado' => trim($codigo_colab),
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => false, 'message' => 'No se pudo asignar el colaborador.'], JSON_UNESCAPED_UNICODE);
    }
    exit();
}

if (isset($_GET['instructivos_asignados_json'])) {
    header('Content-Type: application/json; charset=utf-8');
    $tiene_acceso_rrhh_json = ((int) $tipo_usuario === 1 || (int) $tipo_usuario === 4
        || in_array(trim($_SESSION['code'] ?? ''), ['001404', '001688'], true));
    if (!$tiene_acceso_rrhh_json) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No autorizado']);
        exit();
    }
    require_once __DIR__ . '/../models/Instructivos.php';
    $instructivosModel = new Instructivos($pdo);
    $doc = $_GET['documento'] ?? '';
    if (!$instructivosModel->codigoValido($doc) || !empty(Instructivos::DOCUMENTOS[$doc]['publico'])) {
        echo json_encode(['success' => false, 'message' => 'Documento inválido']);
        exit();
    }
    echo json_encode([
        'success' => true,
        'asignados' => $instructivosModel->listarAsignados($doc),
    ]);
    exit();
}

if (isset($_GET['instructivos_asegurado'])) {

    require_once __DIR__ . '/../models/Instructivos.php';
    $instructivosModel = new Instructivos($pdo);

    $tiene_acceso_rrhh_instructivos = ((int) $tipo_usuario === 1 || (int) $tipo_usuario === 4
        || in_array(trim($_SESSION['code'] ?? ''), ['001404', '001688'], true));
    $codigo_sesion = trim($_SESSION['code'] ?? '');
    $url_base_instructivos = rtrim(BASE_URL_CONTROLLER, '/') . '/MainController.php?instructivos_asegurado=1';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tiene_acceso_rrhh_instructivos) {
        if (isset($_POST['instructivos_asignar'])) {
            $doc = $_POST['documento_codigo'] ?? '';
            $codigo_colab = $_POST['codigo_empleado'] ?? '';
            if ($instructivosModel->asignar($doc, $codigo_colab, $codigo_sesion)) {
                header('Location: ' . $url_base_instructivos . '&msg=asignado');
            } else {
                header('Location: ' . $url_base_instructivos . '&msg=error_asignar');
            }
            exit();
        }
        if (isset($_POST['instructivos_quitar'])) {
            $id = (int) ($_POST['id_asignacion'] ?? 0);
            if ($id > 0 && $instructivosModel->quitar($id)) {
                header('Location: ' . $url_base_instructivos . '&msg=quitado');
            } else {
                header('Location: ' . $url_base_instructivos . '&msg=error_quitar');
            }
            exit();
        }
    }

    $documentos_instructivos = [];
    foreach (Instructivos::DOCUMENTOS as $codigo => $meta) {
        $puede_ver = $instructivosModel->puedeVer($codigo, $codigo_sesion, $tiene_acceso_rrhh_instructivos);
        if (!$puede_ver) {
            continue;
        }
        $documentos_instructivos[$codigo] = $meta;
        $documentos_instructivos[$codigo]['codigo'] = $codigo;
        $documentos_instructivos[$codigo]['url_pdf'] = Instructivos::urlPdf($meta['archivo']);
        $documentos_instructivos[$codigo]['restringido'] = empty($meta['publico']);
    }

    $colaboradores_instructivos = $tiene_acceso_rrhh_instructivos
        ? $instructivosModel->listarColaboradoresActivos()
        : [];

    require_once __DIR__ . '/../views/instructivos_asegurado.php';
    exit();
    
}

if (isset($_GET['portal_asegurados'])) {

    require_once __DIR__ . '/../views/portal_asegurados.php';
    exit();
    
}

if (isset($_GET['info_palig'])) {

    require_once __DIR__ . '/../views/info_palig.php';
    exit();
    
}

// Cargar la vista
require_once __DIR__ . '/../views/main.php';
