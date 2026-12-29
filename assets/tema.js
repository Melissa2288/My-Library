// Biblioteca Lancheros: tema claro/oscuro y utilidades globales contra errores humanos
const raiz = document.documentElement;
let tema = null;
try { tema = localStorage.getItem("tema"); } catch (e) {}
if (!tema) tema = matchMedia("(prefers-color-scheme: dark)").matches ? "oscuro" : "claro";
raiz.dataset.tema = tema;

window.BL = {
  // Escapa texto seguro para construir HTML dinámico
  esc(s) {
    return String(s ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  },

  // Modal de confirmación con el estilo de la biblioteca
  confirmar({ titulo = "¿Confirmas esta acción?", mensaje = "", textoOk = "Confirmar", textoCancelar = "Cancelar", peligro = false } = {}) {
    return new Promise((resolve) => {
      const fondo = document.createElement("div");
      fondo.className = "modal-fondo";
      fondo.setAttribute("role", "dialog");
      fondo.setAttribute("aria-modal", "true");
      fondo.innerHTML = `
        <div class="modal-caja">
          <h3>${this.esc(titulo)}</h3>
          <p>${this.esc(mensaje)}</p>
          <div class="modal-acciones">
            <button type="button" class="boton-secundario" data-accion="no">${this.esc(textoCancelar)}</button>
            <button type="button" class="${peligro ? "boton-peligro" : ""}" data-accion="si">${this.esc(textoOk)}</button>
          </div>
        </div>
      `;
      const cerrar = (valor) => {
        document.removeEventListener("keydown", onKey);
        fondo.remove();
        resolve(valor);
      };
      const onKey = (ev) => {
        if (ev.key === "Escape") cerrar(false);
      };
      fondo.addEventListener("click", (ev) => {
        if (ev.target === fondo) cerrar(false);
        const btn = ev.target.closest("[data-accion]");
        if (btn) cerrar(btn.dataset.accion === "si");
      });
      document.addEventListener("keydown", onKey);
      document.body.appendChild(fondo);
      fondo.querySelector(peligro ? '[data-accion="no"]' : '[data-accion="si"]').focus();
    });
  },

  // Aviso flotante temporal (toast)
  aviso(texto, tipo = "info") {
    let cont = document.querySelector(".bl-toasts");
    if (!cont) {
      cont = document.createElement("div");
      cont.className = "bl-toasts";
      document.body.appendChild(cont);
    }
    const el = document.createElement("div");
    el.className = `aviso aviso-${tipo}`;
    el.setAttribute("role", tipo === "error" ? "alert" : "status");
    el.textContent = texto;
    cont.appendChild(el);
    setTimeout(() => {
      el.classList.add("saliendo");
      setTimeout(() => el.remove(), 300);
    }, 3800);
  },

  // Valida ISBN-10 / ISBN-13 en cliente
  normalizarIsbn(valor) {
    return String(valor ?? "").replace(/[^0-9Xx]/g, "").toUpperCase();
  },
  isbnValido(raw) {
    const isbn = this.normalizarIsbn(raw);
    if (!isbn) return true;
    if (isbn.length === 10) {
      if (!/^\d{9}[\dX]$/.test(isbn)) return false;
      let suma = 0;
      for (let i = 0; i < 10; i++) {
        suma += (isbn[i] === "X" ? 10 : Number(isbn[i])) * (10 - i);
      }
      return suma % 11 === 0;
    }
    if (isbn.length === 13) {
      if (!/^\d{13}$/.test(isbn)) return false;
      let suma = 0;
      for (let i = 0; i < 12; i++) {
        suma += Number(isbn[i]) * (i % 2 === 0 ? 1 : 3);
      }
      return (10 - (suma % 10)) % 10 === Number(isbn[12]);
    }
    return false;
  },

  // Reemplaza imágenes de portada rotas por la tarjeta con título
  aplicarFallbackPortada(img) {
    if (!img || img.dataset.fallbackHecho) return;
    img.dataset.fallbackHecho = "1";
    const titulo = img.dataset.titulo || img.alt || "Sin portada";
    const cont = img.parentElement;
    if (!cont) return;
    const span = document.createElement("span");
    span.className = "sin";
    span.textContent = titulo;
    img.replaceWith(span);
  },

  // Inicializa selector visual de estrellas en un contenedor
  iniciarEstrellas(contenedor) {
    if (!contenedor || contenedor.dataset.estrellasListas) return;
    contenedor.dataset.estrellasListas = "1";
    const input = contenedor.querySelector('input[type="hidden"]');
    const botones = [...contenedor.querySelectorAll(".estrella-btn")];
    const pintar = (n) => {
      botones.forEach((b) => {
        const v = Number(b.dataset.valor);
        b.classList.toggle("activa", v <= n);
        b.setAttribute("aria-pressed", v === n ? "true" : "false");
      });
    };
    const inicial = Number(input?.value || 0);
    pintar(inicial);
    botones.forEach((b) => {
      b.addEventListener("mouseenter", () => pintar(Number(b.dataset.valor)));
      b.addEventListener("focus", () => pintar(Number(b.dataset.valor)));
      b.addEventListener("click", () => {
        const v = Number(b.dataset.valor);
        if (input) input.value = String(v);
        pintar(v);
        const etiqueta = contenedor.querySelector(".estrella-texto");
        if (etiqueta) {
          const textos = ["", "1/5 - No me gustó", "2/5 - Regular", "3/5 - Bueno", "4/5 - Muy bueno", "5/5 - ¡Favorito!"];
          etiqueta.textContent = textos[v] || "";
        }
      });
    });
    contenedor.addEventListener("mouseleave", () => pintar(Number(input?.value || 0)));
  }
};

document.addEventListener("DOMContentLoaded", () => {
  // 1. Botón de tema claro / oscuro
  const boton = document.createElement("button");
  boton.id = "tema";
  boton.type = "button";
  boton.setAttribute("aria-label", "Cambiar entre modo claro y oscuro");
  const texto = () => {
    boton.textContent = raiz.dataset.tema === "oscuro" ? "Modo claro" : "Modo oscuro";
  };
  boton.onclick = () => {
    raiz.dataset.tema = raiz.dataset.tema === "oscuro" ? "claro" : "oscuro";
    try { localStorage.setItem("tema", raiz.dataset.tema); } catch (e) {}
    texto();
  };
  texto();
  document.body.appendChild(boton);

  // 2. Fallback automático para portadas rotas o ausentes
  document.querySelectorAll(".cubierta img, .portada-marco img").forEach((img) => {
    if (img.complete && img.naturalWidth === 0) {
      window.BL.aplicarFallbackPortada(img);
    } else {
      img.addEventListener("error", () => window.BL.aplicarFallbackPortada(img));
    }
  });

  // 3. Mostrar / ocultar contraseña
  document.querySelectorAll('input[type="password"]').forEach((input) => {
    if (input.dataset.sinOjo) return;
    const wrap = document.createElement("span");
    wrap.className = "clave-wrap";
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    const ojo = document.createElement("button");
    ojo.type = "button";
    ojo.className = "ojo-clave";
    ojo.setAttribute("aria-label", "Mostrar contraseña");
    ojo.textContent = "Ver";
    ojo.addEventListener("click", () => {
      const mostrar = input.type === "password";
      input.type = mostrar ? "text" : "password";
      ojo.textContent = mostrar ? "Ocultar" : "Ver";
      ojo.setAttribute("aria-label", mostrar ? "Ocultar contraseña" : "Mostrar contraseña");
    });
    wrap.appendChild(ojo);
  });

  // 4. Confirmaciones amigables con data-confirm en botones o formularios
  document.querySelectorAll("[data-confirm]").forEach((btn) => {
    btn.addEventListener("click", async (ev) => {
      if (btn.dataset.confirmado === "1") {
        btn.dataset.confirmado = "";
        return;
      }
      ev.preventDefault();
      const ok = await window.BL.confirmar({
        titulo: btn.dataset.confirmTitulo || "¿Confirmas esta acción?",
        mensaje: btn.dataset.confirm,
        textoOk: btn.dataset.confirmOk || "Sí, continuar",
        textoCancelar: btn.dataset.confirmCancel || "Cancelar",
        peligro: btn.dataset.peligro === "1"
      });
      if (ok) {
        btn.dataset.confirmado = "1";
        btn.click();
      }
    });
  });

  // 5. Protección contra doble envío y cambios sin guardar
  document.querySelectorAll('form[method="post"]').forEach((form) => {
    let sucio = false;
    const proteger = form.hasAttribute("data-proteger-cambios");
    if (proteger) {
      form.addEventListener("input", () => { sucio = true; });
      form.addEventListener("change", () => { sucio = true; });
      window.addEventListener("beforeunload", (ev) => {
        if (sucio) {
          ev.preventDefault();
          ev.returnValue = "";
        }
      });
    }

    form.addEventListener("submit", (ev) => {
      if (ev.defaultPrevented || form.hasAttribute("data-no-lock")) return;
      if (form.dataset.enviando === "1") {
        ev.preventDefault();
        return;
      }
      form.dataset.enviando = "1";
      sucio = false;
      const submitter = ev.submitter;
      if (submitter && submitter.tagName === "BUTTON") {
        // Mantiene el name/value del botón presionado mediante un campo oculto antes de deshabilitar
        if (submitter.name && !form.querySelector(`input[data-clon="${submitter.name}"]`)) {
          const oculto = document.createElement("input");
          oculto.type = "hidden";
          oculto.name = submitter.name;
          oculto.value = submitter.value || "1";
          oculto.dataset.clon = submitter.name;
          form.appendChild(oculto);
        }
        submitter.dataset.textoOrig = submitter.textContent;
        submitter.textContent = "Guardando…";
      }
      // Re-habilita si el servidor/navegador cancela o retrocede
      setTimeout(() => {
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach((b) => {
          b.disabled = true;
        });
      }, 0);
      setTimeout(() => {
        form.dataset.enviando = "";
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach((b) => {
          b.disabled = false;
          if (b.dataset.textoOrig) b.textContent = b.dataset.textoOrig;
        });
        form.querySelectorAll("input[data-clon]").forEach((i) => i.remove());
      }, 8000);
    });
  });

  // 6. Selectores de estrellas
  document.querySelectorAll(".selector-estrellas").forEach((el) => window.BL.iniciarEstrellas(el));

  // 7. Auto-vista previa de portada al elegir archivo
  document.querySelectorAll('input[type="file"][data-preview]').forEach((input) => {
    input.addEventListener("change", () => {
      const target = document.getElementById(input.dataset.preview);
      const aviso = input.parentElement?.querySelector(".aviso-archivo");
      if (aviso) aviso.textContent = "";
      const file = input.files?.[0];
      if (!file) return;
      const permitidos = ["image/jpeg", "image/png", "image/webp"];
      if (!permitidos.includes(file.type)) {
        input.value = "";
        window.BL.aviso("Formato no admitido. Usa JPG, PNG o WEBP.", "error");
        if (aviso) aviso.textContent = "Formato no admitido. Usa JPG, PNG o WEBP.";
        return;
      }
      if (file.size > 2 * 1024 * 1024) {
        input.value = "";
        window.BL.aviso("La imagen pesa más de 2 MB. Elige una más ligera.", "error");
        if (aviso) aviso.textContent = "La imagen pesa más de 2 MB.";
        return;
      }
      if (target) {
        const url = URL.createObjectURL(file);
        target.src = url;
        target.hidden = false;
      }
    });
  });
});
