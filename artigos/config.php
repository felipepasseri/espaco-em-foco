<?php
/**
 * Regras e limites dos artigos educativos (fonte única: API, telas e testes usam estas constantes).
 */

/** Caracteres VISÍVEIS do texto (sem tags, sem legendas). */
const ARTIGO_TEXTO_MIN = 500;
const ARTIGO_TEXTO_MAX = 8000;
/** Tamanho máximo do HTML gravado (a coluna é TEXT, 64 KB). */
const ARTIGO_HTML_MAX_BYTES = 60000;

const ARTIGO_TITULO_MIN = 3;
const ARTIGO_TITULO_MAX = 30;

const ARTIGO_PERGUNTAS_MIN = 3;
const ARTIGO_PERGUNTAS_MAX = 15;
const ARTIGO_PERGUNTA_TEXTO_MAX = 150;
const ARTIGO_ALTERNATIVAS_MIN = 2;
const ARTIGO_ALTERNATIVAS_MAX = 4;
const ARTIGO_LACUNAS_MAX = 3;
const ARTIGO_XP_POR_DIFICULDADE = ['facil' => 200, 'medio' => 500, 'dificil' => 720];

/** Mídias dentro do artigo. */
const ARTIGO_IMAGENS_MAX = 10;
const ARTIGO_VIDEOS_MAX = 3;
const ARTIGO_IMAGEM_MAX_BYTES = 5 * 1024 * 1024;
const ARTIGO_VIDEO_MAX_BYTES = 20 * 1024 * 1024;
const ARTIGO_LEGENDA_MAX = 200;
const ARTIGO_IMAGEM_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
const ARTIGO_VIDEO_MIMES = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];

/** Pasta pública das mídias (relativa à raiz do site; é o que fica gravado no banco). */
const ARTIGO_PASTA_MIDIA = 'img/uploads/artigos';
