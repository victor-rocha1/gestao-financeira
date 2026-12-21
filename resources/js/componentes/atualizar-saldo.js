// Atualizar saldo de um investimento (HU-23). Alpine CSP: só nomes registrados.
// Ao digitar, mostra quanto rendeu desde o último saldo da categoria escolhida: data-categorias
// traz, por categoria, o saldo de agora (centavos), a data ("10 de maio") e, se ela tiver mais
// de uma aplicação, a nota de que o rendimento se reparte. Com "Sim" na pergunta,
// mostra o pedido para lançar antes. Sem JavaScript, o texto vem pronto do servidor.
import { formatarValor } from './formulario-gasto.js';
import { centavos, moeda } from './movimentar-conta.js';

export default () => ({
    init() {
        this.categorias = JSON.parse(this.$root.dataset.categorias || '{}');
        this.atualizar();
    },

    mascarar(evento) {
        // Zero vale (a aplicação perdeu tudo). Ao apagar, o campo fica vazio.
        const digitado = evento.target.value;
        const zero = /\d/.test(digitado) && !/[1-9]/.test(digitado) && !String(evento.inputType).startsWith('delete');
        evento.target.value = zero ? '0,00' : formatarValor(digitado);
    },

    valor(nome) {
        return this.$root.elements.namedItem(nome)?.value ?? '';
    },

    rendeu(categoria) {
        if (!categoria) {
            return 'Escolha a categoria e digite o saldo';
        }
        const digitado = centavos(this.valor('saldo'));
        if (digitado === null) {
            return `Digite o saldo para ver quanto rendeu desde ${categoria.desde}`;
        }
        const diferenca = digitado - categoria.saldo;
        if (diferenca === 0) {
            return 'É o mesmo saldo de agora';
        }

        return `${diferenca > 0 ? 'Rendeu' : 'Caiu'} R$ ${moeda(Math.abs(diferenca))} desde ${categoria.desde}`;
    },

    atualizar() {
        const categoria = this.categorias[this.valor('categoria')];
        const titulo = this.$root.querySelector('[data-rendeu] .aviso-fixo__titulo');
        if (titulo) {
            titulo.textContent = this.rendeu(categoria);
        }
        const desde = this.$root.querySelector('[data-desde]');
        if (desde) {
            desde.textContent = categoria ? categoria.desde : 'o último saldo';
        }
        const repartido = this.$root.querySelector('[data-repartido]');
        if (repartido) {
            repartido.textContent = categoria?.repartido ?? '';
            repartido.hidden = repartido.textContent === '';
        }
        const sim = this.$root.querySelector('[data-se-sim]');
        if (sim) {
            sim.hidden = this.valor('aporte_ou_resgate') !== 'sim';
        }
    },
});
