// ==========================================
// CRIAR ARTIGO — JavaScript
// ==========================================
(function () {
    const form = document.getElementById('create-article-form');
    const editor = document.getElementById('article-editor');
    const toolbar = document.getElementById('article-toolbar');
    const inputImagem = document.getElementById('article-file-imagem');
    const inputVideo = document.getElementById('article-file-video');
    const charCount = document.getElementById('char-count');
    const midiaCount = document.getElementById('midia-count');
    const questionsContainer = document.getElementById('questions-container');
    const btnAddQuestion = document.getElementById('btn-add-question');
    const submitBtn = document.getElementById('submit-article-btn');

    // Limites vindos do servidor (artigos/config.php) — o backend valida tudo de novo
    const LIMITES = {
        textoMin: parseInt(editor.dataset.textoMin, 10) || 500,
        textoMax: parseInt(editor.dataset.textoMax, 10) || 8000,
        imagensMax: parseInt(editor.dataset.imagensMax, 10) || 10,
        videosMax: parseInt(editor.dataset.videosMax, 10) || 3,
        imagemMaxBytes: (parseFloat(editor.dataset.imagemMaxMb) || 5) * 1048576,
        videoMaxBytes: (parseFloat(editor.dataset.videoMaxMb) || 20) * 1048576,
        legendaMax: parseInt(editor.dataset.legendaMax, 10) || 200
    };
    const TIPOS = {
        imagem: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        video: ['video/mp4', 'video/webm']
    };

    let internalIdCounter = 0;

    // ==========================================
    // 1. EDITOR DO ARTIGO
    // ==========================================
    const arquivosMidia = new Map(); // ref ("m1", "m2"...) -> { file, tipo, url }
    let proximaRef = 1;
    let ultimoIntervalo = null;

    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* navegador antigo */ }

    /** Bloco de primeiro nível do editor que contém o nó (ou null). */
    function blocoTopo(no) {
        while (no && no.parentNode !== editor) {
            no = no.parentNode;
        }
        return no && no.parentNode === editor ? no : null;
    }

    function dentroDoEditor(no) {
        return !!no && editor.contains(no);
    }

    function dentroDeLegenda(no) {
        const el = no && (no.nodeType === 1 ? no : no.parentElement);
        return !!(el && el.closest && el.closest('.editor-midia figcaption'));
    }

    function salvarSelecao() {
        const sel = window.getSelection();
        if (sel.rangeCount && dentroDoEditor(sel.getRangeAt(0).startContainer)) {
            ultimoIntervalo = sel.getRangeAt(0).cloneRange();
        }
    }

    function restaurarSelecao() {
        editor.focus();
        if (ultimoIntervalo && dentroDoEditor(ultimoIntervalo.startContainer)) {
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(ultimoIntervalo);
        }
    }

    /** Texto contado como o servidor conta: sem legendas, espaços colapsados. */
    function textoDoArtigo() {
        const copia = editor.cloneNode(true);
        copia.querySelectorAll('figure').forEach(f => f.remove());
        return (copia.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function contarMidias() {
        let imagens = 0, videos = 0;
        editor.querySelectorAll('figure.editor-midia').forEach(f => {
            if (f.dataset.tipo === 'video') videos++; else imagens++;
        });
        return { imagens, videos };
    }

    function atualizarContadores() {
        const len = textoDoArtigo().length;
        charCount.textContent = len;
        charCount.parentElement.classList.toggle('limit-reached', len > LIMITES.textoMax);
        const m = contarMidias();
        midiaCount.textContent = m.imagens + (m.imagens === 1 ? ' imagem' : ' imagens') + ' · '
            + m.videos + (m.videos === 1 ? ' vídeo' : ' vídeos');
        editor.classList.toggle('vazio', len === 0 && m.imagens + m.videos === 0);
    }

    /** Libera os arquivos de mídias que saíram do texto (removidas, apagadas ou recortadas). */
    function sincronizarMidias() {
        const presentes = new Set(Array.from(editor.querySelectorAll('figure.editor-midia')).map(f => f.dataset.ref));
        arquivosMidia.forEach((info, ref) => {
            if (!presentes.has(ref)) {
                URL.revokeObjectURL(info.url);
                arquivosMidia.delete(ref);
            }
        });
        atualizarContadores();
    }

    new MutationObserver(sincronizarMidias).observe(editor, { childList: true, subtree: true });
    editor.addEventListener('input', atualizarContadores);

    // ---------- Barra de ferramentas ----------
    // mousedown não tira o foco nem a seleção do editor
    toolbar.addEventListener('mousedown', e => {
        if (e.target.closest('.toolbar-btn')) e.preventDefault();
    });

    toolbar.addEventListener('click', e => {
        const btn = e.target.closest('.toolbar-btn');
        if (!btn) return;
        restaurarSelecao();
        const sel = window.getSelection();
        if (sel.rangeCount && dentroDeLegenda(sel.getRangeAt(0).startContainer) && !btn.dataset.acao) {
            return; // legendas são texto simples
        }

        if (btn.dataset.command) {
            document.execCommand(btn.dataset.command, false, null);
        } else if (btn.dataset.block) {
            const atual = String(document.queryCommandValue('formatBlock') || '').toLowerCase();
            const alvo = btn.dataset.block;
            document.execCommand('formatBlock', false, '<' + (atual === alvo && alvo !== 'p' ? 'p' : alvo) + '>');
        } else if (btn.dataset.acao === 'link') {
            alternarLink();
        } else if (btn.dataset.acao === 'imagem') {
            salvarSelecao();
            inputImagem.click();
        } else if (btn.dataset.acao === 'video') {
            salvarSelecao();
            inputVideo.click();
        }
        salvarSelecao();
        atualizarEstadoBarra();
        atualizarContadores();
    });

    function linkSelecionado() {
        const sel = window.getSelection();
        if (!sel.rangeCount) return null;
        let no = sel.getRangeAt(0).startContainer;
        no = no.nodeType === 1 ? no : no.parentElement;
        const a = no && no.closest ? no.closest('a') : null;
        return a && editor.contains(a) ? a : null;
    }

    function alternarLink() {
        const existente = linkSelecionado();
        if (existente) {
            const r = document.createRange();
            r.selectNodeContents(existente);
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(r);
            document.execCommand('unlink', false, null);
            return;
        }
        const sel = window.getSelection();
        if (!sel.rangeCount || sel.isCollapsed) {
            alert('Selecione o trecho do texto que vai virar link.');
            return;
        }
        const guardado = sel.getRangeAt(0).cloneRange();
        const url = (prompt('Endereço do link (https://...):', 'https://') || '').trim();
        if (!url || url === 'https://') return;
        if (!/^https?:\/\/[^\s<>"']+$/i.test(url)) {
            alert('Use um endereço completo começando com http:// ou https://');
            return;
        }
        editor.focus();
        sel.removeAllRanges();
        sel.addRange(guardado);
        document.execCommand('createLink', false, url);
    }

    function atualizarEstadoBarra() {
        toolbar.querySelectorAll('.toolbar-btn[data-command]').forEach(btn => {
            let ativo = false;
            try { ativo = document.queryCommandState(btn.dataset.command); } catch (e) { ativo = false; }
            btn.classList.toggle('active', ativo);
        });
        const bloco = String(document.queryCommandValue('formatBlock') || '').toLowerCase();
        toolbar.querySelectorAll('.toolbar-btn[data-block]').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.block !== 'p' && btn.dataset.block === bloco);
        });
        const linkBtn = toolbar.querySelector('[data-acao="link"]');
        if (linkBtn) linkBtn.classList.toggle('active', !!linkSelecionado());
    }

    document.addEventListener('selectionchange', () => {
        const sel = window.getSelection();
        if (sel.rangeCount && dentroDoEditor(sel.getRangeAt(0).startContainer)) {
            salvarSelecao();
            atualizarEstadoBarra();
        }
    });

    // ---------- Colar e arrastar: só texto simples ----------
    editor.addEventListener('paste', e => {
        e.preventDefault();
        let texto = (e.clipboardData || window.clipboardData).getData('text/plain') || '';
        if (dentroDeLegenda(e.target)) texto = texto.replace(/\s+/g, ' ');
        document.execCommand('insertText', false, texto);
    });

    editor.addEventListener('drop', e => e.preventDefault());
    editor.addEventListener('dragstart', e => {
        if (e.target.closest && e.target.closest('.editor-midia')) e.preventDefault();
    });

    // Legenda: uma linha só, até o limite
    editor.addEventListener('keydown', e => {
        if (e.key === 'Enter' && dentroDeLegenda(e.target)) {
            e.preventDefault();
        }
    });
    editor.addEventListener('input', () => {
        const no = window.getSelection().anchorNode;
        if (!dentroDeLegenda(no)) return;
        const fc = (no.nodeType === 1 ? no : no.parentElement).closest('figcaption');
        if (fc && fc.textContent.length > LIMITES.legendaMax) {
            fc.textContent = fc.textContent.slice(0, LIMITES.legendaMax);
        }
    });

    // ---------- Imagens e vídeos no ponto do cursor ----------
    inputImagem.addEventListener('change', () => escolherArquivo(inputImagem, 'imagem'));
    inputVideo.addEventListener('change', () => escolherArquivo(inputVideo, 'video'));

    function escolherArquivo(input, tipo) {
        const file = input.files && input.files[0];
        input.value = '';
        if (!file) return;

        if (!TIPOS[tipo].includes(file.type)) {
            alert(tipo === 'imagem' ? 'Use imagens JPG, PNG, GIF ou WEBP.' : 'Use vídeos MP4 ou WEBM.');
            return;
        }
        const max = tipo === 'imagem' ? LIMITES.imagemMaxBytes : LIMITES.videoMaxBytes;
        if (file.size > max) {
            alert(`Arquivo grande demais: o limite é ${Math.round(max / 1048576)} MB.`);
            return;
        }
        const m = contarMidias();
        if (tipo === 'imagem' && m.imagens >= LIMITES.imagensMax) {
            alert(`Máximo de ${LIMITES.imagensMax} imagens por artigo.`);
            return;
        }
        if (tipo === 'video' && m.videos >= LIMITES.videosMax) {
            alert(`Máximo de ${LIMITES.videosMax} vídeos por artigo.`);
            return;
        }
        inserirMidia(file, tipo);
    }

    function criarFiguraMidia(ref, tipo, url) {
        const fig = document.createElement('figure');
        fig.className = 'editor-midia';
        fig.contentEditable = 'false';
        fig.dataset.ref = ref;
        fig.dataset.tipo = tipo;

        const tag = document.createElement('span');
        tag.className = 'editor-midia-tag';
        tag.textContent = tipo === 'video' ? 'Vídeo' : 'Imagem';

        const remover = document.createElement('button');
        remover.type = 'button';
        remover.className = 'editor-midia-remover';
        remover.textContent = 'Remover';
        remover.setAttribute('aria-label', tipo === 'video' ? 'Remover vídeo' : 'Remover imagem');
        remover.addEventListener('click', () => {
            fig.remove();
            if (!editor.firstChild) editor.appendChild(paragrafoVazio());
            atualizarContadores();
        });

        let midia;
        if (tipo === 'video') {
            midia = document.createElement('video');
            midia.controls = true;
            midia.preload = 'metadata';
            midia.src = url;
        } else {
            midia = document.createElement('img');
            midia.src = url;
            midia.alt = '';
        }

        const legenda = document.createElement('figcaption');
        legenda.contentEditable = 'true';
        legenda.dataset.placeholder = 'Legenda e crédito (opcional)';
        legenda.spellcheck = true;

        fig.append(tag, remover, midia, legenda);
        return fig;
    }

    function paragrafoVazio() {
        const p = document.createElement('p');
        p.appendChild(document.createElement('br'));
        return p;
    }

    function blocoVazio(el) {
        return el.textContent.trim() === '' && !el.querySelector('figure, img, video');
    }

    /** Coloca a mídia exatamente onde o cursor está: se ele estiver no meio de um parágrafo, o parágrafo é dividido. */
    function inserirMidia(file, tipo) {
        const ref = 'm' + (proximaRef++);
        const url = URL.createObjectURL(file);
        arquivosMidia.set(ref, { file, tipo, url });
        const fig = criarFiguraMidia(ref, tipo, url);

        const r = ultimoIntervalo && dentroDoEditor(ultimoIntervalo.startContainer) ? ultimoIntervalo : null;
        const bloco = r ? blocoTopo(r.startContainer) : null;

        if (!bloco) {
            editor.appendChild(fig);
        } else if (bloco.tagName === 'FIGURE' || r.startContainer === editor) {
            bloco.after(fig);
        } else {
            // Divide o bloco: o que está depois do cursor vai para um bloco novo, abaixo da mídia
            const corte = document.createRange();
            corte.setStart(r.startContainer, r.startOffset);
            corte.setEnd(bloco, bloco.childNodes.length);
            const resto = corte.extractContents();
            const novoBloco = bloco.cloneNode(false);
            novoBloco.appendChild(resto);

            if (blocoVazio(bloco)) {
                bloco.replaceWith(fig);
            } else {
                bloco.after(fig);
            }
            if (!blocoVazio(novoBloco)) {
                fig.after(novoBloco);
            }
        }

        // Sempre há um parágrafo depois da mídia para continuar escrevendo
        let seguinte = fig.nextElementSibling;
        if (!seguinte || seguinte.tagName === 'FIGURE') {
            seguinte = paragrafoVazio();
            fig.after(seguinte);
        }
        const cursor = document.createRange();
        cursor.setStart(seguinte, 0);
        cursor.collapse(true);
        const sel = window.getSelection();
        editor.focus();
        sel.removeAllRanges();
        sel.addRange(cursor);
        salvarSelecao();
        atualizarContadores();
        fig.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /** HTML enviado ao servidor: figuras viram <figure data-ref="mN"><figcaption>…</figcaption></figure>. */
    function serializarConteudo() {
        const copia = editor.cloneNode(true);
        const refs = [];
        copia.querySelectorAll('figure.editor-midia').forEach(f => {
            const ref = f.dataset.ref;
            const legenda = (f.querySelector('figcaption') || {}).textContent || '';
            const limpa = document.createElement('figure');
            limpa.setAttribute('data-ref', ref);
            const fc = document.createElement('figcaption');
            fc.textContent = legenda.replace(/\s+/g, ' ').trim().slice(0, LIMITES.legendaMax);
            limpa.appendChild(fc);
            f.replaceWith(limpa);
            if (arquivosMidia.has(ref) && !refs.includes(ref)) refs.push(ref);
        });
        return { html: copia.innerHTML, refs };
    }

    editor.appendChild(paragrafoVazio());
    atualizarContadores();

    // ==========================================
    // 2. GERENCIAMENTO DE PERGUNTAS DINÂMICAS
    // ==========================================
    btnAddQuestion.addEventListener('click', addQuestionBlock);

    function addQuestionBlock() {
        internalIdCounter++;
        const qId = internalIdCounter;
        const visualNumber = document.querySelectorAll('.question-block').length + 1;

        const block = document.createElement('div');
        block.className = 'question-block';
        block.dataset.qId = qId;

        block.innerHTML = `
            <div class="question-header">
                <span class="question-number">Pergunta ${visualNumber}</span>
                <button type="button" class="btn-remove-question" onclick="removeQuestion(${qId})">Remover</button>
            </div>

            <div class="form-group">
                <label class="form-label">Título / Texto da Pergunta</label>
                <input type="text" class="form-input q-titulo" placeholder="Digite a pergunta..." required maxlength="150" />
            </div>

            <div class="question-options-row">
                <div class="form-group">
                    <label class="form-label">Tipo de Pergunta</label>
                    <select class="form-select q-tipo" onchange="changeQuestionType(${qId}, this.value)" required>
                        <option value="multipla_escolha">Múltipla Escolha</option>
                        <option value="lacuna">Lacuna</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Dificuldade</label>
                    <select class="form-select q-dificuldade" required>
                        <option value="facil">Fácil (200 XP)</option>
                        <option value="medio">Médio (500 XP)</option>
                        <option value="dificil">Difícil (720 XP)</option>
                    </select>
                </div>
            </div>

            <!-- Container Dinâmico para as respostas -->
            <div id="q-dynamic-area-${qId}" class="q-dynamic-area">
                <!-- Por padrão, carrega múltipla escolha -->
            </div>
        `;

        questionsContainer.appendChild(block);
        
        // Inicializa com Múltipla Escolha
        renderMultiplaEscolhaArea(qId);
    }

    window.removeQuestion = function(qId) {
        const block = document.querySelector(`.question-block[data-q-id="${qId}"]`);
        if (block) block.remove();
        
        // Re-numerar visualmente (opcional)
        const allHeaders = document.querySelectorAll('.question-number');
        allHeaders.forEach((el, index) => {
            el.innerText = `Pergunta ${index + 1}`;
        });
    };

    window.changeQuestionType = function(qId, type) {
        if (type === 'multipla_escolha') {
            renderMultiplaEscolhaArea(qId);
        } else if (type === 'lacuna') {
            renderLacunaArea(qId);
        }
    };

    // ==========================================
    // 3. MÚLTIPLA ESCOLHA
    // ==========================================
    function renderMultiplaEscolhaArea(qId) {
        const area = document.getElementById(`q-dynamic-area-${qId}`);
        area.innerHTML = `
            <div class="alternatives-container" id="alts-container-${qId}">
                <!-- Inicia com 2 opções -->
            </div>
            <button type="button" class="btn-add-alt" onclick="addAlternative(${qId})">+ Adicionar Alternativa</button>
        `;
        
        // Adiciona 2 alternativas obrigatórias
        addAlternative(qId);
        addAlternative(qId);
        
        // Marca a primeira como certa por padrão
        const firstRadio = document.querySelector(`input[name="correct_alt_${qId}"]`);
        if (firstRadio) firstRadio.checked = true;
    }

    window.addAlternative = function(qId) {
        const container = document.getElementById(`alts-container-${qId}`);
        const currentAlts = container.querySelectorAll('.alternative-item').length;
        
        if (currentAlts >= 4) {
            alert('Máximo de 4 alternativas permitidas.');
            return;
        }

        const altId = currentAlts;
        const item = document.createElement('div');
        item.className = 'alternative-item';
        item.innerHTML = `
            <input type="radio" name="correct_alt_${qId}" value="${altId}" class="alternative-radio" required title="Marcar como correta" />
            <input type="text" class="form-input alt-text" placeholder="Texto da alternativa..." required maxlength="150" />
            <button type="button" class="btn-remove-alt" onclick="removeAlternative(this)" title="Remover alternativa">-</button>
        `;
        
        container.appendChild(item);
        updateAlternativeRadios(qId);
    };

    window.removeAlternative = function(btn) {
        const container = btn.closest('.alternatives-container');
        const qId = container.id.split('-')[2];
        const items = container.querySelectorAll('.alternative-item');
        
        if (items.length <= 2) {
            alert('Mínimo de 2 alternativas obrigatórias.');
            return;
        }
        
        btn.closest('.alternative-item').remove();
        updateAlternativeRadios(qId);
        
        // Se a correta foi removida, marca a primeira
        const checked = container.querySelector(`input[type="radio"]:checked`);
        if (!checked) {
            container.querySelector(`input[type="radio"]`).checked = true;
        }
    };

    function updateAlternativeRadios(qId) {
        const container = document.getElementById(`alts-container-${qId}`);
        if (!container) return;
        
        const radios = container.querySelectorAll('.alternative-radio');
        radios.forEach((radio, index) => {
            radio.value = index;
        });
    }

    // ==========================================
    // 4. LACUNAS
    // ==========================================
    function renderLacunaArea(qId) {
        const area = document.getElementById(`q-dynamic-area-${qId}`);
        area.innerHTML = `
            <div class="lacuna-tools">
                <button type="button" class="btn-add-lacuna-text" onclick="insertLacunaText(${qId})">+ Adicionar [lacuna] no texto</button>
                <span style="font-size: 12px; color: #a09bba;">O texto acima deve conter a palavra [lacuna] onde ficarão os espaços.</span>
            </div>
            
            <div class="lacuna-answers-container" id="lacuna-answers-${qId}">
                <!-- Campos de resposta adicionados via listener do input -->
            </div>
        `;

        const titleInput = document.querySelector(`.question-block[data-q-id="${qId}"] .q-titulo`);
        
        // Listener para atualizar campos de resposta dinamicamente
        titleInput.removeEventListener('input', handleLacunaInput); // Evita duplicados se trocar de tipo
        titleInput.addEventListener('input', handleLacunaInput);
        
        // Força atualização inicial caso já tenha texto
        handleLacunaInput({ target: titleInput });
    }

    window.insertLacunaText = function(qId) {
        const input = document.querySelector(`.question-block[data-q-id="${qId}"] .q-titulo`);
        const cursorPos = input.selectionStart;
        const textBefore = input.value.substring(0, cursorPos);
        const textAfter = input.value.substring(cursorPos);
        
        // Verifica limite de 3
        const match = input.value.match(/\[lacuna\]/g);
        if (match && match.length >= 3) {
            alert('Máximo de 3 lacunas por pergunta.');
            return;
        }

        input.value = textBefore + '[lacuna]' + textAfter;
        input.focus();
        
        // Atualiza campos
        handleLacunaInput({ target: input });
    };

    function handleLacunaInput(e) {
        const input = e.target;
        const block = input.closest('.question-block');
        const qId = block.dataset.qId;
        const tipoSelect = block.querySelector('.q-tipo').value;
        
        if (tipoSelect !== 'lacuna') return;

        const lacunaContainer = document.getElementById(`lacuna-answers-${qId}`);
        if (!lacunaContainer) return;

        const match = input.value.match(/\[lacuna\]/g);
        const count = match ? match.length : 0;

        // Se passar de 3, avisa mas quem bloqueia o envio é o formulário
        if (count > 3) {
            alert('Atenção: Máximo de 3 lacunas permitidas. Você precisará remover as excedentes para salvar.');
        }

        // Mantém os valores já digitados ao recriar
        const oldValues = Array.from(lacunaContainer.querySelectorAll('.lacuna-val')).map(el => el.value);

        lacunaContainer.innerHTML = '';
        
        if (count === 0) {
            lacunaContainer.innerHTML = '<span style="font-size: 13px; color:#ff3366;">Nenhuma [lacuna] encontrada no texto.</span>';
            return;
        }

        // Limita a criação de inputs até 3, mesmo se tiver mais texto, para refletir a regra
        const renderCount = Math.min(count, 3);

        for (let i = 0; i < renderCount; i++) {
            const item = document.createElement('div');
            item.className = 'lacuna-item';
            item.innerHTML = `
                <span class="lacuna-label">Resposta ${i + 1}:</span>
                <input type="text" class="form-input lacuna-val" placeholder="Palavra correta..." required maxlength="150" />
            `;
            item.querySelector('.lacuna-val').value = oldValues[i] || '';
            lacunaContainer.appendChild(item);
        }
    }

    // ==========================================
    // 5. SUBMIT DO FORMULÁRIO
    // ==========================================
    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const topicId = document.getElementById('article-topic').value;
        const titulo = document.getElementById('article-title').value.trim();
        const tamTexto = textoDoArtigo().length;

        if (tamTexto < LIMITES.textoMin) {
            alert(`O conteúdo do artigo deve ter no mínimo ${LIMITES.textoMin} caracteres (hoje tem ${tamTexto}; legendas não contam).`);
            return;
        }
        if (tamTexto > LIMITES.textoMax) {
            alert(`O conteúdo do artigo deve ter no máximo ${LIMITES.textoMax} caracteres (hoje tem ${tamTexto}).`);
            return;
        }

        // Construir Array de Perguntas
        const perguntas = [];
        const questionBlocks = document.querySelectorAll('.question-block');
        
        if (questionBlocks.length < 3) {
            alert('Você precisa adicionar no mínimo 3 perguntas de fixação para salvar o artigo.');
            return;
        }
        
        for (let block of questionBlocks) {
            const qId = block.dataset.qId;
            const qTitulo = block.querySelector('.q-titulo').value.trim();
            const qTipo = block.querySelector('.q-tipo').value;
            const qDificuldade = block.querySelector('.q-dificuldade').value;

            if (!qTitulo) {
                alert(`Preencha o título da Pergunta ${qId}.`);
                return;
            }

            let perguntaData = {
                titulo: qTitulo,
                tipo: qTipo,
                dificuldade: qDificuldade
            };

            if (qTipo === 'multipla_escolha') {
                const altsContainer = document.getElementById(`alts-container-${qId}`);
                const altTexts = altsContainer.querySelectorAll('.alt-text');
                const checkedRadio = altsContainer.querySelector(`input[type="radio"]:checked`);

                if (altTexts.length < 2) {
                    alert(`A Pergunta ${qId} precisa de no mínimo 2 alternativas.`);
                    return;
                }

                if (!checkedRadio) {
                    alert(`Selecione qual é a alternativa correta na Pergunta ${qId}.`);
                    return;
                }

                let alternativas = [];
                for (let textInput of altTexts) {
                    if (!textInput.value.trim()) {
                        alert(`Preencha todas as alternativas da Pergunta ${qId}.`);
                        return;
                    }
                    alternativas.push(textInput.value.trim());
                }

                perguntaData.alternativas = alternativas;
                perguntaData.resposta_correta = checkedRadio.value;

            } else if (qTipo === 'lacuna') {
                const match = qTitulo.match(/\[lacuna\]/g);
                const lacunasEncontradas = match ? match.length : 0;

                if (lacunasEncontradas === 0) {
                    alert(`A Pergunta ${qId} é do tipo Lacuna mas não possui '[lacuna]' no texto.`);
                    return;
                }

                if (lacunasEncontradas > 3) {
                    alert(`A Pergunta ${qId} excede o limite de 3 lacunas.`);
                    return;
                }

                const lacunaContainer = document.getElementById(`lacuna-answers-${qId}`);
                const lacunaInputs = lacunaContainer.querySelectorAll('.lacuna-val');

                if (lacunaInputs.length !== lacunasEncontradas) {
                    alert(`Erro interno: quantidade de respostas não bate com lacunas na Pergunta ${qId}.`);
                    return;
                }

                let respostasLacuna = [];
                for (let textInput of lacunaInputs) {
                    if (!textInput.value.trim()) {
                        alert(`Preencha todas as respostas das lacunas na Pergunta ${qId}.`);
                        return;
                    }
                    respostasLacuna.push(textInput.value.trim());
                }

                perguntaData.lacunas = respostasLacuna;
            }

            perguntas.push(perguntaData);
        }

        const conteudo = serializarConteudo();
        const dados = new FormData();
        dados.append('topic', topicId);
        dados.append('titulo', titulo);
        dados.append('conteudo', conteudo.html);
        dados.append('perguntas', JSON.stringify(perguntas));
        conteudo.refs.forEach(ref => {
            const info = arquivosMidia.get(ref);
            dados.append('midias[]', info.file, info.file.name);
            dados.append('midias_ref[]', ref);
        });

        const restaurarBotao = () => {
            submitBtn.disabled = false;
            submitBtn.innerText = 'Salvar Artigo';
        };
        submitBtn.disabled = true;
        submitBtn.innerText = conteudo.refs.length ? 'Enviando artigo e mídias...' : 'Salvando...';

        fetch(URL_BASE + '/api/api-create-article.php', { method: 'POST', body: dados })
        .then(res => res.json().catch(() => ({
            success: false,
            error: res.status === 413 ? 'O envio passou do limite do servidor. Use arquivos menores.'
                : res.status === 406 || res.status === 403 ? 'O servidor bloqueou o envio (filtro de segurança). Tente remover links ou trechos de código do texto.'
                : `Resposta inesperada do servidor (HTTP ${res.status}).`
        })))
        .then(data => {
            if (data.success) {
                alert(data.message || 'Artigo enviado! Ele passará por uma verificação automática e pela revisão de um administrador antes de ser publicado.');
                window.location.href = URL_BASE + '/userScreen/community.php';
            } else {
                alert('Falha ao salvar: ' + (data.error || 'Erro desconhecido.'));
                restaurarBotao();
            }
        })
        .catch(() => {
            alert('Erro de conexão ao salvar artigo.');
            restaurarBotao();
        });
    });

    // Inicia com uma pergunta por padrão
    addQuestionBlock();

    // NAVBAR FIX
    window.toggleProfileDropdown = function (e) {
        e.stopPropagation();
        document.getElementById('profile-dropdown-content').classList.toggle('show');
    };
    window.addEventListener('click', function (event) {
        var dropdown = document.getElementById('profile-dropdown-content');
        if (dropdown && dropdown.classList.contains('show') && !event.target.matches('#login-icon')) {
            dropdown.classList.remove('show');
        }
    });

})();
