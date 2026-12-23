// Lançar gasto (HU-09). Alpine CSP: só nomes registrados, nada de expressão no HTML.
// Sem JavaScript, o formulário mostra tudo de uma vez e funciona igual; aqui ele vira o passo
// a passo do Figma: valor, "Com o que foi?" e, depois de escolher, o resto.
// Compra no cartão (HU-16): "Pagar com" mostra a conta ou o cartão com as parcelas, e a prévia
// "Como ficam as faturas" vem do servidor, que sabe o ciclo de cada cartão.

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

// Primeira parcela de um valor em centavos: a sobra da divisão vai para as primeiras.
export function primeiraParcela(centavos, parcelas) {
    return Math.floor(centavos / parcelas) + (centavos % parcelas > 0 ? 1 : 0);
}

export default () => ({
    principal: '',
    categoria: '',
    pagarCom: 'conta',
    esperaPrevia: null,

    init() {
        this.principal = this.$el.dataset.principal || '';
        this.categoria = this.$el.dataset.categoria || '';
        const marcado = this.$el.querySelector('input[name="pagar_com"]:checked');
        this.pagarCom = marcado ? marcado.value : 'conta';
        this.mostrar();
        this.mostrarPagamento();
        this.mostrarParte();
        this.atualizarParcelas();
        this.atualizarPrevia();
        this.avisarSemInternet = () => this.mostrarSemInternet(!navigator.onLine);
        window.addEventListener('online', this.avisarSemInternet);
        window.addEventListener('offline', this.avisarSemInternet);
    },

    destroy() {
        window.removeEventListener('online', this.avisarSemInternet);
        window.removeEventListener('offline', this.avisarSemInternet);
        clearTimeout(this.esperaPrevia);
    },

    mascararValor(evento) {
        evento.target.value = formatarValor(evento.target.value);
        this.atualizarParcelas();
        clearTimeout(this.esperaPrevia);
        this.esperaPrevia = setTimeout(() => this.atualizarPrevia(), 300);
    },

    // Trocar conta e cartão, o cartão, as parcelas ou a data muda o que aparece e a prévia.
    mudouPagamento(evento) {
        if (evento.target.name === 'pagar_com') {
            this.pagarCom = evento.target.value;
            this.mostrarPagamento();
        }
        if (['pagar_com', 'cartao_id', 'parcelas', 'data'].includes(evento.target.name)) {
            this.atualizarPrevia();
        }
        if (evento.target.name === 'de_quem') {
            this.mostrarParte();
        }
    },

    // "A parte dela" só aparece com o gasto dividido (HU-36).
    mostrarParte() {
        const deQuem = this.$root.elements.namedItem('de_quem');
        this.$root.querySelectorAll('[data-parte]').forEach((bloco) => {
            bloco.hidden = !deQuem || deQuem.value === 'meu';
        });
    },

    mostrarPagamento() {
        if (!this.$root.querySelector('input[name="pagar_com"]')) {
            return;
        }
        this.$root.querySelectorAll('[data-pagar]').forEach((grupo) => {
            grupo.hidden = grupo.dataset.pagar !== this.pagarCom;
        });
    },

    centavos() {
        const campo = this.$root.querySelector('[name="valor"]');
        const digitos = campo ? campo.value.replace(/\D/g, '') : '';

        return digitos === '' ? 0 : Number(digitos);
    },

    // "10x" vira "10x de 120,00" quando há valor (Figma: Parcelas). No Editar compra (HU-20),
    // as parcelas em faturas fechadas não mudam: o valor delas sai do total e a conta é só
    // com as que faltam (data-travadas e data-travado, em centavos).
    atualizarParcelas() {
        const campo = this.$root.querySelector('select[name="parcelas"]');
        if (!campo) {
            return;
        }
        const travadas = Number(campo.dataset.travadas || 0);
        const centavos = this.centavos() - Number(campo.dataset.travado || 0);
        Array.from(campo.options).forEach((opcao) => {
            const parcelas = Number(opcao.value);
            const faltam = parcelas - travadas;
            if (parcelas === 1) {
                opcao.textContent = 'À vista';
            } else if (faltam >= 1 && centavos >= faltam) {
                opcao.textContent = `${parcelas}x de ${formatarValor(String(primeiraParcela(centavos, faltam)))}`;
            } else {
                opcao.textContent = `${parcelas}x`;
            }
        });
    },

    async atualizarPrevia() {
        const previa = this.$root.querySelector('[data-previa]');
        if (!previa) {
            return;
        }
        const valor = this.$root.querySelector('[name="valor"]').value;
        if (this.pagarCom !== 'cartao' || this.centavos() === 0) {
            previa.hidden = true;
            return;
        }
        const consulta = new URLSearchParams({
            cartao_id: this.$root.querySelector('[name="cartao_id"]').value,
            parcelas: this.$root.querySelector('[name="parcelas"]').value,
            data: this.$root.querySelector('[name="data"]').value,
            valor,
        });
        try {
            const resposta = await fetch(`${previa.dataset.endereco}?${consulta}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!resposta.ok) {
                previa.hidden = true;
                return;
            }
            this.mostrarPrevia(previa, await resposta.json());
        } catch {
            previa.hidden = true;
        }
    },

    // Cada linha: "Junho, vence dia 16", "1.098,90 para" e "R$ 1.218,90". Só texto, nada de HTML.
    mostrarPrevia(previa, dados) {
        const lista = previa.querySelector('[data-previa-lista]');
        lista.replaceChildren(...dados.faturas.map((fatura) => {
            const linha = document.createElement('li');
            linha.className = 'lancar__previa-linha';
            [['lancar__previa-rotulo', fatura.rotulo], ['lancar__previa-atual', `${fatura.atual} para`], ['lancar__previa-depois', fatura.depois]]
                .forEach(([classe, texto]) => {
                    const parte = document.createElement('span');
                    parte.className = classe;
                    parte.textContent = texto;
                    linha.append(parte);
                });

            return linha;
        }));
        previa.querySelector('[data-previa-fim]').textContent = dados.termina || '';
        previa.hidden = dados.faturas.length === 0;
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
