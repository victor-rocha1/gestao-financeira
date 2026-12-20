// Lançar gasto (HU-09). Alpine CSP: só nomes registrados, nada de expressão no HTML.
// Sem JavaScript, o formulário mostra tudo de uma vez e funciona igual; aqui ele vira o passo
// a passo do Figma: valor, "Com o que foi?" e, depois de escolher, o resto.

// "3250" vira "32,50"; "123456" vira "1.234,56". Vazio quando não há dígito.
export function formatarValor(texto) {
    const digitos = String(texto).replace(/\D/g, '').replace(/^0+/, '').slice(0, 13);
    if (digitos === '') {
        return '';
    }
    const completo = digitos.padStart(3, '0');
    const reais = completo.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${reais},${completo.slice(-2)}`;
}

export default () => ({
    principal: '',
    categoria: '',

    init() {
        this.principal = this.$el.dataset.principal || '';
        this.categoria = this.$el.dataset.categoria || '';
        this.mostrar();
        this.avisarSemInternet = () => this.mostrarSemInternet(!navigator.onLine);
        window.addEventListener('online', this.avisarSemInternet);
        window.addEventListener('offline', this.avisarSemInternet);
    },

    destroy() {
        window.removeEventListener('online', this.avisarSemInternet);
        window.removeEventListener('offline', this.avisarSemInternet);
    },

    mascararValor(evento) {
        evento.target.value = formatarValor(evento.target.value);
    },

    escolherPrincipal(evento) {
        this.principal = evento.currentTarget.dataset.principal;
        this.categoria = '';
        this.desmarcar();
        // Principal sem subcategoria: a única opção já é a escolha.
        const opcoes = this.radios().filter((radio) => radio.closest('[data-painel]').dataset.painel === this.principal);
        if (opcoes.length === 1) {
            opcoes[0].checked = true;
            this.categoria = opcoes[0].value;
        }
        this.mostrar();
    },

    escolherAtalho(evento) {
        const { categoria, principal } = evento.currentTarget.dataset;
        this.principal = principal;
        this.categoria = categoria;
        this.radios().forEach((radio) => {
            radio.checked = radio.value === categoria;
        });
        this.mostrar();
    },

    trocarCategoria(evento) {
        if (evento.target.name === 'categoria_id') {
            this.categoria = evento.target.value;
            this.mostrar();
        }
    },

    trocar() {
        this.principal = '';
        this.categoria = '';
        this.desmarcar();
        this.mostrar();
    },

    usarDescricao(evento) {
        const campo = this.$root.querySelector('[name="descricao"]');
        campo.value = evento.currentTarget.dataset.texto;
        campo.focus();
    },

    // Sem conexão, não envia: o que foi digitado fica na tela e o aviso explica.
    enviar(evento) {
        if (!navigator.onLine) {
            evento.preventDefault();
            this.mostrarSemInternet(true);
        }
    },

    mostrarSemInternet(semInternet) {
        this.$root.querySelector('[data-sem-internet]').hidden = !semInternet;
    },

    radios() {
        return Array.from(this.$root.querySelectorAll('input[name="categoria_id"]'));
    },

    desmarcar() {
        this.radios().forEach((radio) => {
            radio.checked = false;
        });
    },

    // Mostra só o passo da vez: escolher a categoria ou a escolhida com as subcategorias e o resto.
    mostrar() {
        const escolheu = this.principal !== '';
        this.$root.querySelector('[data-escolher]').hidden = escolheu;
        this.$root.querySelector('[data-resto]').hidden = !escolheu;
        this.$root.querySelectorAll('[data-depois]').forEach((ajuda) => {
            ajuda.hidden = escolheu;
        });
        this.$root.querySelectorAll('[data-painel]').forEach((painel) => {
            painel.hidden = painel.dataset.painel !== this.principal;
        });
        this.$root.querySelectorAll('[data-trocar]').forEach((botao) => {
            botao.hidden = false;
        });
        this.$root.querySelectorAll('[data-sugestoes]').forEach((sugestoes) => {
            sugestoes.hidden = sugestoes.dataset.sugestoes !== this.categoria;
        });
    },
});
