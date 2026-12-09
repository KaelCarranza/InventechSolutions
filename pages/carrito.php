<?php

require_once __DIR__ . "/../auth/sesion.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../controllers/pedidos/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/../controllers/carrito/carrito.php";

iniciarSesionInventech();

try {
    $rolSesion = rolSesionActual($conexion);
    $detalle = carritoDetallado($conexion);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    exit("No se pudo cargar el carrito. Inténtelo más tarde.");
}

$lineas = $detalle["lineas"];
$total = $detalle["total"];
$problemas = $detalle["problemas"];

if ($detalle["removidos"] > 0 && !isset($_SESSION["resultadoCarrito"])) {
    $_SESSION["resultadoCarrito"] = ["warning", "Algunos productos ya no están disponibles y se quitaron del carrito."];
}

$tokenCarrito = tokenAutenticacion("carrito");
$tokenCheckout = tokenAutenticacion("checkout");
$_SESSION["claveCheckout"] ??= bin2hex(random_bytes(32));
$accionCarrito = BASE_URL . "controllers/carrito/accionCarrito.php";
$datosCheckout = $_SESSION["datosCheckout"] ?? [];
unset($_SESSION["datosCheckout"]);

?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Carrito | InvenTech Solutions</title>

    <link rel="icon" href="<?= BASE_URL ?>favicon.ico" type="image/x-icon">

    <script src="https://kit.fontawesome.com/4b21b27482.js" crossorigin="anonymous"></script>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="<?= BASE_URL ?>css/paleta.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/header.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/carrito.css">

</head>

<body class="pagina-carrito">

    <?php require_once __DIR__ . "/../includes/header.php"; ?>

    <main class="carrito-contenedor" data-carrito>

        <h1 class="carrito-titulo">
            <i class="fa-solid fa-cart-shopping"></i>
            Mi carrito
        </h1>

        <div id="carrito-alerta" aria-live="polite">
            <?php require __DIR__ . "/../includes/alertaCarrito.php"; ?>
        </div>

        <div class="carrito-vacio" data-carrito-vacio <?= $lineas ? "hidden" : "" ?>>
            <i class="fa-solid fa-cart-shopping"></i>
            <h2>Tu carrito está vacío</h2>
            <p>Explora el catálogo y agrega los productos que te interesen.</p>
            <a href="<?= BASE_URL ?>index.php#productos" class="carrito-btn carrito-btn-primario">
                Ver productos
            </a>
        </div>

        <?php if ($lineas): ?>

            <div class="carrito-layout" data-carrito-contenido>

                <section class="carrito-lista">

                    <?php foreach ($lineas as $linea): ?>

                        <?php
                        $rutaImagen = "assets/img/productos/" . $linea["imagen"];
                        $imagenExiste = $linea["imagen"] !== "" && is_file(BASE_PATH . "/" . $rutaImagen);
                        $maximo = max(1, min($linea["stock"], CARRITO_MAX_POR_LINEA));
                        ?>

                        <article class="carrito-linea <?= $linea["excede"] ? "carrito-linea-alerta" : "" ?>" data-linea="<?= $linea["idProducto"] ?>">

                            <div class="carrito-linea-imagen">
                                <?php if ($imagenExiste): ?>
                                    <img src="<?= BASE_URL . escapar($rutaImagen) ?>" alt="<?= escapar($linea["nombre"]) ?>" loading="lazy">
                                <?php else: ?>
                                    <i class="fa-solid fa-box"></i>
                                <?php endif; ?>
                            </div>

                            <div class="carrito-linea-info">
                                <h2><?= escapar($linea["nombre"]) ?></h2>
                                <span class="carrito-sku">SKU: <?= escapar($linea["sku"]) ?></span>
                                <span class="carrito-precio-unitario"><?= formatearColones($linea["precio"]) ?> c/u</span>

                                <?php if ($linea["stock"] < 1): ?>
                                    <span class="carrito-aviso">Agotado: quítalo para continuar.</span>
                                <?php elseif ($linea["excede"]): ?>
                                    <span class="carrito-aviso">Solo hay <?= $linea["stock"] ?> unidades disponibles.</span>
                                <?php endif; ?>
                            </div>

                            <form action="<?= $accionCarrito ?>" method="POST" class="carrito-cantidad" data-carrito-form>
                                <input type="hidden" name="csrf_auth" value="<?= $tokenCarrito ?>">
                                <input type="hidden" name="accion" value="actualizar">
                                <input type="hidden" name="idProducto" value="<?= $linea["idProducto"] ?>">
                                <input type="hidden" name="retorno" value="carrito">

                                <label for="cantidad-<?= $linea["idProducto"] ?>" class="visually-hidden">Cantidad</label>
                                <button type="button" class="carrito-btn carrito-btn-secundario carrito-paso" data-paso="-1" aria-label="Disminuir cantidad">
                                    <i class="fa-solid fa-minus"></i>
                                </button>

                                <input
                                    type="number"
                                    id="cantidad-<?= $linea["idProducto"] ?>"
                                    name="cantidad"
                                    value="<?= $linea["cantidad"] ?>"
                                    min="0"
                                    max="<?= $maximo ?>"
                                    required>

                                <button type="button" class="carrito-btn carrito-btn-secundario carrito-paso" data-paso="1" aria-label="Aumentar cantidad">
                                    <i class="fa-solid fa-plus"></i>
                                </button>

                                <?php /* Sin JavaScript se usa este botón; con JavaScript la cantidad se envía sola */ ?>
                                <button type="submit" class="carrito-btn carrito-btn-secundario carrito-btn-actualizar" title="Actualizar cantidad">
                                    <i class="fa-solid fa-rotate"></i>
                                </button>
                            </form>

                            <div class="carrito-linea-subtotal js-subtotal">
                                <?= formatearColones($linea["subtotal"]) ?>
                            </div>

                            <form action="<?= $accionCarrito ?>" method="POST" class="carrito-quitar" data-carrito-form>
                                <input type="hidden" name="csrf_auth" value="<?= $tokenCarrito ?>">
                                <input type="hidden" name="accion" value="quitar">
                                <input type="hidden" name="idProducto" value="<?= $linea["idProducto"] ?>">
                                <input type="hidden" name="retorno" value="carrito">

                                <button type="submit" class="carrito-btn carrito-btn-peligro" title="Quitar del carrito" aria-label="Quitar <?= escapar($linea["nombre"]) ?>">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>

                        </article>

                    <?php endforeach; ?>

                    <form action="<?= $accionCarrito ?>" method="POST" class="carrito-vaciar" data-carrito-form>
                        <input type="hidden" name="csrf_auth" value="<?= $tokenCarrito ?>">
                        <input type="hidden" name="accion" value="vaciar">
                        <input type="hidden" name="retorno" value="carrito">
                        <button type="submit" class="carrito-btn carrito-btn-enlace">
                            <i class="fa-solid fa-trash-can"></i> Vaciar carrito
                        </button>
                    </form>

                </section>

                <aside class="carrito-resumen">

                    <h2>Resumen</h2>

                    <div class="carrito-resumen-fila">
                        <span>Productos</span>
                        <span class="js-unidades"><?= contarCarrito() ?></span>
                    </div>

                    <div class="carrito-resumen-fila carrito-resumen-total">
                        <span>Subtotal de productos</span>
                        <span class="js-total"><?= formatearColones($total) ?></span>
                    </div>

                    <?php if ($rolSesion === "Cliente"): ?>

                        <form action="<?= BASE_URL ?>controllers/pedidos/confirmarCompra.php" method="POST" class="carrito-checkout">
                            <input type="hidden" name="csrf_auth" value="<?= $tokenCheckout ?>">
                            <input type="hidden" name="claveCheckout" value="<?= $_SESSION["claveCheckout"] ?>">
                            <input type="hidden" name="totalEsperado" value="<?= $total ?>">

                            <h3>Contacto y entrega</h3>
                            <label for="nombreContacto" class="carrito-etiqueta">Nombre de contacto</label>
                            <input name="nombreContacto" id="nombreContacto" class="form-control" autocomplete="name"
                                maxlength="120" value="<?= escapar($datosCheckout["nombreContacto"] ?? "") ?>" required>
                            <label for="telefonoContacto" class="carrito-etiqueta">Teléfono</label>
                            <input name="telefonoContacto" id="telefonoContacto" class="form-control" type="tel" autocomplete="tel"
                                maxlength="25" value="<?= escapar($datosCheckout["telefonoContacto"] ?? "") ?>" required>
                            <label for="tipoEntrega" class="carrito-etiqueta">¿Cómo lo quieres recibir?</label>
                            <select name="tipoEntrega" id="tipoEntrega" class="form-select" required>
                                <option value="">Elige una modalidad</option>
                                <option value="Retiro" <?= ($datosCheckout["tipoEntrega"] ?? "") === "Retiro" ? "selected" : "" ?>>Retiro por coordinar</option>
                                <option value="Envio" <?= ($datosCheckout["tipoEntrega"] ?? "") === "Envio" ? "selected" : "" ?>>Envío por coordinar</option>
                            </select>
                            <div data-direccion-entrega>
                                <label for="direccionEntrega" class="carrito-etiqueta">Dirección para envío</label>
                                <textarea name="direccionEntrega" id="direccionEntrega" class="form-control" autocomplete="street-address"
                                    maxlength="500" rows="3" placeholder="Provincia, cantón, distrito y señas"><?= escapar($datosCheckout["direccionEntrega"] ?? "") ?></textarea>
                            </div>

                            <label for="metodoPago" class="carrito-etiqueta">Medio de pago preferido</label>
                            <select name="metodoPago" id="metodoPago" class="form-select" required>
                                <option value="">Elige cómo prefieres pagar</option>
                                <option value="Efectivo" <?= ($datosCheckout["metodoPago"] ?? "") === "Efectivo" ? "selected" : "" ?>>Efectivo</option>
                                <option value="Tarjeta" <?= ($datosCheckout["metodoPago"] ?? "") === "Tarjeta" ? "selected" : "" ?>>Tarjeta</option>
                            </select>
                            <p class="carrito-nota checkout-aclaracion">Reservamos los productos por <?= HORAS_RESERVA_PEDIDO ?> horas. Al enviar el pedido no se realiza ningún cobro. La tienda te contactará para confirmar el pago, la entrega y cualquier costo de envío.</p>

                            <button type="submit" id="btn-confirmar" class="carrito-btn carrito-btn-primario carrito-btn-bloque" <?= $problemas ? "disabled" : "" ?>>
                                Enviar pedido
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>

                            <p class="carrito-nota" id="carrito-nota-checkout">
                                <?= $problemas
                                    ? "Ajusta las cantidades marcadas para poder continuar."
                                    : "" ?>
                            </p>
                        </form>

                    <?php elseif ($rolSesion === "Administrador"): ?>

                        <p class="carrito-nota">Las cuentas administrativas no pueden realizar compras.</p>

                    <?php else: ?>

                        <a href="<?= BASE_URL ?>auth/login.php?volver=pages/carrito.php"
                           class="carrito-btn carrito-btn-primario carrito-btn-bloque">
                            Inicia sesión para comprar
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <p class="carrito-nota">Tu carrito se conservará al iniciar sesión.</p>

                    <?php endif; ?>

                    <a href="<?= BASE_URL ?>index.php#productos" class="carrito-seguir">
                        <i class="fa-solid fa-arrow-left"></i> Seguir comprando
                    </a>

                </aside>

            </div>

        <?php endif; ?>

    </main>

    <script src="<?= BASE_URL ?>js/carrito.js"></script>

</body>

</html>
