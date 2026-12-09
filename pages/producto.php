<?php
require_once __DIR__ . "/../auth/sesion.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../controllers/pedidos/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/../controllers/carrito/carrito.php";
iniciarSesionInventech();
$id = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$producto = false;
$relacionados = [];
try {
    $rolSesion = rolSesionActual($conexion);
    if ($id) {
        $consulta = $conexion->prepare("SELECT p.idProducto, p.idCategoria, p.SKU, p.Producto, p.Precio, p.Cantidad, p.Descripcion, p.Imagen, c.Nombre AS NombreCategoria FROM productos p LEFT JOIN categorias c ON c.idCategoria = p.idCategoria WHERE p.idProducto = ? AND p.Activo = 1");
        $consulta->execute([$id]);
        $producto = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($producto && $producto['idCategoria'] !== null) {
            $consulta = $conexion->prepare("SELECT idProducto, Producto, Precio, Cantidad, Imagen FROM productos WHERE Activo = 1 AND idCategoria = ? AND idProducto <> ? ORDER BY (Cantidad > 0) DESC, fechaRegistro DESC, idProducto DESC LIMIT 4");
            $consulta->execute([$producto['idCategoria'], $id]);
            $relacionados = $consulta->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    exit("No se pudo cargar el producto. Inténtelo más tarde.");
}
if (!$producto) http_response_code(404);
$tokenCarrito = tokenAutenticacion('carrito');
$imagenProducto = static function (array $p): ?string {
    $nombre = basename($p['Imagen'] ?? '');
    return $nombre !== '' && is_file(BASE_PATH . '/assets/img/productos/' . $nombre)
        ? BASE_URL . 'assets/img/productos/' . rawurlencode($nombre) : null;
};
if ($producto) {
    $stock = (int) $producto['Cantidad'];
    $enCarrito = carritoSesion()[$id] ?? 0;
    $maximo = max(0, min($stock, CARRITO_MAX_POR_LINEA) - $enCarrito);
    $imagen = $imagenProducto($producto);
    $categoria = $producto['NombreCategoria'] ?? 'Sin categoría';
    $urlCategoria = BASE_URL . 'pages/productos.php' . ($producto['idCategoria'] ? '?categoria=' . (int)$producto['idCategoria'] : '');
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= escapar($producto ? $producto['Producto'] : 'Producto no disponible') ?> | InvenTech Solutions</title>
    <link rel="icon" href="<?= BASE_URL ?>favicon.ico">
    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/paleta.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/header.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/carrito.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/producto-detalle.css">
</head>

<body class="pagina-detalle">
    <?php require __DIR__ . '/../includes/header.php'; ?>
    <main class="pd-contenedor">
        <nav class="pd-ruta" aria-label="Ruta de navegación"><a href="<?= BASE_URL ?>index.php">Inicio</a><span>/</span><a href="<?= BASE_URL ?>pages/productos.php">Productos</a><?php if ($producto): ?><span>/</span><a href="<?= escapar($urlCategoria) ?>"><?= escapar($categoria) ?></a><span>/</span><span aria-current="page"><?= escapar($producto['Producto']) ?></span><?php endif; ?></nav>
        <div aria-live="polite"><?php require __DIR__ . '/../includes/alertaCarrito.php'; ?></div>
        <?php if (!$producto): ?>
            <section class="pd-vacio"><i class="fa-solid fa-box-open" aria-hidden="true"></i>
                <h1>Producto no disponible</h1>
                <p>Este producto no existe o ya no se encuentra en el catálogo.</p><a class="pd-btn" href="<?= BASE_URL ?>pages/productos.php">Volver al catálogo</a>
            </section>
        <?php else: ?>
            <section class="pd-principal">
                <div class="pd-galeria">
                    <?php if ($imagen): ?>
                        <a class="pd-foto" href="<?= escapar($imagen) ?>" target="_blank" rel="noopener" aria-label="Ampliar imagen del producto"><img src="<?= escapar($imagen) ?>" alt="<?= escapar($producto['Producto']) ?>" fetchpriority="high"><span class="pd-ampliar"><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i> Ampliar imagen</span></a>
                    <?php else: ?><div class="pd-foto pd-sin-imagen"><i class="fa-solid fa-box" aria-hidden="true"></i><span>Imagen no disponible</span></div><?php endif; ?>
                    <div class="pd-referencia">Referencia: <?= escapar($producto['SKU']) ?></div>
                </div>
                <div class="pd-info">
                    <a class="pd-categoria" href="<?= escapar($urlCategoria) ?>"><?= escapar($categoria) ?></a>
                    <h1><?= escapar($producto['Producto']) ?></h1>
                    <div class="pd-sku">SKU: <?= escapar($producto['SKU']) ?></div>
                    <p class="pd-resumen"><?= escapar(mb_strimwidth(trim((string)($producto['Descripcion'] ?? '')), 0, 220, '…', 'UTF-8')) ?></p>
                    <?php if (!empty($producto['Descripcion'])): ?><a class="pd-textlink" href="#descripcion">Ver descripción completa <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a><?php endif; ?>
                    <div class="pd-precio"><?= formatearColones((int)round((float)$producto['Precio'] * 100)) ?></div>
                    <div class="pd-stock <?= $stock > 0 ? 'pd-disponible' : 'pd-agotado' ?>"><i class="fa-solid <?= $stock > 0 ? 'fa-circle-check' : 'fa-circle-xmark' ?>" aria-hidden="true"></i> <?= $stock > 0 ? $stock . ' unidades disponibles' : 'Producto agotado' ?></div>
                    <?php if ($enCarrito > 0): ?><p class="pd-nota">Ya tienes <?= $enCarrito ?> unidades en tu carrito.</p><?php endif; ?>
                    <form class="pd-compra" method="POST" action="<?= BASE_URL ?>controllers/carrito/accionCarrito.php" data-agregar>
                        <input type="hidden" name="csrf_auth" value="<?= escapar($tokenCarrito) ?>">
                        <input type="hidden" name="accion" value="agregar">
                        <input type="hidden" name="idProducto" value="<?= (int)$id ?>">
                        <input type="hidden" name="retorno" value="producto">
                        <div><label for="pd-cantidad">Cantidad</label>
                            <div class="pd-selector"><button type="button" data-pd-paso="-1" aria-label="Disminuir cantidad" <?= $maximo ? '' : 'disabled' ?>>−</button><input id="pd-cantidad" type="number" name="cantidad" min="1" max="<?= max(1, $maximo) ?>" value="1" required <?= $maximo ? '' : 'disabled' ?>><button type="button" data-pd-paso="1" aria-label="Aumentar cantidad" <?= $maximo ? '' : 'disabled' ?>>+</button></div>
                        </div>
                        <button type="submit" class="pd-btn" <?= $maximo ? '' : 'disabled' ?>><i class="fa-solid fa-cart-plus" aria-hidden="true"></i> <span data-etiqueta-agregar><?= $stock < 1 ? 'Agotado' : ($maximo < 1 ? 'Límite en carrito' : 'Agregar al carrito') ?></span></button>
                    </form>
                    <a class="pd-btn pd-secundario" href="<?= BASE_URL ?>pages/carrito.php">Ver mi carrito <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <div class="pd-beneficios">
                        <div><i class="fa-solid fa-credit-card" aria-hidden="true"></i><span><strong>Métodos de pago</strong><small>Efectivo y tarjeta</small></span></div>
                        <div><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><span><strong>Inventario actualizado</strong><small>Existencias consultadas al comprar</small></span></div>
                    </div>
                </div>
            </section>
            <section id="descripcion" class="pd-descripcion">
                <h2>Descripción del producto</h2>
                <p><?= nl2br(escapar(trim((string)($producto['Descripcion'] ?? '')) ?: 'Este producto aún no tiene una descripción registrada.')) ?></p>
                <h3>Información general</h3>
                <dl class="pd-ficha">
                    <dt>Producto</dt>
                    <dd><?= escapar($producto['Producto']) ?></dd>
                    <dt>SKU</dt>
                    <dd><?= escapar($producto['SKU']) ?></dd>
                    <dt>Categoría</dt>
                    <dd><?= escapar($categoria) ?></dd>
                </dl>
            </section>
            <?php if ($relacionados): ?><section class="pd-relacionados">
                    <div class="pd-seccion">
                        <h2>También te puede interesar</h2><a class="pd-textlink" href="<?= escapar($urlCategoria) ?>">Ver categoría →</a>
                    </div>
                    <div class="pd-grid">
                        <?php foreach ($relacionados as $r): $foto = $imagenProducto($r); ?>
                            <a class="pd-card" href="<?= BASE_URL ?>pages/producto.php?id=<?= (int)$r['idProducto'] ?>">
                                <div class="pd-card-foto"><?php if ($foto): ?><img src="<?= escapar($foto) ?>" alt="<?= escapar($r['Producto']) ?>" loading="lazy"><?php else: ?><i class="fa-solid fa-box" aria-hidden="true"></i><?php endif; ?></div>
                                <div class="pd-card-info"><span class="pd-nota"><?= (int)$r['Cantidad'] > 0 ? 'Disponible' : 'Agotado' ?></span>
                                    <h3><?= escapar($r['Producto']) ?></h3><strong><?= formatearColones((int)round((float)$r['Precio'] * 100)) ?></strong><span class="pd-textlink">Ver detalles →</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section><?php endif; ?>
        <?php endif; ?>
    </main>
    <script src="<?= BASE_URL ?>js/producto-Detalle.js"></script>
</body>

</html>
