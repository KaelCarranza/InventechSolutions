<?php
require_once __DIR__ . "/../auth/sesion.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/respuesta.php";
require_once __DIR__ . "/../controllers/carrito/carrito.php";
require_once __DIR__ . "/../controllers/proformas/consultarProforma.php";
require_once __DIR__ . "/../controllers/pedidos/vencerReservas.php";

iniciarSesionInventech();
$esProforma = $seccionCuenta === "proformas";
$titulo = $esProforma ? "Mis proformas" : "Mis pedidos";
$tipo = $esProforma ? "Proforma" : "Pedido";
$ruta = "pages/mis-" . $seccionCuenta . ".php";
$url = BASE_URL . $ruta;
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$detalle = null;
$registros = [];
$estadosPedidos = ["Pendiente", "Pagado", "Enviado", "Entregado", "Cancelado"];
$estadoFiltro = in_array($_GET["estado"] ?? null, $estadosPedidos, true) ? $_GET["estado"] : "";

try {
    $rolSesion = rolSesionActual($conexion);
    if ($rolSesion === null) {
        header("Location: " . BASE_URL . "auth/login.php?volver=" . rawurlencode($ruta), true, 303);
        exit();
    }
    if ($rolSesion !== "Cliente") {
        responderError(403, "Esta sección está disponible para cuentas de cliente.");
    }
    header("Cache-Control: private, no-store");
    $userId = (int) $_SESSION["userId"];
    if (!$esProforma) {
        vencerReservas($conexion);
    }

    if (isset($_GET["id"])) {
        if (!$id) {
            responderError(404, "No se encontró el registro solicitado.");
        }
        if ($esProforma) {
            $detalle = consultarProforma($conexion, $id, $userId);
        } else {
            $consulta = $conexion->prepare("
                SELECT fechaPedido, Estado AS estadoActual, metodoPago, Total,
                       nombreContacto, telefonoContacto, tipoEntrega, direccionEntrega,
                       reservaHasta, fechaPago, fechaEnvio, transportista, guiaEnvio, fechaReembolso, motivoCancelacion
                FROM pedidos WHERE idPedido = ? AND userId = ?
            ");
            $consulta->execute([$id, $userId]);
            $detalle = $consulta->fetch(PDO::FETCH_ASSOC);
            if ($detalle) {
                $consulta = $conexion->prepare("
                    SELECT nombreProducto, precioUnitario, cantidad, subtotal
                    FROM detallepedido WHERE idPedido = ? ORDER BY idDetalle
                ");
                $consulta->execute([$id]);
                $detalle["lineas"] = $consulta->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        if (!$detalle) {
            responderError(404, "No se encontró el registro solicitado.");
        }
        if (!$esProforma && $_SERVER["REQUEST_METHOD"] === "POST") {
            exigirCsrfAutenticacion("cancelarPedido");
            if (($_POST["accion"] ?? null) !== "cancelar") {
                responderError(400, "La acción solicitada no es válida.");
            }
            $mensaje = "No se pudo cancelar el pedido. Inténtalo nuevamente.";
            try {
                $conexion->beginTransaction();
                cambiarEstadoPedido($conexion, $id, $userId, "Cancelado", ["Pendiente" => ["Cancelado"]], true);
                $conexion->commit();
                $mensaje = "Pedido cancelado. Los productos reservados se liberaron.";
            } catch (InvalidArgumentException $e) {
                $mensaje = $e->getMessage();
            } catch (PDOException $e) {
                error_log($e->getMessage());
            } finally {
                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }
            }
            $_SESSION["avisoMiPedido"] = [$id, $mensaje];
            header("Location: " . $url . "?id=" . $id, true, 303);
            exit();
        }
    } else {
        $filtrarEstado = !$esProforma && $estadoFiltro !== "";
        $sql = $esProforma
            ? "SELECT idProforma AS id, fechaEmision AS fecha, Total, " . ESTADO_PROFORMA_SQL . " AS estado
               FROM proformas WHERE userId = ? ORDER BY fechaEmision DESC, idProforma DESC"
            : "SELECT idPedido AS id, fechaPedido AS fecha, Total, Estado AS estado
               FROM pedidos WHERE userId = ?" . ($filtrarEstado ? " AND Estado = ?" : "")
               . " ORDER BY fechaPedido DESC, idPedido DESC";
        $consulta = $conexion->prepare($sql);
        $consulta->execute($filtrarEstado ? [$userId, $estadoFiltro] : [$userId]);
        $registros = $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    responderError(503, "No se pudo cargar el historial. Inténtalo de nuevo.");
}

$aviso = null;
if (!$esProforma && $detalle && ($_SESSION["avisoMiPedido"][0] ?? null) === $id) {
    $aviso = $_SESSION["avisoMiPedido"][1];
    unset($_SESSION["avisoMiPedido"]);
}

$fechaCorta = static fn(string $fecha): string => date("d/m/Y", strtotime($fecha));
$fechaHora = static fn(string $fecha): string => date("d/m/Y H:i", strtotime($fecha));
$moneda = static fn(string $monto): string => formatearColones((int) str_replace(".", "", $monto));
$estiloEstado = static fn(string $estado): string => match ($estado) {
    "Vigente", "Pagado", "Entregado" => "estado-positivo",
    "Pendiente", "Vencida" => "estado-pendiente",
    "Cancelado", "Cancelada" => "estado-cancelado",
    default => "",
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escapar($titulo) ?> | InvenTech Solutions</title>
    <link rel="icon" href="<?= BASE_URL ?>favicon.ico">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/header.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/historial-cliente.css">
    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>
</head>
<body class="pagina-historial">
    <?php require __DIR__ . "/header.php"; ?>
    <main class="historial">
        <?php if ($detalle): ?>
            <a class="historial-volver" href="<?= $url ?>">← <?= escapar($titulo) ?></a>
            <?php if ($aviso): ?>
                <p class="historial-aviso" role="status"><?= escapar($aviso) ?></p>
            <?php endif; ?>
            <article class="historial-documento">
                <div class="historial-encabezado">
                    <h1><?= $tipo ?> #<?= $id ?></h1>
                    <span class="historial-estado <?= $estiloEstado($detalle["estadoActual"]) ?>"><?= escapar($detalle["estadoActual"]) ?></span>
                </div>
                <dl class="historial-datos">
                    <div>
                        <dt><?= $esProforma ? "Emisión" : "Fecha del pedido" ?></dt>
                        <dd><?= $fechaCorta($esProforma ? $detalle["fechaEmision"] : $detalle["fechaPedido"]) ?></dd>
                    </div>
                    <?php if ($esProforma): ?>
                        <div><dt>Vence el</dt><dd><?= $fechaCorta($detalle["fechaVencimiento"]) ?></dd></div>
                        <div><dt>Solicitante</dt><dd><?= escapar($detalle["nombreSolicitante"]) ?></dd></div>
                    <?php else: ?>
                        <div><dt>Medio de pago</dt><dd><?= escapar($detalle["metodoPago"]) ?></dd></div>
                        <?php if ($detalle["fechaPago"]): ?>
                            <div><dt>Pago confirmado</dt><dd><?= $fechaHora($detalle["fechaPago"]) ?></dd></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </dl>
                <?php if (!$esProforma): ?>
                    <section class="historial-entrega" aria-labelledby="titulo-entrega">
                        <h2 id="titulo-entrega">Entrega y siguiente paso</h2>
                        <?php if ($detalle["tipoEntrega"] !== null): ?>
                            <dl class="historial-datos">
                                <div><dt>Modalidad</dt><dd><?= $detalle["tipoEntrega"] === "Envio" ? "Envío" : "Retiro" ?></dd></div>
                                <div><dt>Contacto</dt><dd><?= escapar($detalle["nombreContacto"]) ?></dd></div>
                                <div><dt>Teléfono</dt><dd><?= escapar($detalle["telefonoContacto"]) ?></dd></div>
                                <?php if ($detalle["direccionEntrega"]): ?>
                                    <div class="historial-direccion"><dt>Dirección</dt><dd><?= escapar($detalle["direccionEntrega"]) ?></dd></div>
                                <?php endif; ?>
                            </dl>
                        <?php else: ?>
                            <p>Este pedido se registró sin datos de entrega.</p>
                        <?php endif; ?>
                        <?php if ($detalle["estadoActual"] === "Pendiente" && $detalle["reservaHasta"]): ?>
                            <p><strong>Reserva hasta el <?= $fechaHora($detalle["reservaHasta"]) ?>.</strong> Si el pago sigue pendiente al vencer, se cancela el pedido.</p>
                        <?php endif; ?>
                        <?php if ($detalle["fechaEnvio"]): ?>
                            <dl class="historial-datos">
                                <div><dt>Enviado el</dt><dd><?= $fechaHora($detalle["fechaEnvio"]) ?></dd></div>
                                <div><dt>Transportista</dt><dd><?= escapar($detalle["transportista"]) ?></dd></div>
                                <div><dt>Referencia de seguimiento</dt><dd><?= escapar($detalle["guiaEnvio"]) ?></dd></div>
                            </dl>
                        <?php endif; ?>
                        <p><?= match ($detalle["estadoActual"]) {
                            "Pendiente" => $detalle["tipoEntrega"] === null
                                ? "El pago aún está pendiente de confirmación."
                                : "Tu pedido está pendiente y no se ha realizado un cobro en línea. La tienda te contactará para coordinar el pago y la entrega.",
                            "Pagado" => "La tienda confirmó el pago. La entrega o el retiro está pendiente.",
                            "Enviado" => "La tienda marcó el pedido como enviado.",
                            "Entregado" => "La tienda marcó el pedido como entregado.",
                            "Cancelado" => $detalle["motivoCancelacion"] ?: "El pedido está cancelado.",
                            default => "",
                        } ?></p>
                        <?php if ($detalle["fechaReembolso"]): ?>
                            <p>La tienda registró el reembolso el <?= $fechaHora($detalle["fechaReembolso"]) ?>.</p>
                        <?php endif; ?>
                        <a class="historial-volver" href="<?= BASE_URL ?>pages/ayuda.php?pedido=<?= $id ?>">Ayuda con este pedido</a>
                    </section>
                <?php endif; ?>
                <h2>Productos</h2>
                <ul class="historial-productos">
                    <?php foreach ($detalle["lineas"] as $linea): ?>
                        <li>
                            <div>
                                <strong><?= escapar($linea["nombreProducto"]) ?></strong>
                                <span><?= (int) $linea["cantidad"] ?> × <?= $moneda($linea["precioUnitario"]) ?></span>
                            </div>
                            <strong><?= $moneda($linea["subtotal"]) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <dl class="historial-totales">
                    <?php if ($esProforma): ?>
                        <div><dt>Subtotal</dt><dd><?= $moneda($detalle["Subtotal"]) ?></dd></div>
                        <div><dt>Impuestos (<?= escapar($detalle["tasaImpuesto"]) ?> %)</dt><dd><?= $moneda($detalle["Impuestos"]) ?></dd></div>
                    <?php endif; ?>
                    <div><dt><?= !$esProforma && $detalle["tipoEntrega"] === "Envio" ? "Subtotal de productos" : "Total" ?></dt><dd><?= $moneda($detalle["Total"]) ?></dd></div>
                </dl>
                <?php if (!$esProforma && $detalle["tipoEntrega"] === "Envio"): ?>
                    <p class="historial-envio-nota">El importe mostrado corresponde a los productos. Cualquier costo de envío se coordina aparte.</p>
                <?php endif; ?>
                <?php if ($esProforma): ?>
                    <button class="historial-boton" type="button" onclick="window.print()">Imprimir o guardar PDF</button>
                <?php elseif ($detalle["estadoActual"] === "Pendiente"): ?>
                    <details class="historial-cancelar">
                        <summary>Cancelar pedido</summary>
                        <p>Al cancelar, los productos reservados volverán a estar disponibles.</p>
                        <form method="POST">
                            <input type="hidden" name="csrf_auth" value="<?= tokenAutenticacion("cancelarPedido") ?>">
                            <button class="historial-boton" type="submit" name="accion" value="cancelar">Confirmar cancelación</button>
                        </form>
                    </details>
                <?php endif; ?>
            </article>
        <?php else: ?>
            <h1><?= escapar($titulo) ?></h1>
            <?php if (!$esProforma): ?>
                <nav class="historial-filtros" aria-label="Filtrar pedidos por estado">
                    <?php foreach (["", ...$estadosPedidos] as $estado): ?>
                        <a href="<?= $url . ($estado === "" ? "" : "?estado=" . rawurlencode($estado)) ?>"
                           <?= $estado === $estadoFiltro ? 'aria-current="page"' : "" ?>><?= escapar($estado ?: "Todos") ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?php if (!$registros): ?>
                <section class="historial-vacio">
                    <h2><?= $esProforma ? "Todavía no tienes proformas" : ($estadoFiltro ? "No tienes pedidos en este estado" : "Todavía no tienes pedidos") ?></h2>
                    <?php if ($esProforma): ?>
                        <p>Aquí verás las proformas asociadas a tu cuenta. Si ya tienes una y no aparece, <a href="<?= BASE_URL ?>pages/ayuda.php?tema=proforma">pide ayuda a la tienda</a>.</p>
                    <?php elseif (!$estadoFiltro): ?>
                        <a class="historial-boton" href="<?= BASE_URL ?>pages/productos.php">Explorar productos</a>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <ul class="historial-lista">
                    <?php foreach ($registros as $registro): ?>
                        <li>
                            <a href="<?= $url ?>?id=<?= (int) $registro["id"] ?>">
                                <div>
                                    <strong><?= $tipo ?> #<?= (int) $registro["id"] ?></strong>
                                    <time datetime="<?= escapar(substr($registro["fecha"], 0, 10)) ?>"><?= $fechaCorta($registro["fecha"]) ?></time>
                                </div>
                                <span class="historial-estado <?= $estiloEstado($registro["estado"]) ?>"><?= escapar($registro["estado"]) ?></span>
                                <strong class="historial-monto"><?= $moneda($registro["Total"]) ?></strong>
                                <span class="historial-flecha" aria-hidden="true">›</span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
