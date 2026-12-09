<?php

require_once __DIR__ . "/../../auth/sesion.php";
require_once __DIR__ . "/../../config/db.php";
require_once __DIR__ . "/../pedidos/vencerReservas.php";
vencerReservas($conexion);
require_once __DIR__ . "/carrito.php";

iniciarSesionInventech();

// Destinos permitidos tras la acción (lista explícita)
$retornos = [
    "inicio" => BASE_URL . "index.php#productos",
    "carrito" => BASE_URL . "pages/carrito.php",
    "productos" => BASE_URL . "pages/productos.php"
];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . $retornos["carrito"], true, 303);
    exit();
}

// Las peticiones de js/carrito.js llevan esta cabecera y reciben JSON en lugar de una redirección
$esAjax = ($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "fetch";

function responderJsonCarrito(?PDO $conexion, array $resultado, int $estado = 200): void {
    http_response_code($estado);
    header("Content-Type: application/json; charset=UTF-8");
    $salida = ["tipo" => $resultado[0], "mensaje" => $resultado[1]];

    if ($conexion !== null) {
        try {
            $detalle = carritoDetallado($conexion);
            $salida["lineas"] = array_map(static fn(array $l): array => [
                "id" => $l["idProducto"],
                "cantidad" => $l["cantidad"],
                "stock" => $l["stock"],
                "max" => max(1, min($l["stock"], CARRITO_MAX_POR_LINEA)),
                "subtotal" => formatearColones($l["subtotal"]),
                "excede" => $l["excede"]
            ], $detalle["lineas"]);
            $salida["total"] = formatearColones($detalle["total"]);
            $salida["totalCentavos"] = $detalle["total"];
            $salida["unidades"] = contarCarrito();
            $salida["problemas"] = $detalle["problemas"];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $salida = ["tipo" => "danger", "mensaje" => "No se pudo actualizar el carrito."];
        }
    }

    echo json_encode($salida, JSON_UNESCAPED_UNICODE);
    exit();
}

if ($esAjax) {
    $recibido = $_POST["csrf_auth"] ?? null;
    $esperado = $_SESSION["csrf_autenticacion"]["carrito"] ?? null;
    if (!is_string($recibido) || !is_string($esperado) || !hash_equals($esperado, $recibido)) {
        responderJsonCarrito(null, ["danger", "La página caducó. Recárguela para continuar."], 403);
    }
} else {
    exigirCsrfAutenticacion("carrito");
}

$retorno = $retornos["carrito"];
if (is_string($_POST["retorno"] ?? null) && isset($retornos[$_POST["retorno"]])) {
    $retorno = $retornos[$_POST["retorno"]];
}

$accion = is_string($_POST["accion"] ?? null) ? $_POST["accion"] : "";
$idProducto = filter_input(INPUT_POST, "idProducto", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
// Retornos locales, sin aceptar URLs arbitrarias.
if (($_POST["retorno"] ?? null) === "producto" && $idProducto) {
    $retorno = BASE_URL . "pages/producto.php?id=" . $idProducto;
} elseif (($_POST["retorno"] ?? null) === "productos" && is_string($_POST["filtros"] ?? null)) {
    parse_str(substr($_POST["filtros"], 0, 2048), $filtrosRetorno);
    $filtrosRetorno = array_filter(array_intersect_key($filtrosRetorno, array_flip(["categoria", "buscar", "orden", "disponibles", "pagina"])), "is_string");
    if ($filtrosRetorno) $retorno .= "?" . http_build_query($filtrosRetorno);
}

$cantidad = filter_input(INPUT_POST, "cantidad", FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 0, "max_range" => CARRITO_MAX_POR_LINEA]
]);

$resultado = ["danger", "No se pudo actualizar el carrito."];

try {
    $carrito = carritoSesion();

    if ($accion === "vaciar") {
        $carrito = [];
        $resultado = ["success", "El carrito quedó vacío."];

    } elseif (in_array($accion, ["agregar", "actualizar", "quitar"], true) && $idProducto) {

        if ($accion === "quitar") {
            unset($carrito[$idProducto]);
            $resultado = ["success", "Producto eliminado del carrito."];

        } else {
            $consulta = $conexion->prepare("
                SELECT Producto, Cantidad FROM productos WHERE idProducto = ? AND Activo = 1
            ");
            $consulta->execute([$idProducto]);
            $producto = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$producto) {
                unset($carrito[$idProducto]);
                $resultado = ["warning", "Ese producto ya no está disponible."];

            } elseif ($accion === "agregar") {
                $stock = (int) $producto["Cantidad"];
                $enCarrito = $carrito[$idProducto] ?? 0;
                if ($cantidad === false || $cantidad === null || $cantidad < 1) {
                    $cantidad = 0;
                }

                if ($cantidad < 1) {
                    $resultado = ["warning", "Indique una cantidad entera positiva válida."];
                } elseif ($enCarrito >= CARRITO_MAX_POR_LINEA) {
                    $resultado = ["warning", "Ya alcanzaste el límite de unidades por producto."];
                } elseif ($stock < 1) {
                    $resultado = ["warning", "«" . $producto["Producto"] . "» está agotado."];
                } elseif ($enCarrito >= $stock) {
                    $resultado = ["warning", "Ya tienes en el carrito todas las unidades disponibles de «" . $producto["Producto"] . "»."];
                } else {
                    $nueva = min($enCarrito + $cantidad, CARRITO_MAX_POR_LINEA);
                    if ($nueva > $stock) {
                        $carrito[$idProducto] = $stock;
                        $resultado = ["warning", "Solo hay $stock unidades de «" . $producto["Producto"] . "»; el carrito se ajustó a esa cantidad."];
                    } else {
                        $carrito[$idProducto] = $nueva;
                        $resultado = ["success", "«" . $producto["Producto"] . "» se agregó al carrito."];
                    }
                }

            } else { // actualizar
                $stock = (int) $producto["Cantidad"];

                if ($cantidad === null || $cantidad === false) {
                    $resultado = ["warning", "Indique una cantidad entera entre 0 y " . CARRITO_MAX_POR_LINEA . "."];
                } elseif ($cantidad === 0) {
                    unset($carrito[$idProducto]);
                    $resultado = ["success", "Producto eliminado del carrito."];
                } elseif ($cantidad > $stock) {
                    if ($stock < 1) {
                        unset($carrito[$idProducto]);
                        $resultado = ["warning", "«" . $producto["Producto"] . "» está agotado y se quitó del carrito."];
                    } else {
                        $carrito[$idProducto] = $stock;
                        $resultado = ["warning", "Solo hay $stock unidades de «" . $producto["Producto"] . "»; el carrito se ajustó a esa cantidad."];
                    }
                } else {
                    $carrito[$idProducto] = $cantidad;
                    $resultado = ["success", "Cantidad actualizada."];
                }
            }
        }

    } else {
        $resultado = ["warning", "La acción solicitada no es válida."];
    }

    $_SESSION["carrito"] = $carrito;

} catch (PDOException $e) {
    error_log($e->getMessage());
}

if ($esAjax) {
    responderJsonCarrito($conexion, $resultado);
}

$_SESSION["resultadoCarrito"] = $resultado;
header("Location: " . $retorno, true, 303);
exit();
