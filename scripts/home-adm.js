/**
 * home-adm.js - Lógica interativa do Painel Administrativo
 * Gerenciamento de abas, filtros, denúncias, banimentos, moderação e tópicos
 *
 * Segurança: todo texto vindo do banco é inserido com textContent. O único HTML
 * inserido com innerHTML é o conteúdo de posts, que chega SANITIZADO pelo
 * servidor (sanitizar-html.php).
 */

// Dropdown do avatar no header (navBar.php chama toggleProfileDropdown via onclick)
window.toggleProfileDropdown = function (e) {
    e.stopPropagation();
    document.getElementById("profile-dropdown-content")?.classList.toggle("show");
};
window.addEventListener("click", (event) => {
    const dropdown = document.getElementById("profile-dropdown-content");
    if (dropdown && dropdown.classList.contains("show") && !event.target.matches("#login-icon")) {
        dropdown.classList.remove("show");
    }
});

document.addEventListener("DOMContentLoaded", () => {
    let denunciaEmAnalise = null;

    // =========================================================================
    // 0. HELPERS DE DOM
    // =========================================================================
    const SVG_NS = "http://www.w3.org/2000/svg";

    /** Ícone do sprite SVG (admScreen/adm-icones.php). */
    function icone(nome, classeExtra = "") {
        const svg = document.createElementNS(SVG_NS, "svg");
        svg.setAttribute("class", `adm-ic ${classeExtra}`.trim());
        svg.setAttribute("aria-hidden", "true");
        const use = document.createElementNS(SVG_NS, "use");
        use.setAttribute("href", `#ic-${nome}`);
        svg.appendChild(use);
        return svg;
    }

    /** Cria um elemento com classe e texto (sempre textContent). */
    function el(tag, classe = "", texto = null) {
        const node = document.createElement(tag);
        if (classe) node.className = classe;
        if (texto !== null && texto !== undefined) node.textContent = texto;
        return node;
    }

    function formatarData(valor) {
        if (!valor || valor.startsWith("0000-00-00")) return null;
        const d = new Date(valor.replace(" ", "T"));
        if (isNaN(d)) return null;
        return d.toLocaleString("pt-BR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });
    }

    /** Estados de carregamento / erro / vazio dentro de um container. */
    function renderEstado(container, tipo, mensagem) {
        container.replaceChildren();
        const box = el("div", `adm-estado adm-estado-${tipo}`);
        box.setAttribute("role", tipo === "erro" ? "alert" : "status");
        if (tipo === "carregando") {
            box.appendChild(el("span", "adm-spinner"));
        } else {
            box.appendChild(icone(tipo === "erro" ? "alerta" : "brilho"));
        }
        box.appendChild(el("span", "", mensagem));
        container.appendChild(box);
    }

    /** Troca imagem que falhou ao carregar por um placeholder com ícone. */
    function marcarImagemQuebrada(img) {
        const moldura = img.parentElement;
        if (!moldura || moldura.classList.contains("is-quebrada")) return;
        moldura.classList.add("is-quebrada");
        moldura.title = "Imagem indisponível";
        moldura.appendChild(icone("imagem"));
    }

    function observarImagem(img) {
        if (img.complete && img.naturalWidth === 0) {
            marcarImagemQuebrada(img);
        } else {
            img.addEventListener("error", () => marcarImagemQuebrada(img), { once: true });
        }
    }

    document.querySelectorAll(".adm-galeria-item img").forEach(observarImagem);

    /** Galeria completa de imagens (modal). */
    function renderGaleriaCompleta(imagens) {
        const wrap = el("div", "adm-galeria-modal");
        imagens.forEach((src, i) => {
            const link = document.createElement("a");
            link.href = src;
            link.target = "_blank";
            link.rel = "noopener";
            link.className = "adm-galeria-modal-item";
            const img = document.createElement("img");
            img.src = src;
            img.alt = `Imagem anexada ${i + 1}`;
            img.loading = "lazy";
            link.appendChild(img);
            observarImagem(img);
            wrap.appendChild(link);
        });
        return wrap;
    }

    /** Lê JSON de uma resposta, tolerando corpo não-JSON. */
    async function lerJson(res) {
        try {
            return await res.json();
        } catch (_) {
            return null;
        }
    }

    /** Clique em qualquer elemento do seletor, inclusive nos que forem carregados depois. */
    function aoClicarEm(seletor, tratar) {
        document.addEventListener("click", (e) => {
            const alvo = e.target.closest(seletor);
            if (alvo) tratar(alvo);
        });
    }

    // =========================================================================
    // 1. NAVEGAÇÃO POR ABAS E KPIS
    // =========================================================================
    const tabButtons = document.querySelectorAll(".adm-tab-btn");
    const tabContents = document.querySelectorAll(".adm-tab-content");
    const kpiCards = document.querySelectorAll(".adm-kpi-card[data-tab-target]");

    function ativarAba(targetId) {
        tabButtons.forEach(btn => {
            btn.classList.toggle("active", btn.dataset.tab === targetId);
        });

        tabContents.forEach(content => {
            content.classList.toggle("active", content.id === targetId);
        });

        // Atualiza URL hash de forma limpa
        history.replaceState(null, null, `#${targetId}`);
    }

    tabButtons.forEach(btn => {
        btn.addEventListener("click", () => {
            ativarAba(btn.dataset.tab);
        });
    });

    kpiCards.forEach(card => {
        card.addEventListener("click", () => {
            ativarAba(card.dataset.tabTarget);
        });
    });

    // Se houver hash na URL, ativa a aba correspondente
    if (window.location.hash) {
        const hashTarget = window.location.hash.substring(1);
        if (document.getElementById(hashTarget)) {
            ativarAba(hashTarget);
        }
    }

    // =========================================================================
    // 2. FILTRAGEM POR PILLS EM CADA SEÇÃO
    // =========================================================================
    const filterGroups = document.querySelectorAll("[data-filter-group]");

    filterGroups.forEach(group => {
        const pills = group.querySelectorAll(".filter-pill");
        const groupName = group.dataset.filterGroup;
        const section = document.getElementById(`tab-${groupName}`);
        if (!section) return;

        pills.forEach(pill => {
            pill.addEventListener("click", () => {
                pills.forEach(p => p.classList.remove("active"));
                pill.classList.add("active");

                const filterVal = pill.dataset.filter;
                const items = section.querySelectorAll(".adm-item-card");
                let visiveis = 0;

                items.forEach(item => {
                    const status = item.dataset.status;
                    const mostrar = filterVal === "all" || status === filterVal;
                    item.hidden = !mostrar;
                    item.style.display = mostrar ? "flex" : "none";
                    if (mostrar) visiveis++;
                });

                // Estado vazio da categoria selecionada
                const grade = section.querySelector(".adm-cards-grid");
                if (grade) {
                    let vazio = section.querySelector(".adm-filtro-vazio");
                    if (!vazio) {
                        vazio = document.createElement("p");
                        vazio.className = "adm-filtro-vazio adm-meta-suave";
                        vazio.textContent = "Nenhum conteúdo nesta categoria.";
                        grade.after(vazio);
                    }
                    vazio.hidden = visiveis > 0;
                }
            });
        });
    });

    // --- Posts e artigos: cada filtro é buscado no servidor, que devolve só o que pertence a ele
    const FILTROS_SALVOS = "adm-moderacao-filtros";
    const listasModeracao = {};

    document.querySelectorAll("[data-moderacao]").forEach(grupo => {
        const tipo = grupo.dataset.moderacao;
        const grade = document.querySelector(`[data-moderacao-lista="${tipo}"]`);
        const vazio = document.querySelector(`[data-moderacao-vazio="${tipo}"]`);
        const mais = document.querySelector(`[data-moderacao-mais="${tipo}"]`);
        const estado = { filtro: "todos", pagina: 0, pedido: 0 };
        listasModeracao[tipo] = estado;

        async function buscar(filtro, pagina) {
            const pedido = ++estado.pedido;
            mais.disabled = true;
            if (pagina === 0) {
                estado.filtro = filtro;
                estado.pagina = 0;
                grupo.querySelectorAll(".filter-pill").forEach(p => p.classList.toggle("active", p.dataset.filtro === filtro));
                mais.hidden = true;
                vazio.hidden = true;
                renderEstado(grade, "carregando", "Carregando conteúdos...");
            }
            let data = null;
            try {
                const res = await fetch(`${URL_BASE}/admScreen/listarModeracao.php?tipo=${tipo}&filtro=${filtro}&pagina=${pagina}`, { headers: { "Accept": "application/json" } });
                data = await lerJson(res);
            } catch (err) {
                console.error(err);
            }
            if (pedido !== estado.pedido) return; // outro filtro foi escolhido nesse meio-tempo
            mais.disabled = false;

            if (!data || !data.sucesso) {
                const texto = (data && data.erro) || "Não foi possível carregar. Verifique sua conexão.";
                if (pagina > 0) alert(texto);
                else renderEstado(grade, "erro", texto);
                return;
            }
            const novos = document.createElement("template");
            novos.innerHTML = data.html; // cards montados e escapados no servidor (adm-cards.php)
            const imagens = [...novos.content.querySelectorAll(".adm-galeria-item img")];
            if (pagina === 0) grade.replaceChildren(novos.content);
            else grade.append(novos.content);
            imagens.forEach(observarImagem);
            estado.pagina = pagina;
            vazio.hidden = grade.childElementCount > 0;
            mais.hidden = !data.tem_mais;
            grupo.querySelectorAll(".filter-pill").forEach(p => {
                const n = data.contagem[p.dataset.filtro] || 0;
                p.querySelector(".js-contagem").textContent = n;
                p.classList.toggle("is-vazio", n === 0);
            });
        }

        grupo.addEventListener("click", (e) => {
            const pill = e.target.closest(".filter-pill");
            if (pill) buscar(pill.dataset.filtro, 0);
        });
        mais.addEventListener("click", () => buscar(estado.filtro, estado.pagina + 1));

        // Depois de uma decisão a página recarrega: volta para o filtro em que o administrador estava
        let salvos = {};
        try { salvos = JSON.parse(sessionStorage.getItem(FILTROS_SALVOS)) || {}; } catch (_) { /* sem armazenamento */ }
        if (salvos[tipo] && salvos[tipo] !== "todos" && grupo.querySelector(`[data-filtro="${CSS.escape(salvos[tipo])}"]`)) buscar(salvos[tipo], 0);
    });
    try { sessionStorage.removeItem(FILTROS_SALVOS); } catch (_) { /* sem armazenamento */ }

    function recarregarMantendoFiltro() {
        const filtros = {};
        Object.entries(listasModeracao).forEach(([tipo, l]) => { filtros[tipo] = l.filtro; });
        try { sessionStorage.setItem(FILTROS_SALVOS, JSON.stringify(filtros)); } catch (_) { /* sem armazenamento */ }
        location.reload();
    }

    // =========================================================================
    // 3. GERENCIADOR DE MODAIS
    // =========================================================================
    function abrirModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove("hidden");
            document.body.style.overflow = "hidden";
        }
    }

    function fecharModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add("hidden");
            document.body.style.overflow = "";
        }
    }

    // Fechar ao clicar fora ou no botão X
    document.querySelectorAll(".modal-overlay").forEach(overlay => {
        overlay.addEventListener("click", (e) => {
            if (e.target === overlay) {
                fecharModal(overlay.id);
            }
        });

        const closeBtn = overlay.querySelector(".close-btn");
        if (closeBtn) {
            closeBtn.addEventListener("click", () => {
                fecharModal(overlay.id);
            });
        }
    });

    // Fechar com ESC
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            document.querySelectorAll(".modal-overlay:not(.hidden)").forEach(m => {
                fecharModal(m.id);
            });
        }
    });

    // =========================================================================
    // 4. DENÚNCIAS: ANALISAR E RESOLVER
    // =========================================================================
    const denEstado = document.getElementById("modal-den-estado");
    const denConteudo = document.getElementById("modal-den-conteudo");
    const denPublicacao = document.getElementById("modal-den-publicacao");
    const denLink = document.getElementById("modal-den-link");
    const denLinkTexto = document.getElementById("modal-den-link-texto");
    const btnRecusar = document.getElementById("btn-recusar-denuncia");
    const btnAbrirResolucao = document.getElementById("btn-abrir-resolucao");

    function prepararModalDenunciaCarregando(id) {
        denunciaEmAnalise = null;
        document.getElementById("modal-denuncia-header-title").textContent = `Denúncia #${id}`;
        denConteudo.classList.add("hidden");
        denLink.classList.add("hidden");
        btnRecusar.style.display = "none";
        btnAbrirResolucao.style.display = "none";
        denEstado.classList.remove("hidden");
        renderEstado(denEstado, "carregando", "Carregando denúncia...");
        abrirModal("modalDenuncia");
    }

    function renderPublicacaoDenunciada(d) {
        const pub = d.publicacao || {};
        denPublicacao.replaceChildren();

        if (d.tipo_alvo !== "post") {
            denPublicacao.classList.add("hidden");
            return;
        }
        denPublicacao.classList.remove("hidden");
        denPublicacao.appendChild(el("span", "detail-label", "Conteúdo denunciado:"));

        if (pub.conteudo_html !== null && pub.conteudo_html !== undefined) {
            const meta = [];
            if (pub.topico) meta.push(`Tópico: ${pub.topico}`);
            const dataPub = formatarData(pub.data);
            if (dataPub) meta.push(`Publicado em ${dataPub}`);
            if (pub.status) meta.push(`Status: ${pub.status === "Em Analise" ? "Em Análise" : pub.status}`);

            denPublicacao.appendChild(el("h4", "adm-conteudo-titulo adm-texto-quebravel", pub.titulo || "(sem título)"));
            if (meta.length) denPublicacao.appendChild(el("span", "adm-meta-line", meta.join(" • ")));

            const corpo = el("div", "adm-rich-content");
            corpo.innerHTML = pub.conteudo_html; // sanitizado no servidor
            if (!corpo.textContent.trim()) corpo.appendChild(el("em", "adm-meta-suave", "Publicação sem texto."));
            denPublicacao.appendChild(corpo);

            if (Array.isArray(pub.imagens) && pub.imagens.length) {
                denPublicacao.appendChild(renderGaleriaCompleta(pub.imagens));
            } else {
                const semImg = el("span", "adm-meta-line adm-meta-suave");
                semImg.append(icone("imagem"), " Sem imagens anexadas");
                denPublicacao.appendChild(semImg);
            }
        }

        if (pub.mensagem) {
            const aviso = el("div", "adm-aviso-indisponivel");
            aviso.append(icone("alerta"), el("span", "", pub.mensagem));
            denPublicacao.appendChild(aviso);
        }
    }

    function preencherModalDenuncia(d) {
        denunciaEmAnalise = d;
        const isPost = d.tipo_alvo === "post";

        document.getElementById("modal-denuncia-header-title").textContent = `Denúncia #${d.id}`;
        document.getElementById("modal-denuncia-subtitle").textContent = d.status === "Em Analise"
            ? "Revise os detalhes e decida a ação cabível"
            : `Denúncia ${d.status === "Aprovado" ? "resolvida" : "recusada"}${d.resolucao_acao ? " • " + d.resolucao_acao : ""}`;

        document.getElementById("modal-denunciado-label").textContent = isPost ? "Autor do Conteúdo:" : "Usuário Denunciado:";
        document.getElementById("modal-denunciado-val").textContent = `@${d.nome_usuario_alvo}`;
        document.getElementById("modal-denunciado-email").textContent = d.email_alvo || "";
        document.getElementById("modal-denunciado-foto").src = d.foto_alvo;
        document.getElementById("modal-denunciante-val").textContent = `@${d.nome_usuario_denunciante}`;
        document.getElementById("modal-denunciante-foto").src = d.foto_denunciante;
        document.getElementById("modal-categoria-val").textContent = d.categoria_denuncia || "Geral";
        document.getElementById("modal-tipoalvo-val").textContent = isPost ? "Publicação do fórum" : "Perfil de usuário";
        document.getElementById("modal-data-val").textContent = formatarData(d.data_denuncia)
            ? `Denunciada em ${formatarData(d.data_denuncia)}`
            : "Data não registrada";
        document.getElementById("modal-motivo-val").textContent = d.motivo || "Sem descrição informada.";

        renderPublicacaoDenunciada(d);

        // Link para o conteúdo original (somente quando ele pode ser aberto)
        const urlDestino = isPost ? (d.publicacao && d.publicacao.url) : d.perfil_url;
        if (urlDestino) {
            denLink.href = urlDestino;
            denLinkTexto.textContent = isPost ? "Visualizar publicação" : "Visualizar perfil";
            denLink.classList.remove("hidden");
        } else {
            denLink.classList.add("hidden");
        }

        // Rodapé conforme status
        btnAbrirResolucao.style.display = "inline-flex";
        const rotulo = btnAbrirResolucao.querySelector(".js-rotulo");
        if (d.status !== "Em Analise") {
            btnRecusar.style.display = "none";
            rotulo.textContent = "Reavaliar Resolução";
        } else {
            btnRecusar.style.display = "inline-flex";
            rotulo.textContent = "Resolver Denúncia";
        }

        denEstado.classList.add("hidden");
        denConteudo.classList.remove("hidden");
    }

    // Botões Analisar / Ver Detalhes
    document.querySelectorAll(".btn-analisar-denuncia, .btn-ver-detalhes-denuncia").forEach(btn => {
        btn.addEventListener("click", async () => {
            const id = btn.dataset.id;
            prepararModalDenunciaCarregando(id);
            try {
                const res = await fetch(`${URL_BASE}/admScreen/buscarDenuncia.php?id=${encodeURIComponent(id)}`, {
                    headers: { "Accept": "application/json" }
                });
                const data = await lerJson(res);

                if (!res.ok || !data || !data.sucesso) {
                    renderEstado(denEstado, "erro", (data && data.erro) || "Não foi possível carregar a denúncia.");
                    return;
                }

                preencherModalDenuncia(data.denuncia);
            } catch (err) {
                console.error(err);
                renderEstado(denEstado, "erro", "Erro ao se comunicar com o servidor. Verifique sua conexão.");
            }
        });
    });

    // Recusar Denúncia
    if (btnRecusar) {
        btnRecusar.addEventListener("click", async () => {
            if (!denunciaEmAnalise) return;

            const motivo = prompt("Motivo da recusa (opcional):", "Denúncia improcedente ou sem infração identificada.");
            if (motivo === null) return; // cancelou o prompt

            if (!confirm(`Tem certeza que deseja RECUSAR a Denúncia #${denunciaEmAnalise.id}?`)) {
                return;
            }

            try {
                const formData = new FormData();
                formData.append("id", denunciaEmAnalise.id);
                formData.append("motivo_recusa", motivo);

                const res = await fetch(URL_BASE + "/admScreen/recusarDenuncia.php", {
                    method: "POST",
                    body: formData
                });
                const data = await lerJson(res);

                if (!data || !data.sucesso) {
                    alert("Erro: " + ((data && data.erro) || "Não foi possível recusar a denúncia."));
                    return;
                }

                alert(data.mensagem || "Denúncia recusada com sucesso.");
                fecharModal("modalDenuncia");
                location.reload();
            } catch (err) {
                console.error(err);
                alert("Erro na requisição.");
            }
        });
    }

    // Abrir Modal de Resolução
    if (btnAbrirResolucao) {
        btnAbrirResolucao.addEventListener("click", () => {
            if (!denunciaEmAnalise) return;

            fecharModal("modalDenuncia");

            document.getElementById("res-modal-id").textContent = denunciaEmAnalise.id;
            document.getElementById("res-target-user").textContent = `@${denunciaEmAnalise.nome_usuario_alvo}`;
            document.getElementById("observacaoResolucao").value = "";

            // Reseta radio para aviso_email e esconde campo de data
            const radioAviso = document.querySelector('input[name="acaoResolucao"][value="aviso_email"]');
            if (radioAviso) radioAviso.checked = true;
            document.getElementById("campo-data-personalizada").classList.add("hidden");

            // Configura data mínima para amanhã
            const inputData = document.getElementById("dataFimResolucao");
            const agora = new Date();
            agora.setDate(agora.getDate() + 1);
            inputData.min = agora.toISOString().slice(0, 16);

            abrirModal("modalResolucao");
        });
    }

    // Toggle de exibição do campo de data no modal de resolução
    document.querySelectorAll('input[name="acaoResolucao"]').forEach(radio => {
        radio.addEventListener("change", () => {
            const campoData = document.getElementById("campo-data-personalizada");
            if (radio.value === "banir_personalizado") {
                campoData.classList.remove("hidden");
            } else {
                campoData.classList.add("hidden");
            }
        });
    });

    document.getElementById("btn-cancelar-resolucao").addEventListener("click", () => {
        fecharModal("modalResolucao");
    });

    // Confirmar Resolução
    const btnConfirmarResolucao = document.getElementById("btn-confirmar-resolucao");
    if (btnConfirmarResolucao) {
        btnConfirmarResolucao.addEventListener("click", async () => {
            if (!denunciaEmAnalise) return;

            const opcao = document.querySelector('input[name="acaoResolucao"]:checked');
            if (!opcao) {
                alert("Por favor, selecione uma ação de resolução.");
                return;
            }

            const acao = opcao.value;
            const observacao = document.getElementById("observacaoResolucao").value.trim();
            const dataFim = document.getElementById("dataFimResolucao").value;

            if (!observacao) {
                alert("É obrigatório informar uma observação / justificativa para a decisão.");
                document.getElementById("observacaoResolucao").focus();
                return;
            }

            if (acao === "banir_personalizado") {
                if (!dataFim) {
                    alert("Informe a data e horário de término do banimento.");
                    document.getElementById("dataFimResolucao").focus();
                    return;
                }
                const dataSelecionada = new Date(dataFim);
                if (dataSelecionada <= new Date()) {
                    alert("A data de término do banimento deve ser uma data futura.");
                    return;
                }
            }

            let msgConfirmacao = "";
            if (acao === "aviso_email") {
                msgConfirmacao = `Confirmar envio de aviso por e-mail para @${denunciaEmAnalise.nome_usuario_alvo}? Nenhum banimento será aplicado.`;
            } else if (acao === "banir_permanente") {
                msgConfirmacao = `ATENÇÃO: Confirma o BANIMENTO PERMANENTE do usuário @${denunciaEmAnalise.nome_usuario_alvo}?`;
            } else if (acao === "banir_personalizado") {
                const dataFormatada = new Date(dataFim).toLocaleString("pt-BR");
                msgConfirmacao = `Confirma o BANIMENTO TEMPORÁRIO de @${denunciaEmAnalise.nome_usuario_alvo} até ${dataFormatada}? O usuário será desbanido automaticamente após essa data.`;
            }

            if (!confirm(msgConfirmacao)) {
                return;
            }

            try {
                btnConfirmarResolucao.disabled = true;
                btnConfirmarResolucao.textContent = "Processando...";

                const formData = new FormData();
                formData.append("id", denunciaEmAnalise.id);
                formData.append("acao", acao);
                formData.append("observacao", observacao);
                if (acao === "banir_personalizado") {
                    formData.append("data_fim", dataFim);
                }

                const res = await fetch(URL_BASE + "/admScreen/resolverDenuncia.php", {
                    method: "POST",
                    body: formData
                });
                const data = await lerJson(res);

                if (!data || !data.sucesso) {
                    alert("Erro: " + ((data && data.erro) || "Não foi possível resolver a denúncia."));
                    btnConfirmarResolucao.disabled = false;
                    btnConfirmarResolucao.textContent = "Confirmar e Aplicar";
                    return;
                }

                alert(data.mensagem || "Denúncia resolvida com sucesso!");
                fecharModal("modalResolucao");
                location.reload();
            } catch (err) {
                console.error(err);
                alert("Erro de comunicação ao resolver denúncia.");
                btnConfirmarResolucao.disabled = false;
                btnConfirmarResolucao.textContent = "Confirmar e Aplicar";
            }
        });
    }

    // =========================================================================
    // 5. BANIMENTOS: REVOGAR E MANUAL
    // =========================================================================
    // Revogar Banimento (Desbanir)
    document.querySelectorAll(".btn-revogar-banimento").forEach(btn => {
        btn.addEventListener("click", async () => {
            const id = btn.dataset.id;
            const user = btn.dataset.user;

            if (!confirm(`Deseja revogar o banimento de ${user}? O usuário recuperará o acesso ao sistema imediatamente.`)) {
                return;
            }

            try {
                const formData = new FormData();
                formData.append("acao", "revogar");
                formData.append("id", id);

                const res = await fetch(URL_BASE + "/admScreen/gerenciarBanimento.php", {
                    method: "POST",
                    body: formData
                });
                const data = await lerJson(res);

                if (!data || !data.sucesso) {
                    alert("Erro: " + ((data && data.erro) || "Não foi possível revogar o banimento."));
                    return;
                }

                alert(data.mensagem || "Banimento revogado com sucesso!");
                location.reload();
            } catch (err) {
                console.error(err);
                alert("Erro ao revogar banimento.");
            }
        });
    });

    // Abrir Modal de Banimento Manual
    const btnNovoBanHeader = document.getElementById("btn-abrir-banimento-manual");
    const btnNovoBanTab = document.getElementById("btn-novo-banimento-tab");

    [btnNovoBanHeader, btnNovoBanTab].forEach(b => {
        if (b) {
            b.addEventListener("click", () => {
                document.getElementById("manualTargetUser").value = "";
                document.getElementById("manualMotivo").value = "";
                document.getElementById("manualDataFim").value = "";
                document.querySelector('input[name="manualTipoBan"][value="permanente"]').checked = true;
                document.getElementById("campo-data-manual").classList.add("hidden");

                const agora = new Date();
                agora.setDate(agora.getDate() + 1);
                document.getElementById("manualDataFim").min = agora.toISOString().slice(0, 16);

                abrirModal("modalBanimentoManual");
            });
        }
    });

    // Toggle campo data no banimento manual
    document.querySelectorAll('input[name="manualTipoBan"]').forEach(radio => {
        radio.addEventListener("change", () => {
            const campo = document.getElementById("campo-data-manual");
            if (radio.value === "temporario") {
                campo.classList.remove("hidden");
            } else {
                campo.classList.add("hidden");
            }
        });
    });

    document.getElementById("btn-cancelar-ban-manual").addEventListener("click", () => {
        fecharModal("modalBanimentoManual");
    });

    // Confirmar Banimento Manual
    const btnConfirmarBanManual = document.getElementById("btn-confirmar-ban-manual");
    if (btnConfirmarBanManual) {
        btnConfirmarBanManual.addEventListener("click", async () => {
            const identificador = document.getElementById("manualTargetUser").value.trim();
            const tipoBan = document.querySelector('input[name="manualTipoBan"]:checked').value;
            const motivo = document.getElementById("manualMotivo").value.trim();
            const dataFim = document.getElementById("manualDataFim").value;

            if (!identificador) {
                alert("Informe o e-mail ou @nomeDeUsuario do usuário.");
                document.getElementById("manualTargetUser").focus();
                return;
            }

            if (!motivo) {
                alert("Informe o motivo do banimento.");
                document.getElementById("manualMotivo").focus();
                return;
            }

            if (tipoBan === "temporario") {
                if (!dataFim) {
                    alert("Informe a data de término do banimento temporário.");
                    document.getElementById("manualDataFim").focus();
                    return;
                }
                if (new Date(dataFim) <= new Date()) {
                    alert("A data de término deve ser uma data futura.");
                    return;
                }
            }

            const tipoTexto = (tipoBan === "permanente") ? "PERMANENTE" : "TEMPORÁRIO";
            if (!confirm(`Confirma a aplicação do BANIMENTO ${tipoTexto} para ${identificador}?`)) {
                return;
            }

            try {
                btnConfirmarBanManual.disabled = true;
                btnConfirmarBanManual.textContent = "Aplicando...";

                const formData = new FormData();
                formData.append("acao", "aplicar_manual");
                formData.append("identificador", identificador);
                formData.append("tipo_banimento", tipoBan);
                formData.append("motivo", motivo);
                if (tipoBan === "temporario") {
                    formData.append("data_fim", dataFim);
                }

                const res = await fetch(URL_BASE + "/admScreen/gerenciarBanimento.php", {
                    method: "POST",
                    body: formData
                });
                const data = await lerJson(res);

                if (!data || !data.sucesso) {
                    alert("Erro: " + ((data && data.erro) || "Não foi possível aplicar o banimento."));
                    btnConfirmarBanManual.disabled = false;
                    btnConfirmarBanManual.textContent = "Aplicar Banimento";
                    return;
                }

                alert(data.mensagem || "Banimento aplicado com sucesso!");
                fecharModal("modalBanimentoManual");
                location.reload();
            } catch (err) {
                console.error(err);
                alert("Erro ao aplicar banimento manual.");
                btnConfirmarBanManual.disabled = false;
                btnConfirmarBanManual.textContent = "Aplicar Banimento";
            }
        });
    }

    // =========================================================================
    // 6. MODAL DE VISUALIZAÇÃO (POSTS E ARTIGOS)
    // =========================================================================
    const visTitulo = document.getElementById("vis-modal-title");
    const visMeta = document.getElementById("vis-modal-meta");
    const visCorpo = document.getElementById("vis-modal-body-content");
    const visLink = document.getElementById("vis-modal-link");

    function abrirVisualizacao(titulo, meta, linkUrl = null) {
        visTitulo.textContent = titulo;
        visMeta.textContent = meta;
        if (linkUrl) {
            visLink.href = linkUrl;
            visLink.classList.remove("hidden");
        } else {
            visLink.classList.add("hidden");
        }
        abrirModal("modalVisualizacao");
    }

    // --- Posts: o conteúdo completo (já sanitizado) está no próprio card; sem nova requisição
    aoClicarEm(".btn-ver-conteudo-post", (btn) => {
        const card = btn.closest(".adm-post-card");
        if (!card) return;

        const meta = [`Por @${card.dataset.autor}`, `Tópico: ${card.dataset.topico}`];
        if (card.dataset.data) meta.push(card.dataset.data);
        meta.push(card.dataset.statusLabel);

        const link = card.dataset.publicado === "1" ? `${URL_BASE}/userScreen/post.php?id=${encodeURIComponent(card.dataset.id)}` : null;
        abrirVisualizacao(card.dataset.titulo, meta.join(" • "), link);

        visCorpo.replaceChildren();
        const corpo = el("div", "adm-full-content-box adm-rich-content");
        const origem = card.querySelector(".js-conteudo-post");
        corpo.innerHTML = origem ? origem.innerHTML : ""; // mesmo HTML sanitizado do card
        if (!corpo.textContent.trim()) {
            corpo.replaceChildren(el("em", "adm-meta-suave", "Publicação sem texto."));
        }
        visCorpo.appendChild(corpo);

        let imagens = [];
        try {
            imagens = JSON.parse(card.dataset.imagens || "[]");
        } catch (_) {
            imagens = [];
        }
        if (imagens.length) {
            visCorpo.appendChild(el("span", "detail-label", `Imagens anexadas (${imagens.length})`));
            visCorpo.appendChild(renderGaleriaCompleta(imagens));
        } else {
            const semImg = el("span", "adm-meta-line adm-meta-suave");
            semImg.append(icone("imagem"), " Sem imagens anexadas");
            visCorpo.appendChild(semImg);
        }

        // Parecer da IA e decisão humana (mesmo HTML já escapado do card)
        const blocoModeracao = card.querySelector(".js-bloco-moderacao");
        if (blocoModeracao) {
            visCorpo.appendChild(el("span", "detail-label", "Pré-moderação e decisão"));
            const copia = blocoModeracao.cloneNode(true);
            copia.querySelectorAll("details").forEach(d => { d.open = true; });
            visCorpo.appendChild(copia);
        }
    });

    // --- Artigos: detalhes + quiz carregados sob demanda
    const ROTULO_DIFICULDADE = { facil: "Fácil", medio: "Médio", dificil: "Difícil" };

    /** Texto da pergunta com as lacunas destacadas (sem innerHTML). */
    function renderTextoPergunta(texto, tipo) {
        const p = el("p", "adm-quiz-texto adm-texto-quebravel");
        if (tipo !== "lacuna") {
            p.textContent = texto;
            return p;
        }
        const partes = String(texto).split("[lacuna]");
        partes.forEach((parte, i) => {
            p.appendChild(document.createTextNode(parte));
            if (i < partes.length - 1) p.appendChild(el("span", "adm-lacuna", String(i + 1)));
        });
        return p;
    }

    /** Parecer da IA + decisão humana (dados do endpoint; tudo com textContent). */
    const ROTULO_DECISAO_IA = { REJECT: "Recusar", FLAG_FOR_REVIEW: "Suspeito — revisar", NO_VIOLATION_FOUND: "Sem violações" };
    const ROTULO_NIVEL = { NONE: "Nenhuma", LOW: "Baixa", MEDIUM: "Média", HIGH: "Alta", CRITICAL: "Crítica" };

    function renderModeracaoJson(m) {
        const bloco = el("div", `adm-ia-bloco adm-ia-${m.filtro || ""}`);
        const topo = el("div", "adm-ia-topo");
        const titulo = el("span", "adm-ia-titulo");
        titulo.append(icone("ia"), " Pré-moderação por IA — " + (m.status_rotulo || ""));
        topo.appendChild(titulo);
        if (m.ia && m.ia.data) topo.appendChild(el("span", "adm-ia-data", formatarData(m.ia.data) || ""));
        bloco.appendChild(topo);

        if (m.erro && m.status === "ERRO_ANALISE") {
            const p = el("p", "adm-ia-info adm-ia-falha");
            p.append(icone("alerta"), " " + m.erro);
            bloco.appendChild(p);
        }
        if (!m.ia) {
            if (m.status === "AGUARDANDO_IA") bloco.appendChild(el("p", "adm-ia-info", "Aguardando a análise automática."));
            else if (m.status !== "ERRO_ANALISE") bloco.appendChild(el("p", "adm-ia-info", "Sem parecer da IA (conteúdo anterior à pré-moderação)."));
        } else if (m.ia.resultado === "RECUSA_MODELO") {
            bloco.appendChild(el("p", "adm-ia-info adm-ia-falha", "O modelo se recusou a analisar este conteúdo — revisão humana necessária."));
        } else if (m.ia.resultado === "CONCLUIDA") {
            const met = el("div", "adm-ia-metricas");
            [["Decisão", ROTULO_DECISAO_IA[m.ia.decisao] || m.ia.decisao], ["Confiança", ROTULO_NIVEL[m.ia.confianca] || "—"], ["Gravidade", ROTULO_NIVEL[m.ia.severidade] || "—"]]
                .forEach(([r, v]) => { const s = el("span"); s.append(el("em", "", r), el("strong", "", v)); met.appendChild(s); });
            bloco.appendChild(met);
            if (m.ia.ajuste) {
                const p = el("p", "adm-ia-ajuste");
                p.append(icone("alerta"), ` IA sugeriu "${ROTULO_DECISAO_IA[m.ia.decisao_modelo] || m.ia.decisao_modelo}". ${m.ia.ajuste}`);
                bloco.appendChild(p);
            }
            if (m.ia.categorias.length) {
                const chips = el("div", "adm-chips");
                m.ia.categorias.forEach(c => chips.appendChild(el("span", "adm-chip adm-chip-violacao", c.rotulo)));
                bloco.appendChild(chips);
            }
            if (m.ia.resumo) bloco.appendChild(el("p", "adm-ia-resumo adm-texto-quebravel", m.ia.resumo));
            if (m.ia.violacoes.length) {
                const det = el("details", "adm-ia-detalhes");
                det.open = true;
                det.appendChild(el("summary", "", `Elementos sinalizados (${m.ia.violacoes.length})`));
                const ul = el("ul");
                m.ia.violacoes.forEach(v => {
                    const li = el("li");
                    li.append(el("span", "adm-ia-ref", `${v.fonte} · ${v.referencia}`), el("strong", "", v.categoria + " "), el("span", "adm-texto-quebravel", v.motivo));
                    ul.appendChild(li);
                });
                det.appendChild(ul);
                bloco.appendChild(det);
            }
            bloco.appendChild(el("span", "adm-ia-sub", `Modelo ${m.ia.modelo || "—"} · prompt ${m.ia.versao_prompt || "—"}`));
        }
        if (m.adm) {
            const aprovado = m.adm.decisao === "APROVADO";
            const d = el("div", `adm-ia-adm ${aprovado ? "is-aprovado" : "is-recusado"}`);
            const forte = el("strong");
            forte.append(icone(aprovado ? "check" : "x"), aprovado ? " Aprovado pela administração" : " Recusado pela administração");
            d.appendChild(forte);
            if (m.adm.reverteu_ia) d.appendChild(el("span", "adm-ia-revertido", "reverteu a IA"));
            d.appendChild(el("span", "adm-ia-sub", `${m.adm.admin || ""} · ${formatarData(m.adm.data) || ""}`));
            if (m.adm.justificativa) d.appendChild(el("p", "adm-texto-quebravel", `"${m.adm.justificativa}"`));
            bloco.appendChild(d);
        }
        return bloco;
    }

    /** Referências do quiz citadas pela IA (para destacar perguntas/alternativas). */
    function referenciasSinalizadas(artigo) {
        const refs = new Set();
        const m = artigo.moderacao;
        if (m && m.ia && m.ia.violacoes) m.ia.violacoes.forEach(v => refs.add(v.referencia));
        return refs;
    }

    function renderPergunta(pergunta, indice, refs = new Set()) {
        const base = `artigo.perguntas[${indice}]`;
        const sinalizada = [...refs].some(r => r === base || r.startsWith(base + "."));
        const item = el("li", `adm-quiz-item ${sinalizada ? "is-sinalizada" : ""}`);

        const head = el("div", "adm-quiz-head");
        head.appendChild(el("span", "adm-quiz-num", String(indice + 1)));
        head.appendChild(el("span", "adm-chip", pergunta.tipo === "lacuna" ? "Lacunas" : "Múltipla escolha"));
        head.appendChild(el("span", `adm-chip adm-dif-${pergunta.dificuldade}`, ROTULO_DIFICULDADE[pergunta.dificuldade] || pergunta.dificuldade));
        const xp = el("span", "adm-chip");
        xp.append(icone("estrela"), ` ${pergunta.xp} XP`);
        head.appendChild(xp);
        item.appendChild(head);

        item.appendChild(renderTextoPergunta(pergunta.texto, pergunta.tipo));

        if (pergunta.tipo === "lacuna") {
            if (!pergunta.respostas_lacuna.length) {
                item.appendChild(el("p", "adm-meta-suave", "Nenhuma resposta cadastrada para as lacunas."));
            } else {
                const lista = el("ol", "adm-quiz-alts");
                pergunta.respostas_lacuna.forEach((resp, i) => {
                    const li = el("li", `adm-quiz-alt is-correta ${refs.has(`${base}.respostas_lacuna[${i}]`) ? "is-sinalizada" : ""}`);
                    li.append(icone("check"), el("span", "adm-texto-quebravel", `Lacuna ${i + 1}: ${resp}`));
                    lista.appendChild(li);
                });
                item.appendChild(lista);
            }
        } else if (!pergunta.alternativas.length) {
            item.appendChild(el("p", "adm-meta-suave", "Nenhuma alternativa cadastrada."));
        } else {
            const lista = el("ul", "adm-quiz-alts");
            const temCorreta = pergunta.alternativas.some(a => a.correta);
            pergunta.alternativas.forEach((alt, j) => {
                const li = el("li", `adm-quiz-alt ${alt.correta ? "is-correta" : ""} ${refs.has(`${base}.alternativas[${j}]`) ? "is-sinalizada" : ""}`);
                li.append(icone(alt.correta ? "check" : "x"), el("span", "adm-texto-quebravel", alt.texto));
                if (alt.correta) li.appendChild(el("span", "adm-quiz-badge", "Correta"));
                lista.appendChild(li);
            });
            item.appendChild(lista);
            if (!temCorreta) {
                const aviso = el("div", "adm-aviso-indisponivel");
                aviso.append(icone("alerta"), el("span", "", "Nenhuma alternativa marcada como correta."));
                item.appendChild(aviso);
            }
        }
        return item;
    }

    function renderArtigo(artigo) {
        visTitulo.textContent = artigo.titulo;
        const metaArtigo = [`Tópico: ${artigo.topico || "não definido"}`];
        metaArtigo.push(artigo.autor ? `Por @${artigo.autor}` : "Autor não registrado");
        if (formatarData(artigo.data)) metaArtigo.push(formatarData(artigo.data));
        if (artigo.moderacao) metaArtigo.push(artigo.moderacao.status_rotulo);
        visMeta.textContent = metaArtigo.join(" • ");
        visCorpo.replaceChildren();
        if (artigo.moderacao) visCorpo.appendChild(renderModeracaoJson(artigo.moderacao));
        const refs = referenciasSinalizadas(artigo);

        if (artigo.imagem) {
            const capa = el("div", "adm-art-capa adm-art-capa-modal");
            capa.style.backgroundImage = `url("${encodeURI(artigo.imagem)}")`;
            capa.setAttribute("role", "img");
            capa.setAttribute("aria-label", `Imagem do tópico ${artigo.topico || ""}`);
            visCorpo.appendChild(capa);
        }

        visCorpo.appendChild(el("span", "detail-label", "Conteúdo do artigo"));
        if (artigo.conteudo_html !== null && artigo.conteudo_html !== undefined) {
            const corpoArtigo = el("div", "adm-full-content-box adm-texto-quebravel adm-artigo-corpo");
            corpoArtigo.innerHTML = artigo.conteudo_html; // reconstruído e sanitizado no servidor (artigos/html.php)
            visCorpo.appendChild(corpoArtigo);
        } else {
            visCorpo.appendChild(el("div", "adm-full-content-box adm-texto-quebravel adm-pre-line", artigo.conteudo));
        }

        const total = artigo.perguntas.length;
        const xpTotal = artigo.perguntas.reduce((s, p) => s + (p.xp || 0), 0);
        visCorpo.appendChild(el("span", "detail-label", `Perguntas do quiz (${total}) • ${xpTotal} XP no total`));

        if (!total) {
            const vazio = el("div", "adm-estado adm-estado-vazio");
            vazio.append(icone("pergunta"), el("span", "", "Este artigo não possui perguntas cadastradas."));
            visCorpo.appendChild(vazio);
            return;
        }

        const lista = el("ol", "adm-quiz-lista");
        artigo.perguntas.forEach((p, i) => lista.appendChild(renderPergunta(p, i, refs)));
        visCorpo.appendChild(lista);
    }

    aoClicarEm(".btn-ver-conteudo-artigo", async (btn) => {
        const id = btn.dataset.id;
        abrirVisualizacao("Carregando artigo...", "");
        renderEstado(visCorpo, "carregando", "Carregando artigo e perguntas...");

        try {
            const res = await fetch(`${URL_BASE}/admScreen/buscarArtigo.php?id=${encodeURIComponent(id)}`, {
                headers: { "Accept": "application/json" }
            });
            const data = await lerJson(res);
            if (!res.ok || !data || !data.sucesso) {
                visTitulo.textContent = "Não foi possível carregar";
                renderEstado(visCorpo, "erro", (data && data.erro) || "Erro ao carregar o artigo.");
                return;
            }
            renderArtigo(data.artigo);
        } catch (err) {
            console.error(err);
            visTitulo.textContent = "Não foi possível carregar";
            renderEstado(visCorpo, "erro", "Erro ao se comunicar com o servidor. Verifique sua conexão.");
        }
    });

    // =========================================================================
    // 7. DECISÕES DE MODERAÇÃO (aprovar / reprovar / reverter IA / reanalisar)
    //    Regras validadas também no backend (moderacao/regras.php).
    // =========================================================================
    const ENDPOINT_MODERACAO = { post: URL_BASE + "/admScreen/moderarPost.php", artigo: URL_BASE + "/admScreen/moderarArtigo.php" };
    const decisaoEls = {
        titulo: document.getElementById("decisao-titulo"),
        subtitulo: document.getElementById("decisao-subtitulo"),
        aviso: document.getElementById("decisao-aviso"),
        rotulo: document.getElementById("decisao-rotulo"),
        texto: document.getElementById("decisao-justificativa"),
        ajuda: document.getElementById("decisao-ajuda"),
        erro: document.getElementById("decisao-erro"),
        confirmar: document.getElementById("decisao-confirmar"),
    };
    let decisaoAtual = null;

    function justificativaObrigatoria(status, acao) {
        return acao === "reprovar" || (acao === "aprovar" && status === "REPROVADO_IA");
    }

    function abrirDecisao(btn) {
        const { tipo, id, status, acao, titulo } = btn.dataset;
        decisaoAtual = { tipo, id, status, acao };
        const nome = tipo === "post" ? "post" : "artigo";
        const revertendo = status === "REPROVADO_IA";
        const obrigatoria = justificativaObrigatoria(status, acao);

        decisaoEls.titulo.textContent = acao === "aprovar"
            ? (revertendo ? `Reverter recusa da IA e aprovar ${nome}` : `Aprovar ${nome}`)
            : (revertendo ? `Confirmar recusa do ${nome}` : `Reprovar ${nome}`);
        decisaoEls.subtitulo.textContent = titulo || "";
        decisaoEls.rotulo.textContent = obrigatoria ? "Justificativa (obrigatória)" : "Justificativa (opcional)";
        decisaoEls.ajuda.textContent = acao === "reprovar"
            ? "Este texto será exibido ao autor como motivo da recusa. Seja claro e respeitoso."
            : (revertendo ? "Explique por que a recusa automática foi um engano (registro de auditoria)." : "Opcional: registre observações sobre a aprovação.");
        decisaoEls.texto.value = "";
        decisaoEls.erro.classList.add("hidden");

        decisaoEls.aviso.replaceChildren();
        if (revertendo && acao === "aprovar") {
            decisaoEls.aviso.append(icone("alerta"), el("span", "", "A IA recusou este conteúdo automaticamente. Sua decisão será registrada e o parecer original da IA será preservado para auditoria."));
            decisaoEls.aviso.classList.remove("hidden");
        } else if (acao === "aprovar") {
            decisaoEls.aviso.append(icone("alerta"), el("span", "", "Ao aprovar, o conteúdo será publicado imediatamente na plataforma."));
            decisaoEls.aviso.classList.remove("hidden");
        } else {
            decisaoEls.aviso.classList.add("hidden");
        }

        decisaoEls.confirmar.className = acao === "aprovar" ? "btn-adm-success" : "btn-adm-danger";
        decisaoEls.confirmar.textContent = acao === "aprovar" ? "Confirmar aprovação" : "Confirmar recusa";
        decisaoEls.confirmar.disabled = false;
        abrirModal("modalDecisaoModeracao");
        decisaoEls.texto.focus();
    }

    async function enviarAcaoModeracao(tipo, id, acao, justificativa = "") {
        const formData = new FormData();
        formData.append("id", id);
        formData.append("acao", acao);
        formData.append("justificativa", justificativa);
        const res = await fetch(ENDPOINT_MODERACAO[tipo], { method: "POST", body: formData, headers: { "Accept": "application/json" } });
        const data = await lerJson(res);
        return { ok: res.ok && data && data.sucesso, data };
    }

    aoClicarEm(".btn-decisao-moderacao", abrirDecisao);

    document.getElementById("decisao-cancelar").addEventListener("click", () => fecharModal("modalDecisaoModeracao"));

    decisaoEls.confirmar.addEventListener("click", async () => {
        if (!decisaoAtual) return;
        const justificativa = decisaoEls.texto.value.trim();
        if (justificativaObrigatoria(decisaoAtual.status, decisaoAtual.acao) && justificativa.length < 5) {
            renderEstado(decisaoEls.erro, "erro", "Informe uma justificativa com pelo menos 5 caracteres.");
            decisaoEls.erro.classList.remove("hidden");
            decisaoEls.texto.focus();
            return;
        }
        decisaoEls.confirmar.disabled = true;
        decisaoEls.confirmar.textContent = "Registrando...";
        try {
            const { ok, data } = await enviarAcaoModeracao(decisaoAtual.tipo, decisaoAtual.id, decisaoAtual.acao, justificativa);
            if (!ok) {
                renderEstado(decisaoEls.erro, "erro", (data && data.erro) || "Não foi possível registrar a decisão.");
                decisaoEls.erro.classList.remove("hidden");
                decisaoEls.confirmar.disabled = false;
                decisaoEls.confirmar.textContent = "Tentar novamente";
                return;
            }
            fecharModal("modalDecisaoModeracao");
            alert(data.mensagem || "Decisão registrada.");
            recarregarMantendoFiltro();
        } catch (err) {
            console.error(err);
            renderEstado(decisaoEls.erro, "erro", "Erro de comunicação com o servidor.");
            decisaoEls.erro.classList.remove("hidden");
            decisaoEls.confirmar.disabled = false;
            decisaoEls.confirmar.textContent = "Tentar novamente";
        }
    });

    aoClicarEm(".btn-reanalisar-moderacao", async (btn) => {
        if (!confirm("Enviar este conteúdo novamente para a análise automática da IA?")) return;
        btn.disabled = true;
        try {
            const { ok, data } = await enviarAcaoModeracao(btn.dataset.tipo, btn.dataset.id, "reanalisar");
            alert(ok ? (data.mensagem || "Reenviado para análise.") : ("Erro: " + ((data && data.erro) || "Não foi possível reenviar.")));
            if (ok) recarregarMantendoFiltro();
            else btn.disabled = false;
        } catch (err) {
            console.error(err);
            alert("Erro de comunicação com o servidor.");
            btn.disabled = false;
        }
    });

    document.getElementById("btn-fechar-vis").addEventListener("click", () => {
        fecharModal("modalVisualizacao");
    });

    // =========================================================================
    // 8. GERENCIAR TÓPICOS
    // =========================================================================
    const btnNovoTopicoHero = document.getElementById("btn-abrir-novo-topico");
    const btnNovoTopicoTab = document.getElementById("btn-novo-topico-tab");

    [btnNovoTopicoHero, btnNovoTopicoTab].forEach(b => {
        if (b) {
            b.addEventListener("click", () => {
                abrirModal("modalNovoTopico");
            });
        }
    });

    document.getElementById("btn-cancelar-novo-topico").addEventListener("click", () => {
        fecharModal("modalNovoTopico");
    });

    // Excluir tópico
    document.querySelectorAll(".btn-excluir-topico").forEach(btn => {
        btn.addEventListener("click", async () => {
            const id = btn.dataset.id;
            const nome = btn.dataset.nome;

            if (!confirm(`Tem certeza que deseja excluir o tópico '${nome}'? Essa ação apagará a imagem e o registro do banco de dados.`)) {
                return;
            }

            try {
                const formData = new FormData();
                formData.append("id", id);

                const res = await fetch(URL_BASE + "/admScreen/excluiCard.php", {
                    method: "POST",
                    body: formData
                });
                const data = await lerJson(res);

                if (!data || !data.sucesso) {
                    alert("Erro: " + ((data && data.erro) || "Não foi possível excluir o tópico."));
                    return;
                }

                alert(data.mensagem || "Tópico excluído com sucesso!");
                location.reload();
            } catch (err) {
                console.error(err);
                alert("Erro ao excluir tópico.");
            }
        });
    });
});
