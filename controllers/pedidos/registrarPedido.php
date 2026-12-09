<?php

require_once __DIR__ . "/../inventario/movimientos.php";

function registrarPedido(
    PDO $conexion,
    array $datos,
    array $metodosPago
): int {

    if (!$conexion->inTransaction()) {
        throw new LogicException(
            "El pedido requiere una transacción."
        );
    }

    $cliente = filter_var(
        $datos["userId"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    $responsable = filter_var(
        $datos["responsableId"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    $metodo = $datos["metodoPago"] ?? "";
    $productos = $datos["idProducto"] ?? null;
    $cantidades = $datos["cantidad"] ?? null;

    if (
        !$cliente ||
        !$responsable ||
        !in_array($metodo, $metodosPago, true) ||
        !is_array($productos) ||
        !is_array($cantidades) ||
        !$productos ||
        array_keys($productos) !== array_keys($cantidades)
    ) {
        throw new InvalidArgumentException(
            "Seleccione un cliente, un responsable, un método de pago y al menos un producto."
        );
    }

    // Validar cliente
    $consulta = $conexion->prepare("
        SELECT userId
        FROM users
        WHERE userId = ?
        AND role = 'Cliente'
        AND loginStatus = 'Habilitado'
        FOR UPDATE
    ");

    $consulta->execute([$cliente]);

    if (!$consulta->fetchColumn()) {
        throw new InvalidArgumentException(
            "El cliente seleccionado debe existir y estar habilitado."
        );
    }

    // Validar productos y cantidades
    $solicitados = [];

    foreach ($productos as $indice => $valor) {

        $id = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );

        $cantidad = filter_var(
            $cantidades[$indice],
            FILTER_VALIDATE_INT,
            [
                "options" => [
                    "min_range" => 1,
                    "max_range" => 4294967295
                ]
            ]
        );

        if (
            !$id ||
            !$cantidad ||
            isset($solicitados[$id])
        ) {
            throw new InvalidArgumentException(
                "Indique cantidades positivas y no repita productos."
            );
        }

        $solicitados[$id] = $cantidad;
    }

    ksort($solicitados, SORT_NUMERIC);

    // Consultar precios y existencias
    $consulta = $conexion->prepare("
        SELECT Producto, Precio, Cantidad
        FROM productos
        WHERE idProducto = ?
        AND Activo = 1
        FOR UPDATE
    ");

    $total = 0;
    $lineas = [];
    $maximo = 9999999999;

    foreach ($solicitados as $id => $cantidad) {

        $consulta->execute([$id]);

        $producto = $consulta->fetch(PDO::FETCH_ASSOC);

        if (
            !$producto ||
            !preg_match('/\A\d+\.\d{2}\z/', $producto["Precio"])
        ) {
            throw new InvalidArgumentException(
                "Uno de los productos no está activo o no tiene un precio válido."
            );
        }

        // Validar existencias disponibles
        $stock = (int) $producto["Cantidad"];

        if ($cantidad > $stock) {
            throw new InvalidArgumentException(
                "Solo hay $stock unidades disponibles de «" .
                $producto["Producto"] . "»."
            );
        }

        // Calcular importe en centavos
        $precio = (int) str_replace(
            ".",
            "",
            $producto["Precio"]
        );

        if (
            $precio > 0 &&
            $cantidad > intdiv($maximo - $total, $precio)
        ) {
            throw new InvalidArgumentException(
                "El total del pedido supera el importe permitido."
            );
        }

        $subtotal = $precio * $cantidad;

        $total += $subtotal;

        $lineas[] = [
            $id,
            $producto["Producto"],
            $producto["Precio"],
            $cantidad,
            sprintf(
                "%d.%02d",
                intdiv($subtotal, 100),
                $subtotal % 100
            )
        ];
    }

    if (isset($datos["totalEsperado"]) && $datos["totalEsperado"] !== $total) {
        throw new InvalidArgumentException("El total cambió. Revisa el importe actualizado antes de confirmar.");
    }

    // Registrar pedido
    $insertar = $conexion->prepare("
        INSERT INTO pedidos (
            userId,
            Total,
            Estado,
            metodoPago
        )
        VALUES (?, ?, 'Pendiente', ?)
    ");

    $insertar->execute([
        $cliente,
        sprintf(
            "%d.%02d",
            intdiv($total, 100),
            $total % 100
        ),
        $metodo
    ]);

    $idPedido = (int) $conexion->lastInsertId();

    // Registrar detalle del pedido
    $detalle = $conexion->prepare("
        INSERT INTO detallepedido (
            idPedido,
            idProducto,
            nombreProducto,
            precioUnitario,
            cantidad,
            subtotal
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    foreach ($lineas as $linea) {

        $detalle->execute([
            $idPedido,
            ...$linea
        ]);
    }

    // ==========================================
    // RESERVAR EXISTENCIAS DEL PEDIDO
    // ==========================================

    foreach ($solicitados as $id => $cantidad) {

        aplicarMovimientoInventario(
            $conexion,
            $id,
            $responsable,
            "Salida",
            $cantidad,
            "Reserva de existencias del pedido #$idPedido",
            bin2hex(random_bytes(32)),
            $idPedido
        );
    }

    return $idPedido;
}
