// Carrito sin recargar: envía las acciones con fetch y actualiza cantidades,
// subtotales, total, contador del header y estado del botón de confirmar.
(() => {
    const raiz = document.querySelector("[data-carrito]");
    if (!raiz) return;

    document.body.classList.add("con-js");

    const zonaAlerta = document.getElementById("carrito-alerta");
    const contenido = document.querySelector("[data-carrito-contenido]");
    const vacio = document.querySelector("[data-carrito-vacio]");
    const botonConfirmar = document.getElementById("btn-confirmar");
    const notaCheckout = document.getElementById("carrito-nota-checkout");
    const totalEsperado = raiz.querySelector('[name="totalEsperado"]');
    const entrega = raiz.querySelector("#tipoEntrega");
    const direccion = raiz.querySelector("#direccionEntrega");

    if (entrega && direccion) {
        const mostrarDireccion = () => {
            const envio = entrega.value === "Envio";
            direccion.closest("[data-direccion-entrega]").hidden = !envio;
            direccion.required = envio;
            direccion.disabled = !envio;
        };
        entrega.addEventListener("change", mostrarDireccion);
        mostrarDireccion();
    }

    let contadorEnvios = 0;     // número de la última petición enviada
    let ultimoAplicado = 0;     // número de la última respuesta ya mostrada
    let temporizadorAlerta = null;
    const debounce = new Map();
    let peticionesPendientes = 0;

    function mostrarAlerta(tipo, mensaje) {
        if (!zonaAlerta) return;
        clearTimeout(temporizadorAlerta);
        const aviso = document.createElement("div");
        aviso.className = "alert alert-" + tipo + " alerta-tienda";
        aviso.setAttribute("role", "alert");
        aviso.textContent = mensaje;
        zonaAlerta.replaceChildren(aviso);
        if (tipo === "success") {
            temporizadorAlerta = setTimeout(() => aviso.remove(), 3500);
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

    function actualizarLinea(elemento, linea, cantidadEnviada) {
        const entrada = elemento.querySelector('input[name="cantidad"]');
        entrada.max = linea.max;

        // No pisar lo que el usuario está escribiendo si ya cambió el valor
        if (document.activeElement !== entrada || entrada.value === cantidadEnviada) {
            entrada.value = linea.cantidad;
        }

        elemento.querySelector(".js-subtotal").textContent = linea.subtotal;
        elemento.classList.toggle("carrito-linea-alerta", linea.excede);

        let aviso = elemento.querySelector(".carrito-aviso");
        if (linea.excede) {
            if (!aviso) {
                aviso = document.createElement("span");
                aviso.className = "carrito-aviso";
                elemento.querySelector(".carrito-linea-info").appendChild(aviso);
            }
            aviso.textContent = linea.stock < 1
                ? "Agotado: quítalo para continuar."
                : "Solo hay " + linea.stock + " unidades disponibles.";
        } else if (aviso) {
            aviso.remove();
        }
    }

    function aplicar(datos, cantidadEnviada, idEnviado) {
        if (!Array.isArray(datos.lineas)) return;

        const ids = new Set(datos.lineas.map((l) => String(l.id)));
        raiz.querySelectorAll("[data-linea]").forEach((el) => {
            if (!ids.has(el.dataset.linea)) el.remove();
        });

        datos.lineas.forEach((linea) => {
            const el = raiz.querySelector('[data-linea="' + linea.id + '"]');
            if (el) actualizarLinea(el, linea, String(linea.id) === idEnviado ? cantidadEnviada : null);
        });

        raiz.querySelectorAll(".js-total").forEach((el) => (el.textContent = datos.total));
        if (totalEsperado) totalEsperado.value = datos.totalCentavos;
        raiz.querySelectorAll(".js-unidades").forEach((el) => (el.textContent = datos.unidades));
        actualizarContadorHeader(datos.unidades);

        const hayLineas = datos.lineas.length > 0;
        if (contenido) contenido.hidden = !hayLineas;
        if (vacio) vacio.hidden = hayLineas;

        if (botonConfirmar) botonConfirmar.disabled = datos.problemas;
        if (notaCheckout) {
            notaCheckout.textContent = datos.problemas
                ? "Ajusta las cantidades marcadas para poder continuar."
                : "";
        }
    }

    async function enviar(formulario) {
        clearTimeout(debounce.get(formulario));
        debounce.delete(formulario);
        peticionesPendientes++;
        const datos = new FormData(formulario);
        const idEnviado = datos.get("idProducto");
        const cantidadEnviada = datos.get("cantidad");
        const numero = ++contadorEnvios;
        const linea = formulario.closest("[data-linea]");
        if (linea) linea.classList.add("carrito-cargando");

        try {
            const respuesta = await fetch(formulario.action, {
                method: "POST",
                body: datos,
                headers: { "X-Requested-With": "fetch" }
            });
            const json = await respuesta.json();

            // Ignorar respuestas más viejas que otra ya mostrada
            if (numero > ultimoAplicado) {
                ultimoAplicado = numero;
                aplicar(json, cantidadEnviada, idEnviado);
            }
            mostrarAlerta(json.tipo || "danger", json.mensaje || "No se pudo actualizar el carrito.");
        } catch (error) {
            mostrarAlerta("danger", "No se pudo conectar con el servidor. Inténtalo de nuevo.");
        } finally {
            peticionesPendientes--;
            if (linea) linea.classList.remove("carrito-cargando");
        }
    }

    // Quitar, vaciar y actualizar (Enter) sin recargar
    raiz.addEventListener("submit", (evento) => {
        if (evento.target.matches(".carrito-checkout")) {
            const cantidadInvalida = raiz.querySelector('.carrito-cantidad input[name="cantidad"]:invalid');
            if (cantidadInvalida || debounce.size || peticionesPendientes) {
                evento.preventDefault();
                if (cantidadInvalida) {
                    cantidadInvalida.reportValidity();
                } else {
                    mostrarAlerta("warning", "Espera a que se actualicen las cantidades antes de enviar el pedido.");
                }
                return;
            }
        }
        const formulario = evento.target.closest("form[data-carrito-form]");
        if (!formulario) return;
        evento.preventDefault();
        enviar(formulario);
    });

    // Cantidad: se envía sola poco después de dejar de escribir
    function programarEnvio(formulario) {
        clearTimeout(debounce.get(formulario));
        debounce.set(formulario, setTimeout(() => {
            debounce.delete(formulario);
            const entrada = formulario.querySelector('input[name="cantidad"]');
            // El máximo real lo decide el servidor (stock); aquí solo se descartan valores no numéricos
            if (/^\d{1,2}$/.test(entrada.value)) {
                enviar(formulario);
            } else {
                mostrarAlerta("warning", "Escribe una cantidad entera entre 0 y 99. Usa 0 para quitar el producto.");
                entrada.reportValidity();
            }
        }, 450));
    }

    raiz.addEventListener("input", (evento) => {
        const entrada = evento.target;
        if (entrada.matches('form[data-carrito-form] input[name="cantidad"]')) {
            programarEnvio(entrada.form);
        }
    });

    // Botones − y +
    raiz.addEventListener("click", (evento) => {
        const boton = evento.target.closest("[data-paso]");
        if (!boton) return;
        const formulario = boton.closest("form");
        const entrada = formulario.querySelector('input[name="cantidad"]');
        const actual = parseInt(entrada.value, 10) || 0;
        const nuevo = actual + parseInt(boton.dataset.paso, 10);
        const maximo = parseInt(entrada.max, 10) || 99;
        entrada.value = Math.min(Math.max(nuevo, 0), maximo);
        programarEnvio(formulario);
    });
})();
