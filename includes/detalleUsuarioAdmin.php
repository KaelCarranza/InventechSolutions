<?php
$cuentaPropia = $idDetalle === (int) $_SESSION["userId"];
$habilitado = $detalleUsuario->loginStatus === "Habilitado";
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h2 class="h4 text-break mb-1"><?= htmlspecialchars($detalleUsuario->email) ?></h2>
        <span class="text-muted">Usuario #<?= $idDetalle ?> · <?= htmlspecialchars($detalleUsuario->role) ?></span>
    </div>
    <a href="<?= htmlspecialchars($enlaceListado) ?>" class="btn btn-outline-dark btn-sm">← Volver a usuarios</a>
</div>

<section class="card border-0 shadow-sm mb-3" aria-labelledby="accesoUsuario">
    <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-2">
            <h3 id="accesoUsuario" class="h5 mb-0">Acceso a la cuenta</h3>
            <span class="badge rounded-pill <?= $habilitado ? "text-bg-success" : "text-bg-secondary" ?>"><?= htmlspecialchars($detalleUsuario->loginStatus) ?></span>
        </div>
        <p class="text-muted small">Registrado el <?= htmlspecialchars($detalleUsuario->registerDate) ?></p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#modalEditar<?= $idDetalle ?>">
                Editar cuenta o cambiar contraseña
            </button>
            <?php if (!$cuentaPropia): ?>
                <form method="POST" onsubmit="return confirm('¿Desea cambiar el acceso de esta cuenta?');">
                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                    <input type="hidden" name="idUsuario" value="<?= $idDetalle ?>">
                    <input type="hidden" name="estadoDeseado" value="<?= $habilitado ? "Deshabilitado" : "Habilitado" ?>">
                    <button class="btn btn-sm <?= $habilitado ? "btn-outline-dark" : "btn-outline-success" ?>" name="btnCambiarEstado" value="1" type="submit">
                        <?= $habilitado ? "Deshabilitar cuenta" : "Habilitar cuenta" ?>
                    </button>
                </form>
                <?php if ($habilitado): ?>
                    <form method="POST" onsubmit="return confirm('¿Cerrar todas las sesiones de este usuario? Podrá volver a iniciar sesión.');">
                        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                        <input type="hidden" name="idUsuario" value="<?= $idDetalle ?>">
                        <button class="btn btn-sm btn-outline-dark" name="btnCerrarSesiones" value="1" type="submit">Cerrar sesiones</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if (!$cuentaPropia): ?>
            <details class="border-top mt-3 pt-2">
                <summary class="text-danger">Eliminar cuenta</summary>
                <p class="small mt-2">Para retirar el acceso y conservar el historial comercial, deshabilite la cuenta.</p>
                <form method="POST" onsubmit="return confirm('¿Eliminar definitivamente esta cuenta?');">
                    <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                    <input type="hidden" name="idUsuario" value="<?= $idDetalle ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit" name="btnEliminar" value="1">Eliminar definitivamente</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
</section>

<div class="row g-3 mb-3">
    <section class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="h5 mb-0">Pedidos recientes</h3>
                    <?php if ($pedidosUsuario): ?><a href="pedidos.php?cliente=<?= $idDetalle ?>">Ver todos</a><?php endif; ?>
                </div>
                <?php if ($pedidosUsuario): ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($pedidosUsuario as $pedido): ?>
                            <li class="list-group-item px-0 d-flex flex-wrap justify-content-between gap-2">
                                <a href="pedidos.php?cliente=<?= $idDetalle ?>&amp;detalle=<?= (int) $pedido["idPedido"] ?>">Pedido #<?= (int) $pedido["idPedido"] ?></a>
                                <span><?= htmlspecialchars($pedido["Estado"]) ?> · ₡<?= number_format((float) $pedido["Total"], 2, ",", ".") ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="mb-0 text-muted">Esta cuenta no tiene pedidos.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <section class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="h5 mb-0">Proformas recientes</h3>
                    <?php if ($proformasUsuario): ?><a href="proformas.php?cliente=<?= $idDetalle ?>">Ver todas</a><?php endif; ?>
                </div>
                <?php if ($proformasUsuario): ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($proformasUsuario as $proforma): ?>
                            <li class="list-group-item px-0 d-flex flex-wrap justify-content-between gap-2">
                                <a href="proformas.php?cliente=<?= $idDetalle ?>&amp;detalle=<?= (int) $proforma["idProforma"] ?>">Proforma #<?= (int) $proforma["idProforma"] ?></a>
                                <span><?= htmlspecialchars($proforma["estadoActual"]) ?> · ₡<?= number_format((float) $proforma["Total"], 2, ",", ".") ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="mb-0 text-muted">Esta cuenta no tiene proformas asociadas.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<section class="card border-0 shadow-sm" aria-labelledby="actividadUsuario">
    <div class="card-body">
        <h3 id="actividadUsuario" class="h5">Actividad administrativa reciente</h3>
        <?php if ($actividadUsuario): ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($actividadUsuario as $evento): ?>
                    <li class="list-group-item px-0">
                        <strong><?= htmlspecialchars($evento["Accion"]) ?></strong>
                        <small class="text-muted"><?= htmlspecialchars($evento["fechaRegistro"]) ?></small>
                        <p class="mb-0"><?= htmlspecialchars($evento["Descripcion"]) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="mb-0 text-muted">Todavía no hay cambios administrativos registrados.</p>
        <?php endif; ?>
    </div>
</section>
