<?php
$idProducto = (int) $detalleProducto->idProducto;
$esActivo = (int) $detalleProducto->Activo === 1;
$imagen = basename($detalleProducto->Imagen ?? "");
?>
<section class="crud-card" aria-labelledby="tituloProductoAdmin">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h4 text-break mb-1" id="tituloProductoAdmin"><?= htmlspecialchars($detalleProducto->Producto) ?></h2>
            <p class="mb-0 text-muted">#<?= $idProducto ?> · <?= htmlspecialchars($detalleProducto->SKU ?? "Sin SKU") ?></p>
        </div>
        <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($enlaceListado) ?>">← Volver a productos</a>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-registrar btn-sm" href="<?= htmlspecialchars("productos.php?" . http_build_query([...$filtros, "detalle" => $idProducto, "editar" => 1]) . "#editar-producto") ?>">Editar producto</a>
        <a class="btn btn-outline-dark btn-sm" href="inventario.php?producto=<?= $idProducto ?>">Gestionar existencias</a>
        <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars("productos.php?" . http_build_query([...$filtros, "copiar" => $idProducto]) . "#registrar-producto") ?>">Usar como base</a>
        <?php if ($esActivo): ?>
            <a class="btn btn-outline-dark btn-sm" href="../pages/producto.php?id=<?= $idProducto ?>">Ver en la tienda</a>
        <?php endif; ?>
    </div>
    <div class="row g-3">
        <?php if ($imagen && is_file(BASE_PATH . "/assets/img/productos/" . $imagen)): ?>
            <div class="col-12 col-sm-4">
                <div class="imagen-editar-contenedor">
                    <img class="imagen-editar" src="../assets/img/productos/<?= rawurlencode($imagen) ?>" alt="<?= htmlspecialchars($detalleProducto->Producto) ?>">
                </div>
            </div>
        <?php endif; ?>
        <dl class="col mb-0">
            <dt>Visibilidad</dt><dd><?= $esActivo ? "Publicado en la tienda" : "Oculto en la tienda" ?></dd>
            <dt>Precio</dt><dd>₡<?= number_format((float) $detalleProducto->Precio, 2, ",", ".") ?></dd>
            <dt>Unidades disponibles</dt><dd><?= (int) $detalleProducto->Cantidad ?></dd>
            <dt>Categoría</dt><dd><?= htmlspecialchars($detalleProducto->NombreCategoria ?? "Sin categoría") ?></dd>
        </dl>
    </div>
    <h3 class="h6 mt-3">Descripción</h3>
    <p class="text-break"><?= nl2br(htmlspecialchars($detalleProducto->Descripcion ?? "Sin descripción")) ?></p>
    <div class="border-top pt-3 d-flex flex-wrap gap-2" id="acciones-producto">
        <form method="POST" onsubmit="return confirm('¿Desea cambiar la visibilidad de este producto?');">
            <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
            <input type="hidden" name="idProducto" value="<?= $idProducto ?>">
            <input type="hidden" name="estadoDeseado" value="<?= $esActivo ? "0" : "1" ?>">
            <button class="btn btn-outline-dark btn-sm" type="submit" name="btnCambiarEstado" value="1"><?= $esActivo ? "Desactivar en la tienda" : "Publicar en la tienda" ?></button>
        </form>
        <details <?= ($_GET["eliminar"] ?? null) === "1" ? "open" : "" ?>>
            <summary class="btn btn-outline-danger btn-sm">Eliminar producto</summary>
            <p class="small mt-2 mb-1">Para retirar el producto y conservar su ficha, use la opción para ocultarlo.</p>
            <form method="POST" onsubmit="return confirm('¿Eliminar definitivamente este producto?');">
                <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
                <input type="hidden" name="idProducto" value="<?= $idProducto ?>">
                <button class="btn btn-outline-danger btn-sm" type="submit" name="btnEliminar" value="1">Confirmar eliminación</button>
            </form>
        </details>
    </div>
</section>
