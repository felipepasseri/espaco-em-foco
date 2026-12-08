/** Edição de tópico (admScreen/editaCard.php): prévia ao vivo, troca de imagem e aviso ao sair sem salvar. */
// Menu do avatar (navBar.php chama toggleProfileDropdown via onclick)
window.toggleProfileDropdown = function (e) {
    e.stopPropagation();
    document.getElementById("profile-dropdown-content")?.classList.toggle("show");
};
window.addEventListener("click", () => document.getElementById("profile-dropdown-content")?.classList.remove("show"));

(function () {
    const IMAGEM_MAX = 5 * 1024 * 1024;
    const MIMES = ["image/jpeg", "image/png", "image/webp", "image/gif"];
    const $ = (id) => document.getElementById(id);
    const form = $("edt-form");
    let alterado = form.dataset.alterado === "1";

    // ---- Textos: prévia e contador ----
    function ligarTexto(campo, previa, reserva) {
        const contador = form.querySelector(`[data-contador="${campo.id}"]`);
        const atualizar = () => {
            previa.textContent = campo.value.trim() || reserva;
            contador.textContent = `${campo.value.length}/${campo.maxLength}`;
            contador.classList.toggle("is-limite", campo.value.length >= campo.maxLength * 0.9);
        };
        campo.addEventListener("input", atualizar);
        atualizar();
    }
    ligarTexto($("title"), $("edt-previa-titulo"), "Título do tópico");
    ligarTexto($("description"), $("edt-previa-desc"), "Descrição do tópico");

    // ---- Imagem ----
    const entrada = $("image"), img = $("edt-previa-img"), nome = $("edt-imagem-nome");
    const erro = $("edt-imagem-erro"), desfazer = $("edt-imagem-desfazer"), soltar = $("edt-soltar");
    const original = img.src, textoOriginal = nome.textContent;
    let urlTemp = null;

    function voltarOriginal() {
        entrada.value = "";
        if (urlTemp) URL.revokeObjectURL(urlTemp);
        urlTemp = null;
        img.src = original;
        nome.textContent = textoOriginal;
        desfazer.hidden = true;
    }
    entrada.addEventListener("change", () => {
        const arquivo = entrada.files[0];
        erro.textContent = "";
        if (!arquivo) return voltarOriginal();
        if (!MIMES.includes(arquivo.type) || arquivo.size > IMAGEM_MAX) {
            erro.textContent = arquivo.size > IMAGEM_MAX ? "A imagem deve ter no máximo 5 MB." : "Envie uma imagem JPG, PNG, WebP ou GIF.";
            return voltarOriginal();
        }
        if (urlTemp) URL.revokeObjectURL(urlTemp);
        urlTemp = URL.createObjectURL(arquivo);
        img.src = urlTemp;
        nome.textContent = arquivo.name;
        desfazer.hidden = false;
    });
    desfazer.addEventListener("click", () => { erro.textContent = ""; voltarOriginal(); entrada.focus(); });
    ["dragenter", "dragover"].forEach((t) => soltar.addEventListener(t, () => soltar.classList.add("is-sobre")));
    ["dragleave", "drop"].forEach((t) => soltar.addEventListener(t, () => soltar.classList.remove("is-sobre")));

    // ---- Sair sem salvar ----
    form.addEventListener("input", () => { alterado = true; });
    form.addEventListener("submit", () => {
        alterado = false;
        $("edt-salvar").disabled = true;
    });
    $("edt-cancelar").addEventListener("click", () => { alterado = false; });
    window.addEventListener("beforeunload", (e) => { if (alterado) e.preventDefault(); });
    // Voltar pelo navegador pode restaurar a página com o botão desativado
    window.addEventListener("pageshow", () => { $("edt-salvar").disabled = false; });
})();
