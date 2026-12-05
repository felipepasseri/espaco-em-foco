<?php
/**
 * Criação de artigo: valida TUDO antes de gravar (texto, quiz e mídias), grava os arquivos
 * com nome aleatório e insere artigo + mídias + quiz + fila de moderação numa transação.
 * Se algo falhar depois de mover arquivos, eles são apagados.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/html.php';
require_once __DIR__ . '/midias.php';
require_once __DIR__ . '/../moderacao/servico.php';

/** Erro de validação com status HTTP (código da exceção) e mensagem para o usuário. */
final class ArtigoInvalidoException extends RuntimeException
{
}

final class CriacaoArtigo
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @param array $dados  campos do formulário: topic, titulo, conteudo (HTML), perguntas (JSON), midias_ref[]
     * @param array $arquivos $_FILES['midias'] (ou [])
     * @return int id do artigo criado
     */
    public function criar(string $emailAutor, array $dados, array $arquivos): int
    {
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        $tamTitulo = mb_strlen($titulo);
        if ($tamTitulo < ARTIGO_TITULO_MIN || $tamTitulo > ARTIGO_TITULO_MAX) {
            throw new ArtigoInvalidoException('O título deve ter de ' . ARTIGO_TITULO_MIN . ' a ' . ARTIGO_TITULO_MAX . ' caracteres.', 400);
        }

        $idTopico = filter_var($dados['topic'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $stmt = $this->pdo->prepare('SELECT 1 FROM topiccards WHERE id = ?');
        if (!$idTopico || !$stmt->execute([$idTopico]) || !$stmt->fetchColumn()) {
            throw new ArtigoInvalidoException('Escolha um tópico válido.', 400);
        }

        $perguntas = $this->validarPerguntas($dados['perguntas'] ?? '');
        $midias = $this->validarArquivos($arquivos, $dados['midias_ref'] ?? []);

        $html = (string) ($dados['conteudo'] ?? '');
        if (strlen($html) > ARTIGO_HTML_MAX_BYTES * 2) {
            throw new ArtigoInvalidoException('O conteúdo do artigo é grande demais.', 400);
        }
        $norm = HtmlArtigo::normalizarEntrada($html, array_keys($midias));
        $tamTexto = mb_strlen($norm['texto']);
        if ($tamTexto < ARTIGO_TEXTO_MIN || $tamTexto > ARTIGO_TEXTO_MAX) {
            throw new ArtigoInvalidoException("O texto do artigo deve ter de " . ARTIGO_TEXTO_MIN . " a " . ARTIGO_TEXTO_MAX . " caracteres (sem contar legendas). Hoje tem {$tamTexto}.", 400);
        }
        if (strlen($norm['html']) > ARTIGO_HTML_MAX_BYTES) {
            throw new ArtigoInvalidoException('O artigo tem formatação demais para ser salvo. Simplifique alguns trechos.', 400);
        }

        // Só as mídias que ficaram no texto são gravadas, na ordem em que aparecem
        $usadas = [];
        $contagem = ['imagem' => 0, 'video' => 0];
        foreach ($norm['refs'] as $ref) {
            $usadas[$ref] = $midias[$ref];
            $contagem[$midias[$ref]['tipo']]++;
        }
        if ($contagem['imagem'] > ARTIGO_IMAGENS_MAX || $contagem['video'] > ARTIGO_VIDEOS_MAX) {
            throw new ArtigoInvalidoException('Use no máximo ' . ARTIGO_IMAGENS_MAX . ' imagens e ' . ARTIGO_VIDEOS_MAX . ' vídeos por artigo.', 400);
        }

        $gravados = [];
        try {
            foreach ($usadas as $ref => $m) {
                $gravados[$ref] = artigoSalvarMidia($m['tmp'], $m['ext']);
            }

            $this->pdo->beginTransaction();
            $this->pdo->prepare("
                INSERT INTO artigo (id_topic, autor_email, titulo, conteudo, formato, avaliacao_adm)
                VALUES (?, ?, ?, '', 'html', 'Em Analise')
            ")->execute([$idTopico, $emailAutor, $titulo]);
            $idArtigo = (int) $this->pdo->lastInsertId();

            $stmtMidia = $this->pdo->prepare("
                INSERT INTO artigo_midia (id_artigo, tipo, caminho, mime, tamanho_bytes, largura, altura, legenda, ordem)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $substituir = [];
            $ordem = 0;
            foreach ($usadas as $ref => $m) {
                $legenda = $norm['legendas'][$ref] ?? '';
                $stmtMidia->execute([$idArtigo, $m['tipo'], $gravados[$ref], $m['mime'], $m['tamanho'],
                    $m['largura'], $m['altura'], $legenda !== '' ? $legenda : null, $ordem++]);
                $substituir['<figure data-ref="' . $ref . '"></figure>'] = '<figure data-midia="' . (int) $this->pdo->lastInsertId() . '"></figure>';
            }
            $this->pdo->prepare('UPDATE artigo SET conteudo = ? WHERE id = ?')
                ->execute([strtr($norm['html'], $substituir), $idArtigo]);

            $this->inserirPerguntas($idArtigo, $perguntas);

            // Entra na fila da pré-moderação na MESMA transação da criação
            (new ServicoModeracao($this->pdo))->enfileirarNovo('artigo', $idArtigo);
            $this->pdo->commit();
            return $idArtigo;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($gravados as $rel) {
                $abs = artigoCaminhoAbsolutoMidia($rel);
                if ($abs) {
                    @unlink($abs);
                }
            }
            throw $e;
        }
    }

    /** @return array<string, array> mídias válidas por ref */
    private function validarArquivos(array $arquivos, $refs): array
    {
        if (!$arquivos || !isset($arquivos['name']) || !is_array($arquivos['name'])) {
            return [];
        }
        $refs = is_array($refs) ? array_values($refs) : [];
        $midias = [];
        foreach (array_values($arquivos['name']) as $i => $nome) {
            $erro = $arquivos['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($erro === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $rotulo = '"' . mb_substr((string) $nome, 0, 60) . '"';
            if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
                throw new ArtigoInvalidoException("O arquivo {$rotulo} é maior que o permitido pelo servidor.", 413);
            }
            $tmp = (string) ($arquivos['tmp_name'][$i] ?? '');
            if ($erro !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                throw new ArtigoInvalidoException("Falha no envio do arquivo {$rotulo}.", 400);
            }
            $ref = (string) ($refs[$i] ?? '');
            if (!preg_match('/^m\d{1,3}$/', $ref) || isset($midias[$ref])) {
                throw new ArtigoInvalidoException("Referência inválida para o arquivo {$rotulo}.", 400);
            }
            $v = artigoValidarArquivoMidia($tmp);
            if (!$v['ok']) {
                throw new ArtigoInvalidoException("Arquivo {$rotulo} recusado: {$v['motivo']}.", 400);
            }
            $midias[$ref] = $v + ['tmp' => $tmp];
        }
        if (count($midias) > ARTIGO_IMAGENS_MAX + ARTIGO_VIDEOS_MAX) {
            throw new ArtigoInvalidoException('Arquivos demais neste artigo.', 400);
        }
        return $midias;
    }

    private function validarPerguntas($json): array
    {
        $lista = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($lista) || count($lista) < ARTIGO_PERGUNTAS_MIN || count($lista) > ARTIGO_PERGUNTAS_MAX) {
            throw new ArtigoInvalidoException('O quiz precisa ter de ' . ARTIGO_PERGUNTAS_MIN . ' a ' . ARTIGO_PERGUNTAS_MAX . ' perguntas.', 400);
        }
        $saida = [];
        foreach (array_values($lista) as $i => $p) {
            $n = $i + 1;
            $texto = trim((string) ($p['titulo'] ?? ''));
            if ($texto === '' || mb_strlen($texto) > ARTIGO_PERGUNTA_TEXTO_MAX) {
                throw new ArtigoInvalidoException("A pergunta {$n} deve ter de 1 a " . ARTIGO_PERGUNTA_TEXTO_MAX . ' caracteres.', 400);
            }
            $tipo = $p['tipo'] ?? '';
            $dificuldade = $p['dificuldade'] ?? '';
            if (!isset(ARTIGO_XP_POR_DIFICULDADE[$dificuldade])) {
                throw new ArtigoInvalidoException("Dificuldade inválida na pergunta {$n}.", 400);
            }
            $item = ['texto' => $texto, 'tipo' => $tipo, 'dificuldade' => $dificuldade, 'respostas' => []];

            if ($tipo === 'multipla_escolha') {
                $alts = is_array($p['alternativas'] ?? null) ? array_values($p['alternativas']) : [];
                if (count($alts) < ARTIGO_ALTERNATIVAS_MIN || count($alts) > ARTIGO_ALTERNATIVAS_MAX) {
                    throw new ArtigoInvalidoException("A pergunta {$n} precisa de " . ARTIGO_ALTERNATIVAS_MIN . ' a ' . ARTIGO_ALTERNATIVAS_MAX . ' alternativas.', 400);
                }
                $correta = filter_var($p['resposta_correta'] ?? null, FILTER_VALIDATE_INT);
                if ($correta === false || $correta < 0 || $correta >= count($alts)) {
                    throw new ArtigoInvalidoException("Marque a alternativa correta da pergunta {$n}.", 400);
                }
                foreach ($alts as $j => $alt) {
                    $alt = trim((string) $alt);
                    if ($alt === '' || mb_strlen($alt) > ARTIGO_PERGUNTA_TEXTO_MAX) {
                        throw new ArtigoInvalidoException("Preencha as alternativas da pergunta {$n} (até " . ARTIGO_PERGUNTA_TEXTO_MAX . ' caracteres).', 400);
                    }
                    $item['respostas'][] = ['texto' => $alt, 'correta' => $j === $correta];
                }
            } elseif ($tipo === 'lacuna') {
                $qtd = substr_count($texto, '[lacuna]');
                $resps = is_array($p['lacunas'] ?? null) ? array_values($p['lacunas']) : [];
                if ($qtd < 1 || $qtd > ARTIGO_LACUNAS_MAX || count($resps) !== $qtd) {
                    throw new ArtigoInvalidoException("A pergunta {$n} precisa de 1 a " . ARTIGO_LACUNAS_MAX . ' [lacuna] e uma resposta para cada uma.', 400);
                }
                foreach ($resps as $r) {
                    $r = trim((string) $r);
                    if ($r === '' || mb_strlen($r) > ARTIGO_PERGUNTA_TEXTO_MAX) {
                        throw new ArtigoInvalidoException("Preencha as respostas das lacunas da pergunta {$n}.", 400);
                    }
                    $item['respostas'][] = ['texto' => $r, 'correta' => true];
                }
            } else {
                throw new ArtigoInvalidoException("Tipo inválido na pergunta {$n}.", 400);
            }
            $saida[] = $item;
        }
        return $saida;
    }

    private function inserirPerguntas(int $idArtigo, array $perguntas): void
    {
        $stmtP = $this->pdo->prepare("
            INSERT INTO quiz_pergunta (id_artigo, texto_pergunta, tipo, dificuldade, xp_recompensa) VALUES (?, ?, ?, ?, ?)
        ");
        $stmtAlt = $this->pdo->prepare("
            INSERT INTO quiz_resposta (id_pergunta, tipo_pergunta, texto_alternativa, is_correct) VALUES (?, 'multipla_escolha', ?, ?)
        ");
        $stmtLac = $this->pdo->prepare("
            INSERT INTO quiz_resposta (id_pergunta, tipo_pergunta, resposta_lacuna, is_correct) VALUES (?, 'lacuna', ?, 1)
        ");
        foreach ($perguntas as $p) {
            $stmtP->execute([$idArtigo, $p['texto'], $p['tipo'], $p['dificuldade'], ARTIGO_XP_POR_DIFICULDADE[$p['dificuldade']]]);
            $idPergunta = (int) $this->pdo->lastInsertId();
            foreach ($p['respostas'] as $r) {
                if ($p['tipo'] === 'lacuna') {
                    $stmtLac->execute([$idPergunta, $r['texto']]);
                } else {
                    $stmtAlt->execute([$idPergunta, $r['texto'], $r['correta'] ? 1 : 0]);
                }
            }
        }
    }
}
