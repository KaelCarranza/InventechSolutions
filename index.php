<?php

require_once __DIR__ . "/auth/sesion.php";
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/controllers/pedidos/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/controllers/carrito/carrito.php";

// Misma sesión (INVENTECHSESSID) que usan login, logout y el panel administrativo
iniciarSesionInventech();

try {
    $rolSesion = rolSesionActual($conexion);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $rolSesion = null;
}

// Token para los formularios "Agregar al carrito"
$tokenCarrito = tokenAutenticacion("carrito");

// Obtener categorías
$sqlCategorias = $conexion->query("
    SELECT
        c.idCategoria,
        c.Nombre,
        COUNT(p.idProducto) AS totalProductos
    FROM categorias c
    LEFT JOIN productos p
        ON c.idCategoria = p.idCategoria
        AND p.Activo = 1
    GROUP BY c.idCategoria, c.Nombre
    ORDER BY c.Nombre ASC
");

$categorias = $sqlCategorias->fetchAll(PDO::FETCH_ASSOC);

// Obtener los últimos 8 productos activos
$sqlProductos = $conexion->query("
    SELECT
        p.idProducto,
        p.SKU,
        p.Producto,
        p.Precio,
        p.Cantidad,
        p.Descripcion,
        p.Imagen,
        c.Nombre AS NombreCategoria
    FROM productos p
    LEFT JOIN categorias c
        ON p.idCategoria = c.idCategoria
    WHERE p.Activo = 1
    ORDER BY p.fechaRegistro DESC, p.idProducto DESC
    LIMIT 8
");

$productos = $sqlProductos->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Inicio | InvenTech Solutions</title>

    <!-- Font Awesome -->
    <script
        src="https://kit.fontawesome.com/4b21b27482.js"
        crossorigin="anonymous">
    </script>

    <!-- Bootstrap -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <!-- Estilos -->
    <link rel="stylesheet" href="css/paleta.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/inicio.css">
    <link rel="stylesheet" href="css/carrito.css">

    <link rel="stylesheet" href="<?= BASE_URL ?>css/producto-enlaces.css">
</head>

<body>

    <!-- HEADER -->
    <?php require_once __DIR__ . "/includes/header.php"; ?>

    <main class="inicio">

        <div class="alerta-contenedor">
            <?php require __DIR__ . "/includes/alertaCarrito.php"; ?>
        </div>

        <?php
        $destacados = [];
        foreach ($productos as $productoDestacado) {
            $nombreImagen = basename($productoDestacado["Imagen"] ?? "");
            if ((int) $productoDestacado["Cantidad"] > 0 && $nombreImagen !== "" && is_file(BASE_PATH . "/assets/img/productos/" . $nombreImagen)) {
                $productoDestacado["foto"] = BASE_URL . "assets/img/productos/" . rawurlencode($nombreImagen);
                $destacados[] = $productoDestacado;
            }
        }

        $elegirFoto = static function (string $patron) use ($destacados): ?array {
            foreach ($destacados as $productoDestacado) {
                $texto = $productoDestacado["Producto"] . " " . ($productoDestacado["NombreCategoria"] ?? "");
                if (preg_match($patron, $texto)) {
                    return $productoDestacado;
                }
            }
            return null;
        };
        $principal = $destacados[0] ?? null;
        $temas = [
            ["Gaming y rendimiento", "Lleva tu setup al siguiente nivel", "gaming.webp", "fa-gamepad", "/gaming|teclado|mouse|ratón|gráfica|rtx|monitor|audífono/iu"],
            ["Componentes y accesorios", "Actualiza tu equipo a tu manera", "componentes.webp", "fa-microchip", "/componente|procesador|ssd|ram|memoria|accesorio|almacenamiento/iu"]
        ];
        ?>
        <section class="it-showcase" aria-label="Descubre InvenTech">
            <div class="it-hero">
                <div class="it-hero-copy">
                    <span class="it-eyebrow">INVENTECH / TECNOLOGÍA</span>
                    <h1>Tu próximo nivel empieza <em>aquí.</em></h1>
                    <p>Computadoras, componentes y accesorios para trabajar, crear y jugar.</p>
                    <div class="it-hero-acciones">
                        <a class="it-cta" href="<?= BASE_URL ?>pages/productos.php">Explorar catálogo <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <a class="it-text-link" href="#productos">Ver novedades</a>
                    </div>
                </div>
                <div class="it-hero-art">
                    <?php if (is_file(BASE_PATH . "/assets/img/banners/principal.webp")): ?>
                        <img src="<?= BASE_URL ?>assets/img/banners/principal.webp" alt="Tecnología InvenTech" fetchpriority="high">
                    <?php elseif ($principal): ?>
                        <img src="<?= escapar($principal["foto"]) ?>" alt="<?= escapar($principal["Producto"]) ?>" fetchpriority="high">
                        <span class="it-feature-label"><?= escapar($principal["Producto"]) ?></span>
                    <?php else: ?>
                        <i class="fa-solid fa-laptop" aria-hidden="true"></i>
                    <?php endif; ?>
                </div>
            </div>
            <div class="it-promos">
                <?php foreach ($temas as $i => $tema): ?>
                    <?php
                    [$tituloTema, $descripcionTema, $bannerTema, $iconoTema, $patronTema] = $tema;
                    $foto = $elegirFoto($patronTema);
                    ?>
                    <a class="it-promo it-promo-<?= $i ?>" href="<?= BASE_URL ?>pages/productos.php">
                        <div class="it-promo-copy">
                            <small class="it-eyebrow">EXPLORA</small>
                            <h2><?= escapar($tituloTema) ?></h2>
                            <p><?= escapar($descripcionTema) ?></p>
                            <span>Ver catálogo <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                        </div>
                        <div class="it-promo-foto">
                            <?php if (is_file(BASE_PATH . "/assets/img/banners/" . $bannerTema)): ?>
                                <img src="<?= BASE_URL . "assets/img/banners/" . $bannerTema ?>" alt="" loading="lazy">
                            <?php elseif ($foto): ?>
                                <img src="<?= escapar($foto["foto"]) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <i class="fa-solid <?= escapar($iconoTema) ?>" aria-hidden="true"></i>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="it-benefits" aria-label="Servicios del catálogo">
            <div><i class="fa-solid fa-boxes-stacked"></i><span><strong>Catálogo tecnológico</strong><small>Explora nuestros productos</small></span></div>
            <div><i class="fa-solid fa-list-check"></i><span><strong>Disponibilidad</strong><small>Consulta existencias</small></span></div>
            <div><i class="fa-solid fa-file-invoice"></i><span><strong>Compra y cotiza</strong><small>Organiza tus productos</small></span></div>
        </section>
        <?php if (!empty($categorias)): ?>
        <section class="inicio-seccion it-categories">
            <div class="seccion-encabezado"><h2>Explora nuestras categorías</h2></div>
            <div class="it-category-grid">
            <?php foreach ($categorias as $categoria): ?>
                <?php
                $icono = 'fa-box';
                $mapa = ['laptop|portátil|computadora' => 'fa-laptop', 'monitor|pantalla' => 'fa-desktop', 'gaming|consola' => 'fa-gamepad', 'componente|procesador|ram|memoria' => 'fa-microchip', 'teclado' => 'fa-keyboard', 'mouse|ratón' => 'fa-computer-mouse', 'audio|audífono' => 'fa-headphones', 'ssd|disco|almacenamiento' => 'fa-hard-drive', 'red|router' => 'fa-wifi'];
                foreach ($mapa as $patron => $clase) { if (preg_match('/'.$patron.'/iu', $categoria['Nombre'])) { $icono = $clase; break; } }
                ?>
                <a class="it-category" href="<?= BASE_URL ?>pages/productos.php?categoria=<?= (int) $categoria["idCategoria"] ?>">
                    <i class="fa-solid <?= $icono ?>"></i>
                    <span>
                        <strong><?= escapar($categoria["Nombre"]) ?></strong>
                        <small><?= (int) $categoria["totalProductos"] ?> productos</small>
                    </span>
                </a>
            <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- ===================================
             ÚLTIMOS PRODUCTOS
        ==================================== -->

        <section class="inicio-seccion" id="productos">

            <div class="seccion-encabezado">

                <div>

                    <span class="seccion-etiqueta">
                        DESCUBRE LO NUEVO
                    </span>

                    <h2>Últimos productos</h2>

                    <p>
                        Explora los productos recientemente
                        incorporados a nuestro catálogo.
                    </p>

                </div>
                                <div class="inicio-ver-todos">
                    <a href="<?= BASE_URL ?>pages/productos.php"
                        class="inicio-btn inicio-btn-primary">
                        Ver todos los productos
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

            </div>

            <?php if (empty($productos)): ?>

                <div class="inicio-vacio">

                    <i class="fa-solid fa-box-open"></i>

                    <h3>No hay productos disponibles</h3>

                    <p>Próximamente tendremos nuevos productos.</p>

                </div>

            <?php else: ?>

                <div class="productos-grid">

                    <?php foreach ($productos as $producto): ?>

                        <?php

                        $stock = (int) $producto["Cantidad"];

                        $nombreImagen = basename(
                            $producto["Imagen"] ?? ""
                        );

                        $rutaImagen =
                            "assets/img/productos/" . $nombreImagen;

                        $imagenExiste =
                            $nombreImagen !== "" &&
                            is_file(__DIR__ . "/" . $rutaImagen);

                        ?>

                        <article class="inicio-producto-card">

                            <!-- Imagen -->
                            <a class="inicio-producto-imagen" href="<?= BASE_URL ?>pages/producto.php?id=<?= (int) $producto["idProducto"] ?>" aria-label="Ver detalles de <?= escapar($producto["Producto"]) ?>">

                                <?php if ($imagenExiste): ?>

                                    <img
                                        src="<?= escapar($rutaImagen) ?>"
                                        alt="<?= escapar($producto["Producto"]) ?>"
                                        loading="lazy">

                                <?php else: ?>

                                    <i class="fa-solid fa-box"></i>

                                <?php endif; ?>

                                <!-- Disponibilidad -->
                                <?php if ($stock > 0): ?>

                                    <span class="disponibilidad disponible">
                                        Disponible
                                    </span>

                                <?php else: ?>

                                    <span class="disponibilidad agotado">
                                        Agotado
                                    </span>

                                <?php endif; ?>

                            </a>


                            <!-- Información -->
                            <div class="inicio-producto-info">

                                <span class="inicio-producto-categoria">

                                    <?= escapar(
                                        $producto["NombreCategoria"]
                                        ?? "Sin categoría"
                                    ) ?>

                                </span>

                                <h3><a href="<?= BASE_URL ?>pages/producto.php?id=<?= (int) $producto["idProducto"] ?>" class="it-enlace-detalle">

                                    <?= escapar($producto["Producto"]) ?>

                                </a></h3>

                                <span class="inicio-producto-sku">

                                    SKU:
                                    <?= escapar($producto["SKU"]) ?>

                                </span>

                                <p class="inicio-producto-descripcion">

                                    <?= escapar($producto["Descripcion"]) ?>

                                </p>

                                <div class="inicio-producto-precio">

                                    ₡<?= number_format(
                                        $producto["Precio"],
                                        2,
                                        ",",
                                        "."
                                    ) ?>

                                </div>

                                <div class="inicio-producto-stock">

                                    <?php if ($stock > 0): ?>

                                        <i class="fa-solid fa-circle-check"></i>

                                        <?= $stock ?> unidades disponibles

                                    <?php else: ?>

                                        Sin existencias

                                    <?php endif; ?>

                                </div>

                                <form
                                    action="<?= BASE_URL ?>controllers/carrito/accionCarrito.php"
                                    method="POST" data-agregar>

                                    <input type="hidden" name="csrf_auth" value="<?= $tokenCarrito ?>">
                                    <input type="hidden" name="accion" value="agregar">
                                    <input type="hidden" name="idProducto" value="<?= (int) $producto["idProducto"] ?>">
                                    <input type="hidden" name="cantidad" value="1">
                                    <input type="hidden" name="retorno" value="inicio">

                                    <button
                                        type="submit"
                                        class="inicio-btn inicio-btn-primary"
                                        <?= $stock > 0 ? "" : "disabled" ?>>

                                        <span data-etiqueta-agregar><?= $stock > 0 ? "Agregar al carrito" : "Agotado" ?></span>

                                        <i class="fa-solid fa-cart-plus"></i>

                                    </button>

                                </form>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>


        <section class="it-bottom">
            <h2>Encuentra tecnología para tu próximo proyecto.</h2>
            <a class="it-cta" href="<?= BASE_URL ?>pages/productos.php">Ver todos los productos <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </section>
    </main>


</body>

</html>
