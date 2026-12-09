<section class="crud-card mt-3" id="editar-producto" aria-labelledby="tituloEditarProducto">
    <h2 class="h5" id="tituloEditarProducto">Editar producto</h2>
    <form method="POST" enctype="multipart/form-data" class="row g-3">
        <input type="hidden" name="csrf_admin" value="<?= $tokenCsrfAdmin ?>">
        <input type="hidden" name="idProducto" value="<?= $idProducto ?>">
        <label class="col-sm-6">SKU
            <input name="sku" class="form-control" maxlength="50" value="<?= $valorAlta("sku", $detalleProducto->SKU ?? "") ?>" required>
        </label>
        <label class="col-sm-6">Nombre
            <input name="producto" class="form-control" maxlength="150" value="<?= $valorAlta("producto", $detalleProducto->Producto) ?>" required>
        </label>
        <label class="col-sm-6">Precio
            <input name="precio" class="form-control" type="number" min="0" step="0.01" value="<?= $valorAlta("precio", (string) $detalleProducto->Precio) ?>" required>
        </label>
        <label class="col-sm-6">Categoría
            <select name="idCategoria" class="form-select" required>
                <option value="">Seleccione</option>
                <?php foreach ($categoriasEditar as $categoria): ?>
                    <option value="<?= (int) $categoria->idCategoria ?>" <?= (int) ($borrador["idCategoria"] ?? $detalleProducto->idCategoria) === (int) $categoria->idCategoria ? "selected" : "" ?>>
                        <?= htmlspecialchars($categoria->Nombre) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="col-12">Descripción
            <textarea name="descripcion" class="form-control" rows="5" required><?= $valorAlta("descripcion", $detalleProducto->Descripcion ?? "") ?></textarea>
        </label>
        <div class="col-12 col-sm-4">
            <div class="imagen-editar-contenedor">
                <?php $tieneImagen = $imagen && is_file(BASE_PATH . "/assets/img/productos/" . $imagen); ?>
                <img id="preview<?= $idProducto ?>" class="imagen-editar <?= $tieneImagen ? "" : "d-none" ?>" alt="Vista previa del producto"
                     <?= $tieneImagen ? 'src="../assets/img/productos/' . rawurlencode($imagen) . '"' : "" ?>>
                <?php if (!$tieneImagen): ?><span class="text-muted" data-sin-imagen>Sin imagen</span><?php endif; ?>
            </div>
        </div>
        <label class="col-sm-8">Nueva imagen
            <input name="imagen" type="file" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previsualizarImagen(this, <?= $idProducto ?>)">
            <span class="form-text">JPG, PNG o WEBP, hasta 2 MB. Deje este campo vacío para conservar la imagen.</span>
        </label>
        <div class="col-12 d-flex flex-wrap gap-2">
            <button class="btn btn-registrar" type="submit" name="btnModificar" value="1">Guardar cambios</button>
            <a class="btn btn-outline-secondary" href="<?= htmlspecialchars("productos.php?" . http_build_query([...$filtros, "detalle" => $idProducto])) ?>">Cancelar edición</a>
        </div>
    </form>
</section>
