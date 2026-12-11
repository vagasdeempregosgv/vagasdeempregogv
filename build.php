<?php
/**
 * Gerador do site vagasdeempregogv.com.br (PHP + JSON -> HTML estático).
 *
 * Lê config/site.json e data/*.json e grava o site pronto em public/.
 * A Cloudflare Pages publica a pasta public/ (não executa PHP).
 *
 * Uso: php build.php
 */

declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');

$R = __DIR__;
$OUT = "$R/public";
$cfg = json_decode(file_get_contents("$R/config/site.json"), true, 512, JSON_THROW_ON_ERROR);
$posts = json_decode(file_get_contents("$R/data/posts.json"), true, 512, JSON_THROW_ON_ERROR);
$paginas = json_decode(file_get_contents("$R/data/paginas.json"), true, 512, JSON_THROW_ON_ERROR);
$categorias = json_decode(file_get_contents("$R/data/categorias.json"), true, 512, JSON_THROW_ON_ERROR);
$seo = is_file("$R/data/seo.json") ? json_decode(file_get_contents("$R/data/seo.json"), true, 512, JSON_THROW_ON_ERROR) : [];
$catPorSlug = array_column($categorias, null, 'slug');
$D = rtrim($cfg['dominio'], '/');

usort($posts, fn($a, $b) => strcmp($b['publicado'], $a['publicado']));
foreach ($posts as &$p) {
    $o = $seo[$p['slug']] ?? [];
    $p['titulo_seo'] = $o['titulo_seo'] ?? $p['titulo'];
    $p['og_titulo'] = $o['og_titulo'] ?? $p['titulo'];
    $p['meta_descricao'] = $o['meta_descricao'] ?? $p['linha_fina'];
    if (!empty($o['titulo'])) $p['titulo'] = $o['titulo'];
    if (isset($o['linha_fina'])) $p['linha_fina'] = $o['linha_fina'];
    if (!empty($o['categoria'])) $p['categoria'] = $o['categoria'];
    $p['url'] = '/' . $p['slug'] . '/';
}
unset($p);

/* ======================= utilidades ======================= */
function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function abs_url(string $u): string { global $D; return preg_match('#^https?://#', $u) ? $u : $D . $u; }
function data_br(string $iso): string {
    $m = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $t = strtotime($iso);
    return date('j', $t) . ' de ' . $m[(int) date('n', $t)] . ' de ' . date('Y', $t);
}
function iso(string $s): string { return date('c', strtotime($s)); }
function slugify(string $s): string {
    $s = iconv('UTF-8', 'ASCII//TRANSLIT', mb_strtolower($s));
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function gravar(string $caminho, string $conteudo): void {
    global $OUT;
    $arq = $OUT . $caminho;
    if (str_ends_with($caminho, '/')) $arq .= 'index.html';
    @mkdir(dirname($arq), 0777, true);
    file_put_contents($arq, $conteudo);
}
function jsonld(array $dados): string {
    return '<script type="application/ld+json">' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}
function palavras(string $html): int { return count(preg_split('/\s+/u', trim(strip_tags($html)), -1, PREG_SPLIT_NO_EMPTY)); }

/** Põe id nos H2 e devolve [html, índice] */
function ancorar(string $html): array {
    $indice = []; $usados = [];
    $html = preg_replace_callback('#<h2>(.*?)</h2>#s', function ($m) use (&$indice, &$usados) {
        $txt = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        $id = slugify($txt) ?: 'secao';
        $base = $id; $i = 2;
        while (isset($usados[$id])) $id = $base . '-' . $i++;
        $usados[$id] = true;
        $indice[] = ['id' => $id, 'texto' => $txt];
        return '<h2 id="' . $id . '">' . $m[1] . '</h2>';
    }, $html);
    return [$html, $indice];
}

/* ======================= blocos de layout ======================= */
function cabecalho(array $m): string {
    global $cfg;
    $titulo = e($m['titulo_seo']);
    $desc = e($m['descricao']);
    $url = e(abs_url($m['url']));
    $img = e(abs_url($m['imagem'] ?? $cfg['imagem_padrao']));
    $ogt = e($m['og_titulo'] ?? $m['titulo_seo']);
    $tipo = e($m['og_type'] ?? 'website');
    $robots = $m['robots'] ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
    $extra = $m['head_extra'] ?? '';
    $ga = $cfg['ga4_id'] ? '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($cfg['ga4_id']) . '"></script>' . "\n" : '';
    $ads = $cfg['adsense_client'] ? '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . e($cfg['adsense_client']) . '" crossorigin="anonymous"></script>' . "\n" : '';
    $gid = e($cfg['ga4_id']);
    $canon = $m['robots'] ?? null ? '' : '<link rel="canonical" href="' . $url . '">' . "\n";
    return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$titulo</title>
<meta name="description" content="$desc">
<meta name="robots" content="$robots">
$canon<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="{$cfg['nome']}">
<meta property="og:type" content="$tipo">
<meta property="og:title" content="$ogt">
<meta property="og:description" content="$desc">
<meta property="og:url" content="$url">
<meta property="og:image" content="$img">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="675">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="$ogt">
<meta name="twitter:description" content="$desc">
<meta name="twitter:image" content="$img">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/img/icone.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
<link rel="alternate" type="application/rss+xml" title="{$cfg['nome']}" href="/feed.xml">
<link rel="stylesheet" href="/assets/css/style.css">
<script>
window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500});
try{var c=localStorage.getItem('consentimento');if(c==='aceito'){gtag('consent','update',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted'});}}catch(e){}
gtag('js',new Date());if('$gid')gtag('config','$gid');
</script>
$ga$ads$extra</head>
HTML;
}

function topo(): string {
    global $cfg;
    $menu = '';
    foreach ($cfg['menu'] as $i) $menu .= '<li><a href="' . e($i['url']) . '">' . e($i['titulo']) . '</a></li>';
    return <<<HTML
<body>
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<header class="topo">
<div class="cx topo-in">
<a class="marca" href="/" aria-label="{$cfg['nome']} - página inicial"><span class="marca-ic" aria-hidden="true">GV</span><span>Vagas de Emprego <b>GV</b></span></a>
<button class="menu-bt" aria-expanded="false" aria-controls="menu" type="button">Menu</button>
<nav id="menu" class="menu" aria-label="Menu principal"><ul>$menu</ul></nav>
</div>
</header>
<main id="conteudo">
HTML;
}

function rodape(): string {
    global $cfg;
    $links = '';
    foreach ($cfg['rodape'] as $i) $links .= '<li><a href="' . e($i['url']) . '">' . e($i['titulo']) . '</a></li>';
    $ano = date('Y');
    return <<<HTML
</main>
<footer class="rodape">
<div class="cx">
<p class="rodape-marca"><strong>{$cfg['nome']}</strong> — {$cfg['slogan']}.</p>
<nav aria-label="Institucional"><ul>$links<li><button type="button" class="link-bt" data-cookies>Preferências de cookies</button></li></ul></nav>
<p class="rodape-aviso">Não cobramos nada de candidatos. Vagas podem mudar sem aviso: confirme sempre na fonte oficial.</p>
<p>© $ano {$cfg['nome']}</p>
</div>
</footer>
<div class="cookies" id="cookies" role="dialog" aria-live="polite" aria-label="Aviso de cookies" hidden>
<p>Usamos cookies para medir a audiência e exibir anúncios. Você escolhe. <a href="/politica-de-privacidade/">Saiba mais</a>.</p>
<div class="cookies-bt"><button type="button" data-consent="recusado">Recusar</button><button type="button" class="pri" data-consent="aceito">Aceitar</button></div>
</div>
<script src="/assets/js/site.js" defer></script>
</body>
</html>
HTML;
}

function migalhas(array $itens): array {
    $html = '<nav class="migalhas" aria-label="Você está em"><ol>';
    $ld = [];
    foreach ($itens as $i => [$nome, $url]) {
        $html .= $url && $i < count($itens) - 1 ? '<li><a href="' . e($url) . '">' . e($nome) . '</a></li>' : '<li aria-current="page">' . e($nome) . '</li>';
        $ld[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $nome, 'item' => abs_url($url)];
    }
    $html .= '</ol></nav>';
    return [$html, ['@type' => 'BreadcrumbList', 'itemListElement' => $ld]];
}

function cartao(array $p, bool $destaque = false): string {
    global $catPorSlug;
    $cat = $catPorSlug[$p['categoria']]['nome'] ?? '';
    $img = '';
    if ($p['imagem']) {
        $load = $destaque ? 'fetchpriority="high"' : 'loading="lazy"';
        $img = '<a class="cartao-img" href="' . e($p['url']) . '" tabindex="-1" aria-hidden="true"><img src="' . e($p['imagem']['src_640']) . '" srcset="' . e($p['imagem']['src_640']) . ' 640w, ' . e($p['imagem']['src']) . ' 1200w" sizes="(max-width: 700px) 100vw, 400px" width="640" height="360" alt="' . e($p['imagem']['alt']) . '" ' . $load . ' decoding="async"></a>';
    }
    return '<article class="cartao' . ($destaque ? ' destaque' : '') . '">' . $img .
        '<div class="cartao-tx"><p class="chapeu">' . e($cat) . '</p><h3><a href="' . e($p['url']) . '">' . e($p['titulo']) . '</a></h3>' .
        ($p['linha_fina'] ? '<p>' . e($p['linha_fina']) . '</p>' : '') .
        '<p class="meta"><time datetime="' . e(iso($p['publicado'])) . '">' . data_br($p['publicado']) . '</time></p></div></article>';
}

function org(): array {
    global $cfg;
    return ['@type' => 'Organization', '@id' => abs_url('/#organizacao'), 'name' => $cfg['nome'], 'url' => abs_url('/'),
        'logo' => ['@type' => 'ImageObject', 'url' => abs_url($cfg['logo']), 'width' => 512, 'height' => 512],
        'email' => $cfg['email_contato']];
}

/* ======================= limpeza da saída ======================= */
if (is_dir($OUT)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($OUT, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($OUT));
        if (preg_match('#^/(assets|img)(/|$)|^/favicon\.ico$#', $rel)) continue; // arquivos fixos
        $f->isDir() ? @rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}

/* ======================= POSTS ======================= */
foreach ($posts as $i => $p) {
    $cat = $catPorSlug[$p['categoria']];
    [$corpo, $indice] = ancorar($p['conteudo']);
    $noticia = $p['categoria'] === 'noticias-da-grande-vitoria';
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$cat['nome'], '/categoria/' . $cat['slug'] . '/'], [$p['titulo'], $p['url']]]);

    $toc = '';
    if (count($indice) >= 3) {
        $toc = '<details class="indice" open><summary>Neste artigo</summary><ol>';
        foreach ($indice as $h) $toc .= '<li><a href="#' . $h['id'] . '">' . e($h['texto']) . '</a></li>';
        $toc .= '</ol></details>';
    }
    $img = '';
    if ($p['imagem']) {
        $img = '<figure class="capa"><img src="' . e($p['imagem']['src']) . '" srcset="' . e($p['imagem']['src_640']) . ' 640w, ' . e($p['imagem']['src']) . ' 1200w" sizes="(max-width: 820px) 100vw, 780px" width="1200" height="675" alt="' . e($p['imagem']['alt']) . '" fetchpriority="high" decoding="async"></figure>';
    }
    $atualizado = substr($p['atualizado'], 0, 10) !== substr($p['publicado'], 0, 10)
        ? ' · Atualizado em <time datetime="' . e(iso($p['atualizado'])) . '">' . data_br($p['atualizado']) . '</time>' : '';

    // relacionados: mesma categoria primeiro
    $rel = array_values(array_filter($posts, fn($o) => $o['slug'] !== $p['slug']));
    usort($rel, fn($a, $b) => ($b['categoria'] === $p['categoria']) <=> ($a['categoria'] === $p['categoria']) ?: strcmp($b['publicado'], $a['publicado']));
    $relHtml = '';
    foreach (array_slice($rel, 0, 3) as $o) $relHtml .= cartao($o);

    $autor = $GLOBALS['cfg']['autor_padrao'];
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        org(),
        ['@type' => 'WebSite', '@id' => abs_url('/#site'), 'url' => abs_url('/'), 'name' => $cfg['nome'], 'inLanguage' => 'pt-BR', 'publisher' => ['@id' => abs_url('/#organizacao')]],
        array_filter([
            '@type' => $noticia ? 'NewsArticle' : 'Article',
            '@id' => abs_url($p['url']) . '#artigo',
            'headline' => mb_substr($p['titulo'], 0, 110),
            'description' => $p['meta_descricao'],
            'image' => $p['imagem'] ? [abs_url($p['imagem']['src'])] : null,
            'datePublished' => iso($p['publicado']),
            'dateModified' => iso($p['atualizado']),
            'author' => ['@type' => 'Organization', 'name' => $autor['nome'], 'url' => abs_url($autor['url'])],
            'publisher' => ['@id' => abs_url('/#organizacao')],
            'mainEntityOfPage' => abs_url($p['url']),
            'articleSection' => $cat['nome'],
            'wordCount' => palavras($p['conteudo']),
            'inLanguage' => 'pt-BR',
        ]),
        $migLd,
    ]];
    if (count($p['faq']) >= 2) {
        $ld['@graph'][] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $p['faq'])];
    }

    $html = cabecalho([
        'titulo_seo' => $p['titulo_seo'], 'og_titulo' => $p['og_titulo'], 'descricao' => $p['meta_descricao'],
        'url' => $p['url'], 'imagem' => $p['imagem']['src'] ?? null, 'og_type' => 'article',
        'head_extra' => '<meta property="article:published_time" content="' . e(iso($p['publicado'])) . '">' . "\n" .
            '<meta property="article:modified_time" content="' . e(iso($p['atualizado'])) . '">' . "\n" .
            '<meta property="article:section" content="' . e($cat['nome']) . '">' . "\n" . jsonld($ld),
    ]) . topo() . '<div class="cx estreito">' . $migHtml . '<article class="materia">
<header class="materia-cab"><p class="chapeu"><a href="/categoria/' . e($cat['slug']) . '/">' . e($cat['nome']) . '</a></p>
<h1>' . e($p['titulo']) . '</h1>' .
        ($p['linha_fina'] ? '<p class="linha-fina">' . e($p['linha_fina']) . '</p>' : '') .
        '<p class="byline">Por <a href="' . e($autor['url']) . '">' . e($autor['nome']) . '</a> · Publicado em <time datetime="' . e(iso($p['publicado'])) . '">' . data_br($p['publicado']) . '</time>' . $atualizado . '</p></header>' .
        $img . $toc . '<div class="texto">' . $corpo . '</div>
<aside class="autor"><p><strong>' . e($autor['nome']) . '</strong> — ' . e($autor['descricao']) . ' <a href="/politica-editorial/">Nossa política editorial</a>.</p></aside>
</article>
<section class="relacionados" aria-labelledby="rel-t"><h2 id="rel-t">Leia também</h2><div class="grade">' . $relHtml . '</div></section>
</div>' . rodape();
    gravar($p['url'], $html);
}

/* ======================= HOME ======================= */
$recentes = '';
foreach ($posts as $i => $p) $recentes .= cartao($p, $i === 0);
$catsHtml = '';
foreach ($categorias as $c) {
    $n = count(array_filter($posts, fn($p) => $p['categoria'] === $c['slug']));
    $catsHtml .= '<li><a href="/categoria/' . e($c['slug']) . '/"><strong>' . e($c['nome']) . '</strong><span>' . $n . ' ' . ($n === 1 ? 'publicação' : 'publicações') . '</span></a></li>';
}
$ldHome = ['@context' => 'https://schema.org', '@graph' => [
    org(),
    ['@type' => 'WebSite', '@id' => abs_url('/#site'), 'url' => abs_url('/'), 'name' => $cfg['nome'], 'description' => $cfg['descricao'], 'inLanguage' => 'pt-BR', 'publisher' => ['@id' => abs_url('/#organizacao')]],
    ['@type' => 'ItemList', 'itemListElement' => array_map(fn($i, $p) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => abs_url($p['url']), 'name' => $p['titulo']], array_keys($posts), $posts)],
]];
$home = $seo['__home'] ?? [];
gravar('/', cabecalho([
    'titulo_seo' => $home['titulo_seo'] ?? $cfg['nome'], 'og_titulo' => $home['og_titulo'] ?? $cfg['nome'],
    'descricao' => $home['meta_descricao'] ?? $cfg['descricao'], 'url' => '/', 'head_extra' => jsonld($ldHome),
]) . topo() . '<div class="cx">
<section class="abre"><h1>Vagas de emprego na Grande Vitória e no litoral sul do ES</h1>
<p>Listas do SINE, concursos e notícias de trabalho para quem mora em Guarapari, Anchieta, Piúma e na Grande Vitória, sempre com link para a fonte oficial e sem cobrar nada do candidato.</p>
<p class="abre-bt"><a class="bt" href="/vagas-de-emprego/">Ver todas as vagas</a> <a class="bt sec" href="/vagas-de-emprego-atualizada/">Sou empresa: cadastrar vaga</a></p></section>
<section aria-labelledby="ult"><h2 id="ult">Últimas vagas e notícias</h2><div class="grade">' . $recentes . '</div></section>
<section aria-labelledby="cats"><h2 id="cats">Navegue por assunto</h2><ul class="cats">' . $catsHtml . '</ul></section>
</div>' . rodape());

/* ======================= CATEGORIAS ======================= */
foreach ($categorias as $c) {
    $lista = array_values(array_filter($posts, fn($p) => $p['categoria'] === $c['slug']));
    $url = '/categoria/' . $c['slug'] . '/';
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$c['nome'], $url]]);
    $cards = '';
    foreach ($lista as $p) $cards .= cartao($p);
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'CollectionPage', 'url' => abs_url($url), 'name' => $c['nome'], 'description' => $c['meta_descricao'], 'isPartOf' => ['@id' => abs_url('/#site')], 'inLanguage' => 'pt-BR'],
        $migLd,
    ]];
    gravar($url, cabecalho([
        'titulo_seo' => $c['titulo_seo'], 'og_titulo' => $c['og_titulo'], 'descricao' => $c['meta_descricao'], 'url' => $url,
        'imagem' => $lista[0]['imagem']['src'] ?? null, 'head_extra' => jsonld($ld),
    ]) . topo() . '<div class="cx">' . $migHtml . '<header class="cat-cab"><h1>' . e($c['nome']) . '</h1><p>' . e($c['intro']) . '</p></header>
<div class="grade">' . ($cards ?: '<p>Ainda não há publicações nesta seção.</p>') . '</div></div>' . rodape());
}

/* ======================= PÁGINAS ======================= */
foreach ($paginas as $pg) {
    $url = '/' . $pg['slug'] . '/';
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$pg['titulo'], $url]]);
    $lista = '';
    if ($pg['lista_posts']) {
        foreach ($posts as $p) $lista .= cartao($p);
        $lista = '<section aria-labelledby="lista-t"><h2 id="lista-t">Vagas e oportunidades publicadas</h2><div class="grade">' . $lista . '</div></section>';
    }
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => in_array($pg['slug'], ['sobre']) ? 'AboutPage' : ($pg['slug'] === 'contato' ? 'ContactPage' : 'WebPage'), 'url' => abs_url($url), 'name' => $pg['titulo'], 'description' => $pg['meta_descricao'], 'isPartOf' => ['@id' => abs_url('/#site')], 'inLanguage' => 'pt-BR'],
        $migLd,
    ]];
    [$corpo] = ancorar($pg['conteudo']);
    gravar($url, cabecalho([
        'titulo_seo' => $pg['titulo_seo'], 'og_titulo' => $pg['og_titulo'], 'descricao' => $pg['meta_descricao'], 'url' => $url, 'head_extra' => jsonld($ld),
    ]) . topo() . '<div class="cx' . ($pg['lista_posts'] ? '' : ' estreito') . '">' . $migHtml . '<article class="materia"><header class="materia-cab"><h1>' . e($pg['titulo']) . '</h1></header><div class="texto">' . $corpo . '</div></article>' . $lista . '</div>' . rodape());
}

/* ======================= 404 ======================= */
$sug = '';
foreach (array_slice($posts, 0, 3) as $p) $sug .= cartao($p);
file_put_contents("$OUT/404.html", cabecalho([
    'titulo_seo' => 'Página não encontrada | ' . $cfg['nome'], 'descricao' => 'A página que você procurou não existe ou mudou de endereço.',
    'url' => '/404.html', 'robots' => 'noindex, follow',
]) . topo() . '<div class="cx"><section class="abre"><h1>Página não encontrada</h1><p>O endereço pode ter mudado ou a vaga já foi retirada. Veja as publicações mais recentes ou volte para a <a href="/">página inicial</a>.</p></section><div class="grade">' . $sug . '</div></div>' . rodape());

/* ======================= SITEMAPS, ROBOTS, LLMS, RSS ======================= */
$ultimaMod = max(array_map(fn($p) => $p['atualizado'], $posts));
$urls = [['/', $ultimaMod]];
foreach ($categorias as $c) {
    $m = array_map(fn($p) => $p['atualizado'], array_filter($posts, fn($p) => $p['categoria'] === $c['slug']));
    $urls[] = ['/categoria/' . $c['slug'] . '/', $m ? max($m) : null];
}
foreach ($paginas as $pg) $urls[] = ['/' . $pg['slug'] . '/', $pg['slug'] === 'vagas-de-emprego' ? $ultimaMod : null];
$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($urls as [$u, $lm]) $xml .= '<url><loc>' . e(abs_url($u)) . '</loc>' . ($lm ? '<lastmod>' . iso($lm) . '</lastmod>' : '') . "</url>\n";
foreach ($posts as $p) {
    $xml .= '<url><loc>' . e(abs_url($p['url'])) . '</loc><lastmod>' . iso($p['atualizado']) . '</lastmod>' .
        ($p['imagem'] ? '<image:image><image:loc>' . e(abs_url($p['imagem']['src'])) . '</image:loc></image:image>' : '') . "</url>\n";
}
file_put_contents("$OUT/sitemap.xml", $xml . "</urlset>\n");

// News sitemap: só matérias das últimas 48 h
$news = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
foreach ($posts as $p) {
    if (strtotime($p['publicado']) < time() - 48 * 3600) continue;
    $news .= '<url><loc>' . e(abs_url($p['url'])) . '</loc><news:news><news:publication><news:name>' . e($cfg['nome']) . '</news:name><news:language>pt</news:language></news:publication><news:publication_date>' . iso($p['publicado']) . '</news:publication_date><news:title>' . e($p['titulo']) . "</news:title></news:news></url>\n";
}
file_put_contents("$OUT/news-sitemap.xml", $news . "</urlset>\n");

file_put_contents("$OUT/robots.txt", "User-agent: *\nAllow: /\n\n# Buscadores de IA liberados (citação e respostas)\nUser-agent: Google-Extended\nAllow: /\n\nUser-agent: OAI-SearchBot\nAllow: /\n\nUser-agent: GPTBot\nAllow: /\n\nUser-agent: ChatGPT-User\nAllow: /\n\nUser-agent: ClaudeBot\nAllow: /\n\nUser-agent: Claude-SearchBot\nAllow: /\n\nUser-agent: PerplexityBot\nAllow: /\n\nUser-agent: Bingbot\nAllow: /\n\nSitemap: $D/sitemap.xml\nSitemap: $D/news-sitemap.xml\n");

$llms = "# {$cfg['nome']}\n\n> {$cfg['descricao']}\n\nSite de vagas de emprego e notícias de trabalho do Espírito Santo, com foco em Grande Vitória, Guarapari, Anchieta e Piúma. Toda matéria traz link para a fonte oficial (SINE, prefeituras, órgãos públicos). Não cobramos nada de candidatos.\n\nContato: {$cfg['email_contato']}\n\n## Seções\n\n- [Vagas de emprego]($D/vagas-de-emprego/): todas as vagas e oportunidades publicadas\n";
foreach ($categorias as $c) $llms .= "- [{$c['nome']}]($D/categoria/{$c['slug']}/): " . $c['meta_descricao'] . "\n";
$llms .= "\n## Publicações\n\n";
foreach ($posts as $p) $llms .= "- [{$p['titulo']}]($D{$p['url']}): {$p['meta_descricao']}\n";
$llms .= "\n## Institucional\n\n";
foreach ($paginas as $pg) if (!$pg['lista_posts'] && $pg['slug'] !== 'vagas-de-emprego-atualizada') $llms .= "- [{$pg['titulo']}]($D/{$pg['slug']}/)\n";
file_put_contents("$OUT/llms.txt", $llms);

$rss = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>' . e($cfg['nome']) . '</title><link>' . $D . '/</link><description>' . e($cfg['descricao']) . '</description><language>pt-BR</language><atom:link href="' . $D . '/feed.xml" rel="self" type="application/rss+xml"/>' . "\n";
foreach (array_slice($posts, 0, 20) as $p) {
    $rss .= '<item><title>' . e($p['titulo']) . '</title><link>' . e(abs_url($p['url'])) . '</link><guid>' . e(abs_url($p['url'])) . '</guid><pubDate>' . date(DATE_RSS, strtotime($p['publicado'])) . '</pubDate><description>' . e($p['meta_descricao']) . "</description></item>\n";
}
file_put_contents("$OUT/feed.xml", $rss . "</channel></rss>\n");

if ($cfg['adsense_client']) {
    $pub = preg_replace('/^ca-/', '', $cfg['adsense_client']);
    file_put_contents("$OUT/ads.txt", "google.com, $pub, DIRECT, f08c47fec0942fa0\n");
}

/* ======================= Cloudflare Pages: redirecionamentos e cabeçalhos ======================= */
$redir = "# Endereços antigos do WordPress\n/category/uncategorized/ /categoria/sine-anchieta-es/ 301\n/category/:slug/ /categoria/:slug/ 301\n/emprego/ /vagas-de-emprego/ 301\n/sample-page/ / 301\n/feed/ /feed.xml 301\n/sitemap_index.xml /sitemap.xml 301\n/post-sitemap.xml /sitemap.xml 301\n/page-sitemap.xml /sitemap.xml 301\n/category-sitemap.xml /sitemap.xml 301\n/author/* /sobre/ 301\n";
file_put_contents("$OUT/_redirects", $redir);

file_put_contents("$OUT/_headers", <<<TXT
/*
  X-Content-Type-Options: nosniff
  Referrer-Policy: strict-origin-when-cross-origin
  X-Frame-Options: SAMEORIGIN
  Permissions-Policy: camera=(), microphone=(), geolocation=()
  Strict-Transport-Security: max-age=31536000; includeSubDomains

/assets/*
  Cache-Control: public, max-age=31536000, immutable

/img/*
  Cache-Control: public, max-age=2592000

/*.xml
  Cache-Control: public, max-age=600

TXT);

$total = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($OUT, FilesystemIterator::SKIP_DOTS)) as $f) $total++;
echo "Site gerado em public/: " . count($posts) . " posts, " . count($categorias) . " categorias, " . count($paginas) . " páginas, $total arquivos.\n";
