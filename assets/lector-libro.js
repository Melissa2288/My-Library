// Lector en pantalla completa con animación de libro 3D abriéndose
(function () {
  let overlay = null;
  let libroActualId = null;
  let listaIds = [];
  let indiceActual = -1;
  let paginaMovil = "info";

  function estrellasTexto(n) {
    const num = Math.max(0, Math.min(5, Math.round(Number(n) || 0)));
    return "★".repeat(num) + "☆".repeat(5 - num);
  }

  function formatearFecha(f) {
    if (!f) return "";
    const d = new Date(String(f).replace(" ", "T"));
    if (isNaN(d.getTime())) return String(f);
    return d.toLocaleDateString("es-ES", { year: "numeric", month: "short", day: "numeric" });
  }

  function etiquetaTipo(tipo) {
    const mapa = { principal: "Reseña de la dueña", relectura: "Relectura", miembro: "Familia" };
    return mapa[tipo] || tipo;
  }

  function construirPaginaIzq(data) {
    const l = data.libro;
    const p = data.prestamo_activo;
    const portada = l.portada
      ? `<img src="${window.BL.esc(l.portada)}" alt="Portada de ${window.BL.esc(l.titulo)}" data-titulo="${window.BL.esc(l.titulo)}">`
      : `<span class="sin">${window.BL.esc(l.titulo)}</span>`;

    return `
      <div class="pagina-contenido">
        <div class="libro-cabecera-info">
          <div class="portada-marco">
            ${portada}
          </div>
          <div class="libro-metadatos">
            <h2>${window.BL.esc(l.titulo)}</h2>
            <p class="libro-autor">${window.BL.esc(l.autor || "Autor sin especificar")}</p>
            <div class="libro-chips">
              ${l.genero ? `<span class="chip">${window.BL.esc(l.genero)}</span>` : ""}
              ${l.anio ? `<span class="chip">${window.BL.esc(l.anio)}</span>` : ""}
              <span class="chip chip-duena">${window.BL.esc(l.duena)}</span>
            </div>
            ${l.promedio !== null ? `
              <p class="libro-promedio" aria-label="Calificación promedio ${l.promedio} de 5">
                <span class="estrellas">${estrellasTexto(l.promedio)}</span>
                <strong>${l.promedio}</strong> <small>(${l.total_calificaciones} ${l.total_calificaciones === 1 ? "calificación" : "calificaciones"})</small>
              </p>` : `<p class="texto-suave">Aún sin calificaciones</p>`}
            <p class="libro-detalle"><strong>Ubicación:</strong> ${window.BL.esc(l.ubicacion || "Sin especificar")}</p>
            ${l.isbn_fmt ? `<p class="libro-detalle"><strong>ISBN:</strong> <code>${window.BL.esc(l.isbn_fmt)}</code></p>` : ""}
            ${p ? `
              <div class="estado-prestamo prestado">
                Prestado a <strong>${window.BL.esc(p.prestado_a)}</strong>${p.es_externo ? " (externo)" : ""} desde ${window.BL.esc(formatearFecha(p.fecha_prestamo))}
              </div>
            ` : `<div class="estado-prestamo disponible">Disponible en casa</div>`}
          </div>
        </div>

        <section class="libro-sinopsis">
          <h3>Información y sinopsis</h3>
          ${l.informacion
            ? `<p>${window.BL.esc(l.informacion).replace(/\n/g, "<br>")}</p>`
            : `<p class="texto-suave">Este libro aún no tiene sinopsis registrada. Puedes añadirla al editarlo.</p>`}
        </section>

        <div class="libro-acciones-pie">
          <a class="boton" href="prestamos.php?id=${l.id}">Préstamos</a>
          <a class="boton boton-secundario" href="editar.php?id=${l.id}">Editar</a>
          <a class="boton boton-secundario" href="libro.php?id=${l.id}">Vista completa</a>
        </div>
      </div>
      <div class="pagina-numero" aria-hidden="true">I · Información</div>
    `;
  }

  function construirPaginaDer(data) {
    const l = data.libro;
    const estado = data.estado_actual || "pendiente";
    const lectoresHtml = data.lectores.length
      ? `<div class="lectores-lista">${data.lectores.map((x) => `<span class="chip">${window.BL.esc(x.nombre)}: ${x.veces} ${x.veces == 1 ? "vez" : "veces"}</span>`).join("")}</div>`
      : `<p class="texto-suave">Todavía nadie lo ha marcado como leído.</p>`;

    const resenasHtml = data.resenas.map((r) => `
      <article class="resena-entrada">
        <div class="resena-cabecera">
          <strong>${window.BL.esc(r.nombre)}</strong>
          <span class="chip chip-suave">${window.BL.esc(etiquetaTipo(r.tipo))}</span>
          <span class="estrellas" aria-label="${r.calificacion} de 5 estrellas">${estrellasTexto(r.calificacion)}</span>
        </div>
        ${r.texto ? `<p>${window.BL.esc(r.texto).replace(/\n/g, "<br>")}</p>` : ""}
        <small class="texto-suave">${window.BL.esc(formatearFecha(r.fecha))}</small>
      </article>
    `).join("");

    const externasHtml = data.externas.map((x) => `
      <article class="resena-entrada resena-externa">
        <div class="resena-cabecera">
          <strong>${window.BL.esc(x.prestado_a)}</strong>
          <span class="chip chip-suave">Lector externo</span>
          <span class="estrellas" aria-label="${x.calificacion_externa} de 5 estrellas">${estrellasTexto(x.calificacion_externa)}</span>
        </div>
        ${x.fecha_devolucion ? `<small class="texto-suave">Devuelto el ${window.BL.esc(formatearFecha(x.fecha_devolucion))}</small>` : ""}
      </article>
    `).join("");

    return `
      <div class="pagina-contenido">
        <section class="libro-lecturas">
          <h3>Mi lectura</h3>
          <form class="form-estado-libro" data-form-estado data-no-lock>
            <input type="hidden" name="token" value="${window.BL.esc(data.token)}">
            <input type="hidden" name="id" value="${l.id}">
            <input type="hidden" name="accion" value="estado">
            <div class="estado-opciones" role="group" aria-label="Estado de lectura">
              ${[["pendiente", "Pendiente"], ["leyendo", "Leyendo"], ["leido", "Leído"]].map(([v, txt]) => `
                <button type="submit" name="estado" value="${v}" class="estado-pill ${estado === v ? "activo" : ""}">${txt}</button>
              `).join("")}
            </div>
          </form>
          <p class="libro-detalle"><strong>Lectores (${data.lectores.length}):</strong></p>
          ${lectoresHtml}
        </section>

        <section class="libro-resenas">
          <h3>Reseñas</h3>
          <div class="resenas-lista">
            ${resenasHtml || externasHtml ? resenasHtml + externasHtml : `<p class="texto-suave">Sé la primera persona en dejar una reseña de este libro.</p>`}
          </div>

          <form class="form-resena-libro" data-form-resena data-no-lock>
            <input type="hidden" name="token" value="${window.BL.esc(data.token)}">
            <input type="hidden" name="id" value="${l.id}">
            <input type="hidden" name="accion" value="resena">
            <h4>Escribir una reseña</h4>
            <div class="selector-estrellas" aria-label="Calificación de 1 a 5 estrellas">
              <input type="hidden" name="calificacion" value="">
              ${[1, 2, 3, 4, 5].map((i) => `<button type="button" class="estrella-btn" data-valor="${i}" aria-label="${i} estrellas">★</button>`).join("")}
              <span class="estrella-texto">Elige una calificación</span>
            </div>
            ${!l.compartido
              ? `<textarea name="texto" placeholder="¿Qué sentiste al leer este libro? ¿Qué frase recordarás?" rows="3" maxlength="4000"></textarea>`
              : `<p class="texto-suave">En libros compartidos se registra únicamente la calificación con estrellas.</p>`}
            <button type="submit">Publicar reseña</button>
          </form>
        </section>
      </div>
      <div class="pagina-numero" aria-hidden="true">II · Reseñas</div>
    `;
  }

  function enlazarFormularios(data) {
    if (!overlay) return;
    const pagIzq = overlay.querySelector(".pagina-izq");
    const pagDer = overlay.querySelector(".pagina-der");

    pagIzq.querySelectorAll("img").forEach((img) => {
      img.addEventListener("error", () => window.BL.aplicarFallbackPortada(img));
    });

    const est = pagDer.querySelector(".selector-estrellas");
    if (est) window.BL.iniciarEstrellas(est);

    // Guardar estado de lectura
    const formEstado = pagDer.querySelector("[data-form-estado]");
    if (formEstado) {
      formEstado.querySelectorAll('button[name="estado"]').forEach((btn) => {
        btn.addEventListener("click", async (ev) => {
          ev.preventDefault();
          const fd = new FormData(formEstado);
          fd.set("estado", btn.value);
          btn.disabled = true;
          try {
            const resp = await fetch("api/libro.php", { method: "POST", body: fd });
            const nuevo = await resp.json();
            if (!resp.ok || !nuevo.ok) {
              window.BL.aviso(nuevo.error || "No se pudo guardar el estado.", "error");
              return;
            }
            window.BL.aviso(nuevo.mensaje || "Estado actualizado.", "exito");
            actualizarContenido(nuevo);
          } catch (e) {
            window.BL.aviso("Error de conexión al guardar el estado.", "error");
          } finally {
            btn.disabled = false;
          }
        });
      });
    }

    // Guardar reseña
    const formResena = pagDer.querySelector("[data-form-resena]");
    if (formResena) {
      formResena.addEventListener("submit", async (ev) => {
        ev.preventDefault();
        const nota = Number(formResena.querySelector('input[name="calificacion"]').value || 0);
        if (nota < 1 || nota > 5) {
          window.BL.aviso("Elige cuántas estrellas (1 a 5) le das al libro.", "aviso");
          return;
        }
        const btn = formResena.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.textContent = "Publicando…";
        try {
          const resp = await fetch("api/libro.php", { method: "POST", body: new FormData(formResena) });
          const nuevo = await resp.json();
          if (!resp.ok || !nuevo.ok) {
            window.BL.aviso(nuevo.error || "No se pudo publicar la reseña.", "error");
            return;
          }
          window.BL.aviso(nuevo.mensaje || "¡Reseña publicada!", "exito");
          actualizarContenido(nuevo);
        } catch (e) {
          window.BL.aviso("Error de conexión al publicar la reseña.", "error");
        } finally {
          btn.disabled = false;
          btn.textContent = "Publicar reseña";
        }
      });
    }
  }

  function actualizarContenido(data) {
    if (!overlay) return;
    const pagIzq = overlay.querySelector(".pagina-izq");
    const pagDer = overlay.querySelector(".pagina-der");
    const portadaFrente = overlay.querySelector(".tapa-delantera-frente");
    const l = data.libro;

    portadaFrente.innerHTML = l.portada
      ? `<img src="${window.BL.esc(l.portada)}" alt="${window.BL.esc(l.titulo)}" data-titulo="${window.BL.esc(l.titulo)}"><div class="tapa-titulo-sutil">${window.BL.esc(l.titulo)}</div>`
      : `<div class="tapa-sin-portada"><span>${window.BL.esc(l.titulo)}</span><small>${window.BL.esc(l.autor || "")}</small></div>`;

    pagIzq.innerHTML = construirPaginaIzq(data);
    pagDer.innerHTML = construirPaginaDer(data);
    enlazarFormularios(data);

    // Actualiza visibilidad de flechas anterior/siguiente
    const btnAnt = overlay.querySelector("[data-libro-ant]");
    const btnSig = overlay.querySelector("[data-libro-sig]");
    if (btnAnt) btnAnt.hidden = listaIds.length <= 1 || indiceActual <= 0;
    if (btnSig) btnSig.hidden = listaIds.length <= 1 || indiceActual >= listaIds.length - 1;
  }

  function aplicarPestanaMovil(tab) {
    paginaMovil = tab;
    if (!overlay) return;
    overlay.dataset.tab = tab;
    overlay.querySelectorAll("[data-tab-btn]").forEach((b) => {
      b.classList.toggle("activa", b.dataset.tabBtn === tab);
      b.setAttribute("aria-selected", b.dataset.tabBtn === tab ? "true" : "false");
    });
  }

  function crearOverlay() {
    if (overlay) return overlay;
    overlay = document.createElement("div");
    overlay.className = "lector-overlay";
    overlay.setAttribute("role", "dialog");
    overlay.setAttribute("aria-modal", "true");
    overlay.setAttribute("aria-label", "Lectura del libro");
    overlay.dataset.tab = "info";
    overlay.innerHTML = `
      <div class="lector-barra-sup">
        <div class="lector-tabs" role="tablist">
          <button type="button" role="tab" data-tab-btn="info" class="activa" aria-selected="true">Información</button>
          <button type="button" role="tab" data-tab-btn="resenas" aria-selected="false">Reseñas</button>
        </div>
        <button type="button" class="lector-cerrar" data-cerrar-lector aria-label="Cerrar libro">&times; Cerrar</button>
      </div>

      <button type="button" class="lector-nav lector-ant" data-libro-ant aria-label="Libro anterior" hidden>&lsaquo;</button>
      <button type="button" class="lector-nav lector-sig" data-libro-sig aria-label="Libro siguiente" hidden>&rsaquo;</button>

      <div class="libro-escena">
        <div class="libro-3d">
          <div class="tapa-trasera" aria-hidden="true"></div>
          <div class="libro-pliego">
            <article class="pagina pagina-izq"></article>
            <div class="lomo-central" aria-hidden="true"></div>
            <article class="pagina pagina-der"></article>
          </div>
          <div class="tapa-delantera" aria-hidden="true">
            <div class="tapa-delantera-frente"></div>
            <div class="tapa-delantera-reverso">
              <div class="ex-libris">
                <span>Biblioteca Lancheros</span>
                <small>De la colección familiar</small>
              </div>
            </div>
          </div>
        </div>
      </div>
    `;

    overlay.addEventListener("click", (ev) => {
      if (ev.target === overlay || ev.target.closest("[data-cerrar-lector]")) cerrarLibro();
      const tab = ev.target.closest("[data-tab-btn]");
      if (tab) aplicarPestanaMovil(tab.dataset.tabBtn);
      if (ev.target.closest("[data-libro-ant]") && indiceActual > 0) {
        cambiarLibro(listaIds[indiceActual - 1]);
      }
      if (ev.target.closest("[data-libro-sig]") && indiceActual < listaIds.length - 1) {
        cambiarLibro(listaIds[indiceActual + 1]);
      }
    });

    document.body.appendChild(overlay);
    return overlay;
  }

  function onKeyDown(ev) {
    if (!overlay || !overlay.classList.contains("visible")) return;
    if (ev.key === "Escape") {
      cerrarLibro();
      return;
    }
    const tag = ev.target?.tagName;
    if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT") return;
    if (ev.key === "ArrowLeft" && indiceActual > 0) cambiarLibro(listaIds[indiceActual - 1]);
    if (ev.key === "ArrowRight" && indiceActual < listaIds.length - 1) cambiarLibro(listaIds[indiceActual + 1]);
  }

  function cerrarLibro() {
    if (!overlay) return;
    overlay.classList.remove("abierto");
    document.body.classList.remove("libro-abierto-activo");
    document.removeEventListener("keydown", onKeyDown);
    setTimeout(() => {
      if (overlay) {
        overlay.classList.remove("visible");
      }
    }, 380);
  }

  async function cambiarLibro(id) {
    const numId = Number(id);
    if (!numId) return;
    libroActualId = numId;
    indiceActual = listaIds.indexOf(numId);
    const libroEl = overlay.querySelector(".libro-3d");
    libroEl.classList.add("cambiando");
    try {
      const resp = await fetch("api/libro.php?id=" + numId);
      const data = await resp.json();
      if (!resp.ok || !data.ok) {
        window.BL.aviso(data.error || "No se pudo abrir el libro.", "error");
        return;
      }
      actualizarContenido(data);
      aplicarPestanaMovil("info");
    } catch (e) {
      window.BL.aviso("Error al cargar el libro.", "error");
    } finally {
      setTimeout(() => libroEl.classList.remove("cambiando"), 220);
    }
  }

  async function abrirLibro(id, tarjetaPortada = null) {
    const numId = Number(id);
    if (!numId) return;
    libroActualId = numId;

    // Lista de IDs únicos en la página para navegar con flechas
    listaIds = [...new Set([...document.querySelectorAll(".tomo[data-libro-id]")].map((el) => Number(el.dataset.libroId)).filter(Boolean))];
    indiceActual = listaIds.indexOf(numId);

    crearOverlay();
    aplicarPestanaMovil("info");

    // Pre-muestra la portada mientras llegan los datos para que la animación sea inmediata
    const tituloPrev = tarjetaPortada?.dataset.titulo || "Cargando…";
    const imgPrev = tarjetaPortada?.querySelector("img")?.getAttribute("src") || "";
    const frente = overlay.querySelector(".tapa-delantera-frente");
    frente.innerHTML = imgPrev
      ? `<img src="${window.BL.esc(imgPrev)}" alt="${window.BL.esc(tituloPrev)}">`
      : `<div class="tapa-sin-portada"><span>${window.BL.esc(tituloPrev)}</span></div>`;

    overlay.querySelector(".pagina-izq").innerHTML = `<div class="pagina-contenido"><p class="texto-suave">Abriendo libro…</p></div>`;
    overlay.querySelector(".pagina-der").innerHTML = `<div class="pagina-contenido"><p class="texto-suave">Cargando reseñas…</p></div>`;

    overlay.classList.remove("abierto");
    overlay.classList.add("visible");
    document.body.classList.add("libro-abierto-activo");
    document.addEventListener("keydown", onKeyDown);

    // Pide datos mientras arranca la transición de entrada del libro cerrado
    const promesa = fetch("api/libro.php?id=" + numId).then((r) => r.json().then((d) => ({ ok: r.ok, d })));

    // Pequeño respiro para que el navegador pinte el libro cerrado antes de abrir la tapa
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        if (overlay && overlay.classList.contains("visible")) {
          overlay.classList.add("abierto");
        }
      });
    });

    try {
      const { ok, d } = await promesa;
      if (!ok || !d.ok) {
        window.BL.aviso(d.error || "No se pudo cargar este libro.", "error");
        cerrarLibro();
        return;
      }
      if (libroActualId === numId) {
        actualizarContenido(d);
      }
    } catch (e) {
      window.BL.aviso("Error de conexión al abrir el libro.", "error");
      cerrarLibro();
    }
  }

  window.BL_abrirLibro = abrirLibro;

  document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("a.tomo[data-libro-id]").forEach((enlace) => {
      enlace.addEventListener("click", (ev) => {
        // Permite abrir en nueva pestaña con Ctrl/Cmd/Shift/clic medio
        if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button !== 0) return;
        ev.preventDefault();
        abrirLibro(enlace.dataset.libroId, enlace);
      });
    });
  });
})();
