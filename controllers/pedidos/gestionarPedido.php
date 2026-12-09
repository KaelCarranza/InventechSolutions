<?php

require_once __DIR__ . "/datosEntrega.php";

function gestionarPedido(PDO $conexion, int $id, string $accion, array $datos): string {
    if (!$conexion->inTransaction()) {
        throw new LogicException("La gestión del pedido requiere una transacción.");
    }

    $consulta = $conexion->prepare("
        SELECT Estado, metodoPago, reservaHasta, reservaHasta > CURRENT_TIMESTAMP AS reservaVigente
        FROM pedidos WHERE idPedido = ? FOR UPDATE
    ");
    $consulta->execute([$id]);
    $pedido = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$pedido) {
        throw new InvalidArgumentException("El pedido no existe.");
    }
    if ($pedido["Estado"] === "Pendiente" && $pedido["reservaHasta"] && !$pedido["reservaVigente"]) {
        throw new InvalidArgumentException("La reserva ya venció. Para continuar, registre un nuevo pedido.");
    }

    if ($accion === "entrega" && in_array($pedido["Estado"], ["Pendiente", "Pagado"], true)) {
        $entrega = validarDatosEntrega($datos);
        $metodo = $pedido["Estado"] === "Pendiente" ? ($datos["metodoPago"] ?? $pedido["metodoPago"]) : $pedido["metodoPago"];
        if ($pedido["Estado"] === "Pendiente" && !in_array($metodo, ["Efectivo", "Tarjeta"], true)) {
            throw new InvalidArgumentException("Seleccione un método de pago válido.");
        }
        $guardar = $conexion->prepare("
            UPDATE pedidos SET nombreContacto = ?, telefonoContacto = ?, tipoEntrega = ?, direccionEntrega = ?, metodoPago = ?
            WHERE idPedido = ?
        ");
        $guardar->execute([...$entrega, $metodo, $id]);
        return "Datos de contacto y entrega actualizados.";
    }

    if ($accion === "reserva" && $pedido["Estado"] === "Pendiente" && $pedido["reservaVigente"]) {
        $guardar = $conexion->prepare("
            UPDATE pedidos SET reservaHasta = TIMESTAMPADD(HOUR, ?, CURRENT_TIMESTAMP) WHERE idPedido = ?
            AND reservaHasta < TIMESTAMPADD(HOUR, ?, CURRENT_TIMESTAMP)
        ");
        $guardar->execute([HORAS_RESERVA_PEDIDO, $id, HORAS_RESERVA_PEDIDO]);
        if (!$guardar->rowCount()) {
            throw new InvalidArgumentException("La reserva ya tiene el plazo completo.");
        }
        return "Reserva renovada por " . HORAS_RESERVA_PEDIDO . " horas desde ahora.";
    }

    if ($accion === "seguimiento" && $pedido["Estado"] === "Enviado") {
        $transportista = textoSeguimiento($datos["transportista"] ?? null);
        $guia = textoSeguimiento($datos["guiaEnvio"] ?? null);
        if ($transportista === "" || $guia === "") {
            throw new InvalidArgumentException("Indique el transportista y una referencia de hasta 100 caracteres.");
        }
        $guardar = $conexion->prepare("UPDATE pedidos SET transportista = ?, guiaEnvio = ? WHERE idPedido = ?");
        $guardar->execute([$transportista, $guia, $id]);
        return "Seguimiento actualizado.";
    }

    throw new InvalidArgumentException("El estado actual no permite esta acción. Revise el pedido.");
}

function textoSeguimiento(mixed $valor): string {
    $valor = is_string($valor) ? trim($valor) : "";
    return mb_check_encoding($valor, "UTF-8") && mb_strlen($valor) <= 100 ? $valor : "";
}
