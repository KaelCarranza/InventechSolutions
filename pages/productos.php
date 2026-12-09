<?php

require_once __DIR__ . "/../auth/sesion.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../controllers/pedidos/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/../controllers/carrito/carrito.php";

iniciarSesionInventech();

try {
    $rolSesion = rolSesionActual($conexion);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $rolSesion = null;
}

const PRODUCTOS_POR_PAGINA = 12;

// Opciones de orden: clave => [texto, ORDER BY]. Solo estas claves llegan al SQL.
const ORDENES_CATALOGO = [
    "recientes" => ["Más recientes", "p.fechaRegistro DESC, p.idProducto DESC"],
    "precio_asc" => ["Precio: menor a mayor", "p.Precio ASC, p.idProducto ASC"],
    "precio_desc" => ["Precio: mayor a menor", "p.Precio DESC, p.idProducto DESC"],
    "nombre" => ["Nombre (A-Z)", "p.Producto ASC, p.idProducto ASC"]
];

try {
    // ---------- Categorías con su cantidad de productos activos ----------
    $categorias = $conexion->query("
        SELECT c.idCategoria, c.Nombre, COUNT(p.idProducto) AS totalProductos
        FROM categorias c
        LEFT JOIN productos p ON p.idCategoria = c.idCategoria AND p.Activo = 1
        GROUP BY c.idCategoria, c.Nombre
        ORDER BY c.Nombre ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $totalGeneral = (int) $conexion->query("SELECT COUNT(*) FROM productos WHERE Activo = 1")->fetchColumn();

    // ---------- Filtros (GET) ----------
    $idCategoria = filter_var($_GET["categoria"] ?? 0, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) ?: 0;
    if (!in_array($idCategoria, array_map("intval", array_column($categorias, "idCategoria")), true)) {
        $idCategoria = 0;
    }

    $buscar = is_string($_GET["buscar"] ?? null) && mb_check_encoding($_GET["buscar"], "UTF-8")
        ? mb_substr(trim($_GET["buscar"]), 0, 100, "UTF-8")
        : "";
    $orden = is_string($_GET["orden"] ?? null) && isset(ORDENES_CATALOGO[$_GET["orden"]]) ? $_GET["orden"] : "recientes";
    $soloDisponibles = ($_GET["disponibles"] ?? "") === "1";
    $pagina = filter_var($_GET["pagina"] ?? 1, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 100000]]) ?: 1;

    $where = ["p.Activo = 1"];
    $parametros = [];

    if ($idCategoria) {
        $where[] = "p.idCategoria = ?";
        $parametros[] = $idCategoria;
    }
    if ($buscar !== "") {
        $like = "%" . addcslashes($buscar, "\\%_") . "%";
        $where[] = "(p.Producto LIKE ? OR p.SKU LIKE ? OR p.Descripcion LIKE ?)";
        array_push($parametros, $like, $like, $like);
    }
    if ($soloDisponibles) {
        $where[] = "p.Cantidad > 0";
    }
    $condicion = implode(" AND ", $where);

    $consulta = $conexion->prepare("SELECT COUNT(*) FROM productos p WHERE $condicion");
    $consulta->execute($parametros);
    $totalResultados = (int) $consulta->fetchColumn();

    $totalPaginas = max(1, (int) ceil($totalResultados / PRODUCTOS_POR_PAGINA));
    $pagina = min($pagina, $totalPaginas);
    $desplazamiento = ($pagina - 1) * PRODUCTOS_POR_PAGINA;

    // LIMIT y OFFSET son enteros ya validados; ORDER BY sale de la lista fija ORDENES_CATALOGO
    $consulta = $conexion->prepare("
        SELECT p.idProducto, p.SKU, p.Producto, p.Precio, p.Cantidad, p.Descripcion, p.Imagen,
               c.Nombre AS NombreCategoria
        FROM productos p
        LEFT JOIN categorias c ON c.idCategoria = p.idCategoria
        WHERE $condicion
        ORDER BY " . ORDENES_CATALOGO[$orden][1] . "
        LIMIT " . PRODUCTOS_POR_PAGINA . " OFFSET " . $desplazamiento
    );
    $consulta->execute($parametros);
    $productos = $consulta->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    exit("No se pudo cargar el catálogo. Inténtelo más tarde.");
}

$filtros = [
    "categoria" => $idCategoria,
    "buscar" => $buscar,
    "orden" => $orden,
    "disponibles" => $soloDisponibles ? "1" : "",
    "pagina" => $pagina
];

// URL del catálogo con los filtros actuales, cambiando solo lo indicado
$urlCatalogo = static function (array $cambios = []) use ($filtros): string {
    $q = array_merge($filtros, $cambios);
    if ($q["orden"] === "recientes") {
        $q["orden"] = "";
    }
    if ((int) $q["pagina"] <= 1) {
        $q["pagina"] = "";
    }
    $q = array_filter($q, static fn($v) => $v !== "" && $v !== 0);
    return BASE_URL . "pages/productos.php" . ($q ? "?" . http_build_query($q) : "");
};

$queryActual = (string) parse_url($urlCatalogo(), PHP_URL_QUERY);
$hayFiltros = $idCategoria || $buscar !== "" || $soloDisponibles;

$nombreCategoria = "Todos los productos";
foreach ($categorias as $categoria) {
    if ((int) $categoria["idCategoria"] === $idCategoria) {
        $nombreCategoria = $categoria["Nombre"];
    }
}

$tokenCarrito = tokenAutenticacion("carrito");
$accionCarrito = BASE_URL . "controllers/carrito/accionCarrito.php";

?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Productos | InvenTech Solutions</title>

    <link rel="icon" href="<?= BASE_URL ?>favicon.ico" type="image/x-icon">

    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="<?= BASE_URL ?>css/paleta.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/header.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/inicio.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/carrito.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/productos.css">

    <link rel="stylesheet" href="<?= BASE_URL ?>css/producto-enlaces.css">
</head>

<body class="pagina-catalogo">

    <?php require_once __DIR__ . "/../includes/header.php"; ?>

    <main class="catalogo" data-catalogo>

        <!-- ============ MENÚ DE CATEGORÍAS ============ -->
        <aside class="catalogo-menu">

            <details open>

                <summary class="catalogo-menu-titulo">
                    <span><i class="fa-solid fa-bars"></i> VER CATEGORÍAS</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </summary>

                <nav aria-label="Categorías">

                    <a href="<?= escapar($urlCatalogo(["categoria" => 0, "pagina" => 1])) ?>"
                       class="catalogo-categoria <?= $idCategoria === 0 ? "activa" : "" ?>">
                        <span>Todas las categorías</span>
                        <small><?= $totalGeneral ?></small>
                    </a>

                    <?php foreach ($categorias as $categoria): ?>

                        <a href="<?= escapar($urlCatalogo(["categoria" => (int) $categoria["idCategoria"], "pagina" => 1])) ?>"
                           class="catalogo-categoria <?= (int) $categoria["idCategoria"] === $idCategoria ? "activa" : "" ?>">
                            <span><?= escapar($categoria["Nombre"]) ?></span>
                            <small><?= (int) $categoria["totalProductos"] ?></small>
                        </a>

                    <?php endforeach; ?>

                </nav>

            </details>

        </aside>


        <!-- ============ LISTADO ============ -->
        <section class="catalogo-contenido">

            <div class="catalogo-encabezado">
                <div>
                    <h1><?= escapar($nombreCategoria) ?></h1>
                    <p>
                        <?= $totalResultados ?> producto<?= $totalResultados === 1 ? "" : "s" ?>
                        <?php if ($hayFiltros): ?>
                            · <a href="<?= BASE_URL ?>pages/productos.php">Quitar filtros</a>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <form method="GET" action="<?= BASE_URL ?>pages/productos.php" class="catalogo-filtros">

                <input type="hidden" name="categoria" value="<?= $idCategoria ?>" <?= $idCategoria ? "" : "disabled" ?>>

                <div class="catalogo-buscador">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="buscar" value="<?= escapar($buscar) ?>"
                           placeholder="Buscar por nombre, SKU o descripción" maxlength="100"
                           aria-label="Buscar productos">
                </div>

                <select name="orden" class="form-select" data-autoenviar aria-label="Ordenar por">
                    <?php foreach (ORDENES_CATALOGO as $clave => $opcion): ?>
                        <option value="<?= $clave ?>" <?= $clave === $orden ? "selected" : "" ?>>
                            <?= escapar($opcion[0]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="catalogo-check">
                    <input type="checkbox" name="disponibles" value="1" data-autoenviar <?= $soloDisponibles ? "checked" : "" ?>>
                    Solo disponibles
                </label>

                <button type="submit" class="carrito-btn carrito-btn-primario">Buscar</button>

            </form>
            <p class="catalogo-estado" data-catalogo-estado role="status"></p>

            <div id="catalogo-alerta" class="catalogo-alerta" aria-live="polite">
                <?php require __DIR__ . "/../includes/alertaCarrito.php"; ?>
            </div>

            <div class="catalogo-resultados" id="catalogo-resultados" tabindex="-1">
            <?php if (!$productos): ?>

                <div class="inicio-vacio">
                    <i class="fa-solid fa-box-open"></i>
                    <h3>No se encontraron productos</h3>
                    <p>Prueba con otra búsqueda o elige otra categoría.</p>
                </div>

            <?php else: ?>

                <div class="productos-grid">

                    <?php foreach ($productos as $producto): ?>

                        <?php
                        $stock = (int) $producto["Cantidad"];
                        $nombreImagen = basename($producto["Imagen"] ?? "");
                        $rutaImagen = "assets/img/productos/" . $nombreImagen;
                        $imagenExiste = $nombreImagen !== "" && is_file(BASE_PATH . "/" . $rutaImagen);
                        ?>

                        <article class="inicio-producto-card">

                            <a class="inicio-producto-imagen" href="<?= BASE_URL ?>pages/producto.php?id=<?= (int) $producto["idProducto"] ?>" aria-label="Ver detalles de <?= escapar($producto["Producto"]) ?>">

                                <?php if ($imagenExiste): ?>
                                    <img src="<?= BASE_URL . escapar($rutaImagen) ?>"
                                         alt="<?= escapar($producto["Producto"]) ?>" loading="lazy">
                                <?php else: ?>
                                    <i class="fa-solid fa-box"></i>
                                <?php endif; ?>

                                <?php if ($stock > 0): ?>
                                    <span class="disponibilidad disponible">Disponible</span>
                                <?php else: ?>
                                    <span class="disponibilidad agotado">Agotado</span>
                                <?php endif; ?>

                            </a>

                            <div class="inicio-producto-info">

                                <span class="inicio-producto-categoria">
                                    <?= escapar($producto["NombreCategoria"] ?? "Sin categoría") ?>
                                </span>

                                <h3><a href="<?= BASE_URL ?>pages/producto.php?id=<?= (int) $producto["idProducto"] ?>" class="it-enlace-detalle"><?= escapar($producto["Producto"]) ?></a></h3>

                                <span class="inicio-producto-sku">SKU: <?= escapar($producto["SKU"]) ?></span>

                                <p class="inicio-producto-descripcion"><?= escapar($producto["Descripcion"]) ?></p>

                                <div class="inicio-producto-precio">
                                    <?= formatearColones((int) round(((float) $producto["Precio"]) * 100)) ?>
                                </div>

                                <div class="inicio-producto-stock">
                                    <?php if ($stock > 0): ?>
                                        <i class="fa-solid fa-circle-check"></i> <?= $stock ?> unidades disponibles
                                    <?php else: ?>
                                        Sin existencias
                                    <?php endif; ?>
                                </div>

                                <form action="<?= $accionCarrito ?>" method="POST" data-agregar>
                                    <input type="hidden" name="csrf_auth" value="<?= $tokenCarrito ?>">
                                    <input type="hidden" name="accion" value="agregar">
                                    <input type="hidden" name="idProducto" value="<?= (int) $producto["idProducto"] ?>">
                                    <input type="hidden" name="cantidad" value="1">
                                    <input type="hidden" name="retorno" value="productos">
                                    <input type="hidden" name="filtros" value="<?= escapar($queryActual) ?>">

                                    <button type="submit" class="inicio-btn inicio-btn-primary" <?= $stock > 0 ? "" : "disabled" ?>>
                                        <span data-etiqueta-agregar><?= $stock > 0 ? "Agregar al carrito" : "Agotado" ?></span>
                                        <i class="fa-solid fa-cart-plus"></i>
                                    </button>
                                </form>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <?php if ($totalPaginas > 1): ?>

                    <nav class="catalogo-paginacion" aria-label="Paginación">

                        <?php if ($pagina > 1): ?>
                            <a href="<?= escapar($urlCatalogo(["pagina" => $pagina - 1])) ?>" aria-label="Página anterior">
                                <i class="fa-solid fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>

                        <?php for ($i = max(1, $pagina - 2); $i <= min($totalPaginas, $pagina + 2); $i++): ?>
                            <a href="<?= escapar($urlCatalogo(["pagina" => $i])) ?>"
                               class="<?= $i === $pagina ? "activa" : "" ?>"
                               <?= $i === $pagina ? 'aria-current="page"' : "" ?>><?= $i ?></a>
                        <?php endfor; ?>

                        <?php if ($pagina < $totalPaginas): ?>
                            <a href="<?= escapar($urlCatalogo(["pagina" => $pagina + 1])) ?>" aria-label="Página siguiente">
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>

                    </nav>

                <?php endif; ?>

            <?php endif; ?>
            </div>

        </section>

    </main>

    <script src="<?= BASE_URL ?>js/productos.js"></script>

</body>

</html>
