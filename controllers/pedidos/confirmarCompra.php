<?php

require_once __DIR__ . "/../../auth/sesion.php";
require_once __DIR__ . "/../../config/db.php";
require_once __DIR__ . "/../carrito/carrito.php";
require_once __DIR__ . "/registrarPedido.php";

iniciarSesionInventech();

// Mismos métodos de pago que admin/pedidos.php
const METODOS_PAGO_TIENDA = ["Efectivo", "Tarjeta"];

$destinoCarrito = BASE_URL . "pages/carrito.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . $destinoCarrito, true, 303);
    exit();
}

exigirCsrfAutenticacion("checkout");

try {
    $rol = rolSesionActual($conexion);
} catch (PDOException $e) {
    error_log($e->getMessage());
    responderError(503, "No se pudo verificar la sesión. Inténtelo más tarde.");
}

// Para comprar hay que iniciar sesión; el carrito se conserva al entrar
if ($rol === null) {
    header("Location: " . BASE_URL . "auth/login.php?volver=pages/carrito.php", true, 303);
    exit();
}

if ($rol !== "Cliente") {
    $_SESSION["resultadoCarrito"] = ["warning", "Las cuentas administrativas no pueden realizar compras."];
    header("Location: " . $destinoCarrito, true, 303);
    exit();
}

$resultado = ["danger", "No se pudo registrar el pedido. Inténtelo nuevamente."];

try {
    $clave = $_POST["claveCheckout"] ?? null;
    if (!is_string($clave) || !isset($_SESSION["claveCheckout"]) || !hash_equals($_SESSION["claveCheckout"], $clave)) {
        throw new InvalidArgumentException("El pedido ya se procesó o el formulario caducó. Revise su carrito.");
    }

    $metodo = $_POST["metodoPago"] ?? "";
    if (!is_string($metodo) || !in_array($metodo, METODOS_PAGO_TIENDA, true)) {
        throw new InvalidArgumentException("Seleccione un método de pago válido.");
    }

    $carrito = carritoSesion();
    if (!$carrito) {
        throw new InvalidArgumentException("Su carrito está vacío.");
    }
    ksort($carrito, SORT_NUMERIC);

    $conexion->beginTransaction();

    // registrarPedido valida y reserva las existencias dentro de la transacción.
    $idPedido = registrarPedido($conexion, [
        "userId" => $_SESSION["userId"],
        "responsableId" => $_SESSION["userId"],
        "metodoPago" => $metodo,
        "idProducto" => array_keys($carrito),
        "cantidad" => array_values($carrito)
    ], METODOS_PAGO_TIENDA);

    $conexion->commit();

    unset($_SESSION["carrito"], $_SESSION["claveCheckout"]);
    $resultado = ["success",  "¡Pedido #$idPedido registrado! Las unidades fueron reservadas. El pedido quedó Pendiente hasta confirmar el pago."];
} catch (InvalidArgumentException $e) {
    $resultado = ["warning", $e->getMessage()];
} catch (PDOException $e) {
    error_log($e->getMessage());
} finally {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
}

$_SESSION["resultadoCarrito"] = $resultado;
header("Location: " . $destinoCarrito, true, 303);
exit();
