<?php
require_once __DIR__ . "/../middlewares/protegerAdmin.php";
require_once __DIR__ . "/../middlewares/protegerCsrfAdmin.php";
require_once __DIR__ . "/../controllers/bitacora/registrarActividad.php";
require_once __DIR__ . "/../controllers/proformas/registrarProforma.php";
require_once __DIR__ . "/../controllers/proformas/consultarProforma.php";

$buscar = is_string($_GET["buscar"] ?? null) ? trim($_GET["buscar"]) : "";
$totales = ["Vigente" => 0, "Vencida" => 0, "Cancelada" => 0];
$estado = is_string($_GET["estado"] ?? null) && isset($totales[$_GET["estado"]]) ? $_GET["estado"] : "";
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
    $id = 0;
    $origen = filter_input(INPUT_POST, "origen", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
    $resultado = ["danger", "No se pudo guardar la proforma."];
    try {
        if ($accion === "registrar") {
            $clave = $_POST["claveProforma"] ?? null;
            if (!is_string($clave) || !isset($_SESSION["claveProforma"]) || !hash_equals($_SESSION["claveProforma"], $clave)) {
                throw new InvalidArgumentException("El formulario ya se procesó o caducó. Vuelva a abrirlo.");
            }
            $conexion->beginTransaction();
            if ($origen && !consultarProforma($conexion, $origen)) {
                throw new InvalidArgumentException("La proforma de origen ya no existe.");
            }
            $id = registrarProforma($conexion, $_POST, $clave);
            registrarActividad($conexion, "Proformas", "Registro", $id, $origen
                ? "Nueva proforma preparada a partir de la #$origen." : "Proforma registrada.");
            $conexion->commit();
            unset($_SESSION["claveProforma"]);
            $resultado = ["success", "Proforma registrada correctamente."];
        } elseif ($accion === "asociar") {
            $id = filter_input(INPUT_POST, "idProforma", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
            $conexion->beginTransaction();
            $asociar = $conexion->prepare("
                UPDATE proformas p JOIN users u ON u.email = p.correoSolicitante
                SET p.userId = u.userId
                WHERE p.idProforma = ? AND p.userId IS NULL AND u.role = 'Cliente' AND u.loginStatus = 'Habilitado'
            ");
            $asociar->execute([$id]);
            if ($asociar->rowCount() !== 1) {
                throw new InvalidArgumentException("La proforma ya está asociada o no hay un cliente habilitado con ese correo.");
            }
            registrarActividad($conexion, "Proformas", "Asociación", $id, "Proforma vinculada a la cuenta del solicitante.");
            $conexion->commit();
            $resultado = ["success", "La proforma ya aparece en la cuenta del cliente."];
        } elseif ($accion === "cancelar") {
            $id = filter_input(INPUT_POST, "idProforma", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
            $cancelar = $conexion->prepare("UPDATE proformas SET Estado = 'Cancelada' WHERE idProforma = ? AND Estado = 'Vigente'");
            $conexion->beginTransaction();
            $cancelar->execute([$id]);
            $cancelada = $cancelar->rowCount() === 1;
            if ($cancelada) {
                registrarActividad($conexion, "Proformas", "Cancelación", $id, "Proforma cancelada.");
            }
            $conexion->commit();
            $resultado = $cancelada
                ? ["success", "Proforma cancelada."]
                : ["warning", "La proforma no existe o ya fue cancelada."];
        } else {
            throw new InvalidArgumentException("La acción solicitada no es válida.");
        }
    } catch (InvalidArgumentException $e) {
        $resultado = ["warning", $e->getMessage()];
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            $resultado = ["warning", "La solicitud ya fue registrada."];
        } else {
            error_log($e->getMessage());
        }
    } finally {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
    }
    $_SESSION["resultadoProforma"] = $resultado;
    $retorno = $filtros;
    if ($id > 0) {
        $retorno["detalle"] = $id;
    }
    if ($accion === "registrar" && $resultado[0] !== "success") {
        $retorno = $origen ? [...$retorno, "detalle" => $origen, "copiar" => 1] : [...$retorno, "registrar" => 1];
        $borrador = array_intersect_key($_POST, array_flip(["nombre", "correo", "userId", "tasaImpuesto", "fechaVencimiento", "cantidad", "idProducto"]));
        $_SESSION["borradorProforma"] = $borrador;
    }
    header("Location: " . BASE_URL . "admin/proformas.php" . ($retorno ? "?" . http_build_query($retorno) : ""), true, 303);
    exit();
}

$_SESSION["claveProforma"] ??= bin2hex(random_bytes(32));
$resultado = $_SESSION["resultadoProforma"] ?? null;
$borrador = $_SESSION["borradorProforma"] ?? [];
unset($_SESSION["resultadoProforma"], $_SESSION["borradorProforma"]);

$idDetalle = filter_input(INPUT_GET, "detalle", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$proforma = null;
$proformas = $clientes = $productos = [];
$errorProformas = "";

try {
    $hoy = $conexion->query("SELECT CURRENT_DATE()")->fetchColumn();
    foreach ($conexion->query("SELECT " . ESTADO_PROFORMA_SQL . " AS estadoActual, COUNT(*) AS total FROM proformas GROUP BY estadoActual") as $fila) {
        $totales[$fila["estadoActual"]] = (int) $fila["total"];
    }

    $condiciones = $parametros = [];
    if ($clienteFiltro) {
        $condiciones[] = "userId = ?";
        $parametros[] = $clienteFiltro;
    }
    if ($buscar !== "") {
        $patron = "%" . strtr($buscar, ["!" => "!!", "%" => "!%", "_" => "!_"]) . "%";
        $condicion = "(nombreSolicitante LIKE ? ESCAPE '!' OR correoSolicitante LIKE ? ESCAPE '!'";
        $parametros = [$patron, $patron];
        if (ctype_digit($buscar)) {
            $condicion .= " OR idProforma = ?";
            $parametros[] = $buscar;
        }
        $condiciones[] = $condicion . ")";
    }
    if ($estado !== "") {
        $condiciones[] = "(" . ESTADO_PROFORMA_SQL . ") = ?";
        $parametros[] = $estado;
    }
    if ($fechas["desde"] !== "") {
        $condiciones[] = "fechaEmision >= ?";
        $parametros[] = $fechas["desde"] . " 00:00:00";
    }
    if ($fechas["hasta"] !== "") {
        $condiciones[] = "fechaEmision <= ?";
        $parametros[] = $fechas["hasta"] . " 23:59:59";
    }
    $where = $condiciones ? " WHERE " . implode(" AND ", $condiciones) : "";
    $consulta = $conexion->prepare("
        SELECT idProforma, nombreSolicitante, correoSolicitante, fechaEmision, fechaVencimiento, Total,
            " . ESTADO_PROFORMA_SQL . " AS estadoActual
        FROM proformas $where ORDER BY fechaEmision DESC, idProforma DESC
    ");
    $consulta->execute($parametros);
    $proformas = $consulta->fetchAll(PDO::FETCH_ASSOC);

    $clientes = $conexion->query("SELECT userId, email FROM users WHERE role = 'Cliente' AND loginStatus = 'Habilitado' ORDER BY email")->fetchAll(PDO::FETCH_ASSOC);
    $productos = $conexion->query("
        SELECT idProducto, SKU, Producto, Precio FROM productos WHERE Activo = 1 ORDER BY Producto, SKU
    ")->fetchAll(PDO::FETCH_ASSOC);
    if ($idDetalle > 0) {
        $proforma = consultarProforma($conexion, $idDetalle);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $errorProformas = "No se pudieron cargar las proformas.";
}


$origen = $proforma && ($_GET["copiar"] ?? null) === "1" ? $proforma : null;
$abrirFormulario = $origen || ($_GET["registrar"] ?? null) === "1";
$valorFormulario = static function (string $campo, string $valor = "") use ($borrador): string {
    $dato = $borrador[$campo] ?? $valor;
    return htmlspecialchars(is_string($dato) ? $dato : $valor, ENT_QUOTES, "UTF-8");
};
$lineasFormulario = $origen["lineas"] ?? [];
if (is_array($borrador["idProducto"] ?? null) && is_array($borrador["cantidad"] ?? null)) {
    $lineasFormulario = [];
    foreach (array_slice($borrador["idProducto"], 0, 100, true) as $indice => $productoId) {
        $lineasFormulario[] = [
            "idProducto" => is_scalar($productoId) ? (int) $productoId : 0,
            "cantidad" => is_scalar($borrador["cantidad"][$indice] ?? null) ? (int) $borrador["cantidad"][$indice] : 1
        ];
    }
}
$productosActivos = array_column($productos, null, "idProducto");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" href="../favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proformas | InvenTech Solutions</title>
    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css?v=2.0">
    <link rel="stylesheet" href="../css/crud.css?v=2.0">
</head>
<body>
    <?php require_once __DIR__ . "/sidebar.php"; ?>
    <div class="admin-content">
        <header class="admin-topbar"><div class="topbar-left"><span class="topbar-title">Administración / Proformas</span></div></header>
        <main class="admin-main">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="mb-0">Proformas</h1>
                <?php if ($productos && $errorProformas === "") { ?>
                    <button type="button" class="btn btn-registrar" data-bs-toggle="modal" data-bs-target="#modalProforma">Registrar proforma</button>
                <?php } ?>
            </div>
            <?php if ($resultado) { ?>
                <div class="alert alert-<?= $resultado[0] ?>" role="alert"><?= htmlspecialchars($resultado[1]) ?></div>
            <?php } ?>
            <?php if ($errorProformas !== "") { ?>
                <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorProformas) ?></div>
            <?php } else { ?>
                <?php if (!$productos) { ?><p class="admin-description">Para emitir una proforma se necesita al menos un producto activo.</p><?php } ?>
                <?php if (!$proforma): ?>
                    <?php $estadosFiltro = $totales; $rutaFiltro = "proformas.php"; ?>
                    <?php require __DIR__ . "/../includes/filtrosEstadoAdmin.php"; ?>
                <?php endif; ?>

                <?php if ($proforma) { ?>
                    <section class="card border-0 shadow-sm mb-4">
                        <div class="card-body">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                <a class="btn btn-outline-dark btn-sm" href="documentoProforma.php?id=<?= (int) $proforma["idProforma"] ?>">Imprimir o guardar PDF</a>
                                <?php if ($productos): ?>
                                    <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars("proformas.php?" . http_build_query([...$filtros, "detalle" => $proforma["idProforma"], "copiar" => 1])) ?>">Crear una proforma a partir de esta</a>
                                <?php endif; ?>
                                <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars("proformas.php" . ($filtros ? "?" . http_build_query($filtros) : "")) ?>">← Volver a proformas</a>
                            </div>
                            <section class="border rounded bg-light p-3 mb-4" id="gestion-proforma" aria-labelledby="tituloGestionProforma">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <h3 id="tituloGestionProforma" class="h6 mb-0">Gestionar proforma #<?= (int) $proforma["idProforma"] ?></h3>
                                <span class="badge rounded-pill text-bg-secondary"><?= htmlspecialchars($proforma["estadoActual"]) ?></span>
                            </div>
                            <p class="small admin-description">
                                <?= $proforma["userId"] === null ? "El cliente todavía no puede ver esta proforma en su cuenta." : "Visible en la cuenta del cliente #" . (int) $proforma["userId"] . "." ?>
                            </p>
                            <?php if ($proforma["userId"] === null): ?>
                                <form method="POST" class="mb-3">
                                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                    <input type="hidden" name="accion" value="asociar">
                                    <input type="hidden" name="idProforma" value="<?= (int) $proforma["idProforma"] ?>">
                                    <button class="btn btn-outline-dark btn-sm" type="submit">Asociar a la cuenta de este correo</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($proforma["estadoActual"] !== "Cancelada") { ?>
                                <form method="POST" onsubmit="return confirm('¿Desea cancelar esta proforma?');">
                                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                    <input type="hidden" name="accion" value="cancelar">
                                    <input type="hidden" name="idProforma" value="<?= (int) $proforma["idProforma"] ?>">
                                    <button class="btn btn-outline-danger btn-sm" type="submit">Cancelar proforma</button>
                                </form>
                            <?php } ?>
                            </section>
                            <?php require __DIR__ . "/../includes/detalleProforma.php"; ?>
                        </div>
                    </section>
                <?php } elseif ($idDetalle > 0) { ?>
                    <div class="alert alert-warning">La proforma solicitada no existe.</div>
                <?php } ?>

                <?php if (!$proforma): ?>
                <section class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Listado de proformas</h2>
                        <?php if ($clienteFiltro): ?><p>Mostrando proformas del <a href="usuarios.php?detalle=<?= $clienteFiltro ?>">usuario #<?= $clienteFiltro ?></a>.</p><?php endif; ?>
                        <form method="GET" class="row g-2 align-items-end mb-3 admin-filtros">
                            <?php if ($clienteFiltro): ?><input type="hidden" name="cliente" value="<?= $clienteFiltro ?>"><?php endif; ?>
                            <div class="col-12 col-lg-4">
                                <label class="form-label" for="buscar">Número, nombre o correo</label>
                                <input class="form-control" id="buscar" name="buscar" value="<?= htmlspecialchars($buscar) ?>">
                            </div>
                            <div class="col-12 col-sm">
                                <label class="form-label" for="estado">Estado</label>
                                <select class="form-select" id="estado" name="estado">
                                    <option value="">Todos</option>
                                    <?php foreach (array_keys($totales) as $opcion) { ?>
                                        <option <?= $opcion === $estado ? "selected" : "" ?>><?= $opcion ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <?php foreach (["desde" => "Emitida desde", "hasta" => "Emitida hasta"] as $campo => $etiqueta) { ?>
                                <div class="col-6 col-sm">
                                    <label class="form-label" for="<?= $campo ?>"><?= $etiqueta ?></label>
                                    <input type="date" class="form-control" id="<?= $campo ?>" name="<?= $campo ?>" value="<?= $fechas[$campo] ?>">
                                </div>
                            <?php } ?>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-dark">Filtrar</button>
                                <a class="btn btn-outline-dark" href="proformas.php">Limpiar</a>
                            </div>
                        </form>
                        <div class="table-responsive" tabindex="0">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Proforma</th><th>Solicitante</th><th class="d-none d-xl-table-cell">Emisión</th><th class="d-none d-lg-table-cell">Vence</th><th>Total</th><th class="d-none d-md-table-cell">Estado</th><th>Acciones</th></tr></thead>
                                <tbody>
                                    <?php if (!$proformas) { ?><tr><td colspan="7" class="text-center py-4">No hay proformas para mostrar.</td></tr><?php } ?>
                                    <?php foreach ($proformas as $fila) { ?>
                                        <tr>
                                            <?php $linkProforma = "proformas.php?" . http_build_query([...$filtros, "detalle" => $fila["idProforma"]]); ?>
                                            <th scope="row" class="text-nowrap"><a href="<?= htmlspecialchars($linkProforma) ?>">#<?= (int) $fila["idProforma"] ?></a></th>
                                            <td class="text-break"><?= htmlspecialchars($fila["nombreSolicitante"]) ?>
                                                <small class="d-block text-muted"><?= htmlspecialchars($fila["correoSolicitante"]) ?></small>
                                                <small class="d-block d-md-none"><?= htmlspecialchars($fila["estadoActual"]) ?></small>
                                                <small class="d-block d-lg-none text-muted">Vence <?= htmlspecialchars($fila["fechaVencimiento"]) ?></small>
                                            </td>
                                            <td class="d-none d-xl-table-cell"><?= htmlspecialchars($fila["fechaEmision"]) ?></td>
                                            <td class="d-none d-lg-table-cell text-nowrap"><?= htmlspecialchars($fila["fechaVencimiento"]) ?></td>
                                            <td class="text-nowrap">₡<?= number_format((float) $fila["Total"], 2, ",", ".") ?></td>
                                            <td class="d-none d-md-table-cell"><span class="badge text-bg-secondary"><?= htmlspecialchars($fila["estadoActual"]) ?></span></td>
                                            <td>
                                                <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($linkProforma . "#gestion-proforma") ?>">Gestionar</a>
                                                <?php if ($productos && $fila["estadoActual"] === "Vencida"): ?>
                                                    <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($linkProforma . "&copiar=1") ?>">Renovar</a>
                                                <?php endif; ?>
                                            </td>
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

    <?php if ($productos && $errorProformas === "") { ?>
        <div class="modal fade" id="modalProforma" tabindex="-1" aria-labelledby="tituloProforma" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" id="formProforma" <?= $abrirFormulario ? "data-abrir-modal" : "" ?>>
                        <input type="hidden" name="accion" value="registrar">
                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                        <input type="hidden" name="claveProforma" value="<?= $_SESSION["claveProforma"] ?>">
                        <?php if ($origen): ?>
                            <input type="hidden" name="origen" value="<?= (int) $origen["idProforma"] ?>">
                        <?php endif; ?>
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="tituloProforma"><?= $origen ? "Nueva proforma a partir de la #" . (int) $origen["idProforma"] : "Registrar proforma" ?></h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <?php if ($abrirFormulario && $resultado && $resultado[0] !== "success"): ?>
                                <div class="alert alert-<?= $resultado[0] ?>" role="alert"><?= htmlspecialchars($resultado[1]) ?></div>
                            <?php endif; ?>
                            <?php if ($origen): ?>
                                <p class="small admin-description">Revise los productos, los precios actuales y la nueva vigencia antes de guardar. Se emitirá una proforma con otro número.</p>
                            <?php endif; ?>
                            <div class="row g-2 mb-3">
                                <label class="col-sm-6">Nombre del solicitante
                                    <input class="form-control" name="nombre" maxlength="150" value="<?= $valorFormulario("nombre", $origen["nombreSolicitante"] ?? "") ?>" required>
                                </label>
                                <label class="col-sm-6">Correo electrónico
                                    <input type="email" class="form-control" name="correo" maxlength="255" value="<?= $valorFormulario("correo", $origen["correoSolicitante"] ?? "") ?>" required>
                                </label>
                                <label class="col-12">Cliente asociado (opcional)
                                    <select class="form-select" name="userId">
                                        <option value="">Sin cuenta asociada</option>
                                        <?php foreach ($clientes as $cliente) { ?>
                                            <option value="<?= (int) $cliente["userId"] ?>" <?= (string) $cliente["userId"] === $valorFormulario("userId", (string) ($origen["userId"] ?? "")) ? "selected" : "" ?>><?= htmlspecialchars($cliente["email"]) ?></option>
                                        <?php } ?>
                                    </select>
                                    <small class="form-text">Para que aparezca en Mis proformas, selecciona la cuenta que coincide con el correo del solicitante.</small>
                                </label>
                                <label class="col-sm-6">Tasa de impuesto (%)
                                    <input type="number" class="form-control" name="tasaImpuesto" min="0" max="100" step="0.01" value="<?= $valorFormulario("tasaImpuesto", $origen["tasaImpuesto"] ?? "") ?>" required>
                                </label>
                                <label class="col-sm-6">Vigente hasta (inclusive)
                                    <input type="date" class="form-control" name="fechaVencimiento" min="<?= htmlspecialchars($hoy) ?>" value="<?= $valorFormulario("fechaVencimiento") ?>" required>
                                </label>
                            </div>
                            <div id="lineasProforma">
                                <?php foreach ($lineasFormulario ?: [["idProducto" => 0, "cantidad" => 1]] as $lineaFormulario): ?>
                                <div class="linea-proforma border rounded p-2 mb-2">
                                    <div class="row g-2">
                                        <label class="col-sm-8">Producto
                                            <select class="form-select" name="idProducto[]" required>
                                                <option value="">Seleccione</option>
                                                <?php foreach ($productos as $producto) { ?>
                                                    <option value="<?= (int) $producto["idProducto"] ?>" data-precio="<?= htmlspecialchars($producto["Precio"]) ?>" <?= (int) $producto["idProducto"] === (int) $lineaFormulario["idProducto"] ? "selected" : "" ?>>
                                                        <?= htmlspecialchars($producto["SKU"] . " · " . $producto["Producto"]) ?>
                                                    </option>
                                                <?php } ?>
                                            </select>
                                            <?php if (($lineaFormulario["idProducto"] || isset($lineaFormulario["nombreProducto"])) && !isset($productosActivos[$lineaFormulario["idProducto"]])): ?>
                                                <small class="form-text">El producto anterior ya no está activo. Seleccione otro o quite esta línea.</small>
                                            <?php endif; ?>
                                        </label>
                                        <label class="col-sm-4">Cantidad
                                            <input type="number" class="form-control" name="cantidad[]" min="1" max="4294967295" step="1" value="<?= (int) $lineaFormulario["cantidad"] ?>" required>
                                        </label>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-3 mt-2 small">
                                        <span>Precio unitario <output class="precio-linea">0.00</output></span>
                                        <span>Subtotal <output class="subtotal-linea">0.00</output></span>
                                        <button type="button" class="btn btn-outline-dark btn-sm quitar-linea ms-auto" hidden>Quitar</button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" id="agregarLineaProforma" class="btn btn-outline-dark btn-sm" hidden>Agregar producto</button>
                            <dl class="row text-end mb-2">
                                <dt class="col-8">Subtotal</dt><dd class="col-4"><output id="subtotalProforma">0.00</output></dd>
                                <dt class="col-8">Impuestos</dt><dd class="col-4"><output id="impuestosProforma">0.00</output></dd>
                                <dt class="col-8">Total</dt><dd class="col-4"><output id="totalProforma">0.00</output></dd>
                            </dl>
                            <p class="small admin-description mb-0">La cotización no reserva existencias ni garantiza disponibilidad futura.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cerrar</button>
                            <button type="submit" class="btn btn-registrar">Guardar proforma</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php } ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/proformas.js" defer></script>
</body>
</html>
