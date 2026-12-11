<?php
/**
 * Importa posts e páginas do WordPress antigo para data/*.json
 * e baixa as imagens de destaque convertendo para WebP 1200x675 e 640x360.
 *
 * Uso:
 *   php ferramentas/importar-wordpress.php https://vagasdeempregogv.com.br
 *   php ferramentas/importar-wordpress.php arquivo-exportado.json   (JSON {posts:[...],pages:[...]})
 *
 * Roda uma vez só, na migração. Depois disso o conteúdo vive em data/*.json.
 */

$raiz = dirname(__DIR__);
$fonte = $argv[1] ?? 'https://vagasdeempregogv.com.br';
$dominioAntigo = 'https://vagasdeempregogv.com.br';

function baixar(string $url): string {
    $ctx = stream_context_create(['http' => ['timeout' => 60, 'header' => "User-Agent: Mozilla/5.0 migrador\r\n"]]);
    $d = @file_get_contents($url, false, $ctx);
    if ($d === false) { fwrite(STDERR, "Falha ao baixar $url\n"); exit(1); }
    return $d;
}

if (preg_match('#^https?://#', $fonte)) {
    $posts = json_decode(baixar(rtrim($fonte, '/') . '/wp-json/wp/v2/posts?per_page=100&_embed=wp:featuredmedia,wp:term'), true);
    $pages = json_decode(baixar(rtrim($fonte, '/') . '/wp-json/wp/v2/pages?per_page=100&_embed=wp:featuredmedia'), true);
    $norm = function ($p) {
        $m = $p['_embedded']['wp:featuredmedia'][0] ?? null;
        return [
            'id' => $p['id'], 'type' => $p['type'], 'slug' => $p['slug'],
            'date' => $p['date'], 'modified' => $p['modified'],
            'title' => $p['title']['rendered'], 'excerpt' => $p['excerpt']['rendered'],
            'img' => $m ? ['url' => $m['source_url'], 'alt' => $m['alt_text'] ?? ''] : null,
            'terms' => array_map(fn($t) => ['tax' => $t['taxonomy'], 'slug' => $t['slug'], 'name' => $t['name']],
                array_merge(...($p['_embedded']['wp:term'] ?? [[]]))),
            'content' => $p['content']['rendered'],
        ];
    };
    $dados = ['posts' => array_map($norm, $posts), 'pages' => array_map($norm, $pages)];
} else {
    $dados = json_decode(file_get_contents($fonte), true);
}

/* ---------- limpeza do HTML do Gutenberg / Rank Math ---------- */
function texto(string $html): string {
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function limpar(string $html, string $titulo, string $resumo, string $dominioAntigo, array &$faq): string {
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $doc = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="raiz">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    $raiz = $doc->getElementById('raiz');

    // Índice do Rank Math (geramos o nosso), figuras (a imagem de destaque vai no topo do template)
    foreach ($xp->query('//*[@id="rank-math-toc"] | //figure[contains(@class,"wp-block-image")] | //p[normalize-space(.)=""]') as $n) {
        $n->parentNode->removeChild($n);
    }
    // FAQ do Rank Math -> h3 + p (e guarda para o JSON-LD FAQPage)
    foreach ($xp->query('//*[@id="rank-math-faq"]') as $bloco) {
        $novo = $doc->createDocumentFragment();
        foreach ($xp->query('.//*[contains(@class,"rank-math-list-item")]', $bloco) as $item) {
            $q = $xp->query('.//*[contains(@class,"rank-math-question")]', $item)->item(0);
            $a = $xp->query('.//*[contains(@class,"rank-math-answer")]', $item)->item(0);
            if (!$q || !$a) continue;
            $h3 = $doc->createElement('h3'); $h3->appendChild($doc->createTextNode(texto($q->textContent)));
            $p = $doc->createElement('p'); $p->appendChild($doc->createTextNode(texto($a->textContent)));
            $novo->appendChild($h3); $novo->appendChild($p);
        }
        $bloco->parentNode->replaceChild($novo, $bloco);
    }
    // H1 dentro do conteúdo: o template já tem o H1 (título). Remove.
    foreach (iterator_to_array($xp->query('//h1')) as $h1) $h1->parentNode->removeChild($h1);
    // H4 solto vira H3
    foreach (iterator_to_array($xp->query('//h4')) as $h4) {
        $h3 = $doc->createElement('h3');
        while ($h4->firstChild) $h3->appendChild($h4->firstChild);
        $h4->parentNode->replaceChild($h3, $h4);
    }
    // Primeiro parágrafo igual ao resumo (já mostrado como linha fina)
    $primeiro = $xp->query('./p', $raiz)->item(0);
    if ($primeiro && texto($primeiro->textContent) === texto($resumo)) $raiz->removeChild($primeiro);
    // Primeiro parágrafo igual ao título
    $primeiro = $xp->query('./p', $raiz)->item(0);
    if ($primeiro && texto($primeiro->textContent) === texto($titulo)) $raiz->removeChild($primeiro);

    // Links
    foreach (iterator_to_array($xp->query('//a')) as $a) {
        $href = $a->getAttribute('href');
        if ($href === '') { // âncora sem destino: vira texto
            while ($a->firstChild) $a->parentNode->insertBefore($a->firstChild, $a);
            $a->parentNode->removeChild($a);
            continue;
        }
        $href = preg_replace('/([?&])utm_[^=&]+=[^&#]*&?/', '$1', $href);
        $href = rtrim($href, '?&');
        if (str_starts_with($href, $dominioAntigo)) {
            $href = substr($href, strlen($dominioAntigo)) ?: '/';
            $a->removeAttribute('target'); $a->removeAttribute('rel');
        } elseif (preg_match('#^https?://#', $href)) {
            $a->setAttribute('target', '_blank');
            $a->setAttribute('rel', 'noopener');
        }
        $a->setAttribute('href', $href);
    }
    // Tabelas: tira o figure do Gutenberg e envolve em div rolável
    foreach (iterator_to_array($xp->query('//figure[contains(@class,"wp-block-table")]')) as $f) {
        $div = $doc->createElement('div'); $div->setAttribute('class', 'tabela');
        while ($f->firstChild) $div->appendChild($f->firstChild);
        $f->parentNode->replaceChild($div, $f);
    }
    // Grupos do Gutenberg: desembrulha
    foreach (iterator_to_array($xp->query('//div[contains(@class,"wp-block-group")]')) as $g) {
        while ($g->firstChild) $g->parentNode->insertBefore($g->firstChild, $g);
        $g->parentNode->removeChild($g);
    }
    // Remove classes, ids e estilos do WordPress
    foreach ($xp->query('//*[@class or @id or @style]') as $el) {
        if ($el === $raiz) continue;
        if ($el->getAttribute('class') !== 'tabela') $el->removeAttribute('class');
        $el->removeAttribute('style');
        $el->removeAttribute('id');
    }
    // Separadores repetidos
    foreach (iterator_to_array($xp->query('//hr')) as $hr) $hr->parentNode->removeChild($hr);

    // FAQ: h3 seguidos de p dentro da seção "FAQ/Perguntas"
    $emFaq = false;
    foreach ($raiz->childNodes as $n) {
        if (!($n instanceof DOMElement)) continue;
        if ($n->tagName === 'h2') { $emFaq = (bool) preg_match('/FAQ|Perguntas/iu', $n->textContent); continue; }
        if (!$emFaq) continue;
        if ($n->tagName === 'h3') { $faq[] = ['q' => texto($n->textContent), 'a' => '']; }
        elseif ($n->tagName === 'p' && $faq && $faq[count($faq) - 1]['a'] === '') { $faq[count($faq) - 1]['a'] = texto($n->textContent); }
        elseif ($n->tagName === 'p' && ($b = $n->getElementsByTagName('strong')->item(0)) && str_ends_with(texto($b->textContent), '?')) {
            $q = texto($b->textContent);
            $faq[] = ['q' => $q, 'a' => trim(mb_substr(texto($n->textContent), mb_strlen($q)))];
        }
    }

    $saida = '';
    foreach ($raiz->childNodes as $n) $saida .= $doc->saveHTML($n);
    $saida = preg_replace("/\n{2,}/", "\n", $saida);
    return trim($saida);
}

/* ---------- imagens ---------- */
function imagemWebp(string $url, string $slug, string $raiz): array {
    $dir = "$raiz/public/img/posts";
    @mkdir($dir, 0777, true);
    $bin = baixar($url);
    $im = imagecreatefromstring($bin);
    if (!$im) { fwrite(STDERR, "Imagem inválida: $url\n"); exit(1); }
    $saidas = [];
    foreach ([[1200, 675], [640, 360]] as [$w, $h]) {
        $sw = imagesx($im); $sh = imagesy($im);
        // recorte central 16:9
        $alvo = $w / $h;
        if ($sw / $sh > $alvo) { $cw = (int) round($sh * $alvo); $ch = $sh; $cx = (int) (($sw - $cw) / 2); $cy = 0; }
        else { $cw = $sw; $ch = (int) round($sw / $alvo); $cx = 0; $cy = (int) (($sh - $ch) / 2); }
        $dst = imagecreatetruecolor($w, $h);
        imagecopyresampled($dst, $im, 0, 0, $cx, $cy, $w, $h, $cw, $ch);
        $arq = "$slug-{$w}.webp";
        imagewebp($dst, "$dir/$arq", 82);
        imagedestroy($dst);
        $saidas[$w] = "/img/posts/$arq";
    }
    imagedestroy($im);
    return $saidas;
}

/* ---------- categorias ---------- */
$mapaCategoria = ['uncategorized' => 'sine-anchieta-es']; // "Sem categoria" vira o silo do SINE

$posts = [];
foreach ($dados['posts'] as $p) {
    $faq = [];
    $titulo = texto($p['title']);
    $resumo = texto($p['excerpt']);
    $cats = [];
    foreach ($p['terms'] as $t) if ($t['tax'] === 'category') $cats[] = $mapaCategoria[$t['slug']] ?? $t['slug'];
    $img = $p['img'] ? imagemWebp($p['img']['url'], $p['slug'], $raiz) : null;
    $posts[] = [
        'id_wp' => $p['id'],
        'slug' => $p['slug'],
        'titulo' => $titulo,
        'linha_fina' => mb_strlen($resumo) > 220 ? '' : $resumo,
        'categoria' => $cats[0] ?? 'sine-anchieta-es',
        'publicado' => $p['date'] . '-03:00',
        'atualizado' => $p['modified'] . '-03:00',
        'imagem' => $img ? ['src' => $img[1200], 'src_640' => $img[640], 'largura' => 1200, 'altura' => 675, 'alt' => $p['img']['alt'] ?: $titulo] : null,
        'conteudo' => limpar($p['content'], $titulo, $resumo, $dominioAntigo, $faq),
        'faq' => array_values(array_filter($faq, fn($f) => $f['q'] && $f['a'])),
    ];
    echo "Post importado: {$p['slug']}\n";
}
usort($posts, fn($a, $b) => strcmp($b['publicado'], $a['publicado']));

@mkdir("$raiz/data", 0777, true);
file_put_contents("$raiz/data/posts.json", json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo count($posts) . " posts gravados em data/posts.json\n";
