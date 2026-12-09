<?php
require_once __DIR__ . "/../middlewares/protegerAdmin.php";
require_once __DIR__ . "/../middlewares/protegerCsrfAdmin.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../controllers/proformas/consultarProforma.php";

$buscar = is_string($_GET["buscar"] ?? null) ? mb_substr(trim($_GET["buscar"]), 0, 100) : "";
$rolFiltro = in_array($_GET["rol"] ?? null, ["Administrador", "Cliente"], true) ? $_GET["rol"] : "";
$estadoFiltro = in_array($_GET["estado"] ?? null, ["Habilitado", "Deshabilitado"], true) ? $_GET["estado"] : "";
$idDetalle = filter_input(INPUT_GET, "detalle", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$filtros = array_filter(["buscar" => $buscar, "rol" => $rolFiltro, "estado" => $estadoFiltro], static fn($valor) => $valor !== "");
$enlaceListado = "usuarios.php" . ($filtros ? "?" . http_build_query($filtros) : "");

exigirOperacionPost(["btnInsertar", "btnModificar", "btnEliminar", "btnCambiarEstado", "btnCerrarSesiones"]);

ob_start();

include __DIR__ . "/../controllers/usuarios/registrarUsuario.php";
include __DIR__ . "/../controllers/usuarios/eliminarUsuario.php";
include __DIR__ . "/../controllers/usuarios/modificarUsuario.php";
include __DIR__ . "/../controllers/usuarios/cambiarEstadoUsuario.php";
include __DIR__ . "/../controllers/usuarios/cerrarSesionesUsuario.php";

$mensajes = ob_get_clean();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $_SESSION["resultadoUsuarios"] = $mensajes;
    $destino = $filtros;
    if ($idDetalle && !(isset($_POST["btnEliminar"]) && str_contains($mensajes, "alert-success"))) {
        $destino["detalle"] = $idDetalle;
    }
    header("Location: " . BASE_URL . "admin/usuarios.php" . ($destino ? "?" . http_build_query($destino) : ""), true, 303);
    exit();
}
$mensajes = $_SESSION["resultadoUsuarios"] ?? $mensajes;
unset($_SESSION["resultadoUsuarios"]);

// Estadísticas
$totalUsuarios = 0;
$totalAdmins = 0;
$totalClientes = 0;

try {
    $stmtTotal = $conexion->query(
        "SELECT COUNT(*) AS total FROM users"
    );

    $totalUsuarios = (int) $stmtTotal->fetch(PDO::FETCH_ASSOC)["total"];

    $stmtAdmins = $conexion->prepare(
        "SELECT COUNT(*) AS total FROM users WHERE role = :role"
    );

    $stmtAdmins->execute([":role" => "Administrador"]);

    $totalAdmins = (int) $stmtAdmins->fetch(PDO::FETCH_ASSOC)["total"];

    $stmtClientes = $conexion->prepare(
        "SELECT COUNT(*) AS total FROM users WHERE role = :role"
    );

    $stmtClientes->execute([":role" => "Cliente"]);

    $totalClientes = (int) $stmtClientes->fetch(PDO::FETCH_ASSOC)["total"];
} catch (PDOException $e) {

    $mensajes .= '<div class="alert alert-danger">
        Error al cargar las estadísticas.
    </div>';
}

$detalleUsuario = null;
$pedidosUsuario = $proformasUsuario = $actividadUsuario = [];
try {
    $condiciones = [];
    $parametros = [];
    if ($buscar !== "") {
        $condiciones[] = "email LIKE ? ESCAPE '!'";
        $parametros[] = "%" . strtr($buscar, ["!" => "!!", "%" => "!%", "_" => "!_"]) . "%";
    }
    if ($rolFiltro !== "") {
        $condiciones[] = "role = ?";
        $parametros[] = $rolFiltro;
    }
    if ($estadoFiltro !== "") {
        $condiciones[] = "loginStatus = ?";
        $parametros[] = $estadoFiltro;
    }
    if ($idDetalle) {
        $condiciones = ["userId = ?"];
        $parametros = [$idDetalle];
    }
    $where = $condiciones ? " WHERE " . implode(" AND ", $condiciones) : "";
    $sql = $conexion->prepare("SELECT userId, email, role, loginStatus, registerDate
        FROM users $where ORDER BY userId DESC");
    $sql->execute($parametros);

    $usuarios = $sql->fetchAll(PDO::FETCH_OBJ);
    if ($idDetalle && $usuarios) {
        $detalleUsuario = $usuarios[0];
        $consulta = $conexion->prepare("
            SELECT idPedido, Estado, Total FROM pedidos
            WHERE userId = ? ORDER BY fechaPedido DESC, idPedido DESC LIMIT 5
        ");
        $consulta->execute([$idDetalle]);
        $pedidosUsuario = $consulta->fetchAll(PDO::FETCH_ASSOC);
        $consulta = $conexion->prepare("
            SELECT idProforma, Total, " . ESTADO_PROFORMA_SQL . " AS estadoActual
            FROM proformas WHERE userId = ? ORDER BY fechaEmision DESC, idProforma DESC LIMIT 5
        ");
        $consulta->execute([$idDetalle]);
        $proformasUsuario = $consulta->fetchAll(PDO::FETCH_ASSOC);
        $consulta = $conexion->prepare("
            SELECT fechaRegistro, Accion, Descripcion FROM bitacora
            WHERE Modulo = 'Usuarios' AND idRegistro = ? ORDER BY idBitacora DESC LIMIT 8
        ");
        $consulta->execute([$idDetalle]);
        $actividadUsuario = $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    responderError(503, "No se pudo cargar el listado. Inténtelo nuevamente.");
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <link rel="icon" href="../favicon.ico" type="image/x-icon">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestión de usuarios | InvenTech Solutions</title>

    <script src="https://kit.fontawesome.com/4b21b27482.js"
        crossorigin="anonymous"></script>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="../css/sidebar.css?v=2.0">
    <link rel="stylesheet" href="../css/crud.css?v=2.0">

</head>

<body>


    <?php require_once __DIR__ . "/sidebar.php"; ?>

    <div class="admin-content">


        <header class="admin-topbar">

            <div class="topbar-left">
                <span class="topbar-title">
                    Administración / Usuarios
                </span>
            </div>

        </header>


        <main class="admin-main">


            <div class="mb-4">
                <h1>Gestión de usuarios</h1>
            </div>

            <?php if (!$detalleUsuario): ?>
            <!-- Indicadores -->
            <div class="row g-3 mb-4">


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-total border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1"> Total de usuarios</p>
                                <h3 class="resumen-numero mb-0"><?= $totalUsuarios ?></h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-users"></i>
                            </div>

                        </div>
                    </div>
                </div>


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-admin border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1">Administradores</p>
                                <h3 class="resumen-numero mb-0"><?= $totalAdmins ?></h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-user-shield"></i>
                            </div>

                        </div>
                    </div>
                </div>


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-cliente border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1">Clientes</p>
                                <h3 class="resumen-numero mb-0"><?= $totalClientes ?></h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-user"></i>
                            </div>

                        </div>
                    </div>
                </div>

            </div>


            <?php endif; ?>
            <?= $mensajes ?>

            <?php if ($detalleUsuario): ?>
                <?php require __DIR__ . "/../includes/detalleUsuarioAdmin.php"; ?>
            <?php else: ?>
            <?php if ($idDetalle): ?>
                <p class="alert alert-warning" role="alert">Esta cuenta ya no está disponible.</p>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">

                <div>
                    <h1 class="fw-bold mb-1"> Usuarios registrados </h1>
                </div>

                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalRegistrar">
                    <i class="fa-solid fa-user-plus me-2"></i> Agregar usuario
                </button>

            </div>

            <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <label>Correo electrónico
                    <input type="search" class="form-control" name="buscar" maxlength="100" value="<?= htmlspecialchars($buscar) ?>">
                </label>
                <label>Rol
                    <select name="rol" class="form-select">
                        <option value="">Todos</option>
                        <?php foreach (["Administrador", "Cliente"] as $rol): ?>
                            <option <?= $rolFiltro === $rol ? "selected" : "" ?>><?= $rol ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Estado
                    <select name="estado" class="form-select">
                        <option value="">Todos</option>
                        <?php foreach (["Habilitado", "Deshabilitado"] as $opcion): ?>
                            <option <?= $estadoFiltro === $opcion ? "selected" : "" ?>><?= $opcion ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn btn-outline-dark">Filtrar</button>
                <?php if ($filtros): ?>
                    <a href="usuarios.php" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </form>

            <!-- Lista de usuarios -->
            <div class="crud-card">

                <div class="table-responsive" tabindex="0">

                    <table class="table crud-table table-hover align-middle mb-0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Correo electrónico</th>
                                <th>Rol</th>
                                <th>Estado</th>
                                <th>Fecha de registro</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($usuarios)) { ?>

                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <?= $filtros ? "No hay usuarios que coincidan con los filtros." : "No hay usuarios registrados." ?>
                                    </td>
                                </tr>

                            <?php } ?>

                            <?php foreach ($usuarios as $datos) {

                                $idUsuario = (int) $datos->userId;

                                $inicial = strtoupper(substr($datos->email, 0, 1));

                                $esAdmin = $datos->role === "Administrador";

                                $esActivo = $datos->loginStatus === "Habilitado";
                            ?>

                                <tr>


                                    <td class="text-muted text-nowrap">
                                        #<?= $idUsuario ?>
                                    </td>


                                    <td>
                                        <div class="usuario-tabla-info">
                                            <a class="fw-semibold" title="<?= htmlspecialchars($datos->email) ?>" href="<?= htmlspecialchars("usuarios.php?" . http_build_query([...$filtros, "detalle" => $idUsuario])) ?>">
                                                <?= htmlspecialchars($datos->email) ?>
                                            </a>
                                        </div>
                                    </td>


                                    <td>
                                        <span class="rol-badge <?= $esAdmin ? 'rol-admin' : 'rol-cliente' ?>">
                                            <?= htmlspecialchars($datos->role) ?>
                                        </span>
                                    </td>


                                    <td>
                                        <span class="usuario-tabla-estado <?= $esActivo ? 'estado-activo' : 'estado-inactivo' ?>">
                                            <span class="estado-punto"></span>
                                            <?= htmlspecialchars((string) $datos->loginStatus) ?>
                                        </span>

                                    </td>


                                    <td class="text-nowrap">
                                        <?= htmlspecialchars((string) $datos->registerDate) ?>
                                    </td>


                                    <td>
                                        <div class="crud-acciones">

                                            <a class="btn btn-outline-dark btn-sm"
                                                href="<?= htmlspecialchars("usuarios.php?" . http_build_query([...$filtros, "detalle" => $idUsuario])) ?>">
                                                Gestionar
                                            </a>


                                            <form method="POST"
                                                class="d-inline"
                                                onsubmit="return confirm('¿Desea cambiar el estado de este usuario?');">
                                                <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">

                                                <input type="hidden"
                                                    name="idUsuario"
                                                    value="<?= $idUsuario ?>">
                                                <input type="hidden" name="estadoDeseado" value="<?= $esActivo ? "Deshabilitado" : "Habilitado" ?>">

                                                <button type="submit"
                                                    class="accion-btn <?= $esActivo ? 'accion-deshabilitar' : 'accion-habilitar' ?>"
                                                    name="btnCambiarEstado"
                                                    value="1"
                                                    title="<?= $esActivo ? 'Deshabilitar usuario' : 'Habilitar usuario' ?>"
                                                    aria-label="<?= $esActivo ? 'Deshabilitar usuario' : 'Habilitar usuario' ?>">

                                                    <i class="fa-solid <?= $esActivo ? 'fa-user-xmark' : 'fa-user-check' ?>"></i>

                                                </button>

                                            </form>


                                            <form method="POST"
                                                class="d-inline"
                                                onsubmit="return confirm('¿Está seguro de eliminar este usuario?');">
                                                <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">

                                                <input type="hidden"
                                                    name="idUsuario"
                                                    value="<?= $idUsuario ?>">

                                                <button type="submit"
                                                    class="accion-btn accion-eliminar"
                                                    name="btnEliminar"
                                                    value="1"
                                                    title="Eliminar usuario"
                                                    aria-label="Eliminar usuario">

                                                    <i class="fa-solid fa-trash"></i>

                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <?php endif; ?>
        </main>

    </div>


    <!-- Registrar usuario -->

    <div class="modal fade"
        id="modalRegistrar"
        tabindex="-1"
        aria-labelledby="tituloModalRegistrar"
        aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST">
                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">

                    <div class="modal-header">

                        <h5 class="modal-title" id="tituloModalRegistrar">
                            Registrar usuario
                        </h5>

                        <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Cerrar">
                        </button>

                    </div>

                    <div class="modal-body">


                        <div class="mb-3">

                            <label for="email" class="form-label">
                                Correo electrónico
                            </label>

                            <input type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                placeholder="usuario@correo.com"
                                required>

                        </div>


                        <div class="mb-3">

                            <label for="password" class="form-label">
                                Contraseña
                            </label>

                            <input type="password"
                                class="form-control"
                                id="password"
                                name="password"
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Ingrese una contraseña"
                                required>

                            <small class="text-muted">

                                La contraseña debe tener mínimo 8 caracteres.

                            </small>

                        </div>


                        <div class="mb-3">

                            <label for="role" class="form-label">
                                Rol
                            </label>

                            <select class="form-select"
                                id="role"
                                name="role"
                                required>

                                <option value="">
                                    Seleccione un rol
                                </option>

                                <option value="Administrador">
                                    Administrador
                                </option>

                                <option value="Cliente">
                                    Cliente
                                </option>

                            </select>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button"
                            class="btn btn-outline-secondary"
                            data-bs-dismiss="modal">
                            Cancelar
                        </button>

                        <button type="submit"
                            class="btn btn-outline-success"
                            name="btnInsertar"
                            value="1">

                            <i class="fa-solid fa-user-plus me-1"></i>

                            Registrar usuario

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <!-- Editar usuarios -->

    <?php if ($detalleUsuario) {

        $datos = $detalleUsuario;
        $idUsuario = (int) $datos->userId;
    ?>

        <div class="modal fade"
            id="modalEditar<?= $idUsuario ?>"
            tabindex="-1"
            aria-labelledby="tituloEditar<?= $idUsuario ?>"
            aria-hidden="true">

            <div class="modal-dialog modal-dialog-centered">

                <div class="modal-content">

                    <form method="POST">
                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">

                        <div class="modal-header">

                            <h5 class="modal-title"
                                id="tituloEditar<?= $idUsuario ?>">

                                Modificar usuario

                            </h5>

                            <button type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                                aria-label="Cerrar">
                            </button>

                        </div>

                        <div class="modal-body">


                            <input type="hidden"
                                name="idUsuario"
                                value="<?= $idUsuario ?>">


                            <div class="mb-3">

                                <label class="form-label"
                                    for="emailEditar<?= $idUsuario ?>">

                                    Correo electrónico

                                </label>

                                <input type="email"
                                    class="form-control"
                                    id="emailEditar<?= $idUsuario ?>"
                                    name="email"
                                    value="<?= htmlspecialchars($datos->email, ENT_QUOTES, 'UTF-8') ?>"
                                    required>

                            </div>


                            <div class="mb-3">

                                <label class="form-label"
                                    for="passwordEditar<?= $idUsuario ?>">

                                    Nueva contraseña

                                </label>

                                <input type="password"
                                    class="form-control"
                                    id="passwordEditar<?= $idUsuario ?>"
                                    name="password"
                                    minlength="8"
                                    autocomplete="new-password">

                                <small class="text-muted">

                                    Dejar vacío para mantener la contraseña actual.

                                </small>

                            </div>


                            <div class="mb-3">

                                <label class="form-label"
                                    for="roleEditar<?= $idUsuario ?>">

                                    Rol

                                </label>

                                <select class="form-select"
                                    id="roleEditar<?= $idUsuario ?>"
                                    name="role"
                                    required>

                                    <option value="Administrador"
                                        <?= $datos->role === "Administrador" ? "selected" : "" ?>>

                                        Administrador

                                    </option>

                                    <option value="Cliente"
                                        <?= $datos->role === "Cliente" ? "selected" : "" ?>>

                                        Cliente

                                    </option>

                                </select>

                            </div>

                        </div>

                        <div class="modal-footer">

                            <button type="button"
                                class="btn btn-outline-secondary"
                                data-bs-dismiss="modal">
                                Cancelar
                            </button>

                            <button type="submit"
                                class="btn btn-outline-success"
                                name="btnModificar"
                                value="1">

                                <i class="fa-solid fa-floppy-disk me-1"></i>

                                Guardar cambios

                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    <?php } ?>


    <script src="../js/reenvio.js"></script>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
