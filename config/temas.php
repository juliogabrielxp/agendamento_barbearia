<?php

/*
 * Temas visuais de cada estabelecimento (coluna estabelecimentos.tema).
 *
 * As cores da interface ficam em resources/css/app.css, no bloco [data-tema="<chave>"].
 * Aqui ficam só as cores que o navegador usa fora do CSS: a barra do celular (theme-color)
 * e o fundo da tela de abertura do app instalado (manifest).
 *
 * Tema novo: uma entrada aqui + um bloco no app.css. O comando estabelecimento:tema aceita as chaves daqui.
 */
return [
    'padrao' => [
        'nome' => 'Claro (padrão)',
        'cor_do_navegador_claro' => '#f2f2f7',
        'cor_do_navegador_escuro' => '#000000',
        'cor_do_app' => '#f2f2f7',
    ],

    'preto-dourado' => [
        'nome' => 'Preto e dourado',
        // Tema sempre escuro: a mesma cor nos dois modos do aparelho
        'cor_do_navegador_claro' => '#0b0b0b',
        'cor_do_navegador_escuro' => '#0b0b0b',
        'cor_do_app' => '#0b0b0b',
    ],
];
