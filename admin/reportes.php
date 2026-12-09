<?php
require_once __DIR__ . "/../middlewares/protegerAdmin.php";
require_once __DIR__ . "/../controllers/reportes/consultarReportes.php";

function fechaValidaReporte($valor): bool {
    return is_string($valor) && preg_match('/\A([1-9]\d{3})-(\d{2})-(\d{2})\z/', $valor, $partes)
        && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
}

$vista = ($_GET["vista"] ?? null) === "inventario" ? "inventario" : "ventas";
$periodos = ["hoy" => "Hoy", "mes" => "Este mes", "anterior" => "Mes anterior"];
$periodo = is_string($_GET["periodo"] ?? null) && isset($periodos[$_GET["periodo"]]) ? $_GET["periodo"] : "mes";
$personalizado = isset($_GET["desde"]) || isset($_GET["hasta"]);
$desde = $hasta = $error = $errorFechas = "";
$ventas = null;
$reposicion = [];
$stock = ["activos" => 0, "bajo" => 0, "agotado" => 0];

try {
    $conexion->exec("SET TRANSACTION READ ONLY");
    $conexion->beginTransaction();
    if ($vista === "ventas") {
        $hoy = new DateTimeImmutable($conexion->query("SELECT CURRENT_DATE()")->fetchColumn());
        if ($personalizado) {
            $desde = fechaValidaReporte($_GET["desde"] ?? null) ? $_GET["desde"] : "";
            $hasta = fechaValidaReporte($_GET["hasta"] ?? null) ? $_GET["hasta"] : "";
            if (!$desde || !$hasta) {
                $errorFechas = "Indique una fecha inicial y una fecha final válidas.";
            } elseif ($desde > $hasta) {
                $errorFechas = "La fecha inicial debe ser igual o anterior a la fecha final.";
            }
        } else {
            [$inicio, $fin] = match ($periodo) {
                "hoy" => [$hoy, $hoy],
                "anterior" => [$hoy->modify("first day of last month"), $hoy->modify("last day of last month")],
                default => [$hoy->modify("first day of this month"), $hoy]
            };
            $desde = $inicio->format("Y-m-d");
            $hasta = $fin->format("Y-m-d");
        }
        if ($errorFechas === "") {
            $ventas = consultarVentasReporte($conexion, $desde, $hasta);
        }
    } else {
        $stock = $conexion->query("
            SELECT COUNT(*) AS activos, COUNT(CASE WHEN Cantidad BETWEEN 1 AND 5 THEN 1 END) AS bajo,
                COUNT(CASE WHEN Cantidad = 0 THEN 1 END) AS agotado
            FROM productos WHERE Activo = 1
        ")->fetch(PDO::FETCH_ASSOC);
        $reposicion = $conexion->query("
            SELECT p.idProducto, p.SKU, p.Producto, p.Cantidad, c.Nombre AS categoria
            FROM productos p LEFT JOIN categorias c ON c.idCategoria = p.idCategoria
            WHERE p.Activo = 1 AND p.Cantidad <= 5
            ORDER BY p.Cantidad, p.Producto, p.idProducto
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
    $conexion->commit();
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log($e->getMessage());
    $error = "No se pudo cargar el reporte. Vuelva a intentarlo.";
}

$importe = static fn($valor): string => "₡" . number_format((float) $valor, 2, ",", ".");
$entero = static fn($valor): string => number_format((int) $valor, 0, ",", ".");
$fechaCorta = static fn(string $fecha): string => date("d/m/Y", strtotime($fecha));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" href="../favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes | InvenTech Solutions</title>
    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css?v=2.0">
    <link rel="stylesheet" href="../css/crud.css?v=2.0">
    <link rel="stylesheet" href="../css/reportes.css">
</head>
<body>
    <?php require __DIR__ . "/sidebar.php"; ?>
    <div class="admin-content">
        <header class="admin-topbar"><div class="topbar-left"><span class="topbar-title">Administración / Reportes</span></div></header>
        <main class="admin-main">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="mb-0">Reportes de <?= $vista === "ventas" ? "ventas" : "inventario" ?></h1>
                <?php if ($error === "" && $errorFechas === ""): ?>
                    <button class="btn btn-outline-dark reporte-controles" type="button" onclick="window.print()">Imprimir o guardar PDF</button>
                <?php endif; ?>
            </div>

            <nav class="d-flex flex-wrap gap-2 mb-3 reporte-controles" aria-label="Reportes">
                <a class="btn <?= $vista === "ventas" ? "btn-dark" : "btn-outline-dark" ?>" href="reportes.php" <?= $vista === "ventas" ? 'aria-current="page"' : "" ?>>Ventas</a>
                <a class="btn <?= $vista === "inventario" ? "btn-dark" : "btn-outline-dark" ?>" href="reportes.php?vista=inventario" <?= $vista === "inventario" ? 'aria-current="page"' : "" ?>>Inventario</a>
            </nav>

            <?php if ($error !== ""): ?>
                <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
            <?php elseif ($vista === "ventas"): ?>
                <section class="card border-0 shadow-sm mb-3 reporte-controles" aria-label="Período de ventas">
                    <div class="card-body">
                        <nav class="d-flex flex-wrap gap-2" aria-label="Elegir período">
                            <?php foreach ($periodos as $clave => $etiqueta): ?>
                                <a class="btn btn-sm <?= !$personalizado && $periodo === $clave ? "btn-dark" : "btn-outline-dark" ?>"
                                   href="reportes.php?periodo=<?= $clave ?>" <?= !$personalizado && $periodo === $clave ? 'aria-current="page"' : "" ?>><?= $etiqueta ?></a>
                            <?php endforeach; ?>
                        </nav>
                        <details class="mt-3" <?= $personalizado ? "open" : "" ?>>
                            <summary>Elegir otras fechas</summary>
                            <form action="reportes.php" method="GET" class="row g-2 align-items-end mt-1">
                                <label class="col-sm-4">Desde
                                    <input class="form-control" type="date" name="desde" value="<?= $desde ?>" required>
                                </label>
                                <label class="col-sm-4">Hasta
                                    <input class="form-control" type="date" name="hasta" value="<?= $hasta ?>" required>
                                </label>
                                <div class="col-auto"><button type="submit" class="btn btn-dark">Aplicar fechas</button></div>
                            </form>
                        </details>
                    </div>
                </section>

                <?php if ($errorFechas !== ""): ?>
                    <div class="alert alert-warning" role="alert"><?= htmlspecialchars($errorFechas) ?></div>
                <?php elseif ($ventas !== null):
                    $resumen = $ventas["resumen"];
                    $indicadores = [
                        "Ventas confirmadas" => $importe($resumen["importe"]),
                        "Pedidos pagados" => $entero($resumen["pedidos"]),
                        "Unidades vendidas" => $entero($resumen["unidades"]),
                        "Promedio por pedido" => $importe($resumen["ticket"])
                    ];
                ?>
                    <p class="reporte-fecha">Pagos confirmados del <?= $fechaCorta($desde) ?> al <?= $fechaCorta($hasta) ?>. Los pedidos antiguos sin fecha de pago quedan fuera.</p>
                    <dl class="row row-cols-2 row-cols-lg-4 g-2 mb-3">
                        <?php foreach ($indicadores as $nombre => $valor): ?>
                            <div class="col">
                                <div class="card border-0 shadow-sm h-100 <?= $nombre === "Ventas confirmadas" ? "resumen-total" : "" ?>">
                                    <div class="card-body">
                                        <dt class="small fw-normal"><?= $nombre ?></dt>
                                        <dd class="fs-5 fw-bold text-break mb-0"><?= $valor ?></dd>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </dl>

                    <section class="card border-0 shadow-sm mb-3" aria-labelledby="productosVendidos">
                        <div class="card-body">
                            <h2 id="productosVendidos" class="h5">Productos más vendidos</h2>
                            <?php if (!$ventas["productos"]): ?>
                                <p class="mb-0 text-muted">No hay pagos confirmados en este período. Pruebe otro rango o revise los pedidos pendientes.</p>
                            <?php else: ?>
                                <div class="table-responsive" tabindex="0">
                                    <table class="table align-middle mb-0">
                                        <thead><tr><th scope="col">Producto</th><th scope="col">Unidades</th><th scope="col">Importe</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($ventas["productos"] as $producto): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($producto["nombreProducto"]) ?></td>
                                                    <td><?= $entero($producto["unidades"]) ?></td>
                                                    <td class="text-nowrap"><?= $importe($producto["importe"]) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                    <nav class="d-flex flex-wrap gap-2 reporte-controles" aria-label="Tareas de ventas">
                        <a class="btn btn-outline-dark btn-sm" href="pedidos.php?estado=Pendiente">Revisar pedidos pendientes</a>
                        <a class="btn btn-outline-dark btn-sm" href="proformas.php?estado=Vencida">Revisar proformas vencidas</a>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <p class="reporte-fecha">Existencias actuales de productos activos. De 1 a 5 unidades se considera stock bajo.</p>
                <div class="row row-cols-1 row-cols-sm-3 g-2 mb-3">
                    <?php foreach (["activos" => ["Productos activos", ""], "bajo" => ["Stock bajo", "bajo"], "agotado" => ["Agotados", "agotado"]] as $clave => [$nombre, $filtro]): ?>
                        <div class="col">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body">
                                    <p class="small mb-0"><?= $nombre ?></p>
                                    <p class="fs-5 fw-bold mb-1"><?= $entero($stock[$clave]) ?></p>
                                    <a class="small reporte-controles" href="inventario.php?activo=1<?= $filtro ? "&amp;disponibilidad=" . $filtro : "" ?>">Ver en inventario</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <section class="card border-0 shadow-sm" aria-labelledby="reposicion">
                    <div class="card-body">
                        <h2 id="reposicion" class="h5">Productos para reponer</h2>
                        <?php if (!$reposicion): ?>
                            <p class="mb-0 text-muted">No hay productos activos agotados ni con stock bajo.</p>
                        <?php else: ?>
                            <div class="table-responsive" tabindex="0">
                                <table class="table align-middle mb-0">
                                    <thead><tr><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Unidades</th><th class="reporte-controles" scope="col">Acción</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($reposicion as $producto): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($producto["Producto"]) ?><small class="d-block text-muted"><?= htmlspecialchars($producto["SKU"]) ?></small></td>
                                                <td><?= htmlspecialchars($producto["categoria"] ?? "Sin categoría") ?></td>
                                                <td><span class="badge <?= (int) $producto["Cantidad"] === 0 ? "text-bg-danger" : "text-bg-warning" ?>"><?= $entero($producto["Cantidad"]) ?></span></td>
                                                <td class="reporte-controles"><a href="inventario.php?producto=<?= (int) $producto["idProducto"] ?>">Gestionar stock</a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
