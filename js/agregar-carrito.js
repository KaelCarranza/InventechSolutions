(() => {
    const aviso = document.querySelector("[data-aviso-carrito]");
    let temporizador;
    let envios = Promise.resolve();
    const restaurarBoton = new WeakMap();

    function mostrarAviso(tipo, mensaje) {
        clearTimeout(temporizador);
        aviso.dataset.tipo = tipo;
        aviso.textContent = mensaje;
        aviso.classList.add("aviso-carrito-visible");
        temporizador = setTimeout(() => aviso.classList.remove("aviso-carrito-visible"), 4500);
    }

    function actualizarContadorHeader(unidades) {
        const icono = document.querySelector(".header .carrito-icono");
        if (!icono) return;
        let contador = icono.querySelector(".carrito-contador");
        if (unidades > 0) {
            if (!contador) {
                contador = document.createElement("span");
                contador.className = "carrito-contador";
                icono.appendChild(contador);
            }
            contador.textContent = unidades;
        } else if (contador) {
            contador.remove();
        }
        icono.setAttribute("aria-label", "Carrito de compras (" + unidades + ")");
    }
    document.addEventListener("submit", (evento) => {
        const formulario = evento.target.closest("form[data-agregar]");
        if (!formulario || evento.defaultPrevented) return;
        evento.preventDefault();

        const boton = formulario.querySelector('button[type="submit"]');
        if (boton.disabled) return;

        const datos = new FormData(formulario);
        const etiqueta = boton.querySelector("[data-etiqueta-agregar]");
        const textoOriginal = etiqueta.dataset.textoOriginal ?? etiqueta.textContent;
        etiqueta.dataset.textoOriginal = textoOriginal;
        clearTimeout(restaurarBoton.get(boton));
        boton.classList.remove("carrito-agregado");
        etiqueta.textContent = "Agregando…";
        boton.disabled = true;
        boton.setAttribute("aria-busy", "true");

        envios = envios.then(async () => {
            let agregado = false;
            try {
                const respuesta = await fetch(formulario.action, {
                    method: "POST",
                    body: datos,
                    headers: { "X-Requested-With": "fetch" }
                });
                const resultado = await respuesta.json();

                if (typeof resultado.unidades === "number") {
                    actualizarContadorHeader(resultado.unidades);
                }
                agregado = resultado.tipo === "success";
                mostrarAviso(resultado.tipo || "danger", resultado.mensaje || "No se pudo agregar el producto.");
            } catch {
                mostrarAviso("danger", "No se pudo confirmar el cambio. Revisa tu carrito antes de volver a intentarlo.");
            } finally {
                boton.disabled = false;
                boton.removeAttribute("aria-busy");
                etiqueta.textContent = agregado ? "✓ Agregado" : textoOriginal;
                if (agregado) {
                    boton.classList.add("carrito-agregado");
                    restaurarBoton.set(boton, setTimeout(() => {
                        boton.classList.remove("carrito-agregado");
                        etiqueta.textContent = textoOriginal;
                    }, 1600));
                }
            }
        });
    });
})();
