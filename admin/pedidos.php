<?php
require_once __DIR__ . "/../middlewares/protegerAdmin.php";
require_once __DIR__ . "/../middlewares/protegerCsrfAdmin.php";
require_once __DIR__ . "/../controllers/bitacora/registrarActividad.php";
require_once __DIR__ . "/../controllers/pedidos/registrarPedido.php";
require_once __DIR__ . "/../controllers/pedidos/vencerReservas.php";
require_once __DIR__ . "/../controllers/pedidos/gestionarPedido.php";

vencerReservas($conexion);

$transiciones = [
    "Pendiente" => ["Pagado", "Cancelado"],
    "Pagado" => ["Enviado", "Cancelado"],
    "Enviado" => ["Entregado"],
    "Entregado" => [],
    "Cancelado" => []
];
$metodosPago = ["Efectivo", "Tarjeta"];
$estados = array_keys($transiciones);

$buscar = is_string($_GET["buscar"] ?? null) ? trim($_GET["buscar"]) : "";
$estado = in_array($_GET["estado"] ?? "", $estados, true) ? $_GET["estado"] : "";
$fechas = [];
foreach (["desde", "hasta"] as $campo) {
    $valor = $_GET[$campo] ?? "";
    $fechas[$campo] = is_string($valor) && preg_match('/\A([1-9]\d{3})-(\d{2})-(\d{2})\z/', $valor, $partes)
        && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]) ? $valor : "";
}

$clienteFiltro = filter_input(INPUT_GET, "cliente", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$filtros = array_filter(["buscar" => $buscar, "estado" => $estado, "cliente" => $clienteFiltro ?: "", ...$fechas], fn($valor) => $valor !== "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = $_POST["accion"] ?? "";
    $idPedido = filter_input(INPUT_POST, "idPedido", FILTER_VALIDATE_INT) ?: 0;
    $retorno = $filtros;
    $resultado = ["danger", "No se pudo guardar el pedido."];
    try {
        $conexion->beginTransaction();
        if ($accion === "registrar") {
            $clave = $_POST["clavePedido"] ?? null;
            if (!is_string($clave) || !isset($_SESSION["clavePedido"]) || !hash_equals($_SESSION["clavePedido"], $clave)) {
                throw new InvalidArgumentException("El formulario ya se procesó o caducó. Vuelva a abrirlo.");
            }
            $idPedido = registrarPedido($conexion, array_merge($_POST, ["responsableId" => (int) $_SESSION["userId"]]), $metodosPago);
            registrarActividad($conexion, "Pedidos", "Registro", $idPedido, "Pedido registrado como Pendiente.");
            $mensaje = "Pedido registrado como Pendiente.";
        } elseif ($accion === "estado" && $idPedido > 0 && is_string($_POST["estado"] ?? null)) {
            $nuevoEstado = $_POST["estado"];
            $estadoAnterior = cambiarEstadoPedido($conexion, $idPedido, (int) $_SESSION["userId"], $nuevoEstado, $transiciones, false, [
                "transportista" => $_POST["transportista"] ?? "",
                "guiaEnvio" => $_POST["guiaEnvio"] ?? "",
                "referenciaReembolso" => $_POST["referenciaReembolso"] ?? ""
            ]);
            registrarActividad(
                $conexion, "Pedidos", $nuevoEstado === "Cancelado" ? "Cancelación" : "Cambio de estado",
                $idPedido, "Estado del pedido: $estadoAnterior → $nuevoEstado."
            );
            $mensaje = "Estado del pedido actualizado.";
        } elseif ($idPedido > 0 && in_array($accion, ["entrega", "reserva", "seguimiento"], true)) {
            $mensaje = gestionarPedido($conexion, $idPedido, $accion, $_POST);
            registrarActividad($conexion, "Pedidos", "Modificación", $idPedido, $mensaje);
        } else {
            throw new InvalidArgumentException("La acción solicitada no es válida.");
        }
        $conexion->commit();
        if ($accion === "registrar") {
            unset($_SESSION["clavePedido"]);
        }
        $resultado = ["success", $mensaje];
    } catch (InvalidArgumentException $e) {
        $resultado = ["warning", $e->getMessage()];
    } catch (PDOException $e) {
        error_log($e->getMessage());
    } finally {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
    }
    if ($idPedido > 0) {
        $retorno["detalle"] = $idPedido;
    }
    if ($accion === "estado" && $resultado[0] !== "success" && isset($nuevoEstado)) {
        $retorno["accionEstado"] = $nuevoEstado;
    }
    $_SESSION["resultadoPedido"] = $resultado;
    header("Location: " . BASE_URL . "admin/pedidos.php" . ($retorno ? "?" . http_build_query($retorno) : ""), true, 303);
    exit();
}

$_SESSION["clavePedido"] ??= bin2hex(random_bytes(32));
$resultado = $_SESSION["resultadoPedido"] ?? null;
unset($_SESSION["resultadoPedido"]);

$contadores = array_fill_keys($estados, 0);
$pedidos = $clientes = $productos = $lineas = [];
$detalle = null;
$idDetalle = filter_input(INPUT_GET, "detalle", FILTER_VALIDATE_INT) ?: 0;
$errorPedidos = "";
try {
    $consulta = $conexion->query("SELECT Estado, COUNT(*) AS total FROM pedidos GROUP BY Estado");
    foreach ($consulta as $fila) {
        $contadores[$fila["Estado"]] = (int) $fila["total"];
    }

    $condiciones = [];
    $parametros = [];
    if ($clienteFiltro) {
        $condiciones[] = "p.userId = ?";
        $parametros[] = $clienteFiltro;
    }
    if ($buscar !== "") {
        if (ctype_digit($buscar)) {
            $condiciones[] = "p.idPedido = ?";
            $parametros[] = $buscar;
        } else {
            $condiciones[] = "u.email LIKE ? ESCAPE '!'";
            $parametros[] = "%" . strtr($buscar, ["!" => "!!", "%" => "!%", "_" => "!_"]) . "%";
        }
    }
    if ($estado !== "") {
        $condiciones[] = "p.Estado = ?";
        $parametros[] = $estado;
    }
    if ($fechas["desde"] !== "") {
        $condiciones[] = "p.fechaPedido >= ?";
        $parametros[] = $fechas["desde"] . " 00:00:00";
    }
    if ($fechas["hasta"] !== "") {
        $condiciones[] = "p.fechaPedido <= ?";
        $parametros[] = $fechas["hasta"] . " 23:59:59";
    }
    $where = $condiciones ? " WHERE " . implode(" AND ", $condiciones) : "";
    $consulta = $conexion->prepare("
        SELECT p.idPedido, p.Estado, p.Total, p.fechaPedido, p.metodoPago, u.email
        FROM pedidos p JOIN users u ON u.userId = p.userId
        $where ORDER BY p.fechaPedido DESC, p.idPedido DESC
    ");
    $consulta->execute($parametros);
    $pedidos = $consulta->fetchAll(PDO::FETCH_ASSOC);

    $clientes = $conexion->query("
        SELECT userId, email FROM users WHERE role = 'Cliente' AND loginStatus = 'Habilitado' ORDER BY email
    ")->fetchAll(PDO::FETCH_ASSOC);
    $productos = $conexion->query("
        SELECT idProducto, SKU, Producto, Precio, Cantidad FROM productos WHERE Activo = 1 AND Cantidad > 0 ORDER BY Producto, SKU
    ")->fetchAll(PDO::FETCH_ASSOC);

    if ($idDetalle > 0) {
        $consulta = $conexion->prepare("
            SELECT p.idPedido, p.userId, p.Estado, p.Total, p.fechaPedido, p.metodoPago, u.email,
                   p.nombreContacto, p.telefonoContacto, p.tipoEntrega, p.direccionEntrega,
                   p.reservaHasta, p.fechaPago, p.fechaEnvio, p.transportista, p.guiaEnvio,
                   p.fechaReembolso, p.referenciaReembolso, p.motivoCancelacion
            FROM pedidos p JOIN users u ON u.userId = p.userId WHERE p.idPedido = ?
        ");
        $consulta->execute([$idDetalle]);
        $detalle = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($detalle) {
            $consulta = $conexion->prepare("
                SELECT nombreProducto, precioUnitario, cantidad, subtotal
                FROM detallepedido WHERE idPedido = ? ORDER BY idDetalle
            ");
            $consulta->execute([$idDetalle]);
            $lineas = $consulta->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $errorPedidos = "No se pudieron cargar los pedidos.";
}

$enlaceListado = "pedidos.php" . ($filtros ? "?" . http_build_query($filtros) : "");
$accionesListado = ["Pendiente" => "Confirmar pago", "Pagado" => "Gestionar entrega", "Enviado" => "Gestionar envío"];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" href="../favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos | InvenTech Solutions</title>
    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css?v=2.0">
    <link rel="stylesheet" href="../css/crud.css?v=2.0">
</head>
<body>
    <?php require_once __DIR__ . "/sidebar.php"; ?>
    <div class="admin-content">
        <header class="admin-topbar">
            <div class="topbar-left"><span class="topbar-title">Administración / Pedidos</span></div>
        </header>
        <main class="admin-main">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="mb-0">Pedidos</h1>
                <?php if ($clientes && $productos && $errorPedidos === "") { ?>
                    <button type="button" class="btn btn-registrar" data-bs-toggle="modal" data-bs-target="#modalPedido">Registrar pedido</button>
                <?php } ?>
            </div>

            <?php if ($resultado) { ?>
                <div class="alert alert-<?= $resultado[0] ?>" role="alert"><?= htmlspecialchars($resultado[1]) ?></div>
            <?php } ?>
            <?php if ($errorPedidos !== "") { ?>
                <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorPedidos) ?></div>
            <?php } else { ?>
                <?php if (!$clientes || !$productos) { ?>
                    <p class="admin-description">Para registrar un pedido necesitas un cliente habilitado y al menos un producto activo.</p>
                <?php } ?>
                <?php if (!$detalle): ?>
                    <?php $estadosFiltro = $contadores; $rutaFiltro = "pedidos.php"; ?>
                    <?php require __DIR__ . "/../includes/filtrosEstadoAdmin.php"; ?>
                <?php endif; ?>

                <?php if ($detalle) { ?>
                    <section class="card border-0 shadow-sm mb-4">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h2 class="h5 mb-0">Pedido #<?= (int) $detalle["idPedido"] ?></h2>
                                <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($enlaceListado) ?>">← Volver a pedidos</a>
                            </div>
                            <?php require __DIR__ . "/../includes/accionesPedidoAdmin.php"; ?>
                            <dl class="row mb-2">
                                <dt class="col-sm-3">Cliente</dt><dd class="col-sm-9"><a href="usuarios.php?detalle=<?= (int) $detalle["userId"] ?>"><?= htmlspecialchars($detalle["email"]) ?></a> (#<?= (int) $detalle["userId"] ?>)</dd>
                                <dt class="col-sm-3">Fecha</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["fechaPedido"]) ?></dd>
                                <dt class="col-sm-3">Método de pago</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["metodoPago"]) ?></dd>
                                <?php if ($detalle["Estado"] === "Pendiente" && $detalle["reservaHasta"]): ?>
                                    <dt class="col-sm-3">Reserva hasta</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["reservaHasta"]) ?></dd>
                                <?php endif; ?>
                                <?php if ($detalle["fechaPago"]): ?>
                                    <dt class="col-sm-3">Pago confirmado</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["fechaPago"]) ?></dd>
                                <?php endif; ?>
                                <?php if ($detalle["fechaEnvio"]): ?>
                                    <dt class="col-sm-3">Enviado el</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["fechaEnvio"]) ?></dd>
                                    <dt class="col-sm-3">Seguimiento</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["transportista"] . " · " . $detalle["guiaEnvio"]) ?></dd>
                                <?php endif; ?>
                                <?php if ($detalle["motivoCancelacion"]): ?>
                                    <dt class="col-sm-3">Cancelación</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["motivoCancelacion"]) ?></dd>
                                <?php endif; ?>
                                <?php if ($detalle["fechaReembolso"]): ?>
                                    <dt class="col-sm-3">Reembolso</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["fechaReembolso"] . " · " . $detalle["referenciaReembolso"]) ?></dd>
                                <?php endif; ?>
                                <?php if ($detalle["tipoEntrega"] !== null): ?>
                                    <dt class="col-sm-3">Contacto</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["nombreContacto"]) ?></dd>
                                    <dt class="col-sm-3">Teléfono</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["telefonoContacto"]) ?></dd>
                                    <dt class="col-sm-3">Entrega</dt><dd class="col-sm-9"><?= $detalle["tipoEntrega"] === "Envio" ? "Envío" : "Retiro" ?></dd>
                                    <?php if ($detalle["direccionEntrega"]): ?>
                                        <dt class="col-sm-3">Dirección</dt><dd class="col-sm-9"><?= nl2br(htmlspecialchars($detalle["direccionEntrega"])) ?></dd>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <dt class="col-sm-3">Entrega</dt><dd class="col-sm-9">Sin datos de entrega registrados</dd>
                                <?php endif; ?>
                                <dt class="col-sm-3">Estado</dt><dd class="col-sm-9"><?= htmlspecialchars($detalle["Estado"]) ?></dd>
                            </dl>
                            <div class="table-responsive" tabindex="0">
                                <table class="table align-middle">
                                    <thead><tr><th>Producto</th><th>Cantidad</th><th>Precio unitario</th><th>Subtotal</th></tr></thead>
                                    <tbody>
                                        <?php if (!$lineas) { ?><tr><td colspan="4">Este pedido no tiene líneas.</td></tr><?php } ?>
                                        <?php foreach ($lineas as $linea) { ?>
                                            <tr>
                                                <td><?= htmlspecialchars($linea["nombreProducto"]) ?></td>
                                                <td><?= (int) $linea["cantidad"] ?></td>
                                                <td><?= htmlspecialchars($linea["precioUnitario"]) ?></td>
                                                <td><?= htmlspecialchars($linea["subtotal"]) ?></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                    <tfoot><tr><th colspan="3">Total</th><td><?= htmlspecialchars($detalle["Total"]) ?></td></tr></tfoot>
                                </table>
                            </div>
                            <?php if (in_array($detalle["Estado"], ["Pendiente", "Pagado"], true)): ?>
                                <details class="border-top mt-3 pt-3">
                                    <summary>Editar contacto y entrega</summary>
                                    <form method="POST" class="row g-2 mt-2">
                                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                        <input type="hidden" name="accion" value="entrega">
                                        <input type="hidden" name="idPedido" value="<?= $idDetalle ?>">
                                        <label class="col-md-6">Nombre de contacto
                                            <input class="form-control" name="nombreContacto" maxlength="120" value="<?= htmlspecialchars($detalle["nombreContacto"] ?? "") ?>" required>
                                        </label>
                                        <label class="col-md-6">Teléfono
                                            <input class="form-control" type="tel" name="telefonoContacto" maxlength="25" value="<?= htmlspecialchars($detalle["telefonoContacto"] ?? "") ?>" required>
                                        </label>
                                        <label class="col-md-4">Modalidad
                                            <select class="form-select" name="tipoEntrega" required>
                                                <option value="">Seleccione</option>
                                                <option value="Retiro" <?= $detalle["tipoEntrega"] === "Retiro" ? "selected" : "" ?>>Retiro</option>
                                                <option value="Envio" <?= $detalle["tipoEntrega"] === "Envio" ? "selected" : "" ?>>Envío</option>
                                            </select>
                                        </label>
                                        <label class="col-md-8">Dirección si se envía
                                            <textarea class="form-control" name="direccionEntrega" maxlength="500" rows="2"><?= htmlspecialchars($detalle["direccionEntrega"] ?? "") ?></textarea>
                                        </label>
                                        <?php if ($detalle["Estado"] === "Pendiente"): ?>
                                            <label class="col-md-4">Método de pago acordado
                                                <select class="form-select" name="metodoPago" required>
                                                    <?php foreach ($metodosPago as $metodo): ?>
                                                        <option <?= $detalle["metodoPago"] === $metodo ? "selected" : "" ?>><?= $metodo ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                        <?php endif; ?>
                                        <div class="col-12"><button class="btn btn-registrar" type="submit">Guardar datos</button></div>
                                    </form>
                                </details>
                            <?php endif; ?>
                            <?php if ($detalle["Estado"] === "Pendiente" && $detalle["reservaHasta"]): ?>
                                <form method="POST" class="mt-3">
                                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                    <input type="hidden" name="accion" value="reserva">
                                    <input type="hidden" name="idPedido" value="<?= $idDetalle ?>">
                                    <button class="btn btn-outline-dark btn-sm" type="submit">Renovar reserva por <?= HORAS_RESERVA_PEDIDO ?> horas</button>
                                </form>
                            <?php elseif ($detalle["Estado"] === "Enviado"): ?>
                                <details class="border-top mt-3 pt-3">
                                    <summary>Corregir seguimiento</summary>
                                    <form method="POST" class="row g-2 mt-2">
                                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                        <input type="hidden" name="accion" value="seguimiento">
                                        <input type="hidden" name="idPedido" value="<?= $idDetalle ?>">
                                        <label class="col-md-6">Transportista
                                            <input class="form-control" name="transportista" maxlength="100" value="<?= htmlspecialchars($detalle["transportista"] ?? "") ?>" required>
                                        </label>
                                        <label class="col-md-6">Guía de envío
                                            <input class="form-control" name="guiaEnvio" maxlength="100" value="<?= htmlspecialchars($detalle["guiaEnvio"] ?? "") ?>" required>
                                        </label>
                                        <div class="col-12"><button class="btn btn-registrar" type="submit">Guardar seguimiento</button></div>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php } elseif ($idDetalle > 0) { ?>
                    <div class="alert alert-warning">El pedido solicitado no existe.</div>
                <?php } ?>

                <?php if (!$detalle): ?>
                <section class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Listado de pedidos</h2>
                        <?php if ($clienteFiltro): ?><p>Mostrando pedidos del <a href="usuarios.php?detalle=<?= $clienteFiltro ?>">usuario #<?= $clienteFiltro ?></a>.</p><?php endif; ?>
                        <form method="GET" class="row g-2 align-items-end mb-3 admin-filtros">
                            <?php if ($clienteFiltro): ?><input type="hidden" name="cliente" value="<?= $clienteFiltro ?>"><?php endif; ?>
                            <div class="col-12 col-lg-4">
                                <label class="form-label" for="buscar">Número o correo del cliente</label>
                                <input class="form-control" id="buscar" name="buscar" value="<?= htmlspecialchars($buscar) ?>">
                            </div>
                            <div class="col-12 col-sm">
                                <label class="form-label" for="estado">Estado</label>
                                <select class="form-select" id="estado" name="estado">
                                    <option value="">Todos</option>
                                    <?php foreach ($estados as $opcion) { ?>
                                        <option <?= $opcion === $estado ? "selected" : "" ?>><?= $opcion ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <?php foreach (["desde" => "Desde", "hasta" => "Hasta"] as $campo => $etiqueta) { ?>
                                <div class="col-6 col-sm">
                                    <label class="form-label" for="<?= $campo ?>"><?= $etiqueta ?></label>
                                    <input type="date" class="form-control" id="<?= $campo ?>" name="<?= $campo ?>" value="<?= $fechas[$campo] ?>">
                                </div>
                            <?php } ?>
                            <div class="col-auto"><button class="btn btn-dark" type="submit">Filtrar</button>
                                <a class="btn btn-outline-dark" href="pedidos.php">Limpiar</a></div>
                        </form>
                        <div class="table-responsive" tabindex="0">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Pedido</th><th>Cliente</th><th class="d-none d-lg-table-cell">Fecha</th><th class="d-none d-xl-table-cell">Medio de pago</th><th>Total</th><th class="d-none d-md-table-cell">Estado</th><th>Acciones</th></tr></thead>
                                <tbody>
                                    <?php if (!$pedidos) { ?><tr><td colspan="7" class="text-center py-4">No hay pedidos para mostrar.</td></tr><?php } ?>
                                    <?php foreach ($pedidos as $pedido) { ?>
                                        <?php
                                        $linkPedido = "pedidos.php?" . http_build_query([...$filtros, "detalle" => $pedido["idPedido"]]);
                                        $accionPedido = $accionesListado[$pedido["Estado"]] ?? null;
                                        ?>
                                        <tr>
                                            <th scope="row" class="text-nowrap"><a href="<?= htmlspecialchars($linkPedido) ?>">#<?= (int) $pedido["idPedido"] ?></a></th>
                                            <td class="text-break"><?= htmlspecialchars($pedido["email"]) ?>
                                                <small class="d-block d-md-none"><?= htmlspecialchars($pedido["Estado"]) ?></small>
                                                <small class="d-block d-lg-none text-muted"><?= htmlspecialchars(substr($pedido["fechaPedido"], 0, 10)) ?></small>
                                            </td>
                                            <td class="d-none d-lg-table-cell text-nowrap"><?= htmlspecialchars($pedido["fechaPedido"]) ?></td>
                                            <td class="d-none d-xl-table-cell"><?= htmlspecialchars($pedido["metodoPago"]) ?></td>
                                            <td class="text-nowrap">₡<?= number_format((float) $pedido["Total"], 2, ",", ".") ?></td>
                                            <td class="d-none d-md-table-cell"><span class="badge text-bg-secondary"><?= htmlspecialchars($pedido["Estado"]) ?></span></td>
                                            <td><a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($linkPedido . ($accionPedido ? "#gestion-pedido" : "")) ?>"><?= $accionPedido ?? "Ver detalle" ?></a></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
                <?php endif; ?>
            <?php } ?>
        </main>
    </div>

    <?php if ($clientes && $productos && $errorPedidos === "") { ?>
        <div class="modal fade" id="modalPedido" tabindex="-1" aria-labelledby="tituloPedido" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" id="formPedido">
                        <input type="hidden" name="accion" value="registrar">
                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                        <input type="hidden" name="clavePedido" value="<?= $_SESSION["clavePedido"] ?>">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="tituloPedido">Registrar pedido</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-2 mb-3">
                                <div class="col-sm">
                                    <label class="form-label" for="clientePedido">Cliente</label>
                                    <select class="form-select" id="clientePedido" name="userId" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($clientes as $cliente) { ?>
                                            <option value="<?= (int) $cliente["userId"] ?>"><?= htmlspecialchars($cliente["email"]) ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <div class="col-sm">
                                    <label class="form-label" for="metodoPago">Método de pago</label>
                                    <select class="form-select" id="metodoPago" name="metodoPago" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($metodosPago as $metodo) { ?><option><?= $metodo ?></option><?php } ?>
                                    </select>
                                </div>
                            </div>
                            <div id="lineasPedido">
                                <div class="linea-pedido border rounded p-2 mb-2">
                                    <div class="row g-2 align-items-end">
                                        <label class="col-sm-8">Producto
                                            <select class="form-select" name="idProducto[]" required>
                                                <option value="">Seleccione</option>
                                                <?php foreach ($productos as $producto) { ?>
                                                    <option value="<?= (int) $producto["idProducto"] ?>" data-precio="<?= htmlspecialchars($producto["Precio"]) ?>" data-stock="<?= (int) $producto["Cantidad"] ?>">
                                                        <?= htmlspecialchars($producto["SKU"] . " · " . $producto["Producto"] . " (" . (int) $producto["Cantidad"] . " disponibles)") ?>
                                                    </option>
                                                <?php } ?>
                                            </select>
                                        </label>
                                        <label class="col-sm-4">Cantidad
                                            <input type="number" class="form-control" name="cantidad[]" min="1" max="4294967295" step="1" value="1" required>
                                        </label>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-3 mt-2 small">
                                        <span>Precio unitario <output class="precio-linea">0.00</output></span>
                                        <span>Subtotal <output class="subtotal-linea">0.00</output></span>
                                        <button type="button" class="btn btn-outline-dark btn-sm quitar-linea ms-auto" hidden>Quitar</button>
                                    </div>
                                </div>
                            </div>
                            <button type="button" id="agregarLinea" class="btn btn-outline-dark btn-sm" hidden>Agregar producto</button>
                            <p class="text-end fw-bold mb-1">Total <output id="totalPedido">0.00</output></p>
                            <p class="small admin-description mb-0">El pedido se registra como Pendiente y reserva las existencias.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cerrar</button>
                            <button type="submit" class="btn btn-registrar">Guardar pedido</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php } ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/pedidos.js" defer></script>
</body>
</html>
