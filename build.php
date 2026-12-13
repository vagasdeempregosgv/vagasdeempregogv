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
$autores = array_column(json_decode(file_get_contents("$R/data/autores.json"), true, 512, JSON_THROW_ON_ERROR), null, 'slug');
$maisAcessadas = is_file("$R/data/mais-acessadas.json") ? json_decode(file_get_contents("$R/data/mais-acessadas.json"), true) : [];
$D = rtrim($cfg['dominio'], '/');
$VER = substr(md5((string) @file_get_contents("$R/public/assets/css/style.css") . (string) @file_get_contents("$R/public/assets/js/site.js")), 0, 8);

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
    $p['autor'] = $p['autor'] ?? $cfg['autor_padrao'];
    $p['tipo'] = $p['tipo'] ?? 'guia';
}
unset($p);
$postPorSlug = array_column($posts, null, 'slug');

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

/** Converte o HTML das matérias (subconjunto simples) em Markdown */
function md(string $html): string {
    $html = preg_replace('#<div class="tabela">(.*?)</div>#s', '$1', $html);
    $html = preg_replace_callback('#<table>(.*?)</table>#s', function ($m) {
        preg_match_all('#<tr>(.*?)</tr>#s', $m[1], $rows);
        $out = []; $i = 0;
        foreach ($rows[1] as $r) {
            preg_match_all('#<t[hd]>(.*?)</t[hd]>#s', $r, $c);
            $cel = array_map(fn($x) => trim(str_replace('|', '/', md_inline($x))), $c[1]);
            $out[] = '| ' . implode(' | ', $cel) . ' |';
            if ($i++ === 0) $out[] = '|' . str_repeat(' --- |', count($cel));
        }
        return "\n\n" . implode("\n", $out) . "\n\n";
    }, $html);
    $html = preg_replace_callback('#<(ul|ol)>(.*?)</\1>#s', function ($m) {
        preg_match_all('#<li>(.*?)</li>#s', $m[2], $li); $n = 1; $out = '';
        foreach ($li[1] as $x) $out .= ($m[1] === 'ol' ? ($n++) . '. ' : '- ') . trim(md_inline($x)) . "\n";
        return "\n\n" . $out . "\n";
    }, $html);
    $html = preg_replace_callback('#<h2[^>]*>(.*?)</h2>#s', fn($m) => "\n\n## " . trim(md_inline($m[1])) . "\n\n", $html);
    $html = preg_replace_callback('#<h3[^>]*>(.*?)</h3>#s', fn($m) => "\n\n### " . trim(md_inline($m[1])) . "\n\n", $html);
    $html = preg_replace_callback('#<p[^>]*>(.*?)</p>#s', fn($m) => "\n\n" . trim(md_inline($m[1])) . "\n\n", $html);
    $txt = trim(preg_replace("/\n{3,}/", "\n\n", md_inline($html)));
    return $txt;
}
function md_inline(string $h): string {
    global $D;
    $h = preg_replace_callback('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#s', fn($m) => '[' . strip_tags($m[2]) . '](' . (str_starts_with($m[1], '/') ? $D . $m[1] : $m[1]) . ')', $h);
    $h = preg_replace('#<(strong|b)>(.*?)</\1>#s', '**$2**', $h);
    $h = preg_replace('#<(em|i)>(.*?)</\1>#s', '*$2*', $h);
    $h = preg_replace('#<br\s*/?>#', "  \n", $h);
    return html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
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
<link rel="preload" href="/assets/fonts/public-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/bricolage-grotesque-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/style.css?v={$GLOBALS['VER']}">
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
<a class="marca" href="/" aria-label="{$cfg['nome']}, página inicial"><span class="marca-ic" aria-hidden="true">GV</span><span class="marca-tx"><span>Vagas de Emprego <b>GV</b></span><small>Grande Vitória e litoral sul</small></span></a>
<button class="menu-bt" aria-expanded="false" aria-controls="menu" type="button">Menu</button>
<nav id="menu" class="menu" aria-label="Menu principal"><ul>$menu</ul></nav>
</div>
<div class="faixa" aria-hidden="true"><i></i><i></i><i></i></div>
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
<p class="rodape-aviso">Site jornalístico independente, sem vínculo com o Sine, prefeituras ou governos. Não cobramos nada de candidatos. Vagas podem mudar sem aviso: confirme sempre na fonte oficial.</p>
<p>© $ano {$cfg['nome']}</p>
</div>
</footer>
<div class="cookies" id="cookies" role="dialog" aria-live="polite" aria-label="Aviso de cookies" hidden>
<p>Usamos cookies para medir a audiência e exibir anúncios. Você escolhe. <a href="/politica-de-privacidade/">Saiba mais</a>.</p>
<div class="cookies-bt"><button type="button" data-consent="recusado">Recusar</button><button type="button" class="pri" data-consent="aceito">Aceitar</button></div>
</div>
<script src="/assets/js/site.js?v={$GLOBALS['VER']}" defer></script>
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

function icone(string $n): string {
    $p = [
        'linkedin' => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5v.01"/>',
        'youtube' => '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="M10 9.2v5.6l4.8-2.8z" fill="currentColor"/>',
        'x' => '<path d="M4 4l16 16M20 4L4 20"/>',
        'site' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.8 3 2.8 15 0 18M12 3c-2.8 3-2.8 15 0 18"/>',
        'email' => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M4 7l8 6 8-6"/>',
    ][$n] ?? '';
    return '<svg class="ic" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Cartão pequeno da barra lateral: miniatura + título + data */
function mini(array $p, string $data): string {
    $img = $p['imagem'] ? '<img src="' . e($p['imagem']['src_640']) . '" width="96" height="54" alt="" loading="lazy" decoding="async">' : '';
    return '<li class="mini"><a href="' . e($p['url']) . '">' . $img . '<span><strong>' . e($p['titulo']) . '</strong><time datetime="' . e(iso($data)) . '">' . data_br($data) . '</time></span></a></li>';
}

/** Barra lateral: anúncio (quando houver AdSense), últimas notícias, últimas atualizações e mais acessadas */
function lateral(string $atual = ''): string {
    global $posts, $cfg, $postPorSlug, $maisAcessadas;
    $outros = array_values(array_filter($posts, fn($p) => $p['slug'] !== $atual));
    $html = '<aside class="lateral" aria-label="Barra lateral">';
    if ($cfg['adsense_client'] && !empty($cfg['adsense_slots']['lateral'])) {
        $html .= '<div class="anuncio" aria-label="Publicidade"><p class="anuncio-rot">Publicidade</p><ins class="adsbygoogle" style="display:block" data-ad-client="' . e($cfg['adsense_client']) . '" data-ad-slot="' . e($cfg['adsense_slots']['lateral']) . '" data-ad-format="auto" data-full-width-responsive="true"></ins><script>(adsbygoogle=window.adsbygoogle||[]).push({});</script></div>';
    }
    $noticias = array_slice($outros, 0, 4);
    if ($noticias) {
        $html .= '<section class="bloco"><h2>Últimas notícias</h2><ul>';
        foreach ($noticias as $p) $html .= mini($p, $p['publicado']);
        $html .= '</ul></section>';
    }
    $atual_ = $outros;
    usort($atual_, fn($a, $b) => strcmp($b['atualizado'], $a['atualizado']));
    $atual_ = array_slice($atual_, 0, 4);
    if ($atual_) {
        $html .= '<section class="bloco"><h2>Últimas atualizações</h2><ul>';
        foreach ($atual_ as $p) $html .= mini($p, $p['atualizado']);
        $html .= '</ul></section>';
    }
    // "Mais acessadas" só aparece com dados reais (data/mais-acessadas.json, vindo do Analytics)
    $mais = array_values(array_filter(array_map(fn($s) => $postPorSlug[$s] ?? null, $maisAcessadas), fn($p) => $p && $p['slug'] !== $atual));
    $titulo = 'Mais acessadas';
    if (!$mais) { $mais = array_values(array_filter($outros, fn($p) => $p['tipo'] === 'guia')); $titulo = 'Guias essenciais'; }
    if ($mais) {
        $html .= '<section class="bloco"><h2>' . $titulo . '</h2><ul>';
        foreach (array_slice($mais, 0, 4) as $p) $html .= mini($p, $p['atualizado']);
        $html .= '</ul></section>';
    }
    $html .= '<section class="bloco bloco-cta"><h2>Sua empresa está contratando?</h2><p>Divulgue a vaga gratuitamente para candidatos da Grande Vitória e do litoral sul do ES.</p><a class="bt" href="/vagas-de-emprego-atualizada/">Cadastrar vaga</a></section>';
    return $html . '</aside>';
}

function pessoa(array $a): array {
    return ['@type' => 'Person', '@id' => abs_url('/autor/' . $a['slug'] . '/#pessoa'), 'name' => $a['nome'], 'url' => abs_url('/autor/' . $a['slug'] . '/'),
        'jobTitle' => $a['cargo'], 'email' => $a['email'], 'description' => $a['bio'], 'knowsAbout' => $a['assuntos'],
        'worksFor' => ['@id' => abs_url('/#organizacao')],
        'image' => ['@type' => 'ImageObject', 'url' => abs_url($a['foto']), 'width' => 400, 'height' => 400],
        'nationality' => 'Brasil', 'homeLocation' => ['@type' => 'Place', 'name' => 'Espírito Santo, Brasil']] + ['sameAs' => array_merge(array_column($a['redes'], 'url'), $a['perfis'])];
}

function caixaAutor(array $a): string {
    $redes = '';
    foreach ($a['redes'] as $r) $redes .= '<a class="rede" href="' . e($r['url']) . '" target="_blank" rel="noopener me" aria-label="' . e($a['nome'] . ' no ' . $r['nome']) . '">' . icone($r['icone']) . '</a>';
    return '<aside class="autor-caixa" aria-label="Sobre o autor">
<img class="av av-80" src="' . e($a['foto_pequena']) . '" width="80" height="80" alt="Foto de ' . e($a['nome']) . '" loading="lazy" decoding="async">
<div class="autor-caixa-tx"><p class="autor-caixa-rot">Escrito por</p><p class="autor-nome"><a href="/autor/' . e($a['slug']) . '/">' . e($a['nome']) . '</a></p><p class="autor-cargo">' . e($a['cargo']) . '</p><p class="autor-bio">' . e($a['bio']) . '</p>
<div class="autor-acoes"><a class="bt bt-sec bt-peq" href="/autor/' . e($a['slug']) . '/">Ver perfil completo</a><span class="redes">' . $redes . '<a class="rede" href="mailto:' . e($a['email']) . '" aria-label="Enviar e-mail para ' . e($a['nome']) . '">' . icone('email') . '</a></span></div></div></aside>';
}

function org(): array {
    global $cfg;
    return ['@type' => 'Organization', '@id' => abs_url('/#organizacao'), 'name' => $cfg['nome'], 'url' => abs_url('/'),
        'logo' => ['@type' => 'ImageObject', 'url' => abs_url($cfg['logo']), 'width' => 512, 'height' => 512],
        'email' => $cfg['email_contato'], 'foundingDate' => $cfg['fundacao'] ?? null, 'founder' => ['@id' => abs_url('/autor/raimundo-oliveira/#pessoa')]];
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
    $autor = $autores[$p['autor']];
    $noticia = $p['tipo'] === 'noticia';
    [$corpo, $indice] = ancorar($p['conteudo']);
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$cat['nome'], '/categoria/' . $cat['slug'] . '/'], [$p['titulo'], $p['url']]]);

    // Resumo rápido (2 a 3 linhas em negrito), logo após a linha fina
    $resumo = '';
    if (!empty($p['resumo'])) {
        $resumo = '<div class="resumo" role="note"><p class="resumo-rot">Resumo rápido</p><ul>';
        foreach ($p['resumo'] as $r) $resumo .= '<li><strong>' . $r . '</strong></li>';
        $resumo .= '</ul></div>';
    }
    $img = '';
    if ($p['imagem']) {
        $img = '<figure class="capa"><img src="' . e($p['imagem']['src']) . '" srcset="' . e($p['imagem']['src_640']) . ' 640w, ' . e($p['imagem']['src']) . ' 1200w" sizes="(max-width: 820px) 100vw, 760px" width="1200" height="675" alt="' . e($p['imagem']['alt']) . '" fetchpriority="high" decoding="async">' .
            (!empty($p['imagem']['credito']) ? '<figcaption>' . e($p['imagem']['credito']) . '</figcaption>' : '') . '</figure>';
    }
    // Notícia: lead com dataline. Guia/artigo: introdução + índice.
    $abertura = '';
    if ($noticia && !empty($p['lead'])) {
        $abertura = '<p class="lead"><span class="dataline">' . e($p['dataline'] ?? '') . '</span> ' . $p['lead'] . '</p>';
    } elseif (!$noticia && !empty($p['introducao'])) {
        $abertura = '<div class="intro">' . $p['introducao'] . '</div>';
    }
    $toc = '';
    if (!$noticia && count($indice) >= 3) {
        $toc = '<nav class="indice" aria-label="Índice"><details open><summary>Índice do conteúdo</summary><ol>';
        foreach ($indice as $h) $toc .= '<li><a href="#' . $h['id'] . '">' . e($h['texto']) . '</a></li>';
        $toc .= '</ol></details></nav>';
    }
    $atualizado = substr($p['atualizado'], 0, 16) !== substr($p['publicado'], 0, 16)
        ? '<span>Atualizado em <time datetime="' . e(iso($p['atualizado'])) . '">' . data_br($p['atualizado']) . ', às ' . date('G\hi', strtotime($p['atualizado'])) . '</time></span>' : '';

    $rel = array_values(array_filter($posts, fn($o) => $o['slug'] !== $p['slug']));
    usort($rel, fn($a, $b) => ($b['categoria'] === $p['categoria']) <=> ($a['categoria'] === $p['categoria']) ?: strcmp($b['publicado'], $a['publicado']));
    $relHtml = '';
    foreach (array_slice($rel, 0, 3) as $o) $relHtml .= cartao($o);

    $ld = ['@context' => 'https://schema.org', '@graph' => [
        org(),
        ['@type' => 'WebSite', '@id' => abs_url('/#site'), 'url' => abs_url('/'), 'name' => $cfg['nome'], 'inLanguage' => 'pt-BR', 'publisher' => ['@id' => abs_url('/#organizacao')]],
        pessoa($autor),
        array_filter([
            '@type' => $noticia ? 'NewsArticle' : 'Article',
            '@id' => abs_url($p['url']) . '#artigo',
            'headline' => mb_substr($p['titulo'], 0, 110),
            'alternativeHeadline' => $p['linha_fina'] ?: null,
            'description' => $p['meta_descricao'],
            'image' => $p['imagem'] ? [abs_url($p['imagem']['src'])] : null,
            'datePublished' => iso($p['publicado']),
            'dateModified' => iso($p['atualizado']),
            'author' => ['@id' => abs_url('/autor/' . $autor['slug'] . '/#pessoa')],
            'publisher' => ['@id' => abs_url('/#organizacao')],
            'mainEntityOfPage' => abs_url($p['url']),
            'articleSection' => $cat['nome'],
            'dateline' => $noticia ? ($p['dataline'] ?? null) : null,
            'wordCount' => palavras(($p['lead'] ?? '') . ($p['introducao'] ?? '') . $p['conteudo']),
            'citation' => $p['fontes'] ?? null,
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
            '<meta property="article:section" content="' . e($cat['nome']) . '">' . "\n" .
            '<meta property="article:author" content="' . e(abs_url('/autor/' . $autor['slug'] . '/')) . '">' . "\n" .
            '<meta name="author" content="' . e($autor['nome']) . '">' . "\n" .
            '<link rel="alternate" type="text/markdown" href="/' . e($p['slug']) . '.md" title="Versão em Markdown">' . "\n" . jsonld($ld),
    ]) . topo() . '<div class="cx">' . $migHtml . '<div class="com-lateral"><div class="principal"><article class="materia">
<header class="materia-cab"><p class="chapeu"><a href="/categoria/' . e($cat['slug']) . '/">' . e($cat['nome']) . '</a><span class="tipo tipo-' . ($noticia ? 'noticia' : 'guia') . '">' . ($noticia ? 'Notícia' : 'Guia') . '</span></p>
<h1>' . e($p['titulo']) . '</h1>' .
        ($p['linha_fina'] ? '<p class="linha-fina">' . e($p['linha_fina']) . '</p>' : '') .
        '<div class="byline"><a href="/autor/' . e($autor['slug']) . '/" tabindex="-1" aria-hidden="true"><img class="av av-48" src="' . e($autor['foto_pequena']) . '" width="48" height="48" alt="" decoding="async"></a><div class="byline-tx"><p class="byline-autor">Por <a href="/autor/' . e($autor['slug']) . '/" rel="author">' . e($autor['nome']) . '</a><span class="byline-cargo">' . e($autor['cargo']) . '</span></p><p class="byline-datas"><span>Publicado em <time datetime="' . e(iso($p['publicado'])) . '">' . data_br($p['publicado']) . ', às ' . date('G\hi', strtotime($p['publicado'])) . '</time></span>' . $atualizado . '</p></div></div></header>' .
        $resumo . $img . $abertura . $toc . '<div class="texto">' . $corpo . '</div>' .
        caixaAutor($autor) . '
</article>
<section class="relacionados" aria-labelledby="rel-t"><h2 id="rel-t" class="sec-t">Leia também</h2><div class="grade">' . $relHtml . '</div></section>
</div>' . lateral($p['slug']) . '</div></div>' . rodape();
    gravar($p['url'], $html);

    // Versão em Markdown (para IA/LLM): /slug.md
    $mdTxt = "# " . $p['titulo'] . "\n\n> " . $p['linha_fina'] . "\n\n";
    $mdTxt .= "- Autor: [" . $autor['nome'] . "](" . abs_url('/autor/' . $autor['slug'] . '/') . "), " . $autor['cargo'] . "\n";
    $mdTxt .= "- Publicado em: " . data_br($p['publicado']) . ", às " . date('G\\hi', strtotime($p['publicado'])) . "\n";
    if ($atualizado) $mdTxt .= "- Atualizado em: " . data_br($p['atualizado']) . ", às " . date('G\\hi', strtotime($p['atualizado'])) . "\n";
    $mdTxt .= "- Categoria: " . $cat['nome'] . " (" . ($noticia ? 'notícia' : 'guia') . ")\n";
    $mdTxt .= "- Endereço original: " . abs_url($p['url']) . "\n\n";
    if (!empty($p['resumo'])) { $mdTxt .= "## Resumo rápido\n\n"; foreach ($p['resumo'] as $r) $mdTxt .= "- " . md_inline($r) . "\n"; $mdTxt .= "\n"; }
    if ($noticia && !empty($p['lead'])) $mdTxt .= "**" . ($p['dataline'] ?? '') . "** " . md_inline($p['lead']) . "\n\n";
    if (!$noticia && !empty($p['introducao'])) $mdTxt .= md($p['introducao']) . "\n\n";
    $mdTxt .= md($p['conteudo']) . "\n\n---\n\n" . $cfg['nome'] . " — " . abs_url('/') . " — Contato: " . $cfg['email_contato'] . "\n";
    file_put_contents($OUT . '/' . $p['slug'] . '.md', $mdTxt);
}

/* ======================= AUTORES ======================= */
foreach ($autores as $a) {
    $url = '/autor/' . $a['slug'] . '/';
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$a['nome'], $url]]);
    $lista = '';
    foreach (array_filter($posts, fn($p) => $p['autor'] === $a['slug']) as $p) $lista .= cartao($p);
    $ld = ['@context' => 'https://schema.org', '@graph' => [org(), ['@type' => 'ProfilePage', 'url' => abs_url($url), 'name' => $a['nome'], 'mainEntity' => ['@id' => abs_url($url . '#pessoa')], 'inLanguage' => 'pt-BR'], pessoa($a), $migLd]];
    $chips = '';
    foreach ($a['assuntos'] as $x) $chips .= '<li>' . e($x) . '</li>';
    $bio = '';
    foreach ($a['bio_longa'] as $par) $bio .= '<p>' . e($par) . '</p>';
    $marcos = '';
    foreach ($a['marcos'] as $m) $marcos .= '<li><span class="marco-ano">' . e($m['ano']) . '</span><p>' . e($m['texto']) . '</p></li>';
    $proj = '';
    foreach ($a['projetos'] as $pj) $proj .= '<li class="projeto"><a href="' . e($pj['url']) . '" target="_blank" rel="noopener"><strong>' . e($pj['nome']) . '</strong><span class="projeto-funcao">' . e($pj['funcao']) . '</span><span class="projeto-desc">' . e($pj['desc']) . '</span></a></li>';
    $met = '';
    foreach ($a['metodo'] as $m) $met .= '<li>' . e($m) . '</li>';
    $redes = '';
    foreach ($a['redes'] as $r) $redes .= '<li><a class="rede-bt" href="' . e($r['url']) . '" target="_blank" rel="noopener me">' . icone($r['icone']) . '<span><strong>' . e($r['nome']) . '</strong><small>' . e($r['usuario']) . '</small></span></a></li>';
    $redes .= '<li><a class="rede-bt" href="mailto:' . e($a['email']) . '">' . icone('email') . '<span><strong>E-mail</strong><small>' . e($a['email']) . '</small></span></a></li>';
    $nMat = count(array_filter($posts, fn($p) => $p['autor'] === $a['slug']));
    gravar($url, cabecalho([
        'titulo_seo' => $a['nome'] . ', jornalista e editor do Vagas de Emprego GV',
        'og_titulo' => $a['nome'] . ': jornalista capixaba e editor do Vagas de Emprego GV',
        'descricao' => 'Raimundo Oliveira, jornalista capixaba desde 1994, escreve sobre emprego no ES desde 2014 e edita o Vagas de Emprego GV. Veja trajetória, redes e matérias.',
        'url' => $url, 'og_type' => 'profile', 'imagem' => $a['foto'], 'head_extra' => jsonld($ld),
    ]) . topo() . '<div class="cx">' . $migHtml . '
<section class="perfil-topo" aria-labelledby="perfil-nome">
<img class="av av-176" src="' . e($a['foto']) . '" width="176" height="176" alt="Foto de ' . e($a['nome']) . '" fetchpriority="high">
<div class="perfil-id"><h1 id="perfil-nome">' . e($a['nome']) . '</h1><p class="perfil-cargo">' . e($a['cargo']) . ', ' . e($a['local']) . '</p><p class="perfil-bio">' . e($a['bio']) . '</p>
<dl class="perfil-fatos"><div><dt>No jornalismo capixaba</dt><dd>desde 1994</dd></div><div><dt>Escreve sobre emprego</dt><dd>desde 2014</dd></div><div><dt>Matérias neste site</dt><dd>' . $nMat . '</dd></div></dl></div>
</section>
<div class="com-lateral"><div class="principal">
<article class="materia perfil">
<div class="texto"><h2>Quem é ' . e($a['nome']) . '</h2>' . $bio . '</div>
<h2 class="sec-t">Trajetória</h2><ol class="marcos">' . $marcos . '</ol>
<h2 class="sec-t">Onde mais publica</h2><ul class="projetos">' . $proj . '</ul>
<h2 class="sec-t">Como apura as informações</h2><ul class="metodo">' . $met . '</ul>
<h2 class="sec-t">Assuntos que acompanha</h2><ul class="chips">' . $chips . '</ul>
<h2 class="sec-t">Redes e contato</h2><ul class="redes-lista">' . $redes . '</ul>
</article>
<section aria-labelledby="ma"><h2 id="ma" class="sec-t">Matérias de ' . e($a['nome']) . '</h2><div class="grade">' . $lista . '</div></section></div>' . lateral() . '</div></div>' . rodape());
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
<section class="abre"><div><h1>Vagas de emprego na Grande Vitória e no litoral sul do ES</h1>
<p>Listas do SINE, concursos e notícias de trabalho para quem mora em Guarapari, Anchieta, Piúma e na Grande Vitória, sempre com link para a fonte oficial e sem cobrar nada do candidato.</p></div>
<div class="abre-bt"><a class="bt" href="/vagas-de-emprego/">Ver todas as vagas</a><a class="bt bt-sec" href="/vagas-de-emprego-atualizada/">Sou empresa: cadastrar vaga</a></div></section>
<section aria-labelledby="ult"><h2 id="ult" class="sec-t">Últimas vagas e notícias</h2><div class="grade grade-home">' . $recentes . '</div></section>
<section aria-labelledby="cats"><h2 id="cats" class="sec-t">Navegue por assunto</h2><ul class="cats">' . $catsHtml . '</ul></section>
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
    ]) . topo() . '<div class="cx">' . $migHtml . '<div class="com-lateral"><div class="principal"><header class="cat-cab"><h1>' . e($c['nome']) . '</h1><p>' . e($c['intro']) . '</p></header>
<div class="grade">' . ($cards ?: '<p>Ainda não há publicações nesta seção.</p>') . '</div></div>' . lateral() . '</div></div>' . rodape());
}

/* ======================= PÁGINAS ======================= */
foreach ($paginas as $pg) {
    $url = '/' . $pg['slug'] . '/';
    [$migHtml, $migLd] = migalhas([['Início', '/'], [$pg['titulo'], $url]]);
    $lista = '';
    if ($pg['lista_posts']) {
        foreach ($posts as $p) $lista .= cartao($p);
        $lista = '<section aria-labelledby="lista-t"><h2 id="lista-t" class="sec-t">Vagas e oportunidades publicadas</h2><div class="grade">' . $lista . '</div></section>';
    }
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => in_array($pg['slug'], ['sobre']) ? 'AboutPage' : ($pg['slug'] === 'contato' ? 'ContactPage' : 'WebPage'), 'url' => abs_url($url), 'name' => $pg['titulo'], 'description' => $pg['meta_descricao'], 'isPartOf' => ['@id' => abs_url('/#site')], 'inLanguage' => 'pt-BR'],
        $migLd,
    ]];
    [$corpo] = ancorar($pg['conteudo']);
    gravar($url, cabecalho([
        'titulo_seo' => $pg['titulo_seo'], 'og_titulo' => $pg['og_titulo'], 'descricao' => $pg['meta_descricao'], 'url' => $url, 'head_extra' => jsonld($ld),
    ]) . topo() . '<div class="cx">' . $migHtml . '<div class="com-lateral"><div class="principal"><article class="materia"><header class="materia-cab"><h1>' . e($pg['titulo']) . '</h1></header><div class="texto">' . $corpo . '</div></article>' . $lista . '</div>' . lateral() . '</div></div>' . rodape());
}

/* ======================= 404 ======================= */
$sug = '';
foreach (array_slice($posts, 0, 3) as $p) $sug .= cartao($p);
file_put_contents("$OUT/404.html", cabecalho([
    'titulo_seo' => 'Página não encontrada | ' . $cfg['nome'], 'descricao' => 'A página que você procurou não existe ou mudou de endereço.',
    'url' => '/404.html', 'robots' => 'noindex, follow',
]) . topo() . '<div class="cx"><section class="abre"><div><h1>Página não encontrada</h1><p>O endereço pode ter mudado ou a vaga já foi retirada. Veja as publicações mais recentes abaixo.</p></div><div class="abre-bt"><a class="bt" href="/">Ir para a página inicial</a></div></section><div class="grade">' . $sug . '</div></div>' . rodape());

/* ======================= SITEMAPS, ROBOTS, LLMS, RSS ======================= */
$ultimaMod = max(array_map(fn($p) => $p['atualizado'], $posts));
$urls = [['/', $ultimaMod]];
foreach ($categorias as $c) {
    $m = array_map(fn($p) => $p['atualizado'], array_filter($posts, fn($p) => $p['categoria'] === $c['slug']));
    $urls[] = ['/categoria/' . $c['slug'] . '/', $m ? max($m) : null];
}
foreach ($paginas as $pg) $urls[] = ['/' . $pg['slug'] . '/', $pg['slug'] === 'vagas-de-emprego' ? $ultimaMod : null];
foreach ($autores as $a) $urls[] = ['/autor/' . $a['slug'] . '/', $ultimaMod];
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
foreach ($posts as $p) $llms .= "- [{$p['titulo']}]($D{$p['url']}): {$p['meta_descricao']} Markdown: $D/{$p['slug']}.md\n";
$llms .= "\n## Autor\n\n";
foreach ($autores as $a) $llms .= "- [{$a['nome']}]($D/autor/{$a['slug']}/): {$a['cargo']}\n";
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
$redir = "# Guias renomeados em 12/12/2026\n/vagas-sine-serra/ /emprego-na-serra-es/ 301\n/vagas-sine-vila-velha/ /emprego-em-vila-velha-es/ 301\n/vagas-sine-cariacica/ /emprego-em-cariacica-es/ 301\n/vagas-sine-vitoria/ /emprego-em-vitoria-es/ 301\n/vagas-sine-guarapari/ /emprego-em-guarapari-es/ 301\n# Endereços antigos do WordPress\n/category/uncategorized/ /categoria/sine-anchieta-es/ 301\n/category/uncategorized/* /categoria/sine-anchieta-es/ 301\n/category/:slug/page/* /categoria/:slug/ 301\n/category/:slug/feed/ /feed.xml 301\n/category/:slug/ /categoria/:slug/ 301\n"
    . "/trabalhe-conosco-rede-vix/ /trabalhe-conosco-ou-sine/ 301\n/enviar-vagas/ /vagas-de-emprego-atualizada/ 301\n/politica-de-transparencia/ /politica-editorial/ 301\n"
    . "/page/* / 301\n/tag/* /vagas-de-emprego/ 301\n/comments/feed/ /feed.xml 301\n/index.php / 301\n/:slug/feed/ /:slug/ 301\n/:slug/amp/ /:slug/ 301\n/amp/ / 301\n"
    . "/emprego/ /vagas-de-emprego/ 301\n/sample-page/ / 301\n/feed/ /feed.xml 301\n/sitemap_index.xml /sitemap.xml 301\n/post-sitemap.xml /sitemap.xml 301\n/page-sitemap.xml /sitemap.xml 301\n/category-sitemap.xml /sitemap.xml 301\n/author/* /sobre/ 301\n";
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

/*.md
  Content-Type: text/markdown; charset=utf-8
  Cache-Control: public, max-age=600
  X-Robots-Tag: noindex

TXT);

$total = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($OUT, FilesystemIterator::SKIP_DOTS)) as $f) $total++;
echo "Site gerado em public/: " . count($posts) . " posts, " . count($categorias) . " categorias, " . count($paginas) . " páginas, $total arquivos.\n";
