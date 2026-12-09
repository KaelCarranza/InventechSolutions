// Página de productos:
//  - el orden y "Solo disponibles" envían el formulario al cambiar
//  - "Agregar al carrito" funciona sin recargar (si falla JS, el formulario normal sigue sirviendo)
(() => {
    document.querySelectorAll("[data-autoenviar]").forEach((campo) => {
        campo.addEventListener("change", () => campo.form.submit());
    });

    const zonaAlerta = document.getElementById("catalogo-alerta");
    let temporizador = null;

    function mostrarAlerta(tipo, mensaje) {
        if (!zonaAlerta) return;
        clearTimeout(temporizador);
        const aviso = document.createElement("div");
        aviso.className = "alert alert-" + tipo + " alerta-tienda";
        aviso.setAttribute("role", "alert");
        aviso.textContent = mensaje;
        zonaAlerta.replaceChildren(aviso);
        if (tipo === "success") {
            temporizador = setTimeout(() => aviso.remove(), 3500);
        }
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

    document.addEventListener("submit", async (evento) => {
        const formulario = evento.target.closest("form[data-agregar]");
        if (!formulario) return;
        evento.preventDefault();

        const boton = formulario.querySelector("button[type=submit]");
        boton.disabled = true;

        try {
            const respuesta = await fetch(formulario.action, {
                method: "POST",
                body: new FormData(formulario),
                headers: { "X-Requested-With": "fetch" }
            });
            const json = await respuesta.json();
            if (typeof json.unidades === "number") actualizarContadorHeader(json.unidades);
            mostrarAlerta(json.tipo || "danger", json.mensaje || "No se pudo agregar el producto.");
        } catch (error) {
            mostrarAlerta("danger", "No se pudo conectar con el servidor. Inténtalo de nuevo.");
        } finally {
            boton.disabled = false;
        }
    });
})();
