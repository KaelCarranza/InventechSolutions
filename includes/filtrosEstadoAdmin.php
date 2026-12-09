<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Filtrar por estado">
    <?php foreach (["" => array_sum($estadosFiltro), ...$estadosFiltro] as $valor => $total): ?>
        <a class="btn btn-sm <?= $estado === $valor ? "btn-dark" : "btn-outline-dark" ?>"
           <?= $estado === $valor ? 'aria-current="page"' : "" ?>
           href="<?= htmlspecialchars($rutaFiltro . "?" . http_build_query([...$filtros, "estado" => $valor])) ?>">
            <?= htmlspecialchars($valor ?: "Todos") ?> (<?= $total ?>)
        </a>
    <?php endforeach; ?>
</nav>
