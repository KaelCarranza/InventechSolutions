<?php

require_once __DIR__ . "/../../auth/sesion.php";
require_once __DIR__ . "/../../config/db.php";
require_once __DIR__ . "/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/../carrito/carrito.php";
require_once __DIR__ . "/registrarPedido.php";
require_once __DIR__ . "/datosEntrega.php";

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
$leerCampo = static fn(string $campo): string => is_string($_POST[$campo] ?? null) ? trim($_POST[$campo]) : "";
$nombre = $leerCampo("nombreContacto");
$telefono = $leerCampo("telefonoContacto");
$entrega = $leerCampo("tipoEntrega");
$direccion = $entrega === "Envio" ? $leerCampo("direccionEntrega") : "";
$metodo = $leerCampo("metodoPago");
$totalEsperado = filter_input(INPUT_POST, "totalEsperado", FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);

try {
    $clave = $_POST["claveCheckout"] ?? null;
    if (!is_string($clave) || !isset($_SESSION["claveCheckout"]) || !hash_equals($_SESSION["claveCheckout"], $clave)) {
        throw new InvalidArgumentException("El pedido ya se procesó o el formulario caducó. Revise su carrito.");
    }

    if (!in_array($metodo, METODOS_PAGO_TIENDA, true)) {
        throw new InvalidArgumentException("Seleccione un método de pago válido.");
    }
    $datosEntrega = validarDatosEntrega($_POST);
    if ($totalEsperado === false || $totalEsperado === null) {
        throw new InvalidArgumentException("Revisa el total del carrito antes de confirmar.");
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
        "totalEsperado" => $totalEsperado,
        "idProducto" => array_keys($carrito),
        "cantidad" => array_values($carrito)
    ], METODOS_PAGO_TIENDA);

    $guardarEntrega = $conexion->prepare("
        UPDATE pedidos SET nombreContacto = ?, telefonoContacto = ?, tipoEntrega = ?, direccionEntrega = ?,
            reservaHasta = TIMESTAMPADD(HOUR, ?, fechaPedido)
        WHERE idPedido = ?
    ");
    $guardarEntrega->execute([...$datosEntrega, HORAS_RESERVA_PEDIDO, $idPedido]);
    $conexion->commit();

    unset($_SESSION["carrito"], $_SESSION["claveCheckout"], $_SESSION["datosCheckout"]);
    $_SESSION["avisoMiPedido"] = [$idPedido, "Pedido registrado. Revisa los datos y el siguiente paso."];
    header("Location: " . BASE_URL . "pages/mis-pedidos.php?id=" . $idPedido, true, 303);
    exit();
} catch (InvalidArgumentException $e) {
    $resultado = ["warning", $e->getMessage()];
} catch (PDOException $e) {
    error_log($e->getMessage());
    if (in_array($e->getCode(), ["42S22", "42S02"], true)) {
        $resultado = ["warning", "La base de datos necesita aplicar la actualización de pedidos. Consulte la instalación antes de continuar."];
    }
} catch (LogicException $e) {
    error_log($e->getMessage());
    $resultado = ["warning", "No se pudo completar la operación en este momento."];
} finally {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
}

$_SESSION["resultadoCarrito"] = $resultado;
$_SESSION["datosCheckout"] = [
    "nombreContacto" => mb_substr($nombre, 0, 120),
    "telefonoContacto" => substr($telefono, 0, 25),
    "tipoEntrega" => $entrega,
    "direccionEntrega" => mb_substr($direccion, 0, 500),
    "metodoPago" => $metodo
];
header("Location: " . $destinoCarrito, true, 303);
exit();
