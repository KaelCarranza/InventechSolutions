<?php
$opcionesEstado = siguientesEstadosPedido($transiciones, $detalle["Estado"], $detalle["tipoEntrega"]);
$etiquetasEstado = [
    "Pagado" => "Confirmar pago",
    "Enviado" => "Registrar envío",
    "Entregado" => "Marcar como entregado",
    "Cancelado" => "Cancelar pedido"
];
?>
<section class="border rounded bg-light p-3 mb-4" id="gestion-pedido" aria-labelledby="tituloGestionPedido">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 id="tituloGestionPedido" class="h6 mb-0">Cambiar estado</h3>
        <span class="badge rounded-pill text-bg-secondary"><?= htmlspecialchars($detalle["Estado"]) ?></span>
    </div>
    <?php if (!$opcionesEstado): ?>
        <p class="admin-description small mb-0">El pedido está cerrado. Puede consultar su historial y sus datos.</p>
    <?php endif; ?>
    <?php foreach ($opcionesEstado as $opcion): ?>
        <?php $requiereDatos = in_array($opcion, ["Enviado", "Cancelado"], true); ?>
        <?php if ($requiereDatos): ?>
            <details class="mt-3" <?= ($_GET["accionEstado"] ?? null) === $opcion ? "open" : "" ?>>
                <summary class="fw-semibold <?= $opcion === "Cancelado" ? "text-danger" : "" ?>"><?= $etiquetasEstado[$opcion] ?></summary>
        <?php endif; ?>
        <form method="POST" class="mt-2">
            <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
            <input type="hidden" name="accion" value="estado">
            <input type="hidden" name="idPedido" value="<?= (int) $detalle["idPedido"] ?>">
            <input type="hidden" name="estado" value="<?= $opcion ?>">
            <?php if ($opcion === "Enviado"): ?>
                <div class="row g-2 mb-2">
                    <label class="col-md-6">Transportista
                        <input class="form-control" name="transportista" maxlength="100" required>
                    </label>
                    <label class="col-md-6">Guía o referencia de envío
                        <input class="form-control" name="guiaEnvio" maxlength="100" required>
                    </label>
                </div>
            <?php elseif ($opcion === "Cancelado"): ?>
                <p class="small mb-2">Al cancelar, las unidades reservadas vuelven al inventario.</p>
                <?php if ($detalle["Estado"] === "Pagado"): ?>
                    <label class="d-block mb-2">Referencia del reembolso realizado
                        <input class="form-control" name="referenciaReembolso" maxlength="150" required>
                    </label>
                <?php endif; ?>
            <?php elseif ($opcion === "Pagado"): ?>
                <p class="small mb-2">Confirme el pago cuando la tienda lo haya recibido.</p>
            <?php endif; ?>
            <button class="btn btn-sm <?= $opcion === "Cancelado" ? "btn-outline-danger" : "btn-registrar" ?>" type="submit">
                <?= $opcion === "Cancelado" ? "Confirmar cancelación" : $etiquetasEstado[$opcion] ?>
            </button>
        </form>
        <?php if ($requiereDatos): ?></details><?php endif; ?>
    <?php endforeach; ?>
</section>
