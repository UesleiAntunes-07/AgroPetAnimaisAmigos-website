/* Painel Agropet – pequenos ajudantes de tela (tudo funciona também sem eles). */
(function () {
  const $ = (s, c = document) => c.querySelector(s);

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

  // foto: mostra a prévia e reduz no próprio celular antes de enviar (envio mais rápido no 4G)
  const foto = $("#foto"), prev = $("#fotoPrev");
  foto.addEventListener("change", async () => {
    const f = foto.files[0];
    if (!f) return;
    const url = URL.createObjectURL(f);
    prev.innerHTML = `<img src="${url}" alt="Prévia da foto nova">`;
    if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 600 * 1024 || !window.DataTransfer) return;
    try {
      const img = await createImageBitmap(f, { imageOrientation: "from-image" });
      const k = Math.min(1, 1600 / Math.max(img.width, img.height));
      const c = document.createElement("canvas");
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
      const blob = await new Promise((r) => c.toBlob(r, f.type === "image/png" ? "image/png" : "image/jpeg", 0.88));
      if (!blob || blob.size >= f.size) return;
      const dt = new DataTransfer();
      dt.items.add(new File([blob], f.name.replace(/\.\w+$/, f.type === "image/png" ? ".png" : ".jpg"), { type: blob.type }));
      foto.files = dt.files;
    } catch { /* envia o arquivo original */ }
  });

  // evita sair sem salvar
  let mexeu = false;
  form.addEventListener("input", () => (mexeu = true));
  form.addEventListener("submit", () => (mexeu = false));
  addEventListener("beforeunload", (e) => { if (mexeu) { e.preventDefault(); e.returnValue = ""; } });
})();
