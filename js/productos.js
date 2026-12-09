(() => {
    const catalogo = document.querySelector("[data-catalogo]");
    if (!catalogo) return;

    const formulario = catalogo.querySelector(".catalogo-filtros");
    const encabezado = catalogo.querySelector(".catalogo-encabezado");
    const categorias = catalogo.querySelector(".catalogo-menu nav");
    const resultados = catalogo.querySelector(".catalogo-resultados");
    const estado = catalogo.querySelector("[data-catalogo-estado]");
    let solicitud;

    async function cargar(url, { historial = true, origen = null } = {}) {
        solicitud?.abort();
        const pendiente = new AbortController();
        solicitud = pendiente;
        const busquedaAlSolicitar = formulario.elements.buscar.value;
        resultados.setAttribute("aria-busy", "true");
        estado.textContent = "Actualizando productos…";
        estado.classList.remove("catalogo-estado-error");

        try {
            const respuesta = await fetch(url, { signal: pendiente.signal });
            if (!respuesta.ok) throw new Error("No se pudo abrir el catálogo.");
            const pagina = new DOMParser().parseFromString(await respuesta.text(), "text/html");
            if (pendiente.signal.aborted) return;

            const nuevosResultados = pagina.querySelector(".catalogo-resultados");
            const nuevoEncabezado = pagina.querySelector(".catalogo-encabezado");
            const nuevasCategorias = pagina.querySelector(".catalogo-menu nav");
            const nuevosFiltros = pagina.querySelector(".catalogo-filtros");
            if (!nuevosResultados || !nuevoEncabezado || !nuevasCategorias || !nuevosFiltros) {
                throw new Error("La respuesta no contiene el catálogo.");
            }

            const enfoque = document.activeElement;
            const enfocarCategoria = categorias.contains(enfoque);
            const enfocarResultados = resultados.contains(enfoque);
            const enfocarFiltros = encabezado.contains(enfoque);

            const campos = formulario.elements;
            const nuevosCampos = nuevosFiltros.elements;
            campos.categoria.value = nuevosCampos.categoria.value;
            campos.categoria.disabled = nuevosCampos.categoria.disabled;
            // Conservar lo que el usuario haya escrito mientras llegaba la respuesta.
            if (campos.buscar.value === busquedaAlSolicitar || !historial) {
                campos.buscar.value = nuevosCampos.buscar.value;
            }
            campos.orden.value = nuevosCampos.orden.value;
            campos.disponibles.checked = nuevosCampos.disponibles.checked;

            encabezado.replaceChildren(...nuevoEncabezado.childNodes);
            categorias.replaceChildren(...nuevasCategorias.childNodes);
            resultados.replaceChildren(...nuevosResultados.childNodes);
            if (historial && url.href !== window.location.href) {
                history.pushState(null, "", url);
            }
            estado.textContent = encabezado.querySelector("p").firstChild.textContent.trim();

            if (enfocarCategoria) {
                categorias.querySelector(".activa")?.focus({ preventScroll: true });
            } else if (enfocarFiltros) {
                formulario.elements.buscar.focus({ preventScroll: true });
            } else if (origen === "paginacion") {
                resultados.focus({ preventScroll: true });
                resultados.scrollIntoView({ block: "start", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "instant" : "smooth" });
            } else if (enfocarResultados) {
                resultados.focus({ preventScroll: true });
            }
        } catch (error) {
            if (pendiente.signal.aborted) return;
            if (!historial) {
                location.reload();
                return;
            }
            estado.classList.add("catalogo-estado-error");
            estado.textContent = "No se pudieron aplicar los filtros. Los resultados anteriores siguen visibles. Vuelve a intentarlo.";
        } finally {
            if (solicitud === pendiente) resultados.removeAttribute("aria-busy");
        }
    }

    formulario.addEventListener("submit", (evento) => {
        evento.preventDefault();
        const url = new URL(formulario.action);
        const datos = new FormData(formulario);
        const busqueda = datos.get("buscar").trim();
        if (busqueda) datos.set("buscar", busqueda);
        else datos.delete("buscar");
        if (datos.get("orden") === formulario.elements.orden.options[0].value) datos.delete("orden");
        url.search = new URLSearchParams(datos).toString();
        cargar(url, { origen: "filtros" });
    });

    formulario.addEventListener("change", (evento) => {
        if (evento.target.matches("[data-autoenviar]")) formulario.requestSubmit();
    });

    catalogo.addEventListener("click", (evento) => {
        const enlace = evento.target.closest(".catalogo-categoria, .catalogo-encabezado a, .catalogo-paginacion a");
        if (!enlace || evento.defaultPrevented || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        evento.preventDefault();
        cargar(new URL(enlace.href), { origen: enlace.closest(".catalogo-paginacion") ? "paginacion" : "enlace" });
    });

    window.addEventListener("popstate", () => cargar(new URL(location.href), { historial: false }));
})();
