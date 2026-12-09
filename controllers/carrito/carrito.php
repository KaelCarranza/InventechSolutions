<?php
// Carrito de compras guardado en sesión: [idProducto => cantidad].
// Nunca se guardan precios en sesión: siempre se consultan en la base de datos.

const CARRITO_MAX_POR_LINEA = 99;

function escapar($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, "UTF-8");
}

// Devuelve el carrito de la sesión depurado (ids y cantidades enteras válidas)
function carritoSesion(): array {
    $actual = $_SESSION["carrito"] ?? [];
    if (!is_array($actual)) {
        return [];
    }

    $limpio = [];
    foreach ($actual as $id => $cantidad) {
        $id = filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $cantidad = filter_var($cantidad, FILTER_VALIDATE_INT, [
            "options" => ["min_range" => 1, "max_range" => CARRITO_MAX_POR_LINEA]
        ]);
        if ($id && $cantidad) {
            $limpio[$id] = $cantidad;
        }
    }
    return $limpio;
}

// Total de unidades (para el contador del header)
function contarCarrito(): int {
    return array_sum(carritoSesion());
}

// ₡1.234,50 a partir de centavos
function formatearColones(int $centavos): string {
    return "₡" . number_format($centavos / 100, 2, ",", ".");
}

// Consulta cada producto del carrito con su precio y existencias actuales.
// Quita del carrito los productos que ya no existen o fueron desactivados.
function carritoDetallado(PDO $conexion): array {
    $carrito = carritoSesion();
    $lineas = [];
    $total = 0;
    $problemas = false;
    $removidos = 0;

    if ($carrito) {
        $consulta = $conexion->prepare("
            SELECT idProducto, SKU, Producto, Precio, Cantidad, Imagen
            FROM productos
            WHERE idProducto = ? AND Activo = 1
        ");

        foreach ($carrito as $id => $cantidad) {
            $consulta->execute([$id]);
            $producto = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$producto) {
                unset($carrito[$id]);
                $removidos++;
                continue;
            }

            $stock = (int) $producto["Cantidad"];
            $precio = (int) round(((float) $producto["Precio"]) * 100);
            $subtotal = $precio * $cantidad;
            $excede = $cantidad > $stock;
            $problemas = $problemas || $excede;
            $total += $subtotal;

            $lineas[] = [
                "idProducto" => (int) $producto["idProducto"],
                "sku" => $producto["SKU"],
                "nombre" => $producto["Producto"],
                "imagen" => basename($producto["Imagen"] ?? ""),
                "precio" => $precio,
                "cantidad" => $cantidad,
                "stock" => $stock,
                "subtotal" => $subtotal,
                "excede" => $excede
            ];
        }
    }

    $_SESSION["carrito"] = $carrito;

    return [
        "lineas" => $lineas,
        "total" => $total,
        "problemas" => $problemas,
        "removidos" => $removidos
    ];
}
