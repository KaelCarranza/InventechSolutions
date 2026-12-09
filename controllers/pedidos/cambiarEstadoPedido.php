<?php

require_once __DIR__ . "/../inventario/movimientos.php";

function siguientesEstadosPedido(array $transiciones, string $estado, ?string $entrega): array {
    if ($estado === "Pagado" && $entrega === "Retiro") {
        return ["Entregado", "Cancelado"];
    }
    return $transiciones[$estado] ?? [];
}

function cambiarEstadoPedido(
    PDO $conexion,
    int $idPedido,
    int $responsable,
    string $nuevo,
    array $transiciones,
    bool $cancelacionCliente = false,
    array $datos = []
): string {

    if (!$conexion->inTransaction()) {
        throw new LogicException(
            "El cambio de estado requiere una transacción."
        );
    }

    $rol = $cancelacionCliente ? "Cliente" : "Administrador";
    $consulta = $conexion->prepare("
        SELECT userId
        FROM users
        WHERE userId = ?
        AND role = ?
        AND loginStatus = 'Habilitado'
    ");

    $consulta->execute([$responsable, $rol]);

    if (!$consulta->fetchColumn()) {
        throw new InvalidArgumentException(
            "No tiene permisos para gestionar este pedido."
        );
    }

    // Consultar estado actual
    $consulta = $conexion->prepare("
        SELECT Estado, userId, tipoEntrega, reservaHasta <= CURRENT_TIMESTAMP AS reservaVencida
        FROM pedidos
        WHERE idPedido = ?
        FOR UPDATE
    ");

    $consulta->execute([$idPedido]);

    $pedido = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$pedido || ($cancelacionCliente && (int) $pedido["userId"] !== $responsable)) {
        throw new InvalidArgumentException(
            "El pedido no existe."
        );
    }

    $actual = $pedido["Estado"];
    if ($cancelacionCliente && ($actual !== "Pendiente" || $nuevo !== "Cancelado")) {
        throw new InvalidArgumentException("Solo puedes cancelar un pedido pendiente.");
    }
    if (!in_array($nuevo, siguientesEstadosPedido($transiciones, $actual, $pedido["tipoEntrega"]), true)) {
        throw new InvalidArgumentException(
            "El estado actual del pedido no permite ese cambio."
        );
    }

    $vencimiento = ($datos["vencimiento"] ?? false) === true;
    if ($vencimiento && ($nuevo !== "Cancelado" || !$pedido["reservaVencida"])) {
        throw new InvalidArgumentException("La reserva sigue vigente.");
    }
    if ($nuevo === "Pagado" && $pedido["reservaVencida"]) {
        throw new InvalidArgumentException("La reserva venció. Registra un nuevo pedido si el cliente desea comprar.");
    }

    $datosEstado = [];
    $leerTexto = static function (string $campo, int $maximo) use ($datos): string {
        $valor = $datos[$campo] ?? "";
        $valor = is_string($valor) ? trim($valor) : "";
        return mb_check_encoding($valor, "UTF-8") && mb_strlen($valor) <= $maximo ? $valor : "";
    };
    if ($nuevo === "Enviado") {
        $transportista = $leerTexto("transportista", 100);
        $guia = $leerTexto("guiaEnvio", 100);
        if ($transportista === "" || $guia === "") {
            throw new InvalidArgumentException("Indica el transportista y la referencia de seguimiento.");
        }
        $datosEstado = ["transportista" => $transportista, "guiaEnvio" => $guia];
    } elseif ($nuevo === "Cancelado") {
        $datosEstado["motivoCancelacion"] = $vencimiento ? "Reserva vencida"
            : ($cancelacionCliente ? "Cancelado por el cliente" : "Cancelado por la tienda");
        if ($actual === "Pagado") {
            $referencia = $leerTexto("referenciaReembolso", 150);
            if ($referencia === "") {
                throw new InvalidArgumentException("Registra la referencia del reembolso realizado antes de cancelar un pedido pagado.");
            }
            $datosEstado["referenciaReembolso"] = $referencia;
        }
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
                $responsable,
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
                $responsable,
                "Entrada",
                (int) $linea["cantidad"],
                "Cancelación del pedido #$idPedido",
                bin2hex(random_bytes(32)),
                $idPedido,
                $cancelacionCliente
            );
        }
    }

    $asignaciones = ["Estado = ?"];
    $valores = [$nuevo];
    foreach ($datosEstado as $campo => $valor) {
        $asignaciones[] = "$campo = ?";
        $valores[] = $valor;
    }
    if ($nuevo === "Pagado") {
        $asignaciones[] = "fechaPago = CURRENT_TIMESTAMP";
    } elseif ($nuevo === "Enviado") {
        $asignaciones[] = "fechaEnvio = CURRENT_TIMESTAMP";
    } elseif (isset($datosEstado["referenciaReembolso"])) {
        $asignaciones[] = "fechaReembolso = CURRENT_TIMESTAMP";
    }
    $actualizar = $conexion->prepare("UPDATE pedidos SET " . implode(", ", $asignaciones) . " WHERE idPedido = ?");
    $actualizar->execute([...$valores, $idPedido]);

    return $actual;
}
