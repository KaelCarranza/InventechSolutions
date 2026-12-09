<?php
require_once __DIR__ . "/../middlewares/protegerAdmin.php";
require_once __DIR__ . "/../middlewares/protegerCsrfAdmin.php";
require_once __DIR__ . "/../config/db.php";

$buscar = is_string($_GET["buscar"] ?? null) ? mb_substr(trim($_GET["buscar"]), 0, 100) : "";
$idCategoriaFiltro = filter_input(INPUT_GET, "categoria", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$estadoFiltro = in_array($_GET["estado"] ?? null, ["activo", "inactivo"], true) ? $_GET["estado"] : "";
$stockFiltro = in_array($_GET["stock"] ?? null, ["bajo", "agotado"], true) ? $_GET["stock"] : "";
$idDetalle = filter_input(INPUT_GET, "detalle", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$idCopiar = filter_input(INPUT_GET, "copiar", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
$filtros = array_filter(["buscar" => $buscar, "categoria" => $idCategoriaFiltro ?: "", "estado" => $estadoFiltro, "stock" => $stockFiltro], static fn($valor) => $valor !== "");
$enlaceListado = "productos.php" . ($filtros ? "?" . http_build_query($filtros) : "");
$altaAbierta = $idCopiar || ($_GET["nuevo"] ?? null) === "1";

exigirOperacionPost(["btnInsertar", "btnModificar", "btnEliminar", "btnCambiarEstado"]);


ob_start();

include __DIR__ . "/../controllers/productos/registrarProducto.php";
include __DIR__ . "/../controllers/productos/eliminarProducto.php";
include __DIR__ . "/../controllers/productos/modificarProducto.php";
include __DIR__ . "/../controllers/productos/cambiarEstadoProducto.php";

$mensajes = ob_get_clean();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $retorno = $filtros;
    $exito = str_contains($mensajes, "alert-success");
    $_SESSION["resultadoProductos"] = $mensajes;
    if ($idDetalle && !(isset($_POST["btnEliminar"]) && $exito)) {
        $retorno["detalle"] = $idDetalle;
    }
    if (!$exito && (isset($_POST["btnInsertar"]) || isset($_POST["btnModificar"]))) {
        if (isset($_POST["btnModificar"]) && $idDetalle) {
            $retorno["editar"] = 1;
        } else {
            $retorno[$idCopiar ? "copiar" : "nuevo"] = $idCopiar ?: 1;
        }
        $borrador = [];
        foreach (["sku" => 50, "producto" => 150, "precio" => 30, "idCategoria" => 12, "descripcion" => 65535] as $campo => $limite) {
            $valor = $_POST[$campo] ?? "";
            $borrador[$campo] = is_string($valor) ? mb_substr($valor, 0, $limite) : "";
        }
        $_SESSION["borradorProducto"] = $borrador;
    }
    header("Location: " . BASE_URL . "admin/productos.php" . ($retorno ? "?" . http_build_query($retorno) : ""), true, 303);
    exit();
}
$mensajes = $_SESSION["resultadoProductos"] ?? $mensajes;
$borrador = $_SESSION["borradorProducto"] ?? [];
unset($_SESSION["resultadoProductos"], $_SESSION["borradorProducto"]);

// Estadísticas
$totalProductos = 0;
$totalActivos = 0;
$totalInactivos = 0;

try {

    $sql = $conexion->query("
        SELECT
            COUNT(*) AS totalProductos,
            COUNT(CASE WHEN Activo = 1 THEN 1 END) AS totalActivos,
            COUNT(CASE WHEN Activo = 0 THEN 1 END) AS totalInactivos
        FROM productos
    ");

    $estadisticas = $sql->fetch(PDO::FETCH_ASSOC);

    $totalProductos = (int) $estadisticas["totalProductos"];
    $totalActivos = (int) $estadisticas["totalActivos"];
    $totalInactivos = (int) $estadisticas["totalInactivos"];
} catch (PDOException $e) {

    $mensajes .= '<div class="alert alert-danger">
        Error al cargar las estadísticas.
    </div>';
}

try {
    $condiciones = $parametros = [];
    if ($buscar !== "") {
        $patron = "%" . strtr($buscar, ["!" => "!!", "%" => "!%", "_" => "!_"]) . "%";
        $condiciones[] = "(p.Producto LIKE ? ESCAPE '!' OR p.SKU LIKE ? ESCAPE '!')";
        array_push($parametros, $patron, $patron);
    }
    if ($idCategoriaFiltro) {
        $condiciones[] = "p.idCategoria = ?";
        $parametros[] = $idCategoriaFiltro;
    }
    if ($estadoFiltro !== "") {
        $condiciones[] = "p.Activo = ?";
        $parametros[] = $estadoFiltro === "activo" ? 1 : 0;
    }
    if ($stockFiltro !== "") {
        $condiciones[] = $stockFiltro === "bajo" ? "p.Cantidad BETWEEN 1 AND 5" : "p.Cantidad = 0";
    }
    if ($idDetalle) {
        $condiciones = ["p.idProducto = ?"];
        $parametros = [$idDetalle];
    }
    $where = $condiciones ? "WHERE " . implode(" AND ", $condiciones) : "";
    $sql = $conexion->prepare("
        SELECT p.*, c.Nombre AS NombreCategoria
        FROM productos p LEFT JOIN categorias c ON p.idCategoria = c.idCategoria
        $where ORDER BY p.idProducto DESC
    ");
    $sql->execute($parametros);
    $productos = $sql->fetchAll(PDO::FETCH_OBJ);
    $detalleProducto = $idDetalle ? ($productos[0] ?? null) : null;
    $categoriasEditar = $conexion->query("SELECT idCategoria, Nombre FROM categorias ORDER BY Nombre")->fetchAll(PDO::FETCH_OBJ);
    $origen = null;
    if ($idCopiar) {
        $consulta = $conexion->prepare("SELECT Producto, Precio, idCategoria, Descripcion FROM productos WHERE idProducto = ?");
        $consulta->execute([$idCopiar]);
        $origen = $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    responderError(503, "No se pudo cargar el listado. Inténtelo nuevamente.");
}
$valorAlta = static fn(string $campo, string $anterior = ""): string => htmlspecialchars($borrador[$campo] ?? $anterior, ENT_QUOTES, "UTF-8");
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <link rel="icon" href="../favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestión de productos | InvenTech Solutions</title>


    <script src="https://kit.fontawesome.com/4b21b27482.js"
        crossorigin="anonymous"></script>


    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">


    <link rel="stylesheet" href="../css/sidebar.css?v=2.0">


    <link rel="stylesheet" href="../css/crud.css?v=2.0">
    <style>
        #editar-producto,
        #acciones-producto {
            scroll-margin-top: 86px;
        }

        .producto-acciones-listado {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 4px;
            min-width: 12rem;
        }

        .producto-acciones-listado .btn {
            width: 100%;
            white-space: nowrap;
            overflow-wrap: normal;
        }

        .resumen-productos .card-body {
            min-height: 108px;
            gap: 12px;
            padding: 16px;
        }

        .resumen-productos .resumen-icono {
            flex-shrink: 0;
        }

        .tabla-productos {
            min-width: 42rem;
        }

        .tabla-productos td {
            padding-block: 10px;
        }

        .tabla-productos .producto-listado {
            min-width: 12rem;
        }

        .tabla-productos .producto-resumen {
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            overflow: hidden;
            overflow-wrap: anywhere;
            line-height: 1.4;
        }

        .tabla-productos .crud-acciones {
            flex-wrap: nowrap;
            gap: 4px;
        }

        .tabla-productos .accion-btn {
            width: 32px;
            height: 32px;
        }

        @media (min-width: 992px) {
            .form-producto-alta { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1rem; }
            .form-producto-alta button { grid-column: 1 / -1; }
            .tabla-productos th, .tabla-productos td { padding-inline: .35rem; }
            .tabla-productos .descripcion-producto { min-width: 8rem; }
        }
    </style>

</head>

<body>


    <?php require_once __DIR__ . "/sidebar.php"; ?>

    <div class="admin-content">


        <header class="admin-topbar">

            <div class="topbar-left">

                <span class="topbar-title">
                    Administración / Productos
                </span>

            </div>

            <div class="topbar-user">

                <i class="fa-solid fa-circle-user"></i>
                <span>Administrador</span>

            </div>

        </header>


        <main class="admin-main">


            <div class="mb-4">

                <h1>Gestión de productos</h1>

            </div>

            <!-- Indicadores -->
            <div class="row g-3 mb-4 resumen-productos">


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-total border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1">Total de productos</p>
                                <h3 class="resumen-numero mb-0">
                                    <?= $totalProductos ?>
                                </h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-boxes-stacked"></i>
                            </div>

                        </div>
                    </div>
                </div>


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-admin border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1">Productos activos</p>
                                <h3 class="resumen-numero mb-0">
                                    <?= $totalActivos ?>
                                </h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-circle-check"></i>
                            </div>

                        </div>
                    </div>
                </div>


                <div class="col-12 col-md-4">
                    <div class="card resumen-card resumen-cliente border-0 shadow-sm h-100">
                        <div class="card-body d-flex align-items-center justify-content-between">

                            <div>
                                <p class="resumen-label mb-1">Productos inactivos</p>
                                <h3 class="resumen-numero mb-0">
                                    <?= $totalInactivos ?>
                                </h3>
                            </div>

                            <div class="resumen-icono">
                                <i class="fa-solid fa-circle-xmark"></i>
                            </div>

                        </div>
                    </div>
                </div>

            </div>


            <?= $mensajes ?>

            <?php if ($detalleProducto): ?>
                <?php require __DIR__ . "/../includes/detalleProductoAdmin.php"; ?>
                <?php if (($_GET["editar"] ?? null) === "1"): ?>
                    <?php require __DIR__ . "/../includes/editarProductoAdmin.php"; ?>
                <?php endif; ?>
            <?php else: ?>
            <?php if ($idDetalle || ($idCopiar && !$origen)): ?>
                <p class="alert alert-warning" role="alert">El producto solicitado ya no está disponible.</p>
            <?php endif; ?>
            <div class="row g-4">

                <!-- Registrar producto -->
                <div class="col-12">

                    <details class="crud-card" id="registrar-producto" <?= $altaAbierta ? "open" : "" ?>>
                        <summary class="h5 mb-3"><?= $origen ? "Crear producto a partir de otro" : "Registrar producto" ?></summary>
                        <?php if ($origen): ?>
                            <p class="admin-description small">Se copiaron el nombre, la categoría, el precio y la descripción. Asigne un SKU único y cargue una imagen. El nuevo producto empieza sin existencias.</p>
                        <?php endif; ?>
                        <form method="POST" enctype="multipart/form-data" class="form-producto-alta">
                            <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">


                            <div class="mb-3">
                                <label for="sku" class="form-label"> SKU </label>
                                <input type="text" class="form-control" id="sku" name="sku" maxlength="50" value="<?= $valorAlta("sku") ?>" placeholder="Ejemplo: CPU-AMD-5600G" required>
                            </div>



                            <div class="mb-3">
                                <label for="producto" class="form-label"> Producto </label>
                                <input type="text" class="form-control" id="producto" name="producto" maxlength="150" value="<?= $valorAlta("producto", $origen["Producto"] ?? "") ?>" placeholder="Nombre del producto" required>
                            </div>


                            <div class="mb-3">
                                <label for="precio" class="form-label"> Precio </label>
                                <input type="number" class="form-control" id="precio" name="precio" step="0.01" min="0" value="<?= $valorAlta("precio", $origen["Precio"] ?? "") ?>" placeholder="0.00" required>
                            </div>


                            <div class="mb-3">
                                <label for="idCategoria" class="form-label"> Categoría </label>
                                <select class="form-select" id="idCategoria" name="idCategoria" required>
                                    <option value="">Seleccione una categoría</option>

                                    <?php
                                    foreach ($categoriasEditar as $categoria) {
                                    ?>
                                        <option value="<?= (int) $categoria->idCategoria ?>" <?= (int) ($borrador["idCategoria"] ?? $origen["idCategoria"] ?? 0) === (int) $categoria->idCategoria ? "selected" : "" ?>><?= htmlspecialchars($categoria->Nombre) ?></option>
                                    <?php } ?>
                                </select>
                            </div>



                            <div class="mb-3">
                                <label for="descripcion" class="form-label"> Descripción </label>
                                <textarea class="form-control" id="descripcion" name="descripcion" rows="3" placeholder="Descripción del producto" required><?= $valorAlta("descripcion", $origen["Descripcion"] ?? "") ?></textarea>
                            </div>


                            <div class="mb-4">
                                <label for="imagen" class="form-label"> Imagen del producto </label>
                                <input type="file" class="form-control" id="imagen" name="imagen" accept=".jpg,.jpeg,.png,.webp" required>
                                <div class="form-text"> Formatos JPG, PNG y WEBP. Tamaño máximo: 2 MB. </div>
                            </div>


                            <button type="submit" class="btn btn-registrar w-100" name="btnInsertar" value="1"> <i class="fa-solid fa-plus me-2"></i> Registrar producto </button>
                        </form>

                    </details>

                </div>

                <!-- Lista de productos -->
                <div class="col-12">
                    <div class="crud-card">
                        <div class="crud-card-header">

                            <div>
                                <h5>Productos registrados</h5>
                            </div>

                        </div>

                        <form method="GET" class="row g-2 align-items-end mb-3 admin-filtros">
                            <label class="col-12 col-lg">Buscar por nombre o SKU
                                <input class="form-control" type="search" name="buscar" maxlength="100" value="<?= htmlspecialchars($buscar) ?>">
                            </label>
                            <label class="col-sm">Categoría
                                <select class="form-select" name="categoria">
                                    <option value="">Todas</option>
                                    <?php foreach ($categoriasEditar as $categoria): ?>
                                        <option value="<?= (int) $categoria->idCategoria ?>" <?= $idCategoriaFiltro === (int) $categoria->idCategoria ? "selected" : "" ?>><?= htmlspecialchars($categoria->Nombre) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="col-sm">Visibilidad
                                <select class="form-select" name="estado">
                                    <option value="">Todos</option>
                                    <option value="activo" <?= $estadoFiltro === "activo" ? "selected" : "" ?>>Publicados</option>
                                    <option value="inactivo" <?= $estadoFiltro === "inactivo" ? "selected" : "" ?>>Ocultos</option>
                                </select>
                            </label>
                            <label class="col-sm">Existencias
                                <select class="form-select" name="stock">
                                    <option value="">Todas</option>
                                    <option value="bajo" <?= $stockFiltro === "bajo" ? "selected" : "" ?>>Stock bajo (1–5)</option>
                                    <option value="agotado" <?= $stockFiltro === "agotado" ? "selected" : "" ?>>Agotados</option>
                                </select>
                            </label>
                            <div class="col-auto d-flex gap-2">
                                <button class="btn btn-dark" type="submit">Filtrar</button>
                                <?php if ($filtros): ?><a href="productos.php" class="btn btn-outline-dark">Limpiar</a><?php endif; ?>
                            </div>
                        </form>
                        <div class="table-responsive" tabindex="0">
                            <table class="table crud-table tabla-productos table-hover align-middle mb-0">

                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>ID</th>
                                        <th>SKU</th>
                                        <th>Imagen</th>
                                        <th>Precio</th>
                                        <th>Categoría</th>
                                        <th>Descripción</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if (empty($productos)) { ?>

                                        <tr>
                                            <td colspan="8" class="text-center py-4">
                                                <?= $filtros ? "No hay productos que coincidan con los filtros." : "No hay productos registrados." ?>
                                            </td>
                                        </tr>

                                    <?php } ?>

                                    <?php foreach ($productos as $datos) {

                                        $idProducto = (int) $datos->idProducto;
                                        $esActivo = (int) $datos->Activo === 1;
                                        $gestion = [...$filtros, "detalle" => $idProducto];

                                    ?>

                                        <tr>

                                            <th scope="row" class="producto-listado fw-semibold">
                                                <span class="producto-resumen" title="<?= htmlspecialchars($datos->Producto) ?>"><?= htmlspecialchars($datos->Producto) ?></span>
                                                <small class="d-block text-muted fw-normal"><?= $esActivo ? "Publicado" : "Oculto" ?> · <?= (int) $datos->Cantidad ?> disponibles</small>
                                                <div class="d-flex flex-wrap gap-1 mt-2">
                                                    <a class="btn btn-dark btn-sm" href="<?= htmlspecialchars("productos.php?" . http_build_query([...$gestion, "editar" => 1])) ?>#editar-producto">Editar</a>
                                                    <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars("productos.php?" . http_build_query($gestion)) ?>">Gestionar</a>
                                                </div>
                                            </th>

                                            <td class="text-nowrap">
                                                #<?= $idProducto ?>
                                            </td>


                                            <td>
                                                <span class="sku-producto">
                                                    <?= htmlspecialchars($datos->SKU ?? "Sin asignar") ?>
                                                </span>
                                            </td>


                                            <td>

                                                <?php if (!empty($datos->Imagen) && is_file(__DIR__ . "/../assets/img/productos/" . basename($datos->Imagen))): ?>

                                                    <img
                                                        class="producto-imagen"
                                                        src="../assets/img/productos/<?= rawurlencode($datos->Imagen) ?>"
                                                        alt="<?= htmlspecialchars($datos->Producto, ENT_QUOTES, 'UTF-8') ?>">

                                                <?php else: ?>

                                                    <div class="producto-sin-imagen">
                                                        <i class="fa-solid fa-image" aria-hidden="true"></i>
                                                    </div>
                                                    <span class="visually-hidden">Sin imagen</span>

                                                <?php endif; ?>

                                            </td>


                                            <td class="precio-producto">

                                                ₡<?= number_format((float) $datos->Precio, 2) ?>

                                            </td>


                                            <td>
                                                <span class="producto-categoria">
                                                    <?= htmlspecialchars($datos->NombreCategoria ?? "Sin categoría") ?>
                                                </span>
                                            </td>


                                            <td class="descripcion-producto">

                                                <span class="producto-resumen"><?= htmlspecialchars($datos->Descripcion ?? "") ?></span>

                                            </td>


                                            <td>

                                                <div class="producto-acciones-listado">
                                                    <form method="POST" onsubmit="return confirm('¿Desea cambiar la visibilidad de este producto?');">
                                                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                                                        <input type="hidden" name="idProducto" value="<?= $idProducto ?>">
                                                        <input type="hidden" name="estadoDeseado" value="<?= $esActivo ? "0" : "1" ?>">
                                                        <button class="btn btn-outline-dark btn-sm" type="submit" name="btnCambiarEstado" value="1"><?= $esActivo ? "Desactivar" : "Publicar" ?></button>
                                                    </form>
                                                    <a class="btn btn-outline-danger btn-sm" href="<?= htmlspecialchars("productos.php?" . http_build_query([...$gestion, "eliminar" => 1])) ?>#acciones-producto">Eliminar</a>
                                                </div>
                                            </td>
                                        </tr>

                                    <?php } ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                </div>

            </div>
            <?php endif; ?>
        </main>

    </div>

    <script src="../js/reenvio.js"></script>
    <script src="../js/previewProducto.js" defer></script>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
