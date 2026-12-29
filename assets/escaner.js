// Escáner de código de barras (ISBN / EAN-13 / EAN-8) para Biblioteca Lancheros
// Soporta: 1) Cámara en vivo (BarcodeDetector nativo + fallback html5-qrcode CDN)
//          2) Foto o imagen subida desde el teléfono/PC
//          3) Lector USB o escritura manual
(function () {
  const CDN_HTML5_QRCODE = "https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js";
  let cdnPromise = null;

  function cargarHtml5Qrcode() {
    if (window.Html5Qrcode) return Promise.resolve(true);
    if (cdnPromise) return cdnPromise;
    cdnPromise = new Promise((resolve) => {
      const s = document.createElement("script");
      s.src = CDN_HTML5_QRCODE;
      s.async = true;
      s.onload = () => resolve(Boolean(window.Html5Qrcode));
      s.onerror = () => resolve(false);
      document.head.appendChild(s);
    });
    return cdnPromise;
  }

  function sonarExito() {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = "sine";
      osc.frequency.setValueAtTime(880, ctx.currentTime);
      osc.frequency.exponentialRampToValueAtTime(1174, ctx.currentTime + 0.08);
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.16);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.17);
      if (navigator.vibrate) navigator.vibrate(60);
    } catch (e) {}
  }

  async function buscarExternoNavegador(isbn) {
    const datos = { titulo: "", autor: "", genero: "", anio: null, informacion: "", portada_url: "", fuente: "" };
    const extraerAnio = (t) => {
      const m = String(t ?? "").match(/\b(1\d{3}|20\d{2})\b/);
      return m ? Number(m[1]) : null;
    };
    try {
      const r1 = await fetch("https://www.googleapis.com/books/v1/volumes?q=isbn:" + encodeURIComponent(isbn));
      if (r1.ok) {
        const gb = await r1.json();
        const item = gb?.items?.[0]?.volumeInfo;
        if (item) {
          datos.titulo = String(item.title || "").trim();
          if (item.subtitle) datos.titulo += ": " + String(item.subtitle).trim();
          datos.autor = (item.authors || []).join(", ");
          datos.genero = (item.categories || []).slice(0, 2).join(" - ");
          datos.anio = extraerAnio(item.publishedDate);
          datos.informacion = String(item.description || "").replace(/<[^>]+>/g, "").trim();
          const img = item.imageLinks?.thumbnail || item.imageLinks?.smallThumbnail || "";
          if (img) datos.portada_url = img.replace(/^http:\/\//i, "https://").replace(/&edge=curl/i, "");
          datos.fuente = "Google Books";
        }
      }
    } catch (e) {}

    if (!datos.titulo || !datos.portada_url || !datos.informacion) {
      try {
        const r2 = await fetch("https://openlibrary.org/api/books?bibkeys=" + encodeURIComponent("ISBN:" + isbn) + "&format=json&jscmd=data");
        if (r2.ok) {
          const ol = await r2.json();
          const entry = ol?.["ISBN:" + isbn];
          if (entry) {
            if (!datos.titulo) {
              datos.titulo = String(entry.title || "").trim();
              if (entry.subtitle) datos.titulo += ": " + String(entry.subtitle).trim();
            }
            if (!datos.autor && entry.authors) {
              datos.autor = entry.authors.map((a) => a.name).filter(Boolean).join(", ");
            }
            if (!datos.genero && entry.subjects) {
              datos.genero = entry.subjects.slice(0, 2).map((s) => (typeof s === "string" ? s : s.name)).filter(Boolean).join(" - ");
            }
            if (!datos.anio) datos.anio = extraerAnio(entry.publish_date);
            if (!datos.informacion && entry.notes) {
              datos.informacion = typeof entry.notes === "string" ? entry.notes : (entry.notes.value || "");
            }
            if (!datos.portada_url) {
              const cov = entry.cover?.large || entry.cover?.medium || entry.cover?.small || "";
              if (cov) datos.portada_url = cov.replace(/^http:\/\//i, "https://");
            }
            datos.fuente = datos.fuente ? datos.fuente + " + Open Library" : "Open Library";
          }
        }
      } catch (e) {}
    }
    return datos;
  }

  async function buscarIsbn(isbnCrudo, { excluirId = 0, soloLocal = false } = {}) {
    const isbn = window.BL.normalizarIsbn(isbnCrudo);
    if (!isbn) return { ok: false, error: "Escribe o escanea un código de barras." };
    if (!window.BL.isbnValido(isbn)) {
      return {
        ok: false,
        isbn,
        error: `El código ${isbn} no parece un ISBN válido (dígito verificador incorrecto). Revisa el número o vuelve a escanear.`
      };
    }

    const params = new URLSearchParams({ isbn });
    if (excluirId) params.set("excluir_id", String(excluirId));
    if (soloLocal) params.set("solo_local", "1");

    const resp = await fetch("api/buscar_isbn.php?" + params.toString(), {
      headers: { Accept: "application/json" }
    });
    const data = await resp.json();
    if (!resp.ok || !data.ok) {
      return data;
    }

    // Fallback directo desde el navegador si el servidor PHP no pudo consultar las APIs externas
    if (!soloLocal && !data.encontrado_local && !data.encontrado_externo && !data.externo_ok) {
      const ext = await buscarExternoNavegador(isbn);
      if (ext.titulo) {
        data.encontrado_externo = true;
        data.datos = ext;
      }
    }
    return data;
  }

  function crearPanelEscaner(onDetectado) {
    let stream = null;
    let rafId = null;
    let html5 = null;
    let activo = false;
    let ultimoCodigo = "";
    let ultimoTiempo = 0;

    const fondo = document.createElement("div");
    fondo.className = "modal-fondo escaner-fondo";
    fondo.setAttribute("role", "dialog");
    fondo.setAttribute("aria-modal", "true");
    fondo.setAttribute("aria-label", "Escáner de código de barras");
    fondo.innerHTML = `
      <div class="modal-caja escaner-caja">
        <div class="escaner-cabecera">
          <h3>Escanear código de barras</h3>
          <button type="button" class="boton-icono" data-cerrar aria-label="Cerrar escáner">&times;</button>
        </div>
        <p class="texto-suave">Apunta la cámara al código de barras (ISBN) en la contraportada del libro, sube una foto o escríbelo.</p>

        <div class="escaner-visor" id="escaner-visor">
          <video id="escaner-video" playsinline muted autoplay></video>
          <div id="escaner-html5" hidden></div>
          <div class="escaner-guia" aria-hidden="true"><span></span></div>
          <p class="escaner-estado" id="escaner-estado">Iniciando cámara…</p>
        </div>

        <div class="escaner-controles">
          <label class="boton boton-secundario" for="escaner-foto">
            Subir o tomar foto
            <input type="file" id="escaner-foto" accept="image/*" capture="environment" hidden>
          </label>
          <button type="button" class="boton-secundario" data-reiniciar hidden>Reintentar cámara</button>
        </div>

        <div class="escaner-manual">
          <label for="escaner-input">¿No se lee? Escribe o usa un lector USB:</label>
          <div class="escaner-manual-fila">
            <input type="text" id="escaner-input" inputmode="numeric" placeholder="Ej: 9788427202122" maxlength="20" autocomplete="off">
            <button type="button" id="escaner-buscar">Buscar</button>
          </div>
        </div>
      </div>
    `;

    const video = fondo.querySelector("#escaner-video");
    const contHtml5 = fondo.querySelector("#escaner-html5");
    const estado = fondo.querySelector("#escaner-estado");
    const btnReintentar = fondo.querySelector("[data-reiniciar]");
    const inputFoto = fondo.querySelector("#escaner-foto");
    const inputManual = fondo.querySelector("#escaner-input");
    const btnBuscar = fondo.querySelector("#escaner-buscar");

    function setEstado(txt, esError = false) {
      estado.textContent = txt;
      estado.classList.toggle("es-error", esError);
    }

    async function detenerCamara() {
      activo = false;
      if (rafId) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      if (stream) {
        stream.getTracks().forEach((t) => t.stop());
        stream = null;
      }
      if (html5) {
        try {
          if (html5.isScanning) await html5.stop();
          await html5.clear();
        } catch (e) {}
        html5 = null;
      }
    }

    async function cerrar() {
      await detenerCamara();
      document.removeEventListener("keydown", onKey);
      fondo.remove();
    }

    async function reportarCodigo(codigo) {
      const limpio = window.BL.normalizarIsbn(codigo);
      if (!limpio) return;
      const ahora = Date.now();
      if (limpio === ultimoCodigo && ahora - ultimoTiempo < 2500) return;
      ultimoCodigo = limpio;
      ultimoTiempo = ahora;

      if (!window.BL.isbnValido(limpio)) {
        setEstado(`Lectura incompleta (${limpio}). Acomoda el código e intenta de nuevo.`, true);
        return;
      }
      sonarExito();
      await cerrar();
      onDetectado(limpio);
    }

    async function iniciarCamaraNativa() {
      const detector = new window.BarcodeDetector({ formats: ["ean_13", "ean_8", "upc_a", "code_128"] });
      stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: "environment" }, width: { ideal: 1280 }, height: { ideal: 720 } },
        audio: false
      });
      video.srcObject = stream;
      video.hidden = false;
      contHtml5.hidden = true;
      await video.play();
      activo = true;
      setEstado("Cámara lista. Alinea el código dentro del recuadro.");

      const escanearCuadro = async () => {
        if (!activo) return;
        try {
          const codigos = await detector.detect(video);
          if (codigos && codigos.length > 0) {
            for (const c of codigos) {
              if (c.rawValue) {
                await reportarCodigo(c.rawValue);
                return;
              }
            }
          }
        } catch (e) {}
        rafId = requestAnimationFrame(escanearCuadro);
      };
      rafId = requestAnimationFrame(escanearCuadro);
    }

    async function iniciarCamaraHtml5() {
      const ok = await cargarHtml5Qrcode();
      if (!ok) throw new Error("No se pudo cargar el lector de cámara.");
      video.hidden = true;
      contHtml5.hidden = false;
      html5 = new window.Html5Qrcode("escaner-html5");
      activo = true;
      setEstado("Cámara lista. Alinea el código dentro del recuadro.");
      await html5.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 260, height: 120 } },
        (texto) => reportarCodigo(texto),
        () => {}
      );
    }

    async function arrancar() {
      btnReintentar.hidden = true;
      setEstado("Iniciando cámara…");
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        setEstado("Este navegador no permite cámara en vivo (usa HTTPS, localhost o sube una foto del código).", true);
        btnReintentar.hidden = true;
        return;
      }
      try {
        if ("BarcodeDetector" in window) {
          const formatos = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
          if (formatos.includes("ean_13")) {
            await iniciarCamaraNativa();
            return;
          }
        }
        await iniciarCamaraHtml5();
      } catch (err) {
        console.warn(err);
        setEstado("No se pudo abrir la cámara. Verifica los permisos o usa 'Subir o tomar foto'.", true);
        btnReintentar.hidden = false;
      }
    }

    inputFoto.addEventListener("change", async () => {
      const file = inputFoto.files?.[0];
      if (!file) return;
      setEstado("Leyendo código de barras en la foto…");
      await detenerCamara();
      try {
        if ("BarcodeDetector" in window) {
          const detector = new window.BarcodeDetector({ formats: ["ean_13", "ean_8", "upc_a", "code_128"] });
          const bmp = await createImageBitmap(file);
          const codigos = await detector.detect(bmp);
          if (codigos && codigos.length > 0 && codigos[0].rawValue) {
            await reportarCodigo(codigos[0].rawValue);
            return;
          }
        }
        const ok = await cargarHtml5Qrcode();
        if (ok) {
          const tempId = "escaner-html5-foto";
          let div = document.getElementById(tempId);
          if (!div) {
            div = document.createElement("div");
            div.id = tempId;
            div.hidden = true;
            document.body.appendChild(div);
          }
          const dec = new window.Html5Qrcode(tempId);
          const texto = await dec.scanFile(file, false);
          dec.clear();
          if (texto) {
            await reportarCodigo(texto);
            return;
          }
        }
        setEstado("No se encontró un código de barras claro en la foto. Intenta con más luz o escríbelo abajo.", true);
      } catch (e) {
        setEstado("No se detectó un código legible en la foto. Intenta acercarte un poco más o escríbelo abajo.", true);
      } finally {
        inputFoto.value = "";
        btnReintentar.hidden = false;
      }
    });

    const enviarManual = () => {
      const val = inputManual.value.trim();
      if (!val) {
        setEstado("Escribe el número debajo del código de barras (10 o 13 dígitos).", true);
        inputManual.focus();
        return;
      }
      if (!window.BL.isbnValido(val)) {
        setEstado("Ese ISBN no es válido (revisa si algún dígito está mal escrito).", true);
        inputManual.focus();
        return;
      }
      reportarCodigo(val);
    };

    btnBuscar.addEventListener("click", enviarManual);
    inputManual.addEventListener("keydown", (ev) => {
      if (ev.key === "Enter") {
        ev.preventDefault();
        enviarManual();
      }
    });
    btnReintentar.addEventListener("click", arrancar);
    fondo.addEventListener("click", (ev) => {
      if (ev.target === fondo || ev.target.closest("[data-cerrar]")) cerrar();
    });
    const onKey = (ev) => {
      if (ev.key === "Escape") cerrar();
    };
    document.addEventListener("keydown", onKey);

    document.body.appendChild(fondo);
    arrancar();
  }

  // Modal de resultado rápido para el botón "Escanear" del catálogo (index.php)
  async function mostrarResultadoRapido(isbn) {
    const fondo = document.createElement("div");
    fondo.className = "modal-fondo";
    fondo.setAttribute("role", "dialog");
    fondo.setAttribute("aria-modal", "true");
    fondo.innerHTML = `<div class="modal-caja"><h3>Buscando ISBN ${window.BL.esc(isbn)}…</h3><p class="texto-suave">Revisando la biblioteca y los catálogos de libros.</p></div>`;
    document.body.appendChild(fondo);

    const cerrar = () => fondo.remove();
    fondo.addEventListener("click", (ev) => { if (ev.target === fondo) cerrar(); });

    try {
      const res = await buscarIsbn(isbn);
      if (!res.ok) {
        fondo.querySelector(".modal-caja").innerHTML = `
          <h3>Código no válido</h3>
          <div class="aviso aviso-error">${window.BL.esc(res.error)}</div>
          <div class="modal-acciones">
            <button type="button" class="boton-secundario" data-cerrar>Cerrar</button>
            <button type="button" data-reescanear>Volver a escanear</button>
          </div>
        `;
      } else if (res.encontrado_local) {
        cerrar();
        if (res.eliminado) {
          const ir = await window.BL.confirmar({
            titulo: "Libro en el historial",
            mensaje: `El libro "${res.libro.titulo}" (ISBN ${res.isbn_fmt}) fue eliminado antes. Puedes recuperarlo en el historial sin volver a registrarlo.`,
            textoOk: "Ir a agregar de todos modos",
            textoCancelar: "Cerrar"
          });
          if (ir) window.location.href = "agregar.php?isbn=" + encodeURIComponent(res.isbn);
        } else if (window.BL_abrirLibro) {
          window.BL.aviso(`Encontrado en tu biblioteca: ${res.libro.titulo}`, "exito");
          window.BL_abrirLibro(res.libro.id);
        } else {
          window.location.href = "libro.php?id=" + res.libro.id;
        }
        return;
      } else {
        const d = res.datos || {};
        const csrf = document.body.dataset.csrf || "";
        const usuarios = JSON.parse(document.body.dataset.usuarios || "[]");
        const yoId = document.body.dataset.usuarioId || "";
        const opcionesDuena = [
          `<option value="">Compartido</option>`,
          ...usuarios.map((u) => `<option value="${u.id}" ${String(u.id) === String(yoId) ? "selected" : ""}>${window.BL.esc(u.nombre)}</option>`)
        ].join("");

        const caja = fondo.querySelector(".modal-caja");
        caja.classList.add("escaner-preview-caja");
        caja.innerHTML = `
          <div class="escaner-cabecera">
            <h3>${res.encontrado_externo ? "¡Libro encontrado!" : "Libro no hallado en línea"}</h3>
            <button type="button" class="boton-icono" data-cerrar aria-label="Cerrar">&times;</button>
          </div>
          ${res.encontrado_externo ? `
            <div class="escaner-preview">
              <div class="escaner-preview-portada">
                ${d.portada_url ? `<img src="${window.BL.esc(d.portada_url)}" alt="Portada">` : `<span class="sin">${window.BL.esc(d.titulo)}</span>`}
              </div>
              <div>
                <p class="etiqueta-suave">ISBN ${window.BL.esc(res.isbn_fmt)}${d.fuente ? " · " + window.BL.esc(d.fuente) : ""}</p>
                <h4>${window.BL.esc(d.titulo)}</h4>
                <p><em>${window.BL.esc(d.autor || "Autor desconocido")}</em>${d.anio ? " · " + window.BL.esc(d.anio) : ""}</p>
                ${d.genero ? `<p class="chip">${window.BL.esc(d.genero)}</p>` : ""}
                ${d.informacion ? `<p class="texto-resumen">${window.BL.esc(d.informacion)}</p>` : ""}
              </div>
            </div>
            <form method="post" action="agregar.php" class="escaner-registro-rapido">
              <input type="hidden" name="token" value="${window.BL.esc(csrf)}">
              <input type="hidden" name="isbn" value="${window.BL.esc(res.isbn)}">
              <input type="hidden" name="titulo" value="${window.BL.esc(d.titulo)}">
              <input type="hidden" name="autor" value="${window.BL.esc(d.autor)}">
              <input type="hidden" name="genero" value="${window.BL.esc(d.genero)}">
              <input type="hidden" name="anio" value="${window.BL.esc(d.anio || "")}">
              <input type="hidden" name="informacion" value="${window.BL.esc(d.informacion)}">
              <input type="hidden" name="portada_url" value="${window.BL.esc(d.portada_url)}">
              <div class="campos-dos">
                <label>Dueña
                  <select name="propietario_id">${opcionesDuena}</select>
                </label>
                <label>Ubicación (repisa)
                  <input name="ubicacion" placeholder="Ej: Repisa 1" maxlength="80">
                </label>
              </div>
              <div class="modal-acciones">
                <a class="boton boton-secundario" href="agregar.php?isbn=${encodeURIComponent(res.isbn)}">Revisar / editar antes</a>
                <button type="submit">Registrar ahora</button>
              </div>
            </form>
          ` : `
            <p>El ISBN <strong>${window.BL.esc(res.isbn_fmt)}</strong> es válido y aún no está en tu biblioteca, pero no apareció en Google Books ni Open Library.</p>
            <div class="modal-acciones">
              <button type="button" class="boton-secundario" data-cerrar>Cerrar</button>
              <a class="boton" href="agregar.php?isbn=${encodeURIComponent(res.isbn)}">Completar datos manualmente</a>
            </div>
          `}
        `;
      }
    } catch (e) {
      fondo.querySelector(".modal-caja").innerHTML = `
        <h3>Error al buscar</h3>
        <div class="aviso aviso-error">No se pudo conectar para buscar el código. Intenta de nuevo.</div>
        <div class="modal-acciones"><button type="button" class="boton-secundario" data-cerrar>Cerrar</button></div>
      `;
    }

    fondo.querySelectorAll("[data-cerrar]").forEach((b) => b.addEventListener("click", cerrar));
    fondo.querySelectorAll("[data-reescanear]").forEach((b) => b.addEventListener("click", () => {
      cerrar();
      crearPanelEscaner(mostrarResultadoRapido);
    }));
  }

  window.BLEscaner = {
    abrir: crearPanelEscaner,
    buscarIsbn,
    mostrarResultadoRapido
  };

  // Enlace automático para botones [data-abrir-escaner] en index.php y formularios
  document.addEventListener("DOMContentLoaded", () => {
    // Botón global en index.php (modo catálogo: abre el libro si existe o permite registrarlo)
    document.querySelectorAll('[data-abrir-escaner="catalogo"]').forEach((btn) => {
      btn.addEventListener("click", () => crearPanelEscaner(mostrarResultadoRapido));
    });

    // En formularios de agregar.php / editar.php
    const formLibro = document.querySelector("[data-form-libro]");
    if (!formLibro) return;

    const inputIsbn = formLibro.querySelector('input[name="isbn"]');
    const btnEscanear = formLibro.querySelector("[data-escanear-form]");
    const btnBuscarIsbn = formLibro.querySelector("[data-buscar-isbn]");
    const estadoIsbn = formLibro.querySelector("[data-estado-isbn]");
    const excluirId = Number(formLibro.dataset.libroId || 0);
    const soloLocal = formLibro.dataset.soloLocal === "1";

    function mostrarEstado(html, tipo = "info") {
      if (!estadoIsbn) return;
      estadoIsbn.innerHTML = `<div class="aviso aviso-${tipo}">${html}</div>`;
    }

    async function procesarIsbn(isbnCrudo, forzar = false) {
      const isbn = window.BL.normalizarIsbn(isbnCrudo);
      if (inputIsbn) inputIsbn.value = isbn;
      if (!isbn) {
        mostrarEstado("Escribe o escanea un código ISBN (10 o 13 dígitos).", "aviso");
        return;
      }
      mostrarEstado("Buscando información del libro…", "info");
      try {
        const res = await buscarIsbn(isbn, { excluirId, soloLocal });
        if (!res.ok) {
          mostrarEstado(window.BL.esc(res.error), "error");
          return;
        }
        if (res.encontrado_local) {
          const lib = res.libro;
          if (res.eliminado) {
            mostrarEstado(
              `Este ISBN pertenece al libro eliminado <strong>"${window.BL.esc(lib.titulo)}"</strong>. Un administrador puede recuperarlo en <a href="admin/historial.php">Historial</a>.`,
              "aviso"
            );
          } else {
            mostrarEstado(
              `Este libro ya está registrado: <strong>"${window.BL.esc(lib.titulo)}"</strong> (${window.BL.esc(lib.autor || "sin autor")}). <a href="libro.php?id=${lib.id}">Ver libro</a>.`,
              "error"
            );
          }
          return;
        }
        if (soloLocal) {
          mostrarEstado(`ISBN ${window.BL.esc(res.isbn_fmt)} válido y disponible.`, "exito");
          return;
        }
        if (!res.encontrado_externo) {
          mostrarEstado(
            `ISBN ${window.BL.esc(res.isbn_fmt)} válido y no repetido, pero no apareció en Google Books ni Open Library. Completa los campos manualmente.`,
            "aviso"
          );
          return;
        }

        const d = res.datos;
        const rellenar = (selector, valor) => {
          const el = formLibro.querySelector(selector);
          if (!el || !valor) return;
          if (forzar || !el.value.trim()) el.value = valor;
        };
        rellenar('input[name="titulo"]', d.titulo);
        rellenar('input[name="autor"]', d.autor);
        rellenar('input[name="genero"]', d.genero);
        rellenar('input[name="anio"]', d.anio ? String(d.anio) : "");
        rellenar('textarea[name="informacion"]', d.informacion);

        if (d.portada_url) {
          const ocultoUrl = formLibro.querySelector('input[name="portada_url"]');
          const prev = document.getElementById("vista-portada");
          if (ocultoUrl) ocultoUrl.value = d.portada_url;
          if (prev) {
            prev.src = d.portada_url;
            prev.hidden = false;
          }
        }
        formLibro.dispatchEvent(new Event("input", { bubbles: true }));
        mostrarEstado(
          `Datos completados desde <strong>${window.BL.esc(d.fuente)}</strong> para ISBN ${window.BL.esc(res.isbn_fmt)}. Revisa los campos, elige dueña y ubicación, y pulsa <strong>Guardar</strong>.`,
          "exito"
        );
      } catch (e) {
        mostrarEstado("No se pudo consultar el ISBN ahora. Verifica tu conexión o llena los campos manualmente.", "error");
      }
    }

    if (btnEscanear) {
      btnEscanear.addEventListener("click", () => {
        crearPanelEscaner((isbn) => procesarIsbn(isbn, true));
      });
    }
    if (btnBuscarIsbn && inputIsbn) {
      btnBuscarIsbn.addEventListener("click", () => procesarIsbn(inputIsbn.value, true));
    }
    if (inputIsbn) {
      // Un lector USB envía Enter al terminar el código: buscamos en vez de enviar un formulario incompleto
      inputIsbn.addEventListener("keydown", (ev) => {
        if (ev.key === "Enter") {
          ev.preventDefault();
          procesarIsbn(inputIsbn.value, true);
        }
      });
    }

    // Si llegamos desde index.php con ?isbn=... auto-buscamos
    const params = new URLSearchParams(window.location.search);
    if (params.get("isbn") && inputIsbn && !formLibro.dataset.yaEnviado) {
      procesarIsbn(params.get("isbn"), true);
    }
  });
})();
