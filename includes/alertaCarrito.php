<?php

// Muestra (una sola vez) el mensaje que dejó el carrito o el checkout.
// Requiere que la sesión ya esté iniciada y que carrito.php esté cargado.
$resultadoCarrito = $_SESSION["resultadoCarrito"] ?? null;
unset($_SESSION["resultadoCarrito"]);

if (
    is_array($resultadoCarrito) && count($resultadoCarrito) === 2 &&
    in_array($resultadoCarrito[0], ["success", "warning", "danger"], true)
) {
    echo '<div class="alert alert-' . $resultadoCarrito[0] . ' alerta-tienda" role="alert">'
        . escapar($resultadoCarrito[1]) . '</div>';
}
