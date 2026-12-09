<?php

require_once __DIR__ . "/cambiarEstadoPedido.php";

function vencerReservas(PDO $conexion): void {
    try {
        $pedidos = $conexion->query("
            SELECT idPedido FROM pedidos
            WHERE Estado = 'Pendiente' AND reservaHasta <= CURRENT_TIMESTAMP
            ORDER BY reservaHasta, idPedido LIMIT 25
        ")->fetchAll(PDO::FETCH_COLUMN);
        if (!$pedidos) {
            return;
        }
        $administrador = $conexion->query("
            SELECT MIN(userId) FROM users WHERE role = 'Administrador' AND loginStatus = 'Habilitado'
        ")->fetchColumn();
        if (!$administrador) {
            return;
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        return;
    }

    foreach ($pedidos as $idPedido) {
        try {
            $conexion->beginTransaction();
            cambiarEstadoPedido($conexion, (int) $idPedido, (int) $administrador, "Cancelado",
                ["Pendiente" => ["Cancelado"]], false, ["vencimiento" => true]);
            $conexion->commit();
        } catch (InvalidArgumentException $e) {
            // Otro proceso puede haber actualizado el pedido desde la consulta inicial.
            error_log("Reserva del pedido #$idPedido: " . $e->getMessage());
        } catch (PDOException $e) {
            error_log($e->getMessage());
        } finally {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
        }
    }
}
