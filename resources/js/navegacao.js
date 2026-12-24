// Navegação suave: o clique num link e o envio de um formulário buscam a tela nova e trocam só o
// conteúdo, com a animação do movimento.css, sem recarregar a página. Na mesma tela (o olho, um
// filtro, um erro no formulário, a gaveta), a rolagem e o foco ficam onde estavam.
//
// O servidor não sabe de nada: as telas e os endereços são os mesmos, e sem JavaScript tudo
// funciona igual. Se a busca de uma tela falha, o navegador abre o endereço do jeito normal.
// Ficam de fora o login, o sair (a página some da memória), outros sites, links com download ou
// target e o que tem data-recarregar.

const FORA = /^\/(entrar|sair)(\/|-|$)/;
const ESPERA = 200;

const semAncora = (url) => url.origin + url.pathname + url.search;

// O endereço é uma tela deste sistema que dá para trocar aqui mesmo.
export function daquiMesmo(endereco, atual) {
    let url;
    const aberta = new URL(atual);
    try {
        url = new URL(endereco, aberta);
    } catch {
        return false;
    }
    if (url.origin !== aberta.origin || FORA.test(url.pathname)) {
        return false;
    }

    // Âncora da própria página: o navegador rola até ela.
    return url.hash === '' || semAncora(url) !== semAncora(aberta);
}

// Os dois caminhos são a mesma tela: o mesmo endereço ou a gaveta aberta por cima dele.
export function mesmaTela(de, para, comGaveta) {
    return de === para || (comGaveta && (para.startsWith(`${de}/`) || de.startsWith(`${para}/`)));
}

export function pedidoDoFormulario(metodo, endereco, dados) {
    if (metodo.toUpperCase() === 'POST') {
        return { endereco, metodo: 'POST', corpo: dados };
    }
    const url = new URL(endereco);
    url.search = new URLSearchParams(dados).toString();

    return { endereco: url.href, metodo: 'GET', corpo: null };
}

// O servidor deu erro no envio. Redirecionado, ele salvou: a tela seguinte é que falhou.
export function envioFalhou(metodo, resposta) {
    return metodo === 'POST' && !resposta.ok && !resposta.redirected;
}

let pedidoEmCurso = null;
let enviando = false;
// O endereço da tela que está aparecendo (no Voltar, o da barra muda antes).
let aberta = '';
let esperaDaRolagem = null;

export function ir(endereco) {
    return trocar({ endereco: new URL(endereco, window.location.href).href, metodo: 'GET', corpo: null });
}

async function trocar(pedido, { voltando = false, rolagem = 0 } = {}) {
    if (enviando) {
        // Clique repetido no Salvar: o primeiro já foi.
        return;
    }
    pedidoEmCurso?.abort();
    const controle = new AbortController();
    pedidoEmCurso = controle;
    enviando = pedido.metodo === 'POST';
    const espera = setTimeout(() => document.documentElement.classList.add('trocando-de-tela'), ESPERA);
    let resposta = null;
    try {
        resposta = await fetch(pedido.endereco, {
            method: pedido.metodo,
            body: pedido.corpo,
            headers: { Accept: 'text/html' },
            signal: controle.signal,
        });
        if (envioFalhou(pedido.metodo, resposta)) {
            avisarErro('O sistema deu erro. O que você digitou continua aqui: confira se foi salvo antes de tentar de novo.');

            return;
        }
        if (!resposta.headers.get('Content-Type')?.startsWith('text/html')) {
            throw new TypeError('A resposta não é uma tela.');
        }
        const nova = new DOMParser().parseFromString(await resposta.text(), 'text/html');
        if (!controle.signal.aborted) {
            await mostrar(nova, enderecoFinal(pedido, resposta), { voltando, rolagem });
        }
    } catch (erro) {
        if (controle.signal.aborted) {
            return;
        }
        if (pedido.metodo === 'GET') {
            window.location.assign(pedido.endereco);
        } else if (resposta === null) {
            // O que foi digitado continua na tela.
            avisarErro('Sem resposta do sistema. Veja a sua internet e confira se foi salvo antes de tentar de novo.');
        } else {
            window.location.assign(resposta.redirected ? resposta.url : window.location.href);
        }
    } finally {
        clearTimeout(espera);
        if (pedidoEmCurso === controle) {
            pedidoEmCurso = null;
            enviando = false;
            document.documentElement.classList.remove('trocando-de-tela');
        }
    }
}

// O envio que voltou com erro mostra o formulário de novo: o endereço continua o da tela.
function enderecoFinal(pedido, resposta) {
    if (resposta.redirected) {
        return new URL(resposta.url);
    }

    return new URL(pedido.metodo === 'GET' ? pedido.endereco : aberta);
}

async function mostrar(nova, endereco, { voltando, rolagem }) {
    const raiz = document.documentElement;
    if (recursos(document) !== recursos(nova)) {
        // Versão nova do sistema ou troca do "seguir o aparelho": precisa da página inteira.
        window.location.assign(endereco.href);

        return;
    }
    const comGaveta = [document, nova].some((pagina) => pagina.querySelector('.gaveta') !== null);
    const mesma = mesmaTela(new URL(aberta).pathname, endereco.pathname, comGaveta);
    const altura = mesma && !voltando ? window.scrollY : rolagem;
    const foco = mesma ? lembrarFoco() : null;
    const sobrando = await somarEstilos(nova);

    const mudar = async () => {
        if (!voltando) {
            guardarRolagem();
            if (endereco.href !== window.location.href) {
                history.pushState({ rolagem: 0 }, '', endereco);
            }
        }
        aberta = endereco.href;
        sobrando.forEach((estilo) => estilo.remove());
        trocarTema(nova);
        document.title = nova.title;
        document.body.className = nova.body.className;
        document.body.replaceChildren(...nova.body.childNodes);
        // O Alpine liga os componentes assim que o conteúdo entra: espera ele terminar.
        await new Promise((pronto) => { setTimeout(pronto); });
        rolar(endereco, altura);
        focar(foco, mesma);
    };

    if (!document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        await mudar();

        return;
    }
    raiz.dataset.troca = mesma ? 'mesma' : 'outra';
    const transicao = document.startViewTransition(mudar);
    // Outra troca pode começar antes do fim desta: não é erro.
    transicao.ready.catch(() => {});
    transicao.finished.catch(() => {}).finally(() => {
        delete raiz.dataset.troca;
    });
    await transicao.updateCallbackDone;
}

const recursos = (pagina) => [...pagina.querySelectorAll('script[src]')].map((script) => script.getAttribute('src')).join(' ');

const estilos = (pagina) => [...pagina.querySelectorAll('link[rel="stylesheet"]')];

// O tema do outro perfil entra antes da troca, para a tela não piscar. Devolve os que sobram.
async function somarEstilos(nova) {
    const endereco = (estilo) => estilo.getAttribute('href');
    const daqui = estilos(document);
    const novos = estilos(nova);
    await Promise.all(novos
        .filter((estilo) => !daqui.some((outro) => endereco(outro) === endereco(estilo)))
        .map((estilo) => new Promise((pronto) => {
            const copia = document.importNode(estilo);
            copia.addEventListener('load', pronto, { once: true });
            copia.addEventListener('error', pronto, { once: true });
            document.head.append(copia);
        })));

    return daqui.filter((estilo) => !novos.some((outro) => endereco(outro) === endereco(estilo)));
}

function trocarTema(nova) {
    const tema = nova.documentElement.dataset.tema;
    if (tema === 'sistema') {
        // Quem decide é o tema.js, pelo aparelho.
        return;
    }
    if (tema === undefined) {
        delete document.documentElement.dataset.tema;
    } else {
        document.documentElement.dataset.tema = tema;
    }
}

function rolar(endereco, altura) {
    const alvo = document.querySelector('[data-mostrar], [aria-invalid="true"]')
        ?? (endereco.hash === '' ? null : document.getElementById(decodeURIComponent(endereco.hash.slice(1))));
    if (alvo !== null) {
        alvo.scrollIntoView({ block: 'center', behavior: 'instant' });

        return;
    }
    window.scrollTo({ top: altura, behavior: 'instant' });
}

// Na mesma tela, o foco volta para o mesmo controle: pelo id ou, sem id, pela classe e a ordem.
function lembrarFoco() {
    const atual = document.activeElement;
    if (!atual || atual === document.body) {
        return null;
    }
    if (atual.id !== '') {
        return () => document.getElementById(atual.id);
    }
    const seletor = atual.tagName.toLowerCase() + [...atual.classList].map((classe) => `.${CSS.escape(classe)}`).join('');
    const ordem = [...document.querySelectorAll(seletor)].indexOf(atual);

    return () => document.querySelectorAll(seletor)[ordem] ?? null;
}

// Seleciona o texto, como o Tab faz: sem isso o cursor cai no começo do campo novo, e a segunda
// busca se junta com a primeira.
export function focarNoCampo(campo) {
    campo.focus({ preventScroll: true });
    campo.select?.();
}

function focar(foco, mesma) {
    if (document.querySelector('dialog:modal') !== null) {
        // A gaveta prende o foco nela.
        return;
    }
    const pedido = document.querySelector('[aria-invalid="true"]') ?? document.querySelector('[autofocus]') ?? foco?.();
    if (pedido) {
        focarNoCampo(pedido);
    } else if (!mesma) {
        // Tela nova: o leitor de tela começa pelo título, como numa página que abriu.
        const titulo = document.querySelector('h1');
        titulo?.setAttribute('tabindex', '-1');
        titulo?.focus({ preventScroll: true });
    }
}

function avisarErro(texto) {
    const aviso = document.createElement('p');
    aviso.className = 'aviso aviso--erro';
    aviso.setAttribute('role', 'alert');
    aviso.textContent = texto;
    const avisos = document.querySelector('.avisos');
    if (avisos !== null) {
        // A gaveta e o popup cobrem o resto da página: o aviso vai para dentro deles.
        (document.querySelector('dialog:modal') ?? document.body).append(avisos);
        avisos.replaceChildren(aviso);
    }
}

function guardarRolagem() {
    clearTimeout(esperaDaRolagem);
    history.replaceState({ rolagem: window.scrollY }, '');
}

export default function navegacao() {
    aberta = window.location.href;
    history.scrollRestoration = 'manual';
    window.scrollTo({ top: history.state?.rolagem ?? window.scrollY, behavior: 'instant' });

    // No fim da fila: quem já tratou o clique (o popup do perfil, a falta de internet) decide antes.
    document.addEventListener('click', (evento) => {
        const link = evento.target.closest?.('a[href]');
        if (!link || evento.defaultPrevented || evento.button > 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey
            || link.target || link.hasAttribute('download') || link.closest('[data-recarregar]') || !daquiMesmo(link.href, window.location.href)) {
            return;
        }
        evento.preventDefault();
        ir(link.href);
    });

    document.addEventListener('submit', (evento) => {
        const formulario = evento.target;
        const botao = evento.submitter;
        const endereco = new URL(botao?.getAttribute('formaction') ?? formulario.getAttribute('action') ?? '', window.location.href).href;
        const metodo = botao?.getAttribute('formmethod') ?? formulario.getAttribute('method') ?? 'get';
        if (evento.defaultPrevented || metodo === 'dialog' || formulario.target || formulario.closest('[data-recarregar]')
            || !daquiMesmo(endereco, window.location.href)) {
            return;
        }
        evento.preventDefault();
        const dados = new FormData(formulario, botao);
        trocar(pedidoDoFormulario(metodo, endereco, formulario.enctype === 'multipart/form-data' ? dados : new URLSearchParams(dados)));
    });

    window.addEventListener('popstate', (evento) => {
        clearTimeout(esperaDaRolagem);
        if (semAncora(window.location) !== semAncora(new URL(aberta))) {
            trocar({ endereco: window.location.href, metodo: 'GET', corpo: null }, { voltando: true, rolagem: evento.state?.rolagem ?? 0 });
        }
    });

    window.addEventListener('scroll', () => {
        clearTimeout(esperaDaRolagem);
        esperaDaRolagem = setTimeout(guardarRolagem, 150);
    }, { passive: true });
}
