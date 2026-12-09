<?php

require_once __DIR__ . "/../inventario/movimientos.php";

function cambiarEstadoPedido(
    PDO $conexion,
    int $idPedido,
    int $administrador,
    string $nuevo,
    array $transiciones
): string {

    if (!$conexion->inTransaction()) {
        throw new LogicException(
            "El cambio de estado requiere una transacción."
        );
    }

    // Validar administrador
    $consulta = $conexion->prepare("
        SELECT userId
        FROM users
        WHERE userId = ?
        AND role = 'Administrador'
        AND loginStatus = 'Habilitado'
    ");

    $consulta->execute([$administrador]);

    if (!$consulta->fetchColumn()) {
        throw new InvalidArgumentException(
            "No tiene permisos administrativos."
        );
    }

    // Consultar estado actual
    $consulta = $conexion->prepare("
        SELECT Estado
        FROM pedidos
        WHERE idPedido = ?
        FOR UPDATE
    ");

    $consulta->execute([$idPedido]);

    $actual = $consulta->fetchColumn();

    if ($actual === false) {
        throw new InvalidArgumentException(
            "El pedido no existe."
        );
    }

    if (!in_array($nuevo, $transiciones[$actual] ?? [], true)) {
        throw new InvalidArgumentException(
            "El estado actual del pedido no permite ese cambio."
        );
    }

    // ==========================================
    // CONFIRMAR PAGO
    // ==========================================

    if ($nuevo === "Pagado") {

        $consulta = $conexion->prepare("
            SELECT
                idProducto,
                SUM(cantidad) AS cantidad
            FROM detallepedido
            WHERE idPedido = ?
            GROUP BY idProducto
            ORDER BY idProducto
        ");

        $consulta->execute([$idPedido]);

        $lineas = $consulta->fetchAll(PDO::FETCH_ASSOC);

        if (!$lineas) {
            throw new InvalidArgumentException(
                "El pedido no tiene productos."
            );
        }

        $verificarSalida = $conexion->prepare("
            SELECT Cantidad
            FROM movimientosinventario
            WHERE idPedido = ?
            AND idProducto = ?
            AND Tipo = 'Salida'
        ");

        foreach ($lineas as $linea) {

            $idProducto = (int) $linea["idProducto"];
            $cantidad = (int) $linea["cantidad"];

            $verificarSalida->execute([
                $idPedido,
                $idProducto
            ]);

            $salida = $verificarSalida->fetchColumn();

            // Si ya se reservó, no descontar nuevamente
            if ($salida !== false) {

                if ((int) $salida !== $cantidad) {
                    throw new InvalidArgumentException(
                        "Las cantidades reservadas no coinciden con el pedido."
                    );
                }

                continue;
            }

            // Compatibilidad con pedidos antiguos
            aplicarMovimientoInventario(
                $conexion,
                $idProducto,
                $administrador,
                "Salida",
                $cantidad,
                "Pago del pedido #$idPedido",
                bin2hex(random_bytes(32)),
                $idPedido
            );
        }
    }

    // ==========================================
    // CANCELAR PEDIDO
    // ==========================================

    if ($nuevo === "Cancelado") {

        // Recuperar únicamente las unidades descontadas
        $consulta = $conexion->prepare("
            SELECT
                m.idProducto,
                m.Cantidad AS cantidad
            FROM movimientosinventario m
            WHERE m.idPedido = ?
            AND m.Tipo = 'Salida'
            AND NOT EXISTS (
                SELECT 1
                FROM movimientosinventario e
                WHERE e.idPedido = m.idPedido
                AND e.idProducto = m.idProducto
                AND e.Tipo = 'Entrada'
            )
            ORDER BY m.idProducto
        ");

        $consulta->execute([$idPedido]);

        $lineas = $consulta->fetchAll(PDO::FETCH_ASSOC);

        foreach ($lineas as $linea) {

            aplicarMovimientoInventario(
                $conexion,
                (int) $linea["idProducto"],
                $administrador,
                "Entrada",
                (int) $linea["cantidad"],
                "Cancelación del pedido #$idPedido",
                bin2hex(random_bytes(32)),
                $idPedido
            );
        }
    }

    // Actualizar estado
    $actualizar = $conexion->prepare("
        UPDATE pedidos
        SET Estado = ?
        WHERE idPedido = ?
    ");

    $actualizar->execute([
        $nuevo,
        $idPedido
    ]);

    return $actual;
}