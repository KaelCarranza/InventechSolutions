(() => {
    const cantidad = document.getElementById('pd-cantidad');
    if (!cantidad || cantidad.disabled) return;
    document.querySelectorAll('[data-pd-paso]').forEach(boton => {
        boton.addEventListener('click', () => {
            const actual = Number.isFinite(cantidad.valueAsNumber) ? cantidad.valueAsNumber : 1;
            cantidad.value = Math.max(1, Math.min(Number(cantidad.max), actual + Number(boton.dataset.pdPaso)));
        });
    });
})();
