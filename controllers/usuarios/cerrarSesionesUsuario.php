<?php

if (realpath($_SERVER["SCRIPT_FILENAME"] ?? "") === __FILE__) {
    http_response_code(404);
    exit();
}

require_once __DIR__ . "/../bitacora/registrarActividad.php";

if (isset($_POST["btnCerrarSesiones"])) {
    $objetivo = filter_input(INPUT_POST, "idUsuario", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

    try {
        if (!$objetivo || $objetivo === (int) $_SESSION["userId"]) {
            throw new InvalidArgumentException("Seleccione otra cuenta. Para salir de la suya, use Cerrar sesión.");
        }

        $conexion->beginTransaction();
        $consulta = $conexion->prepare("SELECT loginStatus FROM users WHERE userId = ? FOR UPDATE");
        $consulta->execute([$objetivo]);
        if ($consulta->fetchColumn() !== "Habilitado") {
            throw new InvalidArgumentException("El usuario debe existir y estar habilitado para cerrar sus sesiones.");
        }
        registrarActividad($conexion, "Usuarios", "Cierre de sesiones", $objetivo, "El administrador invalidó las sesiones abiertas.");
        $conexion->commit();
        echo '<div class="alert alert-success" role="status">Se cerraron las sesiones del usuario. Puede volver a iniciar sesión.</div>';
    } catch (InvalidArgumentException $e) {
        echo '<div class="alert alert-warning" role="alert">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, "UTF-8") . '</div>';
    } catch (PDOException $e) {
        error_log($e->getMessage());
        echo '<div class="alert alert-danger" role="alert">No se pudieron cerrar las sesiones. Inténtelo nuevamente.</div>';
    } finally {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
    }
}
