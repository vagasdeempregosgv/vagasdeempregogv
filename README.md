# vagasdeempregogv.com.br

Site estático em **PHP + JSON**, sem WordPress e sem plugins, publicado na **Cloudflare Pages**.

## Como funciona

| Pasta / arquivo | Para que serve |
|---|---|
| `config/site.json` | Nome, domínio, menu, rodapé, e-mail, GA4 e AdSense |
| `data/posts.json` | Matérias (título, linha fina, categoria, datas, imagem, HTML, FAQ) |
| `data/paginas.json` | Páginas fixas (vagas, cadastre sua vaga, institucionais) |
| `data/categorias.json` | Categorias com texto de abertura e SEO |
| `data/seo.json` | Título SEO, og:title e meta descrição por matéria e da home |
| `build.php` | Gerador: lê os JSON e grava o site pronto em `public/` |
| `public/` | Site pronto (HTML, sitemap, robots, llms.txt, _redirects, _headers) — é o que a Cloudflare publica |
| `ferramentas/importar-wordpress.php` | Usado uma vez na migração do WordPress |

## Publicar uma alteração

1. Edite os arquivos em `data/` ou `config/`.
2. Rode `php build.php` (gera `public/`).
3. Faça commit e push na branch `main`. A Cloudflare Pages publica sozinha em ~1 minuto.

Configuração do projeto na Cloudflare Pages: **sem comando de build**, pasta de saída `public`.

## Nova matéria

Adicione um objeto em `data/posts.json` (copie um existente), coloque a imagem 1200x675 e 640x360 em WebP em `public/img/posts/`, adicione os títulos em `data/seo.json` e rode `php build.php`.
