/* Painel Agropet – pequenos ajudantes de tela (tudo funciona também sem eles). */
(function () {
  const $ = (s, c = document) => c.querySelector(s);

  // reduz a foto no aparelho antes de enviar (mais rápido no 4G; também converte HEIC quando o navegador consegue ler)
  async function reduz(f) {
    const aceito = /^image\/(jpeg|png|webp)$/.test(f.type);
    if (aceito && f.size < 600 * 1024) return f;
    try {
      const img = await createImageBitmap(f, { imageOrientation: "from-image" });
      const k = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement("canvas"), png = f.type === "image/png";
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
      const blob = await new Promise((r) => c.toBlob(r, png ? "image/png" : "image/jpeg", 0.88));
      if (!blob || (aceito && blob.size >= f.size)) return f;
      return new File([blob], png ? "foto.png" : "foto.jpg", { type: blob.type });
    } catch { return f; }
  }

  // janela com as fotos já salvas
  const gal = $("#galeria");
  let aoEscolher = null, paraNome = "", tGal;
  async function enche() {
    const g = $("#galGrade");
    g.textContent = "Carregando...";
    try {
      const r = await (await fetch("fotos.php?galeria=" + encodeURIComponent(paraNome) + "&q=" + encodeURIComponent($("#galBusca").value))).json();
      g.textContent = r.fotos.length ? "" : "Nenhuma foto encontrada.";
      r.fotos.forEach((f) => {
        const b = document.createElement("button"), i = new Image(), s = document.createElement("span");
        b.type = "button"; i.src = "uploads/" + f.foto; i.alt = ""; i.loading = "lazy"; s.textContent = f.nome;
        b.append(i, s); b.addEventListener("click", () => { gal.close(); aoEscolher(f.foto); }); g.append(b);
      });
    } catch { g.textContent = "Não deu para carregar as fotos. Tente de novo."; }
  }
  function abreGaleria(nome, fn) { paraNome = nome; aoEscolher = fn; $("#galBusca").value = ""; gal.showModal(); enche(); }
  if (gal) {
    $("#galBusca").addEventListener("input", () => { clearTimeout(tGal); tGal = setTimeout(enche, 250); });
    gal.addEventListener("click", (e) => { if (e.target === gal || e.target.closest("[data-fecha]")) gal.close(); });
  }

  // tela Fotos: cada foto é enviada na hora, sem sair da lista
  const lf = $("#listaFotos");
  if (lf) {
    async function manda(li, campos) {
      const est = $(".foto-item__estado", li), fd = new FormData();
      est.className = "foto-item__estado"; est.textContent = "Enviando...";
      li.setAttribute("aria-busy", "true");
      fd.set("_t", lf.dataset.token); fd.set("id", li.dataset.id);
      for (const k in campos) fd.set(k, campos[k]);
      try {
        const r = await fetch("fotos.php", { method: "POST", body: fd });
        if (r.redirected) throw new Error("Seu acesso expirou. Entre de novo no painel.");
        const j = await r.json().catch(() => { throw new Error("Não deu para salvar. Recarregue a página e tente de novo."); });
        if (!j.ok) throw new Error(j.erro);
        const i = $(".item__foto img", li); i.classList.remove("sem-foto"); i.src = "uploads/" + j.foto;
        est.textContent = "Foto salva"; est.classList.add("ok"); li.classList.add("foto-item--ok");
      } catch (e) { est.textContent = e instanceof TypeError ? "Sem conexão. Tente de novo." : e.message; est.classList.add("erro"); }
      li.removeAttribute("aria-busy");
    }
    lf.addEventListener("change", async (e) => {
      const f = e.target.matches("[data-foto]") && e.target.files[0]; if (!f) return;
      const li = e.target.closest(".foto-item");
      await manda(li, { acao: "enviar", foto: await reduz(f) });
      e.target.value = "";
    });
    lf.addEventListener("click", (e) => {
      const li = e.target.closest("[data-galeria]")?.closest(".foto-item"); if (!li) return;
      abreGaleria(li.dataset.nome, (f) => manda(li, { acao: "usar", foto: f }));
    });
  }

  // filtro de categoria envia sozinho
  document.querySelectorAll("[data-envia]").forEach((s) => s.addEventListener("change", () => s.form.submit()));

  // instalador: esconde os campos do MySQL no modo de teste
  const drv = $("#driver");
  if (drv) { const t = () => ($("[data-mysql]").hidden = drv.value === "sqlite"); drv.addEventListener("change", t); t(); }

  // ofertas em lote: botões de desconto e aviso de alteração não salva
  const ofs = $("#formOfertas");
  if (ofs) {
    let mudou = false;
    ofs.addEventListener("input", () => (mudou = true));
    ofs.addEventListener("submit", () => (mudou = false));
    addEventListener("beforeunload", (e) => { if (mudou) { e.preventDefault(); e.returnValue = ""; } });
    ofs.addEventListener("click", (e) => {
      const b = e.target.closest("[data-desc]"); if (!b) return;
      const c = b.closest("[data-preco]"), i = c.querySelector("input"), d = +b.dataset.desc;
      let v = +c.dataset.preco * (1 - d / 100);
      // termina em ,90 quando o valor permite (R$ 148,74 vira R$ 148,90)
      if (v >= 10) { const r = Math.floor(v) + 0.9; if (r < +c.dataset.preco) v = r; }
      i.value = d ? v.toFixed(2).replace(".", ",") : "";
      mudou = true;
    });
  }

  const form = $("#formProduto");
  if (!form) return;

  // opções (tamanhos/sabores)
  const ops = $("#ops"), modelo = $("#modeloOp");
  let n = ops.children.length + 1000;
  $("#maisOp").addEventListener("click", () => {
    const html = modelo.innerHTML.replaceAll("op[999]", `op[${n++}]`);
    ops.insertAdjacentHTML("beforeend", html);
    ops.lastElementChild.querySelector("input[name$='[nome]']").focus();
  });
  ops.addEventListener("click", (e) => {
    const b = e.target.closest("[data-tira-op]");
    if (b && ops.children.length > 1) { b.closest("[data-op]").remove(); ops.querySelector("input[name$='[nome]']").focus(); }
  });

  // granel
  const un = $("#unidade"), passo = $("#campoPasso");
  un.addEventListener("change", () => (passo.hidden = un.value !== "kg"));

  // atalhos de data da oferta
  document.querySelectorAll("[data-data]").forEach((b) => b.addEventListener("click", () => { $("#promoAte").value = b.dataset.data; }));

  // foto: mostra a prévia e reduz no próprio celular antes de enviar
  const foto = $("#foto"), prev = $("#fotoPrev"), usar = $("#fotoUsar");
  const mostra = (src) => { prev.innerHTML = '<img alt="Prévia da foto nova">'; prev.firstChild.src = src; mexeu = true; };
  async function recebe(f) {
    if (!f) return;
    usar.value = "";
    mostra(URL.createObjectURL(f));
    const p = await reduz(f);
    if (window.DataTransfer) { const dt = new DataTransfer(); dt.items.add(p); foto.files = dt.files; }
  }
  foto.addEventListener("change", () => recebe(foto.files[0]));
  $("#fotoCam").addEventListener("change", (e) => recebe(e.target.files[0]));
  $("#fotoSalva").addEventListener("click", () => abreGaleria($("[name=nome]", form).value, (f) => { foto.value = ""; usar.value = f; mostra("uploads/" + f); }));

  // evita sair sem salvar
  let mexeu = false;
  form.addEventListener("input", () => (mexeu = true));
  form.addEventListener("submit", () => (mexeu = false));
  addEventListener("beforeunload", (e) => { if (mexeu) { e.preventDefault(); e.returnValue = ""; } });
})();
