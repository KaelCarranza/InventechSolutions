<?php

// Cada página pública debe, ANTES de imprimir HTML:
//   require_once auth/sesion.php; iniciarSesionInventech();
//   require_once config/db.php;   $rolSesion = rolSesionActual($conexion);
require_once __DIR__ . "/../auth/sesion.php";
require_once __DIR__ . "/../controllers/carrito/carrito.php";

$rolSesion = $rolSesion ?? null;
$logueado = $rolSesion !== null;
$esAdministrador = $rolSesion === "Administrador";
$cantidadCarrito = contarCarrito();
$paginaTienda = basename($_SERVER["SCRIPT_NAME"] ?? "");

?>

<div class="aviso-carrito" data-aviso-carrito role="status"></div>
<script src="<?= BASE_URL ?>js/agregar-carrito.js" defer></script>

<header class="header">

    <a href="<?= BASE_URL ?>index.php" class="marca">

        <div class="logo-icono">
            <i class="fa-solid fa-cube"></i>
        </div>

        <div class="logo-texto">
            <h2>InvenTech</h2>
            <span>SOLUTIONS</span>
        </div>

    </a>

    <nav class="nav" aria-label="Navegación de la tienda">

        <a href="<?= BASE_URL ?>index.php" <?= $paginaTienda === "index.php" ? 'aria-current="page"' : "" ?>>
            Inicio
        </a>

        <a href="<?= BASE_URL ?>pages/productos.php" <?= $paginaTienda === "productos.php" ? 'aria-current="page"' : "" ?>>
            Productos
        </a>

        <?php if ($rolSesion === "Cliente"): ?>
            <a href="<?= BASE_URL ?>pages/mis-proformas.php" <?= ($seccionCuenta ?? null) === "proformas" ? 'aria-current="page" class="active"' : "" ?>>
                Proformas
            </a>
            <a href="<?= BASE_URL ?>pages/mis-pedidos.php" <?= ($seccionCuenta ?? null) === "pedidos" ? 'aria-current="page" class="active"' : "" ?>>
                Mis pedidos
            </a>
        <?php elseif (!$logueado): ?>
            <a href="<?= BASE_URL ?>pages/mis-proformas.php">
                Proformas
            </a>

        <?php endif; ?>

        <?php if ($esAdministrador): ?>

            <a href="<?= BASE_URL ?>admin/index.php"
               class="nav-admin">
                <i class="fa-solid fa-user-shield"></i>
                Administración
            </a>

        <?php endif; ?>

    </nav>

    <div class="header-acciones">

        <a href="<?= BASE_URL ?>pages/carrito.php"
           class="carrito-icono"
           aria-label="Carrito de compras (<?= $cantidadCarrito ?>)"
           <?= $paginaTienda === "carrito.php" ? 'aria-current="page"' : "" ?>>
            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>

            <?php if ($cantidadCarrito > 0): ?>
                <span class="carrito-contador"><?= $cantidadCarrito ?></span>
            <?php endif; ?>
        </a>

        <?php if (!$logueado): ?>

            <a href="<?= BASE_URL ?>auth/login.php" class="btn-login">
                Iniciar sesión
            </a>

        <?php else: ?>

            <form action="<?= BASE_URL ?>auth/logout.php" method="POST" class="form-logout">
                <input type="hidden" name="csrf_auth" value="<?= tokenAutenticacion("logout") ?>">
                <button type="submit" class="btn-logout">
                    Cerrar sesión
                </button>
            </form>

        <?php endif; ?>

    </div>

</header>
