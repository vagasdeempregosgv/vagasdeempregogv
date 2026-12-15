// Evita conteúdo duplicado: qualquer acesso pelo endereço *.pages.dev
// (produção ou prévias) vai por 301 para o domínio oficial, mantendo caminho e parâmetros.
const DOMINIO_OFICIAL = 'vagasdeempregogv.com.br';

export async function onRequest(context) {
  const url = new URL(context.request.url);
  if (url.hostname.endsWith('.pages.dev')) {
    return Response.redirect('https://' + DOMINIO_OFICIAL + url.pathname + url.search, 301);
  }
  return context.next();
}
