<?php

function aplicarMovimientoInventario(
    PDO $conexion,
    int $idProducto,
    int $userId,
    string $tipo,
    int $cantidad,
    string $motivo,
    string $claveMovimiento,
    ?int $idPedido = null,
    bool $devolucionCliente = false
): int {

    $motivo = trim($motivo);

    if (!$conexion->inTransaction()) {
        throw new LogicException(
            "El movimiento requiere una transacción."
        );
    }

    // Validar datos
    if (
        $idProducto < 1 ||
        $userId < 1 ||
        !in_array($tipo, ["Entrada", "Salida"], true) ||
        $cantidad < 1 ||
        $cantidad > 4294967295 ||
        $motivo === "" ||
        !mb_check_encoding($motivo, "UTF-8") ||
        mb_strlen($motivo, "UTF-8") > 255 ||
        !preg_match('/\A[a-f0-9]{64}\z/', $claveMovimiento) ||
        ($idPedido !== null && $idPedido < 1)
    ) {
        throw new InvalidArgumentException(
            "Revise los datos del movimiento."
        );
    }

    // Verificar la cuenta responsable
    $consulta = $conexion->prepare("
        SELECT userId, email, role
        FROM users
        WHERE userId = ?
        AND loginStatus = 'Habilitado'
        FOR UPDATE
    ");

    $consulta->execute([$userId]);

    $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        throw new InvalidArgumentException(
            "La cuenta responsable no está habilitada."
        );
    }

    $esAdministrador = $usuario["role"] === "Administrador";

    // Verificar pedido asociado
    if ($idPedido !== null) {

        $consulta = $conexion->prepare("
            SELECT userId, Estado
            FROM pedidos
            WHERE idPedido = ?
            FOR UPDATE
        ");

        $consulta->execute([$idPedido]);

        $pedido = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$pedido) {
            throw new InvalidArgumentException(
                "El pedido asociado no existe."
            );
        }

    }

    if ($idPedido !== null && (
        ($tipo === "Salida" && $pedido["Estado"] !== "Pendiente") ||
        ($tipo === "Entrada" && !in_array($pedido["Estado"], ["Pendiente", "Pagado"], true))
    )) {
        throw new InvalidArgumentException("El estado del pedido no permite el movimiento.");
    }

    // Un cliente solo puede reservar o devolver unidades de su propio pedido pendiente.
    if (!$esAdministrador) {

        if (
            $usuario["role"] !== "Cliente" ||
            ($tipo === "Entrada" && !$devolucionCliente) ||
            $idPedido === null ||
            (int) $pedido["userId"] !== $userId ||
            $pedido["Estado"] !== "Pendiente"
        ) {
            throw new InvalidArgumentException(
                "No tiene permisos para realizar este movimiento."
            );
        }
    }

    // Consultar y bloquear producto
    $consulta = $conexion->prepare("
        SELECT SKU, Producto, Cantidad
        FROM productos
        WHERE idProducto = ?
        FOR UPDATE
    ");

    $consulta->execute([$idProducto]);

    $producto = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$producto) {
        throw new InvalidArgumentException(
            "El producto seleccionado no existe."
        );
    }

    // Validaciones para movimientos asociados a pedidos
    if ($idPedido !== null) {

        // Evitar movimientos duplicados
        $consulta = $conexion->prepare("
            SELECT idProducto
            FROM movimientosinventario
            WHERE idPedido = ?
            AND idProducto = ?
            AND Tipo = ?
        ");

        $consulta->execute([
            $idPedido,
            $idProducto,
            $tipo
        ]);

        if ($consulta->fetchColumn() !== false) {
            throw new InvalidArgumentException(
                "Este movimiento ya fue registrado."
            );
        }

        if ($tipo === "Salida") {

            // Comprobar que la cantidad corresponde al pedido
            $consulta = $conexion->prepare("
                SELECT SUM(cantidad)
                FROM detallepedido
                WHERE idPedido = ?
                AND idProducto = ?
            ");

            $consulta->execute([
                $idPedido,
                $idProducto
            ]);

            if ((int) $consulta->fetchColumn() !== $cantidad) {
                throw new InvalidArgumentException(
                    "La cantidad no corresponde al detalle del pedido."
                );
            }

        } else {

            // Solo devolver unidades previamente descontadas
            $consulta = $conexion->prepare("
                SELECT Cantidad
                FROM movimientosinventario
                WHERE idPedido = ?
                AND idProducto = ?
                AND Tipo = 'Salida'
            ");

            $consulta->execute([
                $idPedido,
                $idProducto
            ]);

            if ((int) $consulta->fetchColumn() !== $cantidad) {
                throw new InvalidArgumentException(
                    "El pedido no tiene una salida registrada por esa cantidad."
                );
            }
        }
    }

    $anterior = (int) $producto["Cantidad"];

    $resultante = $tipo === "Entrada"
        ? $anterior + $cantidad
        : $anterior - $cantidad;

    if ($resultante < 0) {
        throw new InvalidArgumentException(
            "La salida supera las existencias disponibles de " .
            $producto["Producto"] .
            ". Disponibles: $anterior. Solicitadas: $cantidad."
        );
    }

    if ($resultante > 4294967295) {
        throw new InvalidArgumentException(
            "La entrada supera el límite de existencias permitido."
        );
    }

    // Registrar movimiento de inventario
    $movimiento = $conexion->prepare("
        INSERT INTO movimientosinventario (
            idProducto,
            skuProducto,
            nombreProducto,
            userId,
            correoAdministrador,
            idPedido,
            Tipo,
            Cantidad,
            cantidadAnterior,
            cantidadResultante,
            Motivo,
            claveMovimiento
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $movimiento->execute([
        $idProducto,
        $producto["SKU"],
        $producto["Producto"],
        $userId,
        $usuario["email"],
        $idPedido,
        $tipo,
        $cantidad,
        $anterior,
        $resultante,
        $motivo,
        $claveMovimiento
    ]);

    $idMovimiento = (int) $conexion->lastInsertId();

    // Actualizar existencias
    $actualizar = $conexion->prepare("
        UPDATE productos
        SET Cantidad = ?
        WHERE idProducto = ?
    ");

    $actualizar->execute([
        $resultante,
        $idProducto
    ]);

    return $idMovimiento;
}
